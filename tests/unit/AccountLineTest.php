<?php

declare(strict_types=1);

namespace InternetData\WordPress\Tests;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use InternetData\WordPress\Admin\AccountLine;
use InternetData\WordPress\Vendor\InternetData\Entitlement;
use InternetData\WordPress\Vendor\InternetData\EntitlementApikey;
use InternetData\WordPress\Vendor\InternetData\EntitlementPlan;
use InternetData\WordPress\Vendor\InternetData\EntitlementUsage;

final class AccountLineTest extends TestCase
{
    private function account(string $plan, int $requests, int $quota, string $windowEnd): Entitlement
    {
        return new Entitlement(
            orgId: '85bb51e4-2eb6-4a31-8e4d-02ba8b98fe61',
            apikey: new EntitlementApikey(id: '0ab424cc-7619-4dad-b027-afacdc2cedb0', expires: null, allowedCidrs: []),
            plan: new EntitlementPlan(key: $plan, tier: $plan === 'free' ? 'free' : 'max', name: ucfirst($plan)),
            usage: new EntitlementUsage(
                requests: $requests,
                quota: $quota,
                hardLimit: null,
                windowStart: new DateTimeImmutable('2026-11-28T00:00:00Z'),
                windowEnd: new DateTimeImmutable($windowEnd),
            ),
        );
    }

    private function line(Entitlement $account): string
    {
        return AccountLine::of($account);
    }

    /** A free key's usage is a quota, read as a paid plan's. */
    public function testAFreeKeyCountsItsQuotaAsAPaidPlanDoes(): void
    {
        $this->assertSame(
            '37 of 600 checks used this period, which resets on 2026-12-28.',
            $this->line($this->account('free', 37, 600, '2026-12-28T00:00:00Z')),
        );
    }

    public function testAPaidPlanCountsItsPeriod(): void
    {
        $this->assertSame(
            '1,240 of 5,000,000 checks used this period, which resets on 2026-11-29.',
            $this->line($this->account('max-2026', 1240, 5000000, '2026-11-29T00:00:00Z')),
        );
    }
}
