<?php

declare(strict_types=1);

namespace InternetData\WordPress;

use InternetData\WordPress\Vendor\InternetData\Bogon;
use InternetData\WordPress\Vendor\InternetData\Middleware\Core;
use InternetData\WordPress\Vendor\InternetData\Middleware\Crawlers;

defined('ABSPATH') || exit;

/**
 * The crawler agents each address was looked up with, kept beside the answers. Only a crawler's agent
 * rides a lookup, and one address is looked up with at most MAX_AGENTS of them while its answers are
 * cached, an hour at least; past that, a claim is judged spoofed where one of the address's earlier ones was,
 * or where it names a crawler that would come from a published address.
 */
final class Claims
{
    public const MAX_AGENTS = Core::MAX_AGENTS_PER_ADDRESS;

    /** The SDK's core reads this much of an agent, and sends none that names its crawler only past it. */
    private const AGENT_BYTES = 1024;

    /** The crawlers whose owners publish every address they come from, as Pages::isSearchCrawler reads them. */
    private const PUBLISHED = '/googlebot|bingbot|applebot|duckduckbot/i';

    /** Microsoft's own AdIdxBot links to this page and is no Bingbot. Any other link is read, or a name could hide in one. */
    private const BINGBOT_PAGE = '~https?://www\.bing\.com/bingbot\.htm(?![\w/])~i';

    /** Words the SDK takes for a crawler's that name none. */
    private const NO_NAME = '/^(ro)?bots?$|^crawl(er|ers|ing)?$|^spiders?$/i';

    public function __construct(private readonly Store $store, private readonly int $ttl)
    {
    }

    /** Whether an agent names a crawler, by the SDK's terms: the core sends no other for a verdict. */
    public static function namesCrawler(string $agent): bool
    {
        return Core::namesCrawler($agent);
    }

    /**
     * Whether the lookup may carry this crawler agent, and whether a claim the address was looked up with
     * earlier read spoofed.
     *
     * @return array{bool, bool}
     */
    public function plan(string $ip, string $agent): array
    {
        $seen = $this->seen($ip);
        $tag = self::tag($agent);
        $sent = in_array($tag, $seen['agents'], true) || count($seen['agents']) < self::MAX_AGENTS;
        return [$sent, $seen['spoofed']];
    }

    /**
     * Whether an address that nothing vouches for is reason enough to call this agent forged, where no lookup carried
     * it: it hides its crawler's name, or names one that would come from a published address.
     */
    public static function doubted(string $agent): bool
    {
        return self::namesPublished($agent) || self::hidden($agent);
    }

    /**
     * Whether a crawler is named past what the core reads, so that the API judges something else. A name that the cut
     * falls inside of counts.
     */
    public static function hidden(string $agent): bool
    {
        $lower = strtolower($agent);
        foreach (strlen($agent) > self::AGENT_BYTES ? Crawlers::TERMS : [] as $term) {
            if (str_contains(substr($lower, self::AGENT_BYTES + 1 - strlen($term)), $term)) {
                return true;
            }
        }
        return self::namesPublished($agent) && !self::namesPublished(substr($agent, 0, self::AGENT_BYTES));
    }

    /** Whether the part the core reads names a crawler, without which it sends no agent. */
    public static function sendable(string $agent): bool
    {
        return self::namesCrawler(substr($agent, 0, self::AGENT_BYTES));
    }

    /**
     * The crawler an agent says it is, by the name the API has for it bar its case: a published one wherever it stands,
     * else the one it hides past the part the core reads, else the first it names. Null where all it has is a word such
     * as `bot`, or a link.
     */
    public static function named(string $agent): ?string
    {
        if (preg_match(self::PUBLISHED, self::withoutBingbotPage($agent), $published) === 1) {
            return $published[0];
        }
        if (self::hidden($agent)) {
            // From the start of the word that the cut falls inside of.
            preg_match('/[a-z0-9._!-]*$/iD', substr($agent, 0, self::AGENT_BYTES), $cut);
            $hidden = self::nameIn(substr($agent, self::AGENT_BYTES - strlen($cut[0])));
            if ($hidden !== null) {
                return $hidden;
            }
        }
        return self::nameIn($agent);
    }

    private static function nameIn(string $text): ?string
    {
        $text = (string) preg_replace('~\bhttps?://[^\s;,()]*~i', ' ', $text);
        // A crawler writes its name as `Name/1.0`, and the SDK knows some by the slash too.
        preg_match_all('~[a-z0-9][a-z0-9._!-]*(?=/)~i', $text, $products);
        preg_match_all('~[a-z0-9][a-z0-9._!-]*~i', $text, $words);
        $candidates = [...array_map(static fn (string $name): string => $name . '/', $products[0]), ...$words[0]];
        foreach ($candidates as $candidate) {
            $name = rtrim($candidate, '/.');
            if (self::namesCrawler($candidate) && preg_match(self::NO_NAME, $name) !== 1) {
                return $name;
            }
        }
        return null;
    }

    private static function namesPublished(string $agent): bool
    {
        return preg_match(self::PUBLISHED, self::withoutBingbotPage($agent)) === 1;
    }

    private static function withoutBingbotPage(string $agent): string
    {
        return (string) preg_replace(self::BINGBOT_PAGE, '', $agent);
    }

    /**
     * Keeps an agent the address was looked up with, and whether its answer read spoofed. A private address
     * is answered here, with no verdict, and a caller can name any number of them, so none is kept.
     */
    public function note(string $ip, string $agent, ?string $verdict): void
    {
        if (Bogon::isBogon($ip)) {
            return;
        }
        $seen = $this->seen($ip);
        $tag = self::tag($agent);
        $known = in_array($tag, $seen['agents'], true);
        $spoofed = $seen['spoofed'] || $verdict === 'spoofed';
        if ($known && $spoofed === $seen['spoofed']) {
            return;
        }
        $agents = $known ? $seen['agents'] : [...$seen['agents'], $tag];
        $this->store->set(self::key($ip), ['agents' => $agents, 'spoofed' => $spoofed], $this->ttl);
    }

    /** @return array{agents: list<string>, spoofed: bool} */
    private function seen(string $ip): array
    {
        $seen = $this->store->get(self::key($ip));
        if (!is_array($seen)) {
            return ['agents' => [], 'spoofed' => false];
        }
        $agents = is_array($seen['agents'] ?? null) ? array_values(array_filter($seen['agents'], 'is_string')) : [];
        return ['agents' => $agents, 'spoofed' => ($seen['spoofed'] ?? false) === true];
    }

    private static function key(string $ip): string
    {
        return 'agents_' . md5($ip);
    }

    private static function tag(string $agent): string
    {
        return substr(hash('sha256', $agent), 0, 16);
    }
}
