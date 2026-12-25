<?php

declare(strict_types=1);

namespace InternetData\WordPress;

use InternetData\WordPress\Vendor\InternetData\Bogon;

defined('ABSPATH') || exit;

/**
 * Which address a request came from.
 *
 * A forwarding header is believed only from a peer the site trusts to write it: Cloudflare's edge for
 * CF-Connecting-IP, the site's own network or the configured proxies for the rest. Anyone can send
 * X-Forwarded-For, so read from anyone else it would let a visitor name any address they liked.
 */
final class ClientAddress
{
    public const AUTO = 'auto';
    public const DIRECT = 'direct';
    public const CLOUDFLARE = 'cloudflare';
    public const CUSTOM = 'custom';

    /** The headers a proxy may name the visitor in, and the server variable each arrives as. */
    public const HEADERS = [
        'X-Forwarded-For' => 'HTTP_X_FORWARDED_FOR',
        'X-Real-IP' => 'HTTP_X_REAL_IP',
        'True-Client-IP' => 'HTTP_TRUE_CLIENT_IP',
        'CF-Connecting-IP' => 'HTTP_CF_CONNECTING_IP',
    ];

    /** @var list<array{0: string, 1: string}>|null */
    private static ?array $cloudflare = null;

    /** @param list<array{0: string, 1: string}> $trusted */
    public function __construct(
        private readonly string $mode,
        private readonly string $header = 'X-Forwarded-For',
        private readonly array $trusted = [],
    ) {
    }

    public static function fromSettings(Settings $settings): self
    {
        return new self(
            $settings->get('proxy'),
            $settings->get('proxy_header'),
            Address::blocks(Settings::lines($settings->get('proxy_trusted'))),
        );
    }

    /** @param array<string, string> $server */
    public function resolve(array $server): ?string
    {
        $peer = Address::normalize($server['REMOTE_ADDR'] ?? '');
        if ($peer === null) {
            return null;
        }
        switch ($this->mode) {
            case self::DIRECT:
                return $peer;
            case self::CLOUDFLARE:
                return $this->named($server, 'CF-Connecting-IP', $peer, self::cloudflare()) ?? $peer;
            case self::CUSTOM:
                return $this->named($server, $this->header, $peer, $this->trusted) ?? $peer;
        }
        // Auto: a proxy on the site's own network proves itself by its private address, and Cloudflare's edge by
        // its published one. The site's own proxies come first, since they pass on a CF-Connecting-IP the visitor
        // wrote: only where they were called by Cloudflare's edge is it the edge's.
        $caller = $peer;
        if (Bogon::isBogon($peer)) {
            $caller = $this->named($server, 'X-Forwarded-For', $peer, [])
                ?? $this->named($server, 'X-Real-IP', $peer, [])
                ?? $peer;
        }
        $visitor = self::cloudflareVisitor($server);
        if ($visitor === null) {
            return $caller;
        }
        // Where no hop shows a public address no one could be checked, so believing the header there opens nothing.
        return Bogon::isBogon($caller) || Address::inBlocks($caller, self::cloudflare()) ? $visitor : $caller;
    }

    /**
     * The visitor Cloudflare's headers name, whoever sent them. A zone whose Pseudo IPv4 setting overwrites headers puts
     * a made-up address of 240.0.0.0/4, which nobody connects from, in CF-Connecting-IP, and an IPv6 visitor's own in
     * CF-Connecting-IPv6.
     *
     * @param array<string, string> $server
     */
    public static function cloudflareVisitor(array $server): ?string
    {
        $ip = Address::normalize($server[self::HEADERS['CF-Connecting-IP']] ?? '');
        if ($ip === null || !Address::inBlocks($ip, Address::blocks(['240.0.0.0/4']))) {
            return $ip;
        }
        return Address::normalize($server['HTTP_CF_CONNECTING_IPV6'] ?? '') ?? $ip;
    }

    /**
     * Whether the site's own proxy names the visitor in X-Real-IP alone, read off a request that carries no
     * X-Forwarded-For: a proxy that writes one writes it on every request. Such a proxy passes on the X-Forwarded-For a
     * visitor wrote, and Auto reads that header first.
     *
     * @param array<string, string> $server
     */
    public static function realIpAlone(array $server): bool
    {
        $peer = Address::normalize($server['REMOTE_ADDR'] ?? '');
        $named = Address::normalize($server[self::HEADERS['X-Real-IP']] ?? '');
        return $peer !== null && Bogon::isBogon($peer) && $named !== null && !Bogon::isBogon($named)
            && trim($server[self::HEADERS['X-Forwarded-For']] ?? '') === '' && self::cloudflareVisitor($server) === null;
    }

    /**
     * What a header says the visitor is, when the peer may say so; null when it may not or the header
     * names no address. X-Forwarded-For is read from the right, each hop the site trusts handing over
     * to the address it says it forwarded for: the first hop it does not trust is the visitor.
     *
     * A private address is a hop on the site's own network and is always trusted.
     *
     * @param array<string, string> $server
     * @param list<array{0: string, 1: string}> $trusted
     */
    private function named(array $server, string $header, string $peer, array $trusted): ?string
    {
        $raw = trim($server[self::HEADERS[$header] ?? ''] ?? '');
        if ($raw === '' || !self::trusts($peer, $trusted)) {
            return null;
        }
        if ($header === 'CF-Connecting-IP') {
            return self::cloudflareVisitor($server);
        }
        if ($header !== 'X-Forwarded-For') {
            return Address::normalize($raw);
        }
        $hops = array_values(array_filter(array_map('trim', explode(',', $raw)), 'strlen'));
        $visitor = null;
        for ($i = count($hops) - 1; $i >= 0; $i--) {
            $hop = Address::normalize($hops[$i]);
            if ($hop === null) {
                break;
            }
            $visitor = $hop;
            if (!self::trusts($hop, $trusted)) {
                break;
            }
        }
        return $visitor;
    }

    /** @param list<array{0: string, 1: string}> $trusted */
    private static function trusts(string $ip, array $trusted): bool
    {
        return Bogon::isBogon($ip) || Address::inBlocks($ip, $trusted);
    }

    /** @return list<array{0: string, 1: string}> */
    private static function cloudflare(): array
    {
        return self::$cloudflare ??= Address::blocks(Ranges::CLOUDFLARE);
    }
}
