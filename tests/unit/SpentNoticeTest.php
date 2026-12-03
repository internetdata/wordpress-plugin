<?php

declare(strict_types=1);

namespace InternetData\WordPress\Tests;

use PHPUnit\Framework\TestCase;
use InternetData\WordPress\Admin\Page;

final class SpentNoticeTest extends TestCase
{
    /** Without a key the quota is the server's address's, so the notice says so and how to go on. */
    public function testASpentQuotaWithoutAKeyOffersAFreeAccount(): void
    {
        $open = Page::spentNotice(true, false);
        $this->assertStringContainsString('checks without an API key are used up', $open);
        $this->assertStringContainsString('let through unchecked until this server\'s quota resets', $open);
        $this->assertStringContainsString('Connect a free account', $open);
        $this->assertStringContainsString('being refused until this server\'s quota resets', Page::spentNotice(true, true));
    }

    /** With a key the quota is the plan's, which resets with its period. */
    public function testASpentPlanSaysItResets(): void
    {
        $this->assertStringContainsString('used its quota of checks', Page::spentNotice(false, false));
        $this->assertStringNotContainsString('free account', Page::spentNotice(false, true));
    }
}
