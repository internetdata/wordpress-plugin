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
}
