<?php

namespace App\Support;

use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Str;

class InertiaPageVault
{
    protected const PREFIX = 'inertia_page_vault:';
    protected const TTL_SUFFIX = ':expires';
    protected const MAX_AGE = 120; // detik

    public function __construct(protected Session $session) {}

    /** Simpan payload halaman di sesi, kembalikan token sekali pakai. */
    public function stash(array $page): string
    {
        $token = Str::random(40);
        $key = self::PREFIX . $token;

        $this->session->put($key, $page);
        $this->session->put($key . self::TTL_SUFFIX, now()->addSeconds(self::MAX_AGE)->getTimestamp());

        // Bersihkan token kadaluarsa (sweep sederhana)
        $this->sweepExpired();

        return $token;
    }

    public function pull(string $token): ?array
    {
        if ($token === '' || !preg_match('/^[A-Za-z0-9]{20,64}$/', $token)) {
            return null;
        }

        $key = self::PREFIX . $token;
        $page = $this->session->pull($key);
        $expires = $this->session->pull($key . self::TTL_SUFFIX);

        if (!is_array($page)) {
            return null;
        }
        if (!$expires || now()->getTimestamp() > $expires) {
            return null;
        }

        return $page;
    }

    protected function sweepExpired(): void
    {
        $now = now()->getTimestamp();
        $all = $this->session->all();

        foreach ($all as $key => $value) {
            if (!is_string($key) || !str_starts_with($key, self::PREFIX) || str_ends_with($key, self::TTL_SUFFIX)) {
                continue;
            }

            $expiresKey = $key . self::TTL_SUFFIX;

            if (isset($all[$expiresKey]) && (int) $all[$expiresKey] < $now) {
                $this->session->forget($key);
                $this->session->forget($expiresKey);
            }
        }
    }
}