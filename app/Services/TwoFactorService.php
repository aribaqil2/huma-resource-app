<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Autentikasi dua faktor TOTP (RFC 6238, HMAC-SHA1, langkah 30 detik,
 * 6 digit) implementasi sendiri tanpa package tambahan.
 *
 * Secret disimpan terenkripsi di users.two_factor_secret (cast model),
 * recovery codes disimpan sebagai daftar hash SHA-256 terenkripsi dan
 * hanya bisa dipakai sekali. Kode pemulihan entropinya tinggi
 * (12 karakter acak) sehingga hash cepat SHA-256 aman untuknya.
 */
class TwoFactorService
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public const RECOVERY_CODE_COUNT = 8;

    /** Secret acak baru dalam base32 (160 bit, tanpa padding). */
    public function generateSecret(): string
    {
        return $this->base32Encode(random_bytes(20));
    }

    /** URL otpauth:// untuk dimasukkan ke aplikasi authenticator. */
    public function otpauthUrl(User $user, string $secret): string
    {
        $issuer = (string) config('app.name', 'Laravel');
        $label = rawurlencode($issuer.':'.$user->email);

        return 'otpauth://totp/'.$label.'?'.http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => 6,
            'period' => 30,
        ]);
    }

    /** Kode TOTP 6 digit untuk secret base32 pada waktu tertentu. */
    public function codeForSecret(string $secret, ?int $timestamp = null): string
    {
        return $this->totp($this->base32Decode($secret), $timestamp ?? time());
    }

    /**
     * TOTP dari kunci mentah (RFC 6238). Dipisah dari base32 agar
     * vektor uji RFC bisa diverifikasi langsung: kunci ASCII
     * "12345678901234567890" pada waktu 59 menghasilkan 287082.
     */
    public function totp(string $rawKey, int $timestamp, int $digits = 6): string
    {
        $counter = intdiv($timestamp, 30);
        // Counter 64-bit big-endian.
        $binaryCounter = pack('N*', 0).pack('N*', $counter);
        $hash = hash_hmac('sha1', $binaryCounter, $rawKey, true);

        $offset = ord($hash[19]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad(
            (string) ($binary % (10 ** $digits)),
            $digits,
            '0',
            STR_PAD_LEFT
        );
    }

    /** Verifikasi kode 6 digit dengan toleransi ±1 langkah (30 detik). */
    public function verify(string $secret, string $code, ?int $timestamp = null): bool
    {
        $code = preg_replace('/\s+/', '', trim($code)) ?? '';

        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $timestamp ??= time();
        $rawKey = $this->base32Decode($secret);

        foreach ([-30, 0, 30] as $drift) {
            if (hash_equals($this->totp($rawKey, $timestamp + $drift), $code)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Mulai aktivasi: simpan secret pending (belum terkonfirmasi).
     * Secret lama yang sudah terkonfirmasi tidak ditimpa di sini.
     */
    public function beginSetup(User $user): string
    {
        $secret = $this->generateSecret();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        return $secret;
    }

    /**
     * Konfirmasi aktivasi dengan kode dari authenticator. Mengembalikan
     * recovery codes polos (ditampilkan sekali) atau null bila kode salah.
     *
     * @return list<string>|null
     */
    public function confirmSetup(User $user, string $code): ?array
    {
        if (! $user->two_factor_secret
            || ! $this->verify($user->two_factor_secret, $code)) {
            return null;
        }

        $plainCodes = $this->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_recovery_codes' => $this->hashRecoveryCodes($plainCodes),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $plainCodes;
    }

    /** Matikan/reset 2FA: secret, recovery codes, dan konfirmasi dibuang. */
    public function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
    }

    /**
     * Buat recovery codes baru (yang lama langsung tidak berlaku).
     *
     * @return list<string> kode polos, ditampilkan sekali
     */
    public function regenerateRecoveryCodes(User $user): array
    {
        $plainCodes = $this->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_recovery_codes' => $this->hashRecoveryCodes($plainCodes),
        ])->save();

        return $plainCodes;
    }

    /** Pakai satu recovery code; hash-nya dibuang agar tidak bisa diulang. */
    public function consumeRecoveryCode(User $user, string $code): bool
    {
        $hashes = $user->two_factor_recovery_codes ?? [];
        $candidate = $this->hashRecoveryCode($code);

        foreach ($hashes as $index => $hash) {
            if (hash_equals((string) $hash, $candidate)) {
                unset($hashes[$index]);
                $user->forceFill([
                    'two_factor_recovery_codes' => array_values($hashes),
                ])->save();

                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    public function generateRecoveryCodes(): array
    {
        $codes = [];

        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
            $raw = Str::upper(Str::random(12));
            $codes[] = substr($raw, 0, 4).'-'.substr($raw, 4, 4).'-'.substr($raw, 8, 4);
        }

        return $codes;
    }

    /**
     * @param  list<string>  $plainCodes
     * @return list<string>
     */
    public function hashRecoveryCodes(array $plainCodes): array
    {
        return array_map(fn (string $code) => $this->hashRecoveryCode($code), $plainCodes);
    }

    public function hashRecoveryCode(string $code): string
    {
        $normalized = Str::upper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');

        return hash('sha256', $normalized);
    }

    public function base32Encode(string $data): string
    {
        $bits = '';
        foreach (str_split($data) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        $encoded = '';
        foreach (str_split($bits, 5) as $chunk) {
            $encoded .= self::BASE32_ALPHABET[bindec(str_pad($chunk, 5, '0', STR_PAD_RIGHT))];
        }

        return $encoded;
    }

    public function base32Decode(string $secret): string
    {
        $secret = Str::upper(preg_replace('/[\s=-]+/', '', trim($secret)) ?? '');

        $bits = '';
        foreach (str_split($secret) as $char) {
            $position = strpos(self::BASE32_ALPHABET, $char);
            if ($position === false) {
                throw new InvalidArgumentException('Secret base32 tidak valid.');
            }
            $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
        }

        $decoded = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $decoded .= chr(bindec($chunk));
            }
        }

        return $decoded;
    }
}
