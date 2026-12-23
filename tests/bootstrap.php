<?php

// The unit suite runs the plugin's own classes without WordPress: the built plugin's autoloader
// gives them the scoped SDK, and the few WordPress functions they touch are stood in for here.

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');

// The dev install holds the SDK under its own namespace too, as no site does: a name the build failed to move
// would find its class there, and pass here what ends a visitor's request.
(require dirname(__DIR__) . '/vendor/autoload.php')->setPsr4('InternetData\\', []);
require dirname(__DIR__) . '/dist/internetdata/vendor/autoload.php';

function __(string $text, string $domain = 'default'): string
{
    return $text;
}

function sanitize_key(string $key): string
{
    return preg_replace('/[^a-z0-9_\-]/', '', strtolower($key)) ?? '';
}

/** A test sets an option of its own in `$GLOBALS['inetd_options']`. */
function get_option(string $name, mixed $default = false): mixed
{
    return $GLOBALS['inetd_options'][$name] ?? ['time_format' => 'H:i', 'date_format' => 'Y-m-d'][$name] ?? $default;
}

function wp_date(string $format, ?int $timestamp = null): string
{
    return gmdate($format, $timestamp);
}

function number_format_i18n(int|float $number): string
{
    return number_format($number);
}

const INTERNETDATA_VERSION = '0.0.0-test';

function get_bloginfo(string $show = ''): string
{
    return $show === 'version' ? '6.9' : '';
}
