<?php

declare(strict_types=1);

namespace InternetData\WordPress;

use Throwable;
use InternetData\WordPress\Vendor\InternetData\ErrorKind;
use InternetData\WordPress\Vendor\InternetData\InternetDataException;

defined('ABSPATH') || exit;

/**
 * What went wrong on the request path, kept for the admin screens: the plugin cannot tell the site
 * owner anything from inside a visitor's request, and logging it there would write the same line on
 * every request.
 *
 * A note is written when it changes, or when the one kept is an hour old, so a failure that lasts a
 * day costs a write an hour rather than one a request.
 */
final class Diagnostics
{
    public const OPTION = 'internetdata_diagnostics';
    private const REWRITE_AFTER = HOUR_IN_SECONDS;
    private const FAULT_LOGGED = 'internetdata_fault_logged';

    /** A lookup that failed: the key, the quota or the API. */
    public function lookupFailed(InternetDataException $error): void
    {
        // Compared by kind alone: a timeout's message names its milliseconds, which differ every time.
        $this->note('lookup', ['kind' => $error->kind->value, 'message' => $error->getMessage()], ['kind']);
    }

    /**
     * A lookup that threw anything but the SDK's own error, a fault of the plugin's or the SDK's, as the
     * failed lookup it is to the visitor.
     */
    public function lookupThrew(Throwable $thrown): InternetDataException
    {
        $error = new InternetDataException(ErrorKind::ServerError, $thrown->getMessage(), previous: $thrown);
        try {
            $this->lookupFailed($error);
        } catch (Throwable) {
            // Where the note goes may be what broke the lookup. The log says which fault came first.
        }
        $this->logFault('a check failed inside the plugin', $thrown);
        return $error;
    }

    /**
     * A fault of the plugin's own, to PHP's error log at most once a minute. Its trace stays out: the arguments in
     * one can hold a visitor's password.
     */
    public function logFault(string $what, Throwable $thrown): void
    {
        try {
            if (get_transient(self::FAULT_LOGGED) !== false) {
                return;
            }
            set_transient(self::FAULT_LOGGED, 1, MINUTE_IN_SECONDS);
        } catch (Throwable) {
            // With nowhere to keep the minute, the log hears of every fault.
        }
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the loud signal a site whose checks fail gets.
        error_log(sprintf(
            '[internetdata] error: %s: %s: %s, at %s:%d',
            $what,
            $thrown::class,
            $thrown->getMessage(),
            $thrown->getFile(),
            $thrown->getLine(),
        ));
    }

    /**
     * Signals the visitor's answer did not carry, because the key's plan does not include them.
     *
     * @param list<string> $signals
     */
    public function planGaps(array $signals): void
    {
        sort($signals);
        $this->note('gaps', ['signals' => $signals]);
    }

    /**
     * Whether the visitor's lookup came past the organization's quota or a paid plan's overage cap, which
     * fails it until the quota resets or the cap is raised.
     */
    public function capReached(bool $reached): void
    {
        if ($reached) {
            $this->note('cap', ['reached' => true]);
        } elseif (isset($this->recent()['cap'])) {
            $this->clear('cap');
        }
    }

    /**
     * A visitor whose address resolved to a private one: a proxy in front of the site that the
     * Visitor address setting does not know.
     */
    public function privateAddress(string $ip): void
    {
        // Behind several balancers the address changes from one request to the next.
        $this->note('address', ['ip' => $ip], []);
    }

    /**
     * Every note younger than a day.
     *
     * @return array<string, array<string, mixed>>
     */
    public function recent(): array
    {
        $notes = get_option(self::OPTION, []);
        $notes = is_array($notes) ? $notes : [];
        return array_filter($notes, static fn ($n): bool => is_array($n) && ($n['at'] ?? 0) > time() - DAY_IN_SECONDS);
    }

    public function clear(string $name): void
    {
        $notes = get_option(self::OPTION, []);
        if (is_array($notes) && isset($notes[$name])) {
            unset($notes[$name]);
            update_option(self::OPTION, $notes, true);
        }
    }

    /** Whether the failure is the site's to fix: a key refused, or a quota spent. */
    public static function needsOwner(string $kind): bool
    {
        return in_array($kind, [ErrorKind::Unauthorized->value, ErrorKind::Forbidden->value, ErrorKind::QuotaExceeded->value], true);
    }

    /**
     * @param array<string, mixed> $note
     * @param list<string>|null $compare The members that make it a different note; null for all.
     */
    private function note(string $name, array $note, ?array $compare = null): void
    {
        $notes = get_option(self::OPTION, []);
        $notes = is_array($notes) ? $notes : [];
        $kept = $notes[$name] ?? null;
        $keys = array_flip($compare ?? array_keys($note));
        if (
            is_array($kept)
            && array_intersect_key($kept, $keys) == array_intersect_key($note, $keys)
            && ($kept['at'] ?? 0) > time() - self::REWRITE_AFTER
        ) {
            return;
        }
        $notes[$name] = $note + ['at' => time()];
        update_option(self::OPTION, $notes, true);
    }
}
