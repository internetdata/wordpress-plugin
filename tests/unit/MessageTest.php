<?php

declare(strict_types=1);

namespace InternetData\WordPress\Tests;

use PHPUnit\Framework\TestCase;
use InternetData\WordPress\Settings;
use InternetData\WordPress\Verdict;
use InternetData\WordPress\Visit;

final class MessageTest extends TestCase
{
    /** A check that failed while failing closed says so, never that the visitor's connection is a VPN. */
    public function testAFailedCheckIsNoVpn(): void
    {
        $failed = new Verdict('register', 'block', ['unavailable'], new Visit('81.2.69.142'));
        $message = (new Settings())->message($failed);
        $this->assertStringNotContainsString('VPN', $message);
        $this->assertStringContainsString('couldn\'t check', $message);
        $vpn = new Verdict('register', 'block', ['vpn'], new Visit('81.2.69.142'));
        $this->assertStringContainsString('VPN', (new Settings())->message($vpn));
    }

    /** The site's own message is about VPNs, and a visitor nobody could look up may have none to turn off. */
    public function testAFailedCheckIsNoVpnWhereTheSiteHasAMessage(): void
    {
        $GLOBALS['inetd_options'][Settings::OPTION] = ['message' => 'Turn off your VPN.'];
        try {
            $settings = new Settings();
            $visit = new Visit('81.2.69.142');
            $this->assertSame('Turn off your VPN.', $settings->message(new Verdict('register', 'block', ['vpn'], $visit)));
            $failed = $settings->message(new Verdict('register', 'block', ['unavailable'], $visit));
            $this->assertStringContainsString('couldn\'t check', $failed);
        } finally {
            unset($GLOBALS['inetd_options']);
        }
    }
}
