<?php

declare(strict_types=1);

namespace InternetData\WordPress;

defined('ABSPATH') || exit;

/**
 * InternetData among the services WooCommerce asks for a visitor's country.
 *
 * A store whose default customer location is Geolocate, with no MaxMind license key and no country
 * header from its CDN, asks a shuffled list of services in turn until one answers, and caches the
 * country a day per address. Its `woocommerce_geolocation_geoip_apis` filter adds a service, and
 * `woocommerce_geolocation_geoip_response_<name>` reads its answer. WooCommerce sends the request
 * itself with its own User-Agent and no headers, so the site's key and this plugin's name are added
 * through `http_request_args`, to WooCommerce's requests to the API alone.
 */
final class WooGeolocation
{
    public const NAME = 'internetdata';

    public function __construct(private readonly Settings $settings, private readonly string $baseUrl)
    {
    }

    public function register(): void
    {
        add_filter('woocommerce_geolocation_geoip_apis', [$this, 'apis']);
        add_filter('woocommerce_geolocation_geoip_response_' . self::NAME, [self::class, 'country'], 10, 2);
        add_filter('http_request_args', [$this, 'requestArgs'], 10, 2);
    }

    /**
     * @param mixed $apis Each service's name and its endpoint, which takes the address as `%s`.
     * @return array<string, string>
     */
    public function apis(mixed $apis): array
    {
        $apis = is_array($apis) ? $apis : [];
        $apis[self::NAME] = $this->endpoint();
        return $apis;
    }

    /** The answer's country code, or an empty string, which sends WooCommerce on to the next service. */
    public static function country(mixed $country, mixed $body): string
    {
        $answer = is_string($body) ? json_decode($body, true) : null;
        $code = is_array($answer) ? ($answer['location']['country'] ?? '') : '';
        return is_string($code) && preg_match('/^[A-Za-z]{2}$/', $code) === 1 ? strtoupper($code) : '';
    }

    /**
     * @param mixed $args
     * @param mixed $url
     * @return mixed
     */
    public function requestArgs(mixed $args, mixed $url): mixed
    {
        if (!is_array($args) || !is_string($url) || !$this->isOurs($args, $url)) {
            return $args;
        }
        $args['user-agent'] = WpHttp::product() . ' ' . $args['user-agent'];
        $key = $this->settings->apiKey();
        if ($key !== null) {
            $args['headers'] = is_array($args['headers'] ?? null) ? $args['headers'] : [];
            $args['headers']['Authorization'] = 'Bearer ' . $key;
        }
        return $args;
    }

    /** WooCommerce's sprintf() reads a `%` in the base URL as a conversion, so each is doubled. */
    private function endpoint(): string
    {
        return str_replace('%', '%%', rtrim($this->baseUrl, '/')) . '/%s';
    }

    /**
     * A request WooCommerce makes to the API. The plugin's own lookups pass this filter too, and keep
     * their own User-Agent.
     *
     * @param array<string, mixed> $args
     */
    private function isOurs(array $args, string $url): bool
    {
        $agent = $args['user-agent'] ?? '';
        return is_string($agent)
            && str_starts_with($agent, 'WooCommerce/')
            && str_starts_with($url, rtrim($this->baseUrl, '/') . '/');
    }
}
