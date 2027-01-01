<?php

declare(strict_types=1);

namespace InternetData\WordPress;

use InternetData\WordPress\Vendor\InternetData\Result;

defined('ABSPATH') || exit;

/**
 * What the plugin can act on, in the order the settings show it.
 *
 * Each signal is one member of a lookup answer, and which field tier answers it is the API's to say
 * (`free < starter < scale < max` since 2026-12-14). A lookup without a key carries Tor, relays and where
 * the address is, to the country, and a free key the same, on its organization's quota; starter adds
 * `is_vpn` and `is_hosting`; scale the proxy flags and the agent's verdict; max each proxy's detail, its
 * sightings included. Past a quota, or a paid plan's overage cap, the lookup is refused, which the SDK raises,
 * so the check fails.
 */
final class Signals
{
    public const NEEDS_NOTHING = 'none';
    public const NEEDS_STARTER = 'starter';
    public const NEEDS_SCALE = 'scale';

    /** The API's field tiers, lowest first; a tier it adds later reads as the top one, as the API's own fallback does. */
    private const TIERS = ['free', 'starter', 'scale', 'max'];

    /** The tier whose answer carries each proxy's detail, the sightings a count bounds. */
    public const SIGHTINGS_TIER = 'max';

    /** @var array<string, array{member: string, detail: string, needs: string}> */
    public const ALL = [
        'country' => ['member' => 'location', 'detail' => 'location', 'needs' => self::NEEDS_NOTHING],
        'vpn' => ['member' => 'isVpn', 'detail' => 'vpn', 'needs' => self::NEEDS_STARTER],
        'tor' => ['member' => 'isTor', 'detail' => 'tor', 'needs' => self::NEEDS_NOTHING],
        'pubproxy' => ['member' => 'isPubproxy', 'detail' => 'pubproxy', 'needs' => self::NEEDS_SCALE],
        'resproxy' => ['member' => 'isResproxy', 'detail' => 'resproxy', 'needs' => self::NEEDS_SCALE],
        'mobproxy' => ['member' => 'isMobproxy', 'detail' => 'mobproxy', 'needs' => self::NEEDS_SCALE],
        'dcproxy' => ['member' => 'isDcproxy', 'detail' => 'dcproxy', 'needs' => self::NEEDS_SCALE],
        'ispproxy' => ['member' => 'isIspproxy', 'detail' => 'ispproxy', 'needs' => self::NEEDS_SCALE],
        // A paid answer's alone: a keyless one carries neither is_hosting nor the network's type.
        'hosting' => ['member' => 'isHosting', 'detail' => 'hosting', 'needs' => self::NEEDS_STARTER],
        'relay' => ['member' => 'isRelay', 'detail' => 'relay', 'needs' => self::NEEDS_NOTHING],
        // The one signal judged on the visitor's User-Agent, which a lookup carries only while an area uses it.
        'spoofed' => ['member' => 'userAgent', 'detail' => 'userAgent', 'needs' => self::NEEDS_SCALE],
    ];

    /** Signals a pool sighting count applies to, where one sighting can be a shared address. */
    public const COUNTED = ['resproxy', 'mobproxy', 'dcproxy'];

    private const PROXIES = ['pubproxy', 'resproxy', 'mobproxy', 'dcproxy', 'ispproxy'];

    /** Signals a relay's answer is spared: its shared exits sit on hosting networks, and proxy users pass through them too. */
    public const NOT_FOR_RELAYS = ['hosting', ...self::PROXIES];

    /**
     * A VPN's server and a proxy sharing a carrier's address can each catch a buyer under another rule.
     *
     * @param list<string> $signals
     * @return list<string>
     */
    public static function checkout(array $signals, Result $answer, bool $skipCarrierProxies): array
    {
        if ($answer->isVpn === true) {
            $signals = array_diff($signals, ['hosting']);
        }
        if ($skipCarrierProxies && $answer->isCarrier === true) {
            $signals = array_diff($signals, self::PROXIES);
        }
        return array_values($signals);
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::ALL);
    }

    public static function label(string $signal): string
    {
        return match ($signal) {
            'vpn' => __('VPNs', 'internetdata'),
            'tor' => __('Tor', 'internetdata'),
            'pubproxy' => __('Public proxies', 'internetdata'),
            'resproxy' => __('Residential proxies', 'internetdata'),
            'mobproxy' => __('Mobile proxies', 'internetdata'),
            'dcproxy' => __('Datacenter proxies', 'internetdata'),
            'ispproxy' => __('ISP proxies', 'internetdata'),
            'hosting' => __('Hosting and cloud servers', 'internetdata'),
            'relay' => __('Privacy relays', 'internetdata'),
            'spoofed' => __('Forged crawlers', 'internetdata'),
            'country' => __('Countries', 'internetdata'),
            'billing' => __('Billing country differs', 'internetdata'),
            'geo' => __('Geo redirect', 'internetdata'),
            'unavailable' => __('Check unavailable', 'internetdata'),
            'custom' => __('Custom rule', 'internetdata'),
            default => $signal,
        };
    }

    public static function hint(string $signal): string
    {
        return match ($signal) {
            'vpn' => __('Commercial and self-hosted VPN servers.', 'internetdata'),
            'tor' => __('Any Tor node.', 'internetdata'),
            'pubproxy' => __('Open proxies anyone can connect through.', 'internetdata'),
            'resproxy' => __('Home connections rented out as proxies.', 'internetdata'),
            'mobproxy' => __('Phone connections rented out as proxies. Carriers share these addresses with ordinary customers.', 'internetdata'),
            'dcproxy' => __('Proxies running in datacenters.', 'internetdata'),
            'ispproxy' => __('Proxies running in datacenters on address space an internet service provider registers or announces, so they look like home connections.', 'internetdata'),
            'hosting' => __('Servers at hosting and cloud providers, where bots and scripts run.', 'internetdata'),
            'relay' => __('iCloud Private Relay and company web gateways. Mostly ordinary people.', 'internetdata'),
            'spoofed' => __('Visitors whose browser claims to be a crawler, such as Googlebot, from an address that crawler does not use. A user agent naming a crawler goes with the lookup, for at most four of them per address while answers are kept.', 'internetdata'),
            'country' => __('Where the visitor\'s address is, whatever their browser says. Works on every plan.', 'internetdata'),
            default => '',
        };
    }

    /**
     * The block condition for a set of signals, in the SDK's condition language: a list, so any one
     * signal is enough. A relay is judged by the relay signal alone: iCloud Private Relay, WARP and the
     * company gateways run on hosting networks, so most of their addresses answer `is_hosting` too, and a
     * WARP exit shared by its users answers the proxy flags (104.28.228.77: `is_resproxy` with 974
     * sightings, 2026-12-15).
     *
     * @param list<string> $signals
     * @param list<string> $countries
     * @return list<array<string, mixed>>
     */
    public static function condition(
        array $signals,
        int $minHits,
        ?Result $answer = null,
        array $countries = [],
        string $countriesMode = Settings::COUNTRIES_BLOCK,
    ): array {
        $condition = [];
        foreach ($signals as $signal) {
            $one = self::one($signal, $minHits, $answer, $countries, $countriesMode);
            if ($one !== null) {
                $condition[] = $one;
            }
        }
        return $condition;
    }

    /**
     * One signal's term, or null for one that constrains nothing: countries with none listed, or, when
     * only the listed countries are let in, a visitor from one of them, or hosting or a proxy for an
     * answer that is a relay.
     *
     * Letting in only some countries means refusing every other, which a condition cannot say: it
     * states what to act on, never what to spare. So that term is the answer's own country when it is
     * not on the list, and nothing when it is, or when the answer names no country.
     *
     * @param list<string> $countries
     * @return array<string, mixed>|null
     */
    public static function one(
        string $signal,
        int $minHits,
        ?Result $answer = null,
        array $countries = [],
        string $countriesMode = Settings::COUNTRIES_BLOCK,
    ): ?array {
        if ($signal === 'country') {
            if ($countries === []) {
                return null;
            }
            if ($countriesMode !== Settings::COUNTRIES_ALLOW) {
                return ['location' => ['country' => $countries]];
            }
            $country = $answer?->location->country ?? '';
            return $country === '' || in_array($country, $countries, true) ? null : ['location' => ['country' => [$country]]];
        }
        if ($signal === 'spoofed') {
            return ['userAgent' => ['verdict' => 'spoofed']];
        }
        if ($answer !== null && $answer->isRelay === true && in_array($signal, self::NOT_FOR_RELAYS, true)) {
            return null;
        }
        $def = self::ALL[$signal];
        $one = [$def['member'] => true];
        if ($minHits > 1 && in_array($signal, self::COUNTED, true)) {
            $one[$def['detail']] = ['hits' => ['gte' => $minHits]];
        }
        return $one;
    }

    /** Whether a key's field tier answers a signal; a null tier is a client with no key, which answers the free signals alone. */
    public static function served(string $signal, ?string $tier): bool
    {
        $needs = self::ALL[$signal]['needs'];
        return $needs === self::NEEDS_NOTHING || ($tier !== null && self::rank($tier) >= self::rank($needs));
    }

    /** Whether a key's field tier answers the sightings a proxy count bounds. */
    public static function countsSightings(?string $tier): bool
    {
        return $tier !== null && self::rank($tier) >= self::rank(self::SIGHTINGS_TIER);
    }

    private static function rank(string $tier): int
    {
        $rank = array_search($tier, self::TIERS, true);
        return $rank === false ? count(self::TIERS) - 1 : $rank;
    }
}
