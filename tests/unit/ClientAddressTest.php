<?php

declare(strict_types=1);

namespace InternetData\WordPress\Tests;

use PHPUnit\Framework\TestCase;
use InternetData\WordPress\Address;
use InternetData\WordPress\ClientAddress;

final class ClientAddressTest extends TestCase
{
    private const VISITOR = '45.83.91.1';
    private const CLOUDFLARE_EDGE = '172.70.1.1';

    public function testDirectBelievesNoHeader(): void
    {
        $server = ['REMOTE_ADDR' => '10.0.0.2', 'HTTP_X_FORWARDED_FOR' => self::VISITOR];
        $this->assertSame('10.0.0.2', (new ClientAddress(ClientAddress::DIRECT))->resolve($server));
    }

    public function testAutoBelievesCloudflareFromCloudflare(): void
    {
        $server = ['REMOTE_ADDR' => self::CLOUDFLARE_EDGE, 'HTTP_CF_CONNECTING_IP' => self::VISITOR];
        $this->assertSame(self::VISITOR, (new ClientAddress(ClientAddress::AUTO))->resolve($server));
    }

    public function testAutoRefusesCloudflareHeaderFromAnyoneElse(): void
    {
        $server = ['REMOTE_ADDR' => '81.2.69.142', 'HTTP_CF_CONNECTING_IP' => self::VISITOR];
        $this->assertSame('81.2.69.142', (new ClientAddress(ClientAddress::AUTO))->resolve($server));
    }

    /** A zone whose Pseudo IPv4 setting overwrites headers names an IPv6 visitor in CF-Connecting-IPv6 alone. */
    public function testAnIpv6VisitorIsReadPastCloudflaresPseudoIpv4(): void
    {
        $v6 = '2a03:1b20:3:f011::a01d';
        $server = [
            'REMOTE_ADDR' => self::CLOUDFLARE_EDGE, 'HTTP_CF_CONNECTING_IP' => '240.16.0.1', 'HTTP_CF_CONNECTING_IPV6' => $v6,
        ];
        foreach ([ClientAddress::AUTO, ClientAddress::CLOUDFLARE] as $mode) {
            $this->assertSame($v6, (new ClientAddress($mode))->resolve($server), $mode);
        }
        $forged = ['HTTP_CF_CONNECTING_IP' => self::VISITOR] + $server;
        $this->assertSame(self::VISITOR, (new ClientAddress(ClientAddress::AUTO))->resolve($forged));
        $this->assertSame('81.2.69.142', (new ClientAddress(ClientAddress::AUTO))->resolve(['REMOTE_ADDR' => '81.2.69.142'] + $server));
    }

    /** The site's own proxy passes the header on as the visitor wrote it. */
    public function testAutoRefusesACloudflareHeaderTheSitesOwnProxyPassedOn(): void
    {
        $auto = new ClientAddress(ClientAddress::AUTO);
        $forged = ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_CF_CONNECTING_IP' => '8.8.8.8'];
        $this->assertSame(self::VISITOR, $auto->resolve($forged + ['HTTP_X_FORWARDED_FOR' => self::VISITOR]));
        $this->assertSame(self::VISITOR, $auto->resolve($forged + ['HTTP_X_REAL_IP' => self::VISITOR]));
    }

    /** A container's network can hide every caller, Cloudflare's edge too, and no one is checked at a private address. */
    public function testAutoBelievesCloudflareWhereNoHopShowsAPublicAddress(): void
    {
        $auto = new ClientAddress(ClientAddress::AUTO);
        $server = ['REMOTE_ADDR' => '172.18.0.3', 'HTTP_CF_CONNECTING_IP' => self::VISITOR];
        $this->assertSame(self::VISITOR, $auto->resolve($server));
        $this->assertSame(self::VISITOR, $auto->resolve($server + ['HTTP_X_FORWARDED_FOR' => '172.17.0.1']));
    }

    public function testAutoBelievesCloudflareThroughTheSitesOwnProxy(): void
    {
        $auto = new ClientAddress(ClientAddress::AUTO);
        $server = ['REMOTE_ADDR' => '10.0.0.2', 'HTTP_CF_CONNECTING_IP' => self::VISITOR];
        $added = self::VISITOR . ', ' . self::CLOUDFLARE_EDGE;
        foreach (["8.8.8.8, $added", "$added, 10.0.0.9", self::CLOUDFLARE_EDGE, self::VISITOR] as $forwarded) {
            $this->assertSame(self::VISITOR, $auto->resolve($server + ['HTTP_X_FORWARDED_FOR' => $forwarded]), $forwarded);
        }
    }

    public function testAutoRefusesForwardedForFromAPublicPeer(): void
    {
        $server = ['REMOTE_ADDR' => '81.2.69.142', 'HTTP_X_FORWARDED_FOR' => self::VISITOR];
        $this->assertSame('81.2.69.142', (new ClientAddress(ClientAddress::AUTO))->resolve($server));
    }

    public function testAutoWalksForwardedForFromThePrivateNetwork(): void
    {
        $server = ['REMOTE_ADDR' => '10.0.0.2', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4, ' . self::VISITOR . ', 10.0.0.9'];
        $this->assertSame(self::VISITOR, (new ClientAddress(ClientAddress::AUTO))->resolve($server));
    }

    /** A web server names a link-local proxy with its interface, and dropping it would leave no one checked. */
    public function testAutoReadsAProxyWithAZone(): void
    {
        $server = ['REMOTE_ADDR' => 'fe80::1%eth0', 'HTTP_X_FORWARDED_FOR' => self::VISITOR];
        $this->assertSame(self::VISITOR, (new ClientAddress(ClientAddress::AUTO))->resolve($server));
    }

    /** What a visitor writes into the header themselves sits left of what the proxy appended. */
    public function testAForgedLeftEntryIsNeverReached(): void
    {
        $server = ['REMOTE_ADDR' => '10.0.0.2', 'HTTP_X_FORWARDED_FOR' => '81.2.69.142, ' . self::VISITOR];
        $this->assertSame(self::VISITOR, (new ClientAddress(ClientAddress::AUTO))->resolve($server));
    }

    public function testAutoFallsBackToRealIpBehindAPrivateProxy(): void
    {
        $server = ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_REAL_IP' => self::VISITOR];
        $this->assertSame(self::VISITOR, (new ClientAddress(ClientAddress::AUTO))->resolve($server));
    }

    /** A proxy that writes X-Forwarded-For writes it on each request, so one without it says that this proxy doesn't. */
    public function testTellsAProxyThatSetsRealIpAlone(): void
    {
        $alone = ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_REAL_IP' => self::VISITOR];
        $this->assertTrue(ClientAddress::realIpAlone($alone));
        $this->assertTrue(ClientAddress::realIpAlone(['HTTP_X_FORWARDED_FOR' => ' '] + $alone));
        foreach ([
            'both' => ['HTTP_X_FORWARDED_FOR' => self::VISITOR],
            'a CDN in front, whose own header the proxy passes on' => [
                'HTTP_X_FORWARDED_FOR' => self::VISITOR, 'HTTP_X_REAL_IP' => '81.2.69.142',
            ],
            'Cloudflare in front' => ['HTTP_CF_CONNECTING_IP' => self::VISITOR],
            'a visitor who wrote the header' => ['REMOTE_ADDR' => '81.2.69.142'],
            'a private address' => ['HTTP_X_REAL_IP' => '10.0.0.9'],
            'none' => ['HTTP_X_REAL_IP' => ''],
        ] as $why => $server) {
            $this->assertFalse(ClientAddress::realIpAlone($server + $alone), $why);
        }
    }

    // Public addresses throughout: a documentation range (192.0.2.0/24, 198.51.100.0/24) is a bogon,
    // which the resolver trusts as a private hop whatever the settings say.
    public function testCustomTrustsOnlyTheNamedProxies(): void
    {
        $resolver = new ClientAddress(ClientAddress::CUSTOM, 'True-Client-IP', Address::blocks(['130.211.0.0/22']));
        $this->assertSame(
            self::VISITOR,
            $resolver->resolve(['REMOTE_ADDR' => '130.211.0.10', 'HTTP_TRUE_CLIENT_IP' => self::VISITOR]),
        );
        $this->assertSame(
            '81.2.69.142',
            $resolver->resolve(['REMOTE_ADDR' => '81.2.69.142', 'HTTP_TRUE_CLIENT_IP' => self::VISITOR]),
        );
    }

    public function testCustomForwardedForStopsAtTheFirstUntrustedHop(): void
    {
        $resolver = new ClientAddress(ClientAddress::CUSTOM, 'X-Forwarded-For', Address::blocks(['130.211.0.0/22']));
        $server = ['REMOTE_ADDR' => '130.211.0.10', 'HTTP_X_FORWARDED_FOR' => '81.2.69.142, ' . self::VISITOR . ', 130.211.0.11'];
        $this->assertSame(self::VISITOR, $resolver->resolve($server));
    }

    public function testCloudflareModeIgnoresForwardedFor(): void
    {
        $server = ['REMOTE_ADDR' => self::CLOUDFLARE_EDGE, 'HTTP_X_FORWARDED_FOR' => self::VISITOR];
        $this->assertSame(self::CLOUDFLARE_EDGE, (new ClientAddress(ClientAddress::CLOUDFLARE))->resolve($server));
    }

    public function testAHeaderNamingNoAddressIsIgnored(): void
    {
        $server = ['REMOTE_ADDR' => '10.0.0.2', 'HTTP_X_REAL_IP' => 'unknown'];
        $this->assertSame('10.0.0.2', (new ClientAddress(ClientAddress::AUTO))->resolve($server));
    }

    public function testNoPeerIsNoAddress(): void
    {
        $this->assertNull((new ClientAddress(ClientAddress::AUTO))->resolve([]));
    }
}
