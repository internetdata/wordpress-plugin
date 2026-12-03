<?php

declare(strict_types=1);

namespace InternetData\WordPress\Admin;

use InternetData\WordPress\Vendor\InternetData\Entitlement;

defined('ABSPATH') || exit;

/** What the account card says of an account's usage, apart from the page so a test can read it. */
final class AccountLine
{
    public static function of(Entitlement $account): string
    {
        $usage = $account->usage;
        // The free plan's quota reads as a paid plan's. The figures are the API's.
        return sprintf(
            /* translators: 1: checks made; 2: checks included; 3: a date. */
            __('%1$s of %2$s checks used this period, which resets on %3$s.', 'internetdata'),
            number_format_i18n($usage->requests),
            number_format_i18n($usage->quota),
            wp_date(get_option('date_format'), $usage->windowEnd->getTimestamp()),
        );
    }
}
