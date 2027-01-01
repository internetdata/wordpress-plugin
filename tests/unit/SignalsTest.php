<?php

declare(strict_types=1);

namespace InternetData\WordPress\Tests;

use PHPUnit\Framework\TestCase;
use InternetData\WordPress\Settings;
use InternetData\WordPress\Signals;
use InternetData\WordPress\Vendor\InternetData\AbuseContact;
use InternetData\WordPress\Vendor\InternetData\Asn;
use InternetData\WordPress\Vendor\InternetData\ClassDetail;
use InternetData\WordPress\Vendor\InternetData\Company;
use InternetData\WordPress\Vendor\InternetData\Location;
use InternetData\WordPress\Vendor\InternetData\Middleware\Condition;
use InternetData\WordPress\Vendor\InternetData\ProxyDetail;
use InternetData\WordPress\Vendor\InternetData\Result;
use InternetData\WordPress\Vendor\InternetData\UserAgentVerdict;

final class SignalsTest extends TestCase
{
    public function testConditionIsAnyOf(): void
    {
        $this->assertSame(
            [['isVpn' => true], ['isTor' => true]],
            Signals::condition(['vpn', 'tor'], 1),
        );
    }

    public function testSightingsBoundOnlyTheCountedProxies(): void
    {
        $this->assertSame(
            [['isResproxy' => true, 'resproxy' => ['hits' => ['gte' => 3]]], ['isHosting' => true]],
            Signals::condition(['resproxy', 'hosting'], 3),
        );
    }

    /** An ISP proxy is its own signal: its listing counts no sightings, so a count leaves it alone. */
    public function testAnIspProxyIsItsOwnSignal(): void
    {
        $this->assertSame([['isIspproxy' => true]], Signals::condition(['ispproxy'], 3));
        $isp = self::answer(['isIspproxy' => true]);
        $this->assertTrue(Condition::matches(Signals::condition(['ispproxy'], 3, $isp), $isp));
        $this->assertFalse(Condition::matches(Signals::condition(['dcproxy'], 1, $isp), $isp));
    }

    /** Forged crawlers is the agent's verdict, and an answer with none, the free plan's, lacks it. */
    public function testForgedCrawlersReadTheAgentsVerdict(): void
    {
        $verdict = static fn (?string $v): Result => self::answer([
            'userAgent' => $v === null ? null : new UserAgentVerdict(agent: 'Googlebot', kind: 'bot', verdict: $v),
        ]);
        $condition = Signals::condition(['spoofed'], 1);
        $this->assertSame([['userAgent' => ['verdict' => 'spoofed']]], $condition);
        $this->assertTrue(Condition::matches($condition, $verdict('spoofed')));
        $this->assertFalse(Condition::matches($condition, $verdict('verified')));
        $this->assertFalse(Condition::matches($condition, $verdict(null)));
        $this->assertSame(['userAgent'], Condition::missingMembers($condition, $verdict(null)));
        $this->assertFalse(Signals::served('spoofed', 'free'));
    }

    /** The condition is the SDK's own language, so the SDK's matcher decides it. */
    public function testTheSdkMatchesIt(): void
    {
        $seenTwice = self::answer(['isVpn' => false, 'isResproxy' => true, 'resproxy' => new ProxyDetail(provider: 'ippeak', hits: 2)]);
        $this->assertTrue(Condition::matches(Signals::condition(['resproxy'], 2), $seenTwice));
        $this->assertFalse(Condition::matches(Signals::condition(['resproxy'], 3), $seenTwice));
        $this->assertFalse(Condition::matches(Signals::condition(['vpn'], 1), $seenTwice));
    }

    /** A keyless answer carries Tor and relays, and no VPN: it cannot match one. */
    public function testAKeylessAnswerLacksTheVpnAndProxies(): void
    {
        $keyless = self::answer(['isTor' => true]);
        $this->assertTrue(Condition::matches(Signals::condition(['tor'], 1, $keyless), $keyless));
        $this->assertSame(['isVpn'], Condition::missingMembers(Signals::condition(['vpn'], 1, $keyless), $keyless));
        $this->assertSame(['isResproxy'], Condition::missingMembers(Signals::condition(['resproxy'], 1, $keyless), $keyless));
    }

    public function testWhichPlansServeWhat(): void
    {
        foreach (['country', 'tor', 'relay'] as $signal) {
            $this->assertTrue(Signals::served($signal, null), "{$signal} without a key");
        }
        foreach (['vpn', 'pubproxy', 'resproxy', 'mobproxy', 'dcproxy', 'ispproxy', 'hosting', 'spoofed'] as $signal) {
            $this->assertFalse(Signals::served($signal, null), "{$signal} without a key");
            $this->assertFalse(Signals::served($signal, 'free'), "{$signal} on a free-plan key");
        }
        foreach (['vpn', 'hosting'] as $signal) {
            $this->assertTrue(Signals::served($signal, 'starter'), "{$signal} on a starter key");
        }
        foreach (['pubproxy', 'resproxy', 'mobproxy', 'dcproxy', 'ispproxy', 'spoofed'] as $signal) {
            $this->assertFalse(Signals::served($signal, 'starter'), "{$signal} on a starter key");
            $this->assertTrue(Signals::served($signal, 'scale'), "{$signal} on a scale key");
            $this->assertTrue(Signals::served($signal, 'max'), "{$signal} on a max key");
        }
        $this->assertTrue(Signals::served('resproxy', 'a-tier-added-later'), 'an unknown tier reads as the top one');
    }

    /** Only the top tier carries each proxy's detail, so only it can count sightings. */
    public function testOnlyTheTopTierCountsSightings(): void
    {
        $this->assertFalse(Signals::countsSightings(null));
        foreach (['free', 'starter', 'scale'] as $tier) {
            $this->assertFalse(Signals::countsSightings($tier), $tier);
        }
        $this->assertTrue(Signals::countsSightings('max'));
    }

    /** An answer that flags a proxy but carries no sightings reports a sighting count as a gap. */
    public function testAnAnswerWithNoSightingsCannotCountThem(): void
    {
        $answer = self::answer(['isResproxy' => true]);
        $this->assertTrue(Condition::matches(Signals::condition(['resproxy'], 1, $answer), $answer));
        $counted = Signals::condition(['resproxy'], 3, $answer);
        $this->assertFalse(Condition::matches($counted, $answer));
        $this->assertSame(['resproxy'], Condition::missingMembers($counted, $answer));
    }

    /** Hosting is a paid answer's is_hosting alone: a network's type an older free answer carried never stands in. */
    public function testHostingIsAPaidAnswersIsHostingAlone(): void
    {
        $keyless = self::answer(['asn' => self::asn('hosting')]);
        $condition = Signals::condition(['hosting'], 1, $keyless);
        $this->assertSame([['isHosting' => true]], $condition);
        $this->assertFalse(Condition::matches($condition, $keyless));
        $this->assertSame(['isHosting'], Condition::missingMembers($condition, $keyless));
        $typeless = self::answer(['asn' => new Asn(asn: 15169, name: 'Google LLC', domain: 'google.com', type: '', prefix: '8.8.8.0/24')]);
        $this->assertSame(['isHosting'], Condition::missingMembers(Signals::condition(['hosting'], 1, $typeless), $typeless));
        $paid = self::answer(['isHosting' => false, 'hosting' => new ClassDetail(), 'asn' => self::asn('hosting')]);
        $this->assertFalse(Condition::matches(Signals::condition(['hosting'], 1, $paid), $paid), 'a paid answer is taken at its word');
        $hosted = self::answer(['isHosting' => true, 'hosting' => new ClassDetail()]);
        $this->assertTrue(Condition::matches(Signals::condition(['hosting'], 1, $hosted), $hosted));
    }

    /** WARP, iCloud Private Relay and Zscaler run on hosting networks: a relay is judged as a relay alone. */
    public function testARelayOnAHostingNetworkIsNotHosting(): void
    {
        $warp = new Asn(asn: 13335, name: 'Cloudflare, Inc.', domain: 'cloudflare.com', type: 'hosting', prefix: '104.28.0.0/16');
        $keyless = self::answer(['isRelay' => true, 'asn' => $warp]);
        $this->assertSame([], Signals::condition(['hosting'], 1, $keyless));
        $this->assertNull(Signals::one('hosting', 1, $keyless));
        $paid = self::answer(['isRelay' => true, 'isHosting' => true, 'hosting' => new ClassDetail(), 'asn' => $warp]);
        $this->assertSame([], Signals::condition(['hosting'], 1, $paid));
        $condition = Signals::condition(['vpn', 'hosting', 'relay'], 1, $paid);
        $this->assertSame([['isVpn' => true], ['isRelay' => true]], $condition);
        $this->assertTrue(Condition::matches($condition, $paid), 'the relay signal still matches it');
    }

    /** A WARP exit its users share answers the proxy flags too (104.28.228.77, 2026-12-15): a relay is no proxy. */
    public function testARelaySeenAsAProxyIsNotAProxy(): void
    {
        $warp = self::answer(['isRelay' => true, 'isResproxy' => true, 'isDcproxy' => true,
            'resproxy' => new ProxyDetail(provider: 'example', hits: 974)]);
        $proxies = ['pubproxy', 'resproxy', 'mobproxy', 'dcproxy', 'ispproxy'];
        $this->assertSame([], Signals::condition($proxies, 3, $warp));
        $this->assertSame([['isRelay' => true]], Signals::condition([...$proxies, 'relay'], 1, $warp));
        $notRelay = self::answer(['isResproxy' => true, 'resproxy' => new ProxyDetail(provider: 'example', hits: 117)]);
        $this->assertTrue(Condition::matches(Signals::condition($proxies, 3, $notRelay), $notRelay), 'a proxy that is no relay still matches');
    }

    public function testCheckoutOnACarrierNetwork(): void
    {
        $signals = ['pubproxy', 'resproxy', 'mobproxy', 'dcproxy', 'ispproxy', 'tor', 'country'];
        $shared = self::answer(['isCarrier' => true, 'isResproxy' => true]);
        $this->assertSame(['tor', 'country'], Signals::checkout($signals, $shared, true));
        $this->assertSame($signals, Signals::checkout($signals, $shared, false));
        foreach ([false, null] as $carrier) {
            $answer = self::answer(['isCarrier' => $carrier, 'isResproxy' => true]);
            $this->assertSame($signals, Signals::checkout($signals, $answer, true));
        }
    }

    public function testCheckoutDoesNotCountAVpnAsHosting(): void
    {
        $vpn = self::answer(['isHosting' => true, 'isVpn' => true]);
        $this->assertSame(['vpn'], Signals::checkout(['hosting', 'vpn'], $vpn, false));
        $this->assertSame([], Signals::checkout(['hosting'], $vpn, false));
        $host = self::answer(['isHosting' => true, 'isVpn' => false]);
        $this->assertSame(['hosting'], Signals::checkout(['hosting'], $host, true));
    }

    public function testBlockingCountries(): void
    {
        $sweden = self::answer(['location' => self::location('SE')]);
        $this->assertTrue(Condition::matches(Signals::condition(['country'], 1, $sweden, ['NO', 'SE']), $sweden));
        $this->assertFalse(Condition::matches(Signals::condition(['country'], 1, $sweden, ['DE']), $sweden));
        $this->assertSame([], Signals::condition(['country'], 1, $sweden, []), 'no countries listed constrains nothing');
    }

    /** Allowing only some countries refuses every other, and a visitor whose country is unknown passes. */
    public function testAllowingOnlySomeCountries(): void
    {
        $allow = static fn (Result $r): array => Signals::condition(['country'], 1, $r, ['DE', 'AT'], Settings::COUNTRIES_ALLOW);
        $germany = self::answer(['location' => self::location('DE')]);
        $this->assertSame([], $allow($germany), 'a listed country constrains nothing');
        $sweden = self::answer(['location' => self::location('SE')]);
        $this->assertSame([['location' => ['country' => ['SE']]]], $allow($sweden));
        $this->assertTrue(Condition::matches($allow($sweden), $sweden));
        $nowhere = self::answer(['location' => self::location('')]);
        $this->assertSame([], $allow($nowhere), 'an answer with no country is let through');
        $this->assertSame([], Signals::condition(['country'], 1, null, ['DE'], Settings::COUNTRIES_ALLOW), 'no answer, no term');
    }

    public function testEverySignalIsAResultMember(): void
    {
        foreach (Signals::ALL as $signal => $def) {
            $this->assertTrue(property_exists(Result::class, $def['member']), "{$signal}'s member");
            $this->assertTrue(property_exists(Result::class, $def['detail']), "{$signal}'s detail");
        }
    }

    /**
     * A keyless answer for a home connection in Germany, with the given members over it.
     *
     * @param array<string, mixed> $members
     */
    public static function answer(array $members = []): Result
    {
        return new Result(...array_merge([
            'ip' => '81.2.69.142',
            'isBogon' => false,
            'isTor' => false,
            'isRelay' => false,
            'isAnycast' => false,
            'isCarrier' => false,
            'isSatellite' => false,
            'isSsh' => false,
            'isSmtp' => false,
            'isWeb' => false,
            'isDnsResolver' => false,
            'isBittorrent' => false,
            'tor' => new ClassDetail(),
            'relay' => new ClassDetail(),
            'location' => self::location('DE'),
            'asn' => self::asn('isp'),
            'company' => new Company(name: 'Deutsche Telekom AG', domain: 'telekom.de'),
            'hostname' => '',
            'abuse' => new AbuseContact(email: 'abuse@telekom.de'),
        ], $members));
    }

    public static function location(string $country): Location
    {
        return new Location(
            continent: 'EU',
            continentName: 'Europe',
            country: $country,
            countryName: '',
            timezone: '',
            currencyCode: '',
            currencyName: '',
            currencySymbol: '',
            flagEmoji: '',
            flagUnicode: '',
        );
    }

    public static function asn(string $type): Asn
    {
        return new Asn(asn: 3320, name: 'Deutsche Telekom AG', domain: 'telekom.de', type: $type, prefix: '81.2.69.0/24');
    }
}
