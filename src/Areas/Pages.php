<?php

declare(strict_types=1);

namespace InternetData\WordPress\Areas;

use InternetData\WordPress\Address;
use InternetData\WordPress\Detector;
use InternetData\WordPress\Ranges;
use InternetData\WordPress\Request;
use InternetData\WordPress\Settings;
use InternetData\WordPress\Vendor\InternetData\Result;
use InternetData\WordPress\Verdict;

defined('ABSPATH') || exit;

/**
 * The site's pages, all of them or the post types and paths chosen, for visitors who are not signed
 * in.
 *
 * A page cache serves its copy without running WordPress, so a page checked only here would reach
 * every visitor the cache answers. Two ways round it: a covered page carries a small script that asks
 * the site whether this visitor may see it, from the browser, which works with any cache; or the
 * covered pages are kept out of the cache, so the server checks every visit. A refusal is never
 * cached either way.
 *
 * Search engines crawl from cloud addresses, which a hosting rule would refuse, so their published
 * crawler addresses are never refused here, nor sent anywhere by a geo redirect, and neither is any
 * search engine's crawler a paid answer says its operator vouches for.
 *
 * Geo redirects send a visitor the area lets through to the address its rule names for their
 * country, on the pages the area covers, and only record it while the area logs.
 */
final class Pages
{
    public const SCRIPT = 'internetdata-check';

    /** @var list<array{0: string, 1: string}>|null */
    private static ?array $crawlers = null;

    public function __construct(private readonly Settings $settings, private readonly Detector $detector)
    {
    }

    public function register(): void
    {
        add_action('template_redirect', [$this, 'gate'], 1);
        add_action('wp_enqueue_scripts', [$this, 'enqueue']);
    }

    public function gate(): void
    {
        if (!$this->applies() || !$this->coversCurrent()) {
            return;
        }
        if ($this->settings->get('pages_uncached')) {
            self::uncached();
        }
        $path = Request::path();
        $verdict = $this->judge($path);
        if ($verdict !== null && $verdict->enforced()) {
            $this->refuse($verdict);
        }
        $geo = $this->geo($path);
        if ($geo !== null && $geo->enforced()) {
            self::uncached();
            $this->send($geo->target, 'InternetData');
        }
    }

    /** The script that checks a cached copy of a covered page, in the visitor's browser. */
    public function enqueue(): void
    {
        if ($this->settings->get('pages_uncached') || !$this->applies() || !$this->coversCurrent()) {
            return;
        }
        $file = INTERNETDATA_DIR . 'assets/check.js';
        wp_enqueue_script(
            self::SCRIPT,
            plugins_url('assets/check.js', INTERNETDATA_FILE),
            [],
            (string) filemtime($file),
            ['strategy' => 'defer', 'in_footer' => true],
        );
        wp_localize_script(self::SCRIPT, 'internetdataCheck', [
            'url' => esc_url_raw(rest_url('internetdata/v1/check')),
            'title' => __('Access denied', 'internetdata'),
        ]);
    }

    /**
     * What the browser check asks: may this visitor see the page at this path?
     *
     * @return array{blocked: bool, message?: string, redirect?: string}
     */
    public function check(string $path): array
    {
        if ($this->settings->action('pages') === 'off' || wp_validate_auth_cookie('', 'logged_in') !== false) {
            return ['blocked' => false];
        }
        if ($this->isRedirectTarget($path) || !$this->coversPath($path)) {
            return ['blocked' => false];
        }
        $verdict = $this->judge($path);
        if ($verdict === null || !$verdict->enforced()) {
            $geo = $this->geo($path);
            return $geo !== null && $geo->enforced() ? ['blocked' => false, 'redirect' => $geo->target] : ['blocked' => false];
        }
        $redirect = $this->redirect();
        return $redirect !== '' ? ['blocked' => true, 'redirect' => $redirect] : ['blocked' => true, 'message' => $this->settings->message($verdict)];
    }

    /** Never let a page cache keep this response. */
    public static function uncached(): void
    {
        if (!defined('DONOTCACHEPAGE')) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the constant every page cache plugin reads.
            define('DONOTCACHEPAGE', true);
        }
        nocache_headers();
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own hook.
        do_action('litespeed_control_set_nocache', 'internetdata');
    }

    private function judge(string $path): ?Verdict
    {
        if ($this->crawler()) {
            return null;
        }
        return $this->detector->judge('pages', ['path' => mb_substr($path, 0, 191)], '', self::vouchedCrawler(...));
    }

    /**
     * Whether the answer is a search engine's crawler its operator vouches for. Only a paid answer
     * says whose bot an address is, so without one only the published ranges
     * pass.
     */
    public static function vouchedCrawler(Result $result): bool
    {
        $bot = $result->bot;
        return $result->isBot === true && $bot?->verified === true && in_array('search_engine', $bot->categories ?? [], true);
    }

    /** The geo redirect for this visitor on this path, which a search engine's crawler never gets. */
    private function geo(string $path): ?Verdict
    {
        if ($this->crawler()) {
            return null;
        }
        $isHere = fn (string $url): bool => $this->isPage($url, $path);
        return $this->detector->geo(['path' => mb_substr($path, 0, 191)], $isHere, self::vouchedCrawler(...));
    }

    private function crawler(): bool
    {
        $ip = $this->detector->address();
        return $ip !== null && self::isSearchCrawler($ip);
    }

    private function refuse(Verdict $verdict): never
    {
        self::uncached();
        $redirect = $this->redirect();
        if ($redirect !== '') {
            $this->send($redirect, 'InternetData');
        }
        wp_die(
            esc_html($this->settings->message($verdict)),
            esc_html__('Access denied', 'internetdata'),
            ['response' => 403],
        );
        exit;
    }

    /** A redirect to an address the site owner chose, on this site or any other. */
    private function send(string $url, string $by): never
    {
        $host = (string) wp_parse_url($url, PHP_URL_HOST);
        add_filter('allowed_redirect_hosts', static fn (array $hosts): array => [...$hosts, $host]);
        wp_safe_redirect($url, 302, $by);
        exit;
    }

    /** Where a refused visitor is sent instead of the refusal, or an empty string for none. */
    private function redirect(): string
    {
        return (string) $this->settings->get('pages_redirect');
    }

    /** Whether the path is the page refused visitors are sent to, which is never refused itself. */
    private function isRedirectTarget(string $path): bool
    {
        $redirect = $this->redirect();
        return $redirect !== '' && $this->isPage($redirect, $path);
    }

    /** Whether an address is this site's page at the path asked for. */
    private function isPage(string $url, string $path): bool
    {
        if (wp_parse_url($url, PHP_URL_HOST) !== wp_parse_url(home_url(), PHP_URL_HOST)) {
            return false;
        }
        $target = untrailingslashit((string) wp_parse_url($url, PHP_URL_PATH));
        return $target === untrailingslashit((string) wp_parse_url($path, PHP_URL_PATH));
    }

    /** Whether this request is one the area checks at all. */
    private function applies(): bool
    {
        if ($this->settings->action('pages') === 'off' || is_user_logged_in()) {
            return false;
        }
        if (is_admin() || wp_doing_ajax() || wp_doing_cron() || (defined('REST_REQUEST') && REST_REQUEST)) {
            return false;
        }
        return !(is_feed() || is_robots() || is_favicon() || is_trackback() || is_embed() || get_query_var('sitemap'));
    }

    private function coversCurrent(): bool
    {
        if ($this->isRedirectTarget(Request::path())) {
            return false;
        }
        if ($this->settings->get('pages_scope') === 'site') {
            return true;
        }
        $types = $this->settings->get('pages_post_types');
        if ($types !== [] && (is_singular($types) || is_post_type_archive($types))) {
            return true;
        }
        return $this->coversPrefix(Request::path());
    }

    private function coversPath(string $path): bool
    {
        if ($this->settings->get('pages_scope') === 'site' || $this->coversPrefix($path)) {
            return true;
        }
        $types = $this->settings->get('pages_post_types');
        $post = $types === [] ? 0 : url_to_postid(home_url($path));
        return $post > 0 && in_array(get_post_type($post), $types, true);
    }

    private function coversPrefix(string $path): bool
    {
        $path = '/' . ltrim((string) wp_parse_url($path, PHP_URL_PATH), '/');
        foreach (Settings::lines($this->settings->get('pages_paths')) as $prefix) {
            $prefix = '/' . ltrim((string) wp_parse_url($prefix, PHP_URL_PATH), '/');
            if ($prefix !== '/' && str_starts_with($path, $prefix)) {
                return true;
            }
        }
        return false;
    }

    /** Whether Google, Bing, Apple or DuckDuckGo publishes the address as one its crawler uses. */
    public static function isSearchCrawler(string $ip): bool
    {
        return Address::inBlocks($ip, self::crawlers());
    }

    /** @return list<array{0: string, 1: string}> */
    private static function crawlers(): array
    {
        return self::$crawlers ??= Address::blocks(array_merge(Ranges::GOOGLE, Ranges::BING, Ranges::APPLE, Ranges::DUCKDUCKGO));
    }
}
