<?php

declare(strict_types=1);

namespace InternetData\WordPress;

use InvalidArgumentException;
use Throwable;
use InternetData\WordPress\Areas\Pages;
use InternetData\WordPress\Vendor\InternetData\Bogon;
use InternetData\WordPress\Vendor\InternetData\CapReachedException;
use InternetData\WordPress\Vendor\InternetData\Client;
use InternetData\WordPress\Vendor\InternetData\Middleware\Condition;
use InternetData\WordPress\Vendor\InternetData\Middleware\Core;
use InternetData\WordPress\Vendor\InternetData\Middleware\Lookup;
use InternetData\WordPress\Vendor\InternetData\Middleware\Options as MiddlewareOptions;
use InternetData\WordPress\Vendor\InternetData\Options;
use InternetData\WordPress\Vendor\InternetData\Result;
use InternetData\WordPress\Vendor\InternetData\UserAgentVerdict;

defined('ABSPATH') || exit;

/**
 * Looks the visitor up at most once a request, and decides for each area whether they are someone
 * it should act on.
 *
 * Built on the SDK's middleware core, which every framework adapter shares: the address is resolved
 * by the plugin's own selector, a private one is answered without a lookup, and a lookup that fails
 * lets the visitor through unless the site chose to fail closed.
 */
final class Detector
{
    /** Seconds a lookup may hold a visitor's request: failing open quickly beats waiting. */
    public const TIMEOUT = 2.5;

    private ?Visit $visit = null;
    private ?Client $client = null;
    private ?string $address = null;
    private bool $resolved = false;
    private ?Throwable $addressFault = null;
    private ?string $agent = null;
    private bool $agentRead = false;
    /** A crawler claimed past its address's bound, whose verdict an earlier claim from there gives. */
    private bool $pastBound = false;
    private bool $spoofedBefore = false;
    private bool $doubted = false;
    /** The crawler the agent says it is. */
    private ?string $named = null;
    /** Whether the agent names a crawler past the part of it that a lookup carries. */
    private bool $hidden = false;
    /** Whether the SDK's core kept the crawler's agent off a lookup that was to carry it. */
    private bool $withheld = false;
    /** @var array<string, Verdict|null> */
    private array $judged = [];

    public function __construct(
        private readonly Settings $settings,
        private readonly ActivityLog $log,
        private readonly Diagnostics $diagnostics,
    ) {
    }

    /** The SDK client the request path uses: the site's key, a short timeout and no retries. */
    public function client(): Client
    {
        return $this->client ??= self::newClient($this->settings->apiKey(), self::TIMEOUT, 0);
    }

    public static function newClient(?string $apiKey, float $timeout, int $retries): Client
    {
        return new Client(new Options(
            apiKey: $apiKey,
            baseUrl: self::baseUrl(),
            retries: $retries,
            timeout: $timeout,
            httpClient: WpHttp::client(),
            cacheStore: new Store(),
            cacheTtlSeconds: (float) self::cacheTtl(),
        ));
    }

    /** Seconds an answer is kept, one at least: a site that filters it to 0 wants none kept, and the SDK refuses a 0. */
    public static function cacheTtl(): int
    {
        return max(1, (int) apply_filters('internetdata_cache_ttl', 6 * HOUR_IN_SECONDS));
    }

    /** The API's origin. A constant points the plugin at another deployment, for testing it. */
    public static function baseUrl(): string
    {
        return defined('INTERNETDATA_BASE_URL') ? (string) constant('INTERNETDATA_BASE_URL') : Client::DEFAULT_BASE_URL;
    }

    /**
     * The visitor behind this request, looked up once however many areas ask. Whatever the lookup throws
     * makes it a failed one, so a fault in it can't take the visitor's page down.
     */
    public function visit(): Visit
    {
        if ($this->visit === null) {
            try {
                $this->visit = $this->lookUp();
            } catch (Throwable $thrown) {
                $this->visit = new Visit($this->address, error: $this->diagnostics->lookupThrew($thrown));
            }
        }
        return $this->visit;
    }

    /**
     * The visitor's address, resolved without a lookup, or null where that can't be done. A fault on the way
     * waits for the lookup, which fails the check for it.
     */
    public function address(): ?string
    {
        if (!$this->resolved) {
            $this->resolved = true;
            try {
                $this->address = $this->resolve();
            } catch (Throwable $thrown) {
                $this->addressFault = $thrown;
            }
        }
        return $this->address;
    }

    private function resolve(): ?string
    {
        $server = Request::server();
        $ip = ClientAddress::fromSettings($this->settings)->resolve($server);
        /**
         * Filters the visitor's address, for a site whose edge names it in a way the settings
         * cannot.
         *
         * @param string|null $ip
         * @param array<string, string> $server
         */
        $ip = apply_filters('internetdata_client_ip', $ip, $server);
        return is_string($ip) ? Address::normalize($ip) : null;
    }

    /** Whether the site's own filter has the last word on the visitor's address, which no setting changes. */
    public function addressFiltered(): bool
    {
        return has_filter('internetdata_client_ip') !== false;
    }

    /**
     * The visitor's User-Agent, which the lookup carries only while an area blocks forged crawlers, the
     * agent names a crawler, and its address is not past its bound of them.
     */
    public function agent(): ?string
    {
        if (!$this->agentRead) {
            $this->agentRead = true;
            $agent = $this->settings->sendsUserAgent() ? Request::userAgent() : '';
            if ($agent === '' || !Claims::namesCrawler($agent)) {
                return null;
            }
            $ip = $this->address();
            try {
                [$sent, $this->spoofedBefore] = match (true) {
                    !Claims::sendable($agent) => [false, false],
                    $ip === null => [true, false],
                    default => $this->claims()->plan($ip, $agent),
                };
            } catch (Throwable) {
                // As on an address's first visit. The lookup that follows meets the same fault, and logs it.
                $sent = true;
            }
            $this->hidden = Claims::hidden($agent);
            $this->doubted = Claims::doubted($agent);
            $this->named = Claims::named($agent);
            $this->agent = $sent ? $agent : null;
            $this->pastBound = !$sent;
        }
        return $this->agent;
    }

    private function claims(): Claims
    {
        // The SDK's core keeps its own count of an address's agents an hour, and sends none past it.
        return new Claims(new Store(), max(HOUR_IN_SECONDS, self::cacheTtl()));
    }

    /**
     * Whether an area should act on this visitor, and how. Null when the area is off, nothing is set
     * to block, or the visitor passes.
     *
     * @param array<string, string> $context What the visitor was doing, for the activity log.
     * @param string $billing At checkout, the order's billing country, which the visitor's own must
     *     match while the site asks for that.
     * @param (callable(Result): bool)|null $passes Whether an answer lets the visitor through whatever it matches.
     */
    public function judge(string $area, array $context = [], string $billing = '', ?callable $passes = null): ?Verdict
    {
        $billing = $area === 'checkout' && $this->settings->get('checkout_billing') ? strtoupper(trim($billing)) : '';
        $key = $area . "\0" . $billing;
        if (array_key_exists($key, $this->judged)) {
            return $this->judged[$key];
        }
        return $this->judged[$key] = $this->decide($area, $context, $billing, $passes);
    }

    /**
     * Where the pages area sends this visitor by their country, as a verdict whose action is
     * `redirect`, or `log` while the area only logs. Null when no rule lists their country, or the
     * rule's address is the page they asked for.
     *
     * @param array<string, string> $context
     * @param callable(string): bool $isHere Whether an address is the page being asked for.
     * @param (callable(Result): bool)|null $passes Whether an answer is never sent anywhere.
     */
    public function geo(array $context, callable $isHere, ?callable $passes = null): ?Verdict
    {
        $action = $this->settings->action('pages');
        $rules = $this->settings->geoRedirects();
        if ($action === 'off' || $rules === []) {
            return null;
        }
        $visit = $this->visit();
        $country = $visit->result?->location->country ?? '';
        if ($visit->allowed || $visit->result === null || $visit->result->isBogon || $country === ''
            || ($passes !== null && $passes($visit->result))) {
            return null;
        }
        foreach ($rules as $rule) {
            if (!in_array($country, $rule['countries'], true)) {
                continue;
            }
            if ($isHere($rule['url'])) {
                return null;
            }
            $verdict = new Verdict('pages', $action === 'log' ? 'log' : 'redirect', ['geo'], $visit, $context, $rule['url']);
            return $this->flag($verdict);
        }
        return null;
    }

    /**
     * @param array<string, string> $context
     * @param (callable(Result): bool)|null $passes
     */
    private function decide(string $area, array $context, string $billing, ?callable $passes): ?Verdict
    {
        $action = $this->settings->action($area);
        $signals = $this->settings->signals($area);
        // A lookup that carried no agent has no verdict to read: a browser has none to forge, and a crawler
        // claimed past its address's bound takes the verdict of the address's earlier claims, or of the address.
        $unsent = false;
        if ($this->agent() === null) {
            $unsent = $this->pastBound && ($this->spoofedBefore || $this->doubted) && in_array('spoofed', $signals, true);
            $signals = array_values(array_diff($signals, ['spoofed']));
        }
        if ($action === 'off' || ($signals === [] && $billing === '' && !$unsent)) {
            return null;
        }
        $visit = $this->visit();
        if ($visit->allowed) {
            return null;
        }
        if ($visit->error !== null) {
            if (!$this->settings->get('fail_closed')) {
                return null;
            }
            return $this->flag(new Verdict($area, $action, ['unavailable'], $visit, $context));
        }
        $result = $visit->result;
        if ($result === null || $result->isBogon || ($passes !== null && $passes($result))) {
            return null;
        }
        // The core counts an agent before its lookup and the plugin after, so of many at once it withholds some that
        // the plugin had room for.
        if ($this->withheld && in_array('spoofed', $signals, true)) {
            $signals = array_values(array_diff($signals, ['spoofed']));
            $unsent = true;
        }
        // The API judged only the start of a long agent, so its verdict says nothing of a crawler named past that.
        if (!$unsent && $this->hidden && in_array('spoofed', $signals, true)
            && $result->userAgent?->verdict !== 'spoofed') {
            $signals = array_values(array_diff($signals, ['spoofed']));
            $unsent = true;
        }
        // An address its bot's operator vouches for never inherits a verdict.
        $answer = $result;
        if ($unsent && $result->bot?->verified !== true
            && ($this->spoofedBefore || ($this->doubted && self::doubtful($visit->ip, $result)))) {
            // Judged as if the API had said so, by whatever rule the site has.
            $said = $result->userAgent;
            $verdict = new UserAgentVerdict($this->named ?? $said->agent ?? 'Unknown', $said->kind ?? 'bot', 'spoofed');
            $answer = new Result(...['userAgent' => $verdict] + get_object_vars($result));
            $signals[] = 'spoofed';
        }
        $matched = $signals === [] ? [] : $this->matched($area, $signals, $answer);
        $country = $result->location->country;
        if ($billing !== '' && $country !== '' && $billing !== $country) {
            $matched[] = 'billing';
        }
        if ($matched === []) {
            return null;
        }
        $billing = in_array('billing', $matched, true) ? $billing : '';
        return $this->flag(new Verdict($area, $action, $matched, $visit, $context, billing: $billing));
    }

    /**
     * The signals this answer matched in an area, `custom` when only a filtered rule did, or none.
     *
     * @param list<string> $signals
     * @return list<string>
     */
    private function matched(string $area, array $signals, Result $result): array
    {
        // A checkout exception changes this order's built-in checks, not the site's selection or plan.
        $builtIn = $area === 'checkout'
            ? Signals::checkout($signals, $result, (bool) $this->settings->get('checkout_skip_carrier_proxies'))
            : $signals;
        $minHits = (int) $this->settings->get('min_hits');
        $countries = $this->settings->countries();
        $mode = $this->settings->get('countries_mode');
        $condition = Signals::condition($builtIn, $minHits, $result, $countries, $mode);
        /**
         * Filters the rule an area blocks on, in the PHP SDK's condition format.
         *
         * @param list<array<string, mixed>> $condition
         * @param string $area
         * @param list<string> $signals
         */
        $condition = apply_filters('internetdata_condition', $condition, $area, $signals);
        if (!is_array($condition) || $condition === []) {
            return [];
        }
        try {
            Condition::validate($condition);
        } catch (InvalidArgumentException) {
            return [];
        }
        $this->keep(fn () => $this->notePlanGaps($signals, $minHits, $result, $countries, $mode));
        if (!Condition::matches($condition, $result)) {
            return [];
        }
        $matched = [];
        foreach ($builtIn as $signal) {
            $one = Signals::one($signal, $minHits, $result, $countries, $mode);
            if ($one !== null && Condition::matches([$one], $result)) {
                $matched[] = $signal;
            }
        }
        return $matched === [] ? ['custom'] : $matched;
    }

    /**
     * Whether an address can't be a crawler's, for a doubted claim that no lookup carried: a plan that answers `bot`
     * judges agents too, so on any other the claim stays unknown, and the search engines publish where they crawl from.
     */
    private static function doubtful(?string $ip, Result $result): bool
    {
        return $result->bot !== null && $ip !== null && !Pages::isSearchCrawler($ip);
    }

    private function flag(Verdict $verdict): ?Verdict
    {
        /**
         * Filters a verdict before the area acts on it. Return null to let the visitor through.
         *
         * @param Verdict|null $verdict
         */
        $verdict = apply_filters('internetdata_verdict', $verdict);
        if (!$verdict instanceof Verdict) {
            return null;
        }
        $this->log->record($verdict);
        do_action('internetdata_flagged', $verdict->toArray());
        return $verdict;
    }

    private function lookUp(): Visit
    {
        $ip = $this->address();
        if ($this->addressFault !== null) {
            throw $this->addressFault;
        }
        if ($ip === null) {
            return new Visit(null);
        }
        $allowlist = Allowlist::parse($this->settings->get('allowlist'));
        if ($allowlist->coversAddress($ip)) {
            return new Visit($ip, allowed: true);
        }
        // The core's own warnings name the SDK's settings; the plugin says it in its own terms above.
        // allowBots is what sends the agent: no condition is passed, so it lets no one through itself.
        $agent = $this->agent();
        $core = new Core(
            new MiddlewareOptions(
                client: $this->client(),
                allowBots: $agent !== null,
                onMissingField: 'ignore',
                onWarn: static function (): void {
                },
            ),
            static fn (): string => $ip,
        );
        $lookup = $core->evaluate(null, $agent);
        $this->withheld = $lookup?->agentWithheld === true;
        if ($this->withheld) {
            // Another request may have had its verdict since this one looked.
            $this->keep(function () use ($ip, $agent): void {
                [, $this->spoofedBefore] = $this->claims()->plan($ip, (string) $agent);
            });
        }
        if ($agent !== null && !$this->withheld && $lookup?->result !== null) {
            $this->keep(fn () => $this->claims()->note($ip, $agent, $lookup->result->userAgent?->verdict));
        }
        $this->keep(fn () => $this->noteOutcome($ip, $lookup));
        if ($lookup === null || $lookup->result === null) {
            return new Visit($ip, error: $lookup?->error);
        }
        $asn = $lookup->result->asn?->asn ?? 0;
        return new Visit($ip, $lookup->result, allowed: $allowlist->coversAsn($asn));
    }

    /**
     * Keeps something a check found out, for the settings or the next check. A fault there is logged and goes no
     * further, since the answer it came with stands.
     *
     * @param callable(): void $keep
     */
    public function keep(callable $keep): void
    {
        try {
            $keep();
        } catch (Throwable $thrown) {
            $this->diagnostics->logFault('a check could not keep what it found', $thrown);
        }
    }

    /** What a lookup leaves for the settings to show. */
    private function noteOutcome(string $ip, ?Lookup $lookup): void
    {
        if (Bogon::isBogon($ip)) {
            $this->diagnostics->privateAddress($ip);
        }
        if ($lookup?->result === null) {
            // Past the organization's quota the SDK raises on the answer, and the core
            // lets the visitor through (refuses under fail closed) and logs it: the settings say why.
            if ($lookup?->error instanceof CapReachedException) {
                $this->diagnostics->capReached(true);
            } elseif ($lookup?->error !== null) {
                $this->diagnostics->lookupFailed($lookup->error);
            }
            return;
        }
        // A failure the settings are still showing is over once a lookup answers; one younger than
        // five minutes stays, so a flapping API costs a write every few minutes, not every request.
        $failed = $this->diagnostics->recent()['lookup']['at'] ?? null;
        if ($failed !== null && $failed < time() - 5 * MINUTE_IN_SECONDS) {
            $this->diagnostics->clear('lookup');
        }
        $this->diagnostics->capReached(false);
    }

    /**
     * Notes the signals this answer could never match because the key's plan does not answer them,
     * so the settings can say why a signal blocks nobody.
     *
     * @param list<string> $signals
     * @param list<string> $countries
     */
    private function notePlanGaps(array $signals, int $minHits, Result $result, array $countries, string $mode): void
    {
        $gaps = [];
        foreach ($signals as $signal) {
            $one = Signals::one($signal, $minHits, $result, $countries, $mode);
            if ($one !== null && Condition::missingMembers([$one], $result) !== []) {
                $gaps[] = $signal;
            }
        }
        if ($gaps !== []) {
            $this->diagnostics->planGaps($gaps);
        } elseif (isset($this->diagnostics->recent()['gaps'])) {
            $this->diagnostics->clear('gaps');
        }
    }
}
