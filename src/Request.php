<?php

declare(strict_types=1);

namespace InternetData\WordPress;

defined('ABSPATH') || exit;

/** The parts of the current request the plugin reads, unslashed and sanitized once. */
final class Request
{
    private const SERVER = [
        'REMOTE_ADDR',
        'HTTP_X_FORWARDED_FOR',
        'HTTP_X_REAL_IP',
        'HTTP_TRUE_CLIENT_IP',
        'HTTP_CF_CONNECTING_IP',
        'HTTP_CF_CONNECTING_IPV6',
        'HTTP_USER_AGENT',
        'REQUEST_URI',
    ];

    /** @return array<string, string> */
    public static function server(): array
    {
        $out = [];
        foreach (self::SERVER as $name) {
            if (isset($_SERVER[$name]) && is_string($_SERVER[$name])) {
                $out[$name] = sanitize_text_field(wp_unslash($_SERVER[$name]));
            }
        }
        return $out;
    }

    /**
     * The visitor's User-Agent in printable ASCII, which every crawler's name is. server() has it too, for a site's own
     * filter, but sanitize_text_field empties one that holds a single invalid byte and drops what stands in angle
     * brackets, so either hid a crawler's name.
     */
    public static function userAgent(): string
    {
        if (!isset($_SERVER['HTTP_USER_AGENT']) || !is_string($_SERVER['HTTP_USER_AGENT'])) {
            return '';
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every byte but printable ASCII is replaced here.
        return trim((string) preg_replace('/[^\x20-\x7E]/', '?', wp_unslash($_SERVER['HTTP_USER_AGENT'])));
    }

    /** The path and query asked for, as the browser sent it. */
    public static function path(): string
    {
        $uri = self::server()['REQUEST_URI'] ?? '/';
        return $uri === '' ? '/' : $uri;
    }
}
