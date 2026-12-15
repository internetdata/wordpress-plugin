<?php

declare(strict_types=1);

namespace InternetData\WordPress\Tests;

use InternetData\WordPress\Settings;
use InternetData\WordPress\WooGeolocation;
use PHPUnit\Framework\TestCase;

final class WooGeolocationTest extends TestCase
{
    private const BASE = 'https://api.internetdata.io';

    protected function tearDown(): void
    {
        unset($GLOBALS['inetd_options']);
    }

    /** WooCommerce's own two services stay, and ours takes the address where its `%s` is. */
    public function testApis(): void
    {
        $default = ['ipinfo.io' => 'https://ipinfo.io/%s/json', 'api.country.is' => 'https://api.country.is/%s'];
        $apis = (new WooGeolocation(new Settings(), self::BASE . '/'))->apis($default);
        $this->assertSame($default + ['internetdata' => 'https://api.internetdata.io/%s'], $apis);
        $this->assertSame('https://api.internetdata.io/81.2.69.142', sprintf($apis['internetdata'], '81.2.69.142'));
        $odd = (new WooGeolocation(new Settings(), 'https://proxy.example/a%20b'))->apis(null);
        $this->assertSame('https://proxy.example/a%20b/2001:db8::1', sprintf($odd['internetdata'], '2001:db8::1'));
    }

    /** A keyless answer, saved from the API, carries the country WooCommerce wants. */
    public function testCountry(): void
    {
        $saved = (string) file_get_contents(__DIR__ . '/fixtures/answer-81.2.69.142.json');
        $this->assertSame('GB', WooGeolocation::country('', $saved));
        $this->assertSame('', WooGeolocation::country('', '{"error":{"code":"rate_limited"}}'), 'an error sends WooCommerce on');
        $this->assertSame('', WooGeolocation::country('', '{"location":{}}'), 'a bogon has no country');
        $this->assertSame('', WooGeolocation::country('', 'not json'));
        $this->assertSame('', WooGeolocation::country('', '{"location":{"country":"<b>"}}'));
    }

    /** WooCommerce's request carries our name and the site's key; any other request is left alone. */
    public function testRequestArgs(): void
    {
        $geo = new WooGeolocation(new Settings(), self::BASE);
        $woo = ['timeout' => 2, 'user-agent' => 'WooCommerce/10.4.0'];
        $keyless = $geo->requestArgs($woo, self::BASE . '/81.2.69.142');
        $this->assertSame('internetdata-wordpress/0.0.0-test wordpress/6.9 WooCommerce/10.4.0', $keyless['user-agent']);
        $this->assertArrayNotHasKey('headers', $keyless, 'no key, no Authorization');

        $GLOBALS['inetd_options'] = [Settings::KEY_OPTION => ' secret '];
        $this->assertSame(['Authorization' => 'Bearer secret'], $geo->requestArgs($woo, self::BASE . '/81.2.69.142')['headers']);
        $this->assertSame($woo, $geo->requestArgs($woo, 'https://ipinfo.io/81.2.69.142/json'), 'another service never sees the key');
        $this->assertSame($woo, $geo->requestArgs($woo, self::BASE . '.evil.example/81.2.69.142'));
        $ours = ['user-agent' => 'internetdata-wordpress/1.4.1 wordpress/6.9 internetdata-php/3.5.0'];
        $this->assertSame($ours, $geo->requestArgs($ours, self::BASE . '/81.2.69.142'), "the plugin's own lookups keep theirs");
    }
}
