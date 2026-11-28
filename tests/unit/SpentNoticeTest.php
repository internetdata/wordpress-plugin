<?php

declare(strict_types=1);

namespace InternetData\WordPress\Tests;

use PHPUnit\Framework\TestCase;
use InternetData\WordPress\Admin\Page;

final class SpentNoticeTest extends TestCase
{
    /** Without a key the day is the server's address's, so the notice says when it renews and how to go on. */
    public function testASpentDayWithoutAKeyOffersAFreeAccount(): void
    {
        $open = Page::spentNotice(true, false);
        $this->assertStringContainsString('checks without an API key are used up for today', $open);
        $this->assertStringContainsString('let through unchecked until midnight UTC', $open);
        $this->assertStringContainsString('Connect a free account', $open);
        $this->assertStringContainsString('being refused until midnight UTC', Page::spentNotice(true, true));
    }

    /** With a key the allowance is the plan's, which resets with its period. */
    public function testASpentPlanSaysItResets(): void
    {
        $this->assertStringContainsString('used its allowance of checks', Page::spentNotice(false, false));
        $this->assertStringNotContainsString('free account', Page::spentNotice(false, true));
    }
}
