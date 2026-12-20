<?php

namespace App\Services\Network\RouterOs;

use App\Models\NetworkRouter;

/**
 * Client protokol API RouterOS (tanpa paket tambahan, tanpa ext-sockets).
 *
 * - tcp://host:8728 atau ssl://host:8729 (API-SSL, disarankan / lewat VPN)
 * - login RouterOS >= 6.43 (=name= =password=) dan fallback challenge MD5 lama
 * - satu koneksi per router dipakai ulang selama instance hidup; disconnect() menutupnya,
 *   kecuali keepAlive aktif (pemantau network:monitor: login sekali, dipakai terus)
 *
 * Password router tidak pernah dimasukkan ke pesan error maupun log.
 */
class RouterOsApiClient implements RouterOsClient
{
    /** @var array<int, resource> */
    private array $sockets = [];

    private bool $keepAlive = false;

    public function __construct(private bool $verifyTls = false) {}

    public function run(NetworkRouter $router, string $command, array $attributes = [], array $queries = []): array
    {
        $socket = $this->socket($router);

        $words = [$command];
        foreach ($attributes as $key => $value) {
            $words[] = '='.$key.'='.$this->value($value);
        }
        foreach ($queries as $key => $value) {
            $words[] = '?'.$key.'='.$this->value($value);
        }

        try {
            $this->writeSentence($socket, $words);

            return $this->readResponse($socket)['rows'];
        } catch (RouterOsConnectionException $e) {
            $this->close($router);

            throw $e;
        }
    }

    public function keepAlive(bool $keep = true): void
    {
        $this->keepAlive = $keep;
    }

    public function disconnect(): void
    {
        if ($this->keepAlive) {
            return;
        }

        foreach ($this->sockets as $socket) {
            if (is_resource($socket)) {
                @fclose($socket);
            }
        }

        $this->sockets = [];
    }

    public function __destruct()
    {
        $this->keepAlive = false;
        $this->disconnect();
    }

    // ── Koneksi & login ──────────────────────────────────────────────────

    /** @return resource */
    private function socket(NetworkRouter $router)
    {
        $key = (int) $router->getKey();

        if (isset($this->sockets[$key]) && is_resource($this->sockets[$key]) && ! feof($this->sockets[$key])) {
            return $this->sockets[$key];
        }

        $socket = $this->open($router);

        try {
            $this->login($socket, $router);
        } catch (RouterOsException $e) {
            @fclose($socket);

            throw $e instanceof RouterOsConnectionException
                ? $e
                : new RouterOsConnectionException('Login API ditolak router '.$router->name.': periksa username, password & policy "api" user tersebut.', false);
        }

        return $this->sockets[$key] = $socket;
    }

    /** @return resource */
    protected function open(NetworkRouter $router)
    {
        $timeout = max(1, (int) $router->timeout);
        $context = stream_context_create(['ssl' => [
            'verify_peer' => $this->verifyTls,
            'verify_peer_name' => $this->verifyTls,
            'allow_self_signed' => ! $this->verifyTls,
            // Sertifikat bawaan RouterOS sering memakai cipher lama.
            'ciphers' => $this->verifyTls ? 'DEFAULT' : 'DEFAULT@SECLEVEL=0',
        ]]);

        $errno = 0;
        $errstr = '';

        // Warning PHP saat gagal konek diganti exception yang jelas (tanpa kredensial).
        set_error_handler(fn () => true);

        try {
            $socket = stream_socket_client($router->address(), $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);
        } finally {
            restore_error_handler();
        }

        if (! $socket) {
            throw new RouterOsConnectionException(sprintf(
                'Tidak dapat terhubung ke router %s (%s:%d): %s',
                $router->name, $router->host, $router->port, trim($errstr) ?: 'koneksi gagal'
            ));
        }

        stream_set_timeout($socket, $timeout);

        return $socket;
    }

    /** @param resource $socket */
    private function login($socket, NetworkRouter $router): void
    {
        $password = (string) $router->password;

        $this->writeSentence($socket, ['/login', '=name='.$router->username, '=password='.$password]);
        $done = $this->readResponse($socket)['done'];

        // RouterOS < 6.43: balasan berisi challenge =ret=, login ulang dengan MD5.
        if (isset($done['ret']) && preg_match('/^[0-9a-f]{32}$/i', $done['ret'])) {
            $response = '00'.md5(chr(0).$password.hex2bin($done['ret']));
            $this->writeSentence($socket, ['/login', '=name='.$router->username, '=response='.$response]);
            $this->readResponse($socket);
        }
    }

    private function close(NetworkRouter $router): void
    {
        $key = (int) $router->getKey();

        if (isset($this->sockets[$key]) && is_resource($this->sockets[$key])) {
            @fclose($this->sockets[$key]);
        }

        unset($this->sockets[$key]);
    }

    private function value(mixed $value): string
    {
        return is_bool($value) ? ($value ? 'yes' : 'no') : (string) $value;
    }

    // ── Protokol ─────────────────────────────────────────────────────────

    /**
     * @param  resource  $socket
     * @param  list<string>  $words
     */
    private function writeSentence($socket, array $words): void
    {
        $data = '';
        foreach ($words as $word) {
            $data .= self::encodeLength(strlen($word)).$word;
        }
        $data .= self::encodeLength(0);

        $written = 0;
        $length = strlen($data);

        while ($written < $length) {
            $result = @fwrite($socket, substr($data, $written));

            if ($result === false || $result === 0) {
                throw new RouterOsConnectionException('Gagal mengirim perintah ke router (koneksi terputus).');
            }

            $written += $result;
        }
    }

    /**
     * Baca balasan sampai !done.
     *
     * @param  resource  $socket
     * @return array{rows: list<array<string, string>>, done: array<string, string>}
     */
    private function readResponse($socket): array
    {
        $rows = [];
        $trap = null;

        while (true) {
            $sentence = $this->readSentence($socket);
            $type = array_shift($sentence) ?? '';
            $attributes = $this->attributes($sentence);

            switch ($type) {
                case '!re':
                    $rows[] = $attributes;
                    break;
                case '!trap':
                    $trap ??= $attributes['message'] ?? 'Perintah ditolak router.';
                    break;
                case '!fatal':
                    throw new RouterOsConnectionException('Router menutup koneksi: '.($sentence[0] ?? 'fatal'));
                case '!done':
                    if ($trap !== null) {
                        throw new RouterOsException($trap);
                    }

                    return ['rows' => $rows, 'done' => $attributes];
                default:
                    // !empty (RouterOS 7.18+) atau kalimat lain: abaikan.
                    break;
            }
        }
    }

    /**
     * @param  resource  $socket
     * @return list<string>
     */
    private function readSentence($socket): array
    {
        $words = [];

        while (($word = $this->readWord($socket)) !== '') {
            $words[] = $word;
        }

        return $words;
    }

    /** @param resource $socket */
    private function readWord($socket): string
    {
        $first = $this->readBytes($socket, 1);
        $byte = ord($first);

        $extra = match (true) {
            ($byte & 0x80) === 0x00 => 0,
            ($byte & 0xC0) === 0x80 => 1,
            ($byte & 0xE0) === 0xC0 => 2,
            ($byte & 0xF0) === 0xE0 => 3,
            ($byte & 0xF8) === 0xF0 => 4,
            default => throw new RouterOsConnectionException('Balasan router tidak valid.'),
        };

        $length = self::decodeLength($first.($extra > 0 ? $this->readBytes($socket, $extra) : ''));

        return $length === 0 ? '' : $this->readBytes($socket, $length);
    }

    /** @param resource $socket */
    private function readBytes($socket, int $length): string
    {
        $buffer = '';

        while (strlen($buffer) < $length) {
            $chunk = @fread($socket, $length - strlen($buffer));

            if ($chunk === false || $chunk === '') {
                $meta = stream_get_meta_data($socket);

                if ($meta['timed_out'] ?? false) {
                    throw new RouterOsConnectionException('Router tidak merespons (timeout).');
                }

                if ($chunk === false || feof($socket)) {
                    throw new RouterOsConnectionException('Koneksi ke router terputus.');
                }

                continue;
            }

            $buffer .= $chunk;
        }

        return $buffer;
    }

    /**
     * @param  list<string>  $words
     * @return array<string, string>
     */
    private function attributes(array $words): array
    {
        $attributes = [];

        foreach ($words as $word) {
            if (($word[0] ?? '') !== '=') {
                continue;
            }

            $position = strpos($word, '=', 1);

            if ($position === false) {
                $attributes[substr($word, 1)] = '';

                continue;
            }

            $attributes[substr($word, 1, $position - 1)] = substr($word, $position + 1);
        }

        return $attributes;
    }

    /** Panjang kata sesuai spesifikasi API RouterOS (1–5 byte). */
    public static function encodeLength(int $length): string
    {
        return match (true) {
            $length < 0x80 => chr($length),
            $length < 0x4000 => pack('n', $length | 0x8000),
            $length < 0x200000 => substr(pack('N', $length | 0xC00000), 1),
            $length < 0x10000000 => pack('N', $length | 0xE0000000),
            default => chr(0xF0).pack('N', $length),
        };
    }

    public static function decodeLength(string $bytes): int
    {
        $first = ord($bytes[0]);

        return match (strlen($bytes)) {
            1 => $first,
            2 => (($first & 0x3F) << 8) | ord($bytes[1]),
            3 => (($first & 0x1F) << 16) | (ord($bytes[1]) << 8) | ord($bytes[2]),
            4 => (($first & 0x0F) << 24) | (ord($bytes[1]) << 16) | (ord($bytes[2]) << 8) | ord($bytes[3]),
            default => unpack('N', substr($bytes, 1, 4))[1],
        };
    }
}
