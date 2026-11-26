<?php
/**
 * TOTP (Time-based One-Time Password) Library — RFC 6238 / RFC 4226
 *
 * Pure-PHP implementation used for Two-Factor Authentication (2FA).
 * Compatible with Google Authenticator, Authy, 1Password, Microsoft
 * Authenticator, etc. No external composer packages required.
 */
class TOTP
{
    /** Base32 alphabet (RFC 4648) */
    const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** Number of digits in a generated code (default 6) */
    const DIGITS = 6;

    /** Time step in seconds (30s is the standard used by all authenticator apps) */
    const PERIOD = 30;

    /** Allowed clock drift: accept codes from adjacent time steps */
    const WINDOW = 1;

    /**
     * Generate a random Base32 secret (20 bytes ≈ 160 bits of entropy).
     */
    public static function generateSecret(int $bytes = 20): string
    {
        return self::base32Encode(random_bytes($bytes));
    }

    /**
     * Build the otpauth:// provisioning URI that authenticator apps read
     * when the user scans a QR code.
     */
    public static function getProvisioningUri(string $secret, string $email, string $issuer = 'PRAC'): string
    {
        $label = rawurlencode($issuer) . ':' . rawurlencode($email);
        $issuer_enc = rawurlencode($issuer);
        return sprintf(
            'otpauth://totp/%s?secret=%s&issuer=%s&algorithm=SHA1&digits=%d&period=%d',
            $label,
            $secret,
            $issuer_enc,
            self::DIGITS,
            self::PERIOD
        );
    }

    /**
     * Verify a user-supplied code against the stored secret.
     * Accepts codes from the current time step and ±1 step to tolerate
     * clock drift between the server and the user's phone.
     */
    public static function verify(string $secret, string $code, ?int $time = null): bool
    {
        $secret = strtoupper(trim($secret));
        $code = trim($code);

        // Codes must be exactly DIGITS long and numeric
        if (!preg_match('/^\d{' . self::DIGITS . '}$/', $code)) {
            return false;
        }

        $time = $time ?? time();
        $counter = intdiv($time, self::PERIOD);

        for ($i = -self::WINDOW; $i <= self::WINDOW; $i++) {
            $expected = self::generate($secret, $counter + $i);
            // Constant-time comparison to prevent timing attacks
            if (hash_equals($expected, $code)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Generate the TOTP code for a given secret and counter (HOTP).
     */
    public static function generate(string $secret, int $counter): string
    {
        // Pack the counter into an 8-byte big-endian binary string
        $binaryCounter = pack('N2', 0, $counter);

        // HMAC-SHA1 keyed with the decoded Base32 secret
        $hash = hash_hmac('sha1', $binaryCounter, self::base32Decode($secret), true);

        // Dynamic truncation (RFC 4226, section 5.3)
        $offset = ord($hash[19]) & 0x0F;
        $truncated = (
            ((ord($hash[$offset]) & 0x7F) << 24) |
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |
            ((ord($hash[$offset + 2]) & 0xFF) << 8) |
            (ord($hash[$offset + 3]) & 0xFF)
        );

        $otp = $truncated % (10 ** self::DIGITS);
        return str_pad((string) $otp, self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * Encode raw binary data to Base32 (no padding, per RFC 4226 app usage).
     */
    public static function base32Encode(string $data): string
    {
        $binary = '';
        foreach (str_split($data) as $char) {
            $binary .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        $base32 = '';
        foreach (str_split($binary, 5) as $chunk) {
            $chunk = str_pad($chunk, 5, '0');
            $base32 .= self::BASE32_ALPHABET[bindec($chunk)];
        }
        return $base32;
    }

    /**
     * Decode a Base32 string back to raw binary data.
     */
    public static function base32Decode(string $data): string
    {
        $data = strtoupper($data);
        $binary = '';
        foreach (str_split($data) as $char) {
            $pos = strpos(self::BASE32_ALPHABET, $char);
            if ($pos === false) {
                continue; // skip invalid characters (spaces, padding, etc.)
            }
            $binary .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }

        $decoded = '';
        foreach (str_split($binary, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $decoded .= chr(bindec($chunk));
            }
        }
        return $decoded;
    }
}
