<?php
namespace App\Services;

use App\Models\SecurityEvent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Request;
use Throwable;

/**
 * Records security-relevant events (failed logins, lockouts, rate-limit hits, ...)
 * for the System Health dashboard. Identifiers are masked before storage.
 */
class SecurityEventService
{
    public const FAILED_LOGIN        = 'failed_login';
    public const ACCOUNT_LOCKED      = 'account_locked';
    public const RATE_LIMITED        = 'rate_limited';
    public const UNAUTHENTICATED     = 'unauthenticated';
    public const FORBIDDEN           = 'forbidden';
    public const INVALID_APP_KEY     = 'invalid_app_key';
    public const OTP_FAILED          = 'otp_failed';
    public const INACTIVE_LOGIN      = 'inactive_account_login';

    /** Plain-language labels used by the dashboard. */
    public const LABELS = [
        self::FAILED_LOGIN    => 'Wrong password / PIN',
        self::ACCOUNT_LOCKED  => 'Account locked (too many tries)',
        self::RATE_LIMITED    => 'Too many requests (blocked)',
        self::UNAUTHENTICATED => 'Missing or expired login token',
        self::FORBIDDEN       => 'Tried an admin-only action',
        self::INVALID_APP_KEY => 'Request without a valid app key',
        self::OTP_FAILED      => 'Wrong or expired OTP',
        self::INACTIVE_LOGIN  => 'Login to a disabled account',
    ];

    /**
     * @param  string|null  $identifier  phone or email; masked before saving
     * @param  int  $dedupeSeconds  store at most one event of this type per IP in this window (0 = always)
     */
    public function record(string $type, ?string $identifier = null, array $meta = [], int $dedupeSeconds = 0): void
    {
        if (! config('security.monitoring.enabled')) {
            return;
        }

        try {
            $ip = Request::ip();

            if ($dedupeSeconds > 0 && ! Cache::add("sec-event:{$type}:{$ip}", 1, $dedupeSeconds)) {
                return;
            }

            SecurityEvent::create([
                'type'       => $type,
                'identifier' => $identifier ? self::mask($identifier) : null,
                'route'      => self::currentRoute(),
                'ip_address' => $ip,
                'user_agent' => mb_substr((string) Request::userAgent(), 0, 191),
                'meta'       => $meta ?: null,
            ]);
        } catch (Throwable $e) {
            // Monitoring must never break a request.
            Log::warning('Security event not recorded: ' . $e->getMessage());
        }
    }

    /** Keep the last 4 characters of a phone; keep first letter + domain of an email. */
    public static function mask(string $value): string
    {
        if (str_contains($value, '@')) {
            [$name, $domain] = explode('@', $value, 2);
            return mb_substr($name, 0, 1) . '***@' . $domain;
        }

        $len = mb_strlen($value);
        return $len <= 4 ? str_repeat('*', $len) : str_repeat('*', $len - 4) . mb_substr($value, -4);
    }

    public static function currentRoute(): ?string
    {
        $route = Request::route();
        $uri   = $route ? $route->uri() : Request::path();

        return mb_substr($uri, 0, 191);
    }
}
