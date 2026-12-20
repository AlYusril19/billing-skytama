<?php

namespace App\Services\Network;

use App\Models\CustomerService;
use App\Models\NetworkRouter;
use App\Models\NetworkSyncLog;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Saran pasangan layanan ↔ PPPoE secret untuk migrasi awal: nama secret jarang sama persis dengan nama
 * pelanggan (mis. "budi.santoso-dlm", "budisantoso2", "pakbudi_rt03"), jadi kecocokan dihitung sebagai
 * skor kemiripan 0–100. Hanya saran: tidak ada yang dipetakan tanpa konfirmasi admin.
 *
 * Sumber secret: secret yang belum dipetakan pada sinkron terakhir tiap router (tanpa login ke router).
 * Satu secret hanya disarankan ke satu layanan (pasangan skor tertinggi didahulukan).
 */
class PppoeMatchSuggester
{
    /** Skor minimum agar sebuah pasangan disarankan. */
    public const MIN_SCORE = 55;

    /** Skor mulai dianggap "yakin" (dicentang otomatis bila tidak ambigu). */
    public const HIGH_SCORE = 85;

    /** Selisih skor dengan kandidat kedua yang membuat saran dianggap ambigu. */
    private const AMBIGUOUS_GAP = 5;

    /** Kandidat secret per layanan yang dinilai lengkap (urut jumlah potongan 3 huruf yang sama). */
    private const MAX_CANDIDATES = 40;

    /** Kata umum pada nama yang tidak membedakan pelanggan. */
    private const STOP_WORDS = ['pak', 'bpk', 'bapak', 'bu', 'ibu', 'mas', 'mbak', 'mb', 'h', 'hj', 'haji', 'rt', 'rw', 'dsn', 'dusun', 'desa', 'toko', 'warung', 'wifi', 'net', 'pppoe', 'user'];

    /** Batas pasangan per kirim agar request tidak terlalu lama (tiap pasangan dicek ke router). */
    public const MAX_PER_SUBMIT = 100;

    public function __construct(
        private NetworkSyncService $sync,
        private PppoeMappingService $mapping,
    ) {}

    /**
     * Petakan pasangan yang sudah dikonfirmasi admin (web & API). Tiap pasangan lewat pemetaan biasa
     * (cek secret ke router, audit, tolak secret yang sudah dipakai); yang gagal dilewati dan dilaporkan.
     *
     * @param  iterable<array{service_id: int, router_id: int, pppoe_username: string, score?: int|null}>  $pairs
     * @return array{mapped: list<int>, failed: list<array{service_id: int, pppoe_username: string, message: string}>}
     */
    public function apply(iterable $pairs): array
    {
        $mapped = [];
        $failed = [];
        foreach ($pairs as $pair) {
            $service = CustomerService::find($pair['service_id']);
            $router = NetworkRouter::find($pair['router_id']);
            $username = (string) $pair['pppoe_username'];

            if (! $service || ! $router) {
                $failed[] = ['service_id' => (int) $pair['service_id'], 'pppoe_username' => $username, 'message' => 'Layanan atau router tidak ditemukan.'];

                continue;
            }

            try {
                $this->mapping->map($service, $router, $username,
                    'Dari saran pasangan otomatis'.(isset($pair['score']) ? " (kemiripan {$pair['score']}%)" : '').', dikonfirmasi admin.');
                $mapped[] = $service->id;
            } catch (ValidationException $e) {
                $failed[] = ['service_id' => $service->id, 'pppoe_username' => $username, 'message' => (string) collect($e->errors())->flatten()->first()];
            }
        }

        return ['mapped' => $mapped, 'failed' => $failed];
    }

    /**
     * @return array{
     *     suggestions: list<array{service: CustomerService, router: NetworkRouter, secret: array{name: string, profile: ?string, disabled: bool}, score: int, reason: string, ambiguous: bool, alternatives: list<array{router_id: int, name: string, score: int}>}>,
     *     services_count: int, secrets_count: int, synced_at: array<int, ?\Illuminate\Support\Carbon>
     * }
     */
    public function suggest(?int $routerId = null, int $minScore = self::MIN_SCORE): array
    {
        $routers = NetworkRouter::query()->where('is_active', true)
            ->when($routerId, fn ($q, $id) => $q->whereKey($id))
            ->orderBy('name')->get()->keyBy('id');

        $secrets = [];
        $syncedAt = [];
        foreach ($routers as $router) {
            $syncedAt[$router->id] = NetworkSyncLog::query()->where('network_router_id', $router->id)
                ->where('type', NetworkSyncLog::TYPE_SYNC)->where('status', 'succeeded')->latest('id')->value('finished_at');
            foreach ($this->sync->unmatchedSecrets($router) as $secret) {
                $secrets[] = $secret + ['router_id' => $router->id, 'key' => self::normalize($secret['name'])];
            }
        }

        $services = $this->unmappedServices();
        $index = $this->trigramIndex($secrets);

        // Semua pasangan berskor cukup, lalu pilih serakah: skor tertinggi dulu, tiap layanan & secret sekali.
        $pairs = [];
        $perService = [];
        foreach ($services as $service) {
            $keys = $this->serviceKeys($service);
            foreach ($this->candidates($keys, $index) as $i) {
                [$score, $reason] = $this->score($keys, $secrets[$i]);
                if ($score >= $minScore) {
                    $pairs[] = [$score, $service->id, $i, $reason];
                    $perService[$service->id][] = ['router_id' => $secrets[$i]['router_id'], 'name' => $secrets[$i]['name'], 'score' => $score, 'i' => $i];
                }
            }
        }
        usort($pairs, fn ($a, $b) => [$b[0], $a[1]] <=> [$a[0], $b[1]]);

        $servicesById = $services->keyBy('id');
        $usedService = [];
        $usedSecret = [];
        $suggestions = [];
        foreach ($pairs as [$score, $serviceId, $i, $reason]) {
            if (isset($usedService[$serviceId]) || isset($usedSecret[$i])) {
                continue;
            }
            $usedService[$serviceId] = true;
            $usedSecret[$i] = true;

            $others = collect($perService[$serviceId])->where('i', '!=', $i)->sortByDesc('score')->values();
            $secret = $secrets[$i];
            $suggestions[] = [
                'service' => $servicesById[$serviceId],
                'router' => $routers[$secret['router_id']],
                'secret' => ['name' => $secret['name'], 'profile' => $secret['profile'] ?? null, 'disabled' => (bool) ($secret['disabled'] ?? false)],
                'score' => $score,
                'reason' => $reason,
                'ambiguous' => $others->isNotEmpty() && $score - $others->first()['score'] < self::AMBIGUOUS_GAP,
                'alternatives' => $others->take(3)->map(fn ($o) => ['router_id' => $o['router_id'], 'name' => $o['name'], 'score' => $o['score']])->all(),
            ];
        }

        usort($suggestions, fn ($a, $b) => [$b['score'], $a['service']->id] <=> [$a['score'], $b['service']->id]);

        return [
            'suggestions' => $suggestions,
            'services_count' => $services->count(),
            'secrets_count' => count($secrets),
            'synced_at' => $syncedAt,
        ];
    }

    /** Huruf kecil, tanpa aksen, hanya huruf & angka dipisah spasi. */
    public static function normalize(string $value): string
    {
        $value = Str::lower(Str::ascii($value));

        return trim(preg_replace('/[^a-z0-9]+/', ' ', $value));
    }

    /**
     * Skor kemiripan 0–100 antara kunci layanan dan satu secret.
     *
     * @param  array{names: list<string>, codes: list<string>}  $keys
     * @param  array{key: string}  $secret
     * @return array{0: int, 1: string}
     */
    public function score(array $keys, array $secret): array
    {
        $compact = str_replace(' ', '', $secret['key']);
        if ($compact === '') {
            return [0, ''];
        }

        // Kode pelanggan / nomor layanan tertulis di nama secret: hampir pasti.
        foreach ($keys['codes'] as $code) {
            if (strlen($code) >= 4 && str_contains($compact, $code)) {
                return [100, 'kode cocok'];
            }
        }

        $alpha = preg_replace('/[0-9]+/', '', $compact);
        $secretTokens = $this->tokens($secret['key']);
        $best = [0, ''];

        foreach ($keys['names'] as $name) {
            $nameCompact = str_replace(' ', '', $name);
            if (strlen($nameCompact) < 3) {
                continue;
            }

            // 1) Nama sama setelah dinormalkan (abaikan angka & tanda baca).
            if ($nameCompact === $compact || $nameCompact === $alpha) {
                return [98, 'nama sama'];
            }

            // 2) Kemiripan ejaan keseluruhan (salah ketik, huruf tertukar).
            similar_text($nameCompact, $alpha !== '' ? $alpha : $compact, $percent);
            $max = max(strlen($nameCompact), strlen($alpha), 1);
            $lev = 100 * (1 - levenshtein($nameCompact, $alpha !== '' ? $alpha : $compact) / $max);
            $spell = (int) round(max($percent, $lev) * 0.95);
            $best = $spell > $best[0] ? [$spell, 'ejaan mirip'] : $best;

            // 3) Kata nama ada di secret (urutan bebas, boleh disingkat / salah 1 huruf).
            $nameTokens = $this->tokens($name);
            if ($nameTokens !== []) {
                $hit = 0;
                $full = 0;
                $initials = $this->initials($secret['key']);
                foreach ($nameTokens as $token) {
                    if ($this->tokenFound($token, $secretTokens, $alpha)) {
                        $hit++;
                        $full++;
                    } elseif (isset($initials[$token[0]])) {
                        $hit += 0.6; // "m.rizky" untuk "Muhammad Rizki": inisial, bobot sebagian
                        unset($initials[$token[0]]);
                    }
                }
                $extra = max(0, count($secretTokens) - $full);
                $tokenScore = (int) round(100 * $hit / count($nameTokens) - min(15, $extra * 5));
                if ($full === count($nameTokens) && count($nameTokens) >= 2) {
                    $tokenScore = max($tokenScore, 92);
                }
                $best = $tokenScore > $best[0] ? [$tokenScore, 'kata nama cocok'] : $best;
            }

            // 4) Nama yang satu termuat di yang lain (mis. hanya nama depan).
            $short = strlen($nameCompact) <= strlen($alpha) ? $nameCompact : $alpha;
            $long = $short === $nameCompact ? $alpha : $nameCompact;
            if (strlen($short) >= 4 && str_contains($long, $short)) {
                $contain = (int) round(60 + 35 * strlen($short) / max(strlen($long), 1));
                $best = $contain > $best[0] ? [$contain, 'nama termuat'] : $best;
            }
        }

        return [min(97, $best[0]), $best[1]];
    }

    /** @return Collection<int, CustomerService> */
    private function unmappedServices(): Collection
    {
        return CustomerService::query()
            ->with(['customer', 'package.catalog'])
            ->whereIn('status', [CustomerService::STATUS_ACTIVE, CustomerService::STATUS_SUSPENDED, CustomerService::STATUS_PENDING])
            ->whereHas('customer')
            ->whereDoesntHave('connection', fn ($q) => $q->whereNotNull('network_router_id')->whereNotNull('pppoe_username'))
            ->orderBy('id')
            ->get()
            ->reject(fn (CustomerService $service) => $service->isDedicated())
            ->values();
    }

    /** @return array{names: list<string>, codes: list<string>} */
    private function serviceKeys(CustomerService $service): array
    {
        $customer = $service->customer;
        $names = array_values(array_unique(array_filter([
            self::normalize((string) $customer->name),
            self::normalize((string) $customer->alias),
            self::normalize((string) $customer->company),
        ])));
        $codes = array_values(array_unique(array_filter([
            str_replace(' ', '', self::normalize((string) $service->service_number)),
            str_replace(' ', '', self::normalize((string) $customer->customer_code)),
        ])));

        return ['names' => $names, 'codes' => $codes];
    }

    /** Kata bermakna (≥ 3 huruf, bukan sapaan/umum, tanpa angka). @return list<string> */
    private function tokens(string $normalized): array
    {
        $words = preg_split('/[\s0-9]+/', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_filter($words, fn ($w) => strlen($w) >= 3 && ! in_array($w, self::STOP_WORDS, true)));
    }

    /** Huruf tunggal pada nama secret (inisial, mis. "m" pada "m.rizky"). @return array<string, true> */
    private function initials(string $normalized): array
    {
        $letters = [];
        foreach (preg_split('/[\s0-9]+/', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if (strlen($word) === 1) {
                $letters[$word] = true;
            }
        }

        return $letters;
    }

    /** @param  list<string>  $secretTokens */
    private function tokenFound(string $token, array $secretTokens, string $alpha): bool
    {
        if (strlen($token) >= 4 && str_contains($alpha, $token)) {
            return true;
        }
        foreach ($secretTokens as $other) {
            if ($other === $token
                || (strlen($token) >= 5 && levenshtein($token, $other) <= 1)
                || (strlen($other) >= 3 && str_starts_with($token, $other) && strlen($other) >= strlen($token) - 3)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Indeks trigram secret agar tidak membandingkan semua layanan × semua secret.
     *
     * @param  list<array{key: string}>  $secrets
     * @return array<string, list<int>>
     */
    private function trigramIndex(array $secrets): array
    {
        $index = [];
        foreach ($secrets as $i => $secret) {
            foreach ($this->trigrams(str_replace(' ', '', $secret['key'])) as $gram) {
                $index[$gram][] = $i;
            }
        }

        return $index;
    }

    /**
     * @param  array{names: list<string>, codes: list<string>}  $keys
     * @param  array<string, list<int>>  $index
     * @return list<int>
     */
    private function candidates(array $keys, array $index): array
    {
        $shared = [];
        foreach ([...$keys['names'], ...$keys['codes']] as $key) {
            foreach ($this->trigrams(str_replace(' ', '', $key)) as $gram) {
                foreach ($index[$gram] ?? [] as $i) {
                    $shared[$i] = ($shared[$i] ?? 0) + 1;
                }
            }
        }

        // Hanya secret yang berbagi cukup banyak potongan 3 huruf (paling banyak 40) yang dinilai lengkap.
        arsort($shared);

        return array_slice(array_keys($shared), 0, self::MAX_CANDIDATES);
    }

    /** @return list<string> */
    private function trigrams(string $value): array
    {
        $grams = [];
        for ($i = 0, $n = strlen($value) - 2; $i < $n; $i++) {
            $grams[substr($value, $i, 3)] = true;
        }

        return array_keys($grams);
    }
}
