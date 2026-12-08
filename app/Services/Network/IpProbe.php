<?php

namespace App\Services\Network;

use Illuminate\Process\Pool;
use Illuminate\Support\Facades\Process;

/**
 * Cek keterjangkauan IP client dari server billing (monitoring layanan dedicated).
 *
 * - icmp : perintah sistem `ping` (Linux: -c/-W, Windows: -n/-w), dijalankan paralel. Tidak
 *          butuh root karena memakai binary ping (setuid / cap_net_raw di Debian).
 * - tcp  : TCP connect ke port tertentu, cadangan bila ICMP diblokir di jalur / perangkat client.
 *
 * Hanya alamat IP (bukan hostname) yang diterima, dan argumen dikirim sebagai array
 * (tanpa shell) sehingga tidak ada celah injeksi perintah.
 */
class IpProbe
{
    public const METHOD_ICMP = 'icmp';

    public const METHOD_TCP = 'tcp';

    public const METHODS = [
        self::METHOD_ICMP => 'Ping (ICMP)',
        self::METHOD_TCP => 'TCP connect (port)',
    ];

    /**
     * @param  array<int|string, array{ip: string, method: string, port?: int|null}>  $targets
     * @return array<int|string, array{ok: bool, latency_ms: float|null, loss_percent: int, error: string|null}>
     */
    public function probeMany(array $targets): array
    {
        $count = max(1, (int) config('services.dedicated_monitor.probe_count', 3));
        $timeout = max(1, (int) config('services.dedicated_monitor.probe_timeout', 2));
        $concurrency = max(1, (int) config('services.dedicated_monitor.concurrency', 20));
        $results = [];
        $icmp = [];

        foreach ($targets as $id => $target) {
            if (! filter_var($target['ip'] ?? null, FILTER_VALIDATE_IP)) {
                $results[$id] = $this->result(false, null, 100, 'Alamat IP tidak valid.');
            } elseif (($target['method'] ?? self::METHOD_ICMP) === self::METHOD_TCP) {
                $results[$id] = $this->tcp($target['ip'], (int) ($target['port'] ?: config('services.dedicated_monitor.default_tcp_port', 80)), $count, $timeout);
            } else {
                $icmp[$id] = $target['ip'];
            }
        }

        foreach (array_chunk($icmp, $concurrency, true) as $chunk) {
            $pool = Process::pool(function (Pool $pool) use ($chunk, $count, $timeout) {
                foreach ($chunk as $id => $ip) {
                    $pool->as((string) $id)->timeout($count * ($timeout + 1) + 5)->command($this->pingCommand($ip, $count, $timeout));
                }
            })->start()->wait();

            foreach ($chunk as $id => $ip) {
                $process = $pool[(string) $id] ?? null;
                $results[$id] = $process
                    ? $this->parsePing($process->output()."\n".$process->errorOutput(), $count)
                    : $this->result(false, null, 100, 'Ping tidak berjalan.');
            }
        }

        return $results;
    }

    /** @return list<string> */
    public function pingCommand(string $ip, int $count, int $timeout): array
    {
        $v6 = str_contains($ip, ':');

        return PHP_OS_FAMILY === 'Windows'
            ? array_values(array_filter(['ping', $v6 ? '-6' : '-4', '-n', (string) $count, '-w', (string) ($timeout * 1000), $ip]))
            : ['ping', $v6 ? '-6' : '-4', '-n', '-c', (string) $count, '-W', (string) $timeout, $ip];
    }

    /**
     * Baca keluaran ping Linux / Windows (Inggris / Indonesia): hitung balasan dari baris
     * "time=… ms" / "waktu=…ms" sehingga "Destination host unreachable" tidak dianggap balasan.
     *
     * @return array{ok: bool, latency_ms: float|null, loss_percent: int, error: string|null}
     */
    public function parsePing(string $output, int $count): array
    {
        preg_match_all('/(?:time|waktu)\s*[=<]\s*([\d.,]+)\s*ms/i', $output, $m);
        $times = array_map(fn ($t) => (float) str_replace(',', '.', $t), $m[1]);
        $replies = min($count, count($times));

        if ($replies === 0) {
            $line = collect(preg_split('/\R/', trim($output)))->filter()->last();

            return $this->result(false, null, 100, $line ? mb_substr((string) $line, 0, 190) : 'Tidak ada balasan.');
        }

        return $this->result(true, round(array_sum($times) / count($times), 2), (int) round(($count - $replies) * 100 / $count), null);
    }

    /** @return array{ok: bool, latency_ms: float|null, loss_percent: int, error: string|null} */
    private function tcp(string $ip, int $port, int $count, int $timeout): array
    {
        $host = str_contains($ip, ':') ? "[{$ip}]" : $ip;
        $times = [];
        $error = null;
        $failures = 0;

        for ($i = 0; $i < $count; $i++) {
            $start = microtime(true);
            $socket = @stream_socket_client("tcp://{$host}:{$port}", $errno, $errstr, $timeout);

            if ($socket) {
                $times[] = (microtime(true) - $start) * 1000;
                fclose($socket);
            } else {
                $error = trim("{$errstr}") ?: 'Koneksi TCP gagal.';
                if (++$failures >= 2 && $times === []) {
                    $count = $i + 1; // dua kali gagal berturut-turut: anggap tidak terjangkau
                    break;
                }
            }
        }

        if ($times === []) {
            return $this->result(false, null, 100, "Port {$port}: {$error}");
        }

        return $this->result(true, round(array_sum($times) / count($times), 2), (int) round(($count - count($times)) * 100 / $count), null);
    }

    /** @return array{ok: bool, latency_ms: float|null, loss_percent: int, error: string|null} */
    private function result(bool $ok, ?float $latency, int $loss, ?string $error): array
    {
        return ['ok' => $ok, 'latency_ms' => $latency, 'loss_percent' => max(0, min(100, $loss)), 'error' => $error];
    }
}
