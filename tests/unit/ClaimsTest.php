<?php

declare(strict_types=1);

namespace InternetData\WordPress\Tests;

use InternetData\WordPress\Claims;
use InternetData\WordPress\Store;
use InternetData\WordPress\Vendor\InternetData\Middleware\Core;
use PHPUnit\Framework\TestCase;

final class ClaimsTest extends TestCase
{
    /** Every agent the plugin plans to send is one the SDK's core sends, or its verdict never comes back. */
    public function testNamesTheCrawlersTheCoreSends(): void
    {
        $agents = [
            'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
            'Mozilla/5.0 (compatible; ChatGPT-User/1.0; +https://openai.com/bot)',
            'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Google Web Preview',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/142.0.0.0 Safari/537.36',
            'Datadog Agent/7.60.0',
            'Mozilla/5.0 (compatible; scanner)',
            'Stripe/1.0 (+https://stripe.com/docs/webhooks)',
        ];
        foreach ($agents as $agent) {
            $this->assertSame(Core::namesCrawler($agent), Claims::namesCrawler($agent), $agent);
        }
    }

    public function testBoundsAnAddressAsTheCoreDoes(): void
    {
        $this->assertSame(Core::MAX_AGENTS_PER_ADDRESS, Claims::MAX_AGENTS);
    }

    /** Where no lookup carried the agent, its name alone says whether the address has to bear it out. */
    public function testDoubtsAnAgentWhoseCrawlerPublishesItsAddresses(): void
    {
        $this->assertTrue(Claims::doubted('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'));
        $this->assertTrue(Claims::doubted('Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)'));
        $this->assertTrue(Claims::doubted(str_repeat('x', 1100) . ' GPTBot/1.4'));
        $this->assertFalse(Claims::doubted('Mozilla/5.0 (compatible; GPTBot/1.4; +https://openai.com/gptbot)'));
        $this->assertFalse(Claims::doubted('feed-reader-bot/1.0'));
        $ads = 'Mozilla/5.0 (compatible; adidxbot/2.0; +http://www.bing.com/bingbot.htm)';
        $this->assertFalse(Claims::doubted($ads), "a link to Bingbot's page");
        foreach (['http://x,Googlebot/2.1', '+http://example.com/Googlebot/2.1', '+http://www.bing.com/bingbot.htm/Googlebot/2.1'] as $link) {
            $this->assertTrue(Claims::doubted("Mozilla/5.0 (compatible; {$link})"), "a name in a link: {$link}");
        }
        $this->assertFalse(Claims::hidden('Googlebot/2.1'));
        $this->assertTrue(Claims::hidden('x-bot ' . str_repeat('x', 1100) . ' Googlebot/2.1'), 'behind another name');
        $this->assertTrue(Claims::hidden('x-bot ' . str_repeat('x', 1100) . ' GPTBot/1.4'), 'whichever crawler it is');
        $this->assertFalse(Claims::hidden('x-bot ' . str_repeat('x', 1100)));
        foreach ([['GPTBot', 5], ['+http://x', 1]] as [$name, $before]) {
            $cut = 'x-bot ' . str_repeat('x', 1024 - 6 - $before) . $name;
            $this->assertTrue(Claims::hidden($cut), "the cut falls inside of {$name}");
        }
        $this->assertFalse(Claims::hidden('x-bot ' . str_repeat('x', 1015 - 6) . 'robot/1.0 (' . str_repeat('y', 200) . ')'));
        $this->assertTrue(Claims::sendable('Googlebot/2.1 ' . str_repeat('x', 1100) . ' bot'), 'its start has a verdict of its own');
        $this->assertFalse(Claims::sendable(str_repeat('x', 1100) . ' Googlebot/2.1'));
        $this->assertSame('googlebot', Claims::named('x-bot ' . str_repeat('x', 1100) . ' googlebot/2.1'));
        $this->assertSame('GPTBot', Claims::named('Mozilla/5.0 (compatible; GPTBot/1.4; +https://openai.com/gptbot)'));
        $this->assertSame('ClaudeBot', Claims::named('x-bot ' . str_repeat('x', 1100) . ' ClaudeBot/1.0'), 'past the cut');
        $this->assertNull(Claims::named('Mozilla/5.0 Firefox/145.0'));
        foreach ([2, 4] as $before) {
            $cut = 'x-bot ' . str_repeat('x', 1024 - 7 - $before) . ' GPTBot/1.0';
            $this->assertSame('GPTBot', Claims::named($cut), "the cut {$before} characters into the name");
        }
        $this->assertSame('Yeti', Claims::named('Mozilla/5.0 (compatible; Yeti/1.1; +https://naver.me/robots.html)'));
        $this->assertSame('ClaudeBot', Claims::named('ClaudeBot/1.5 ' . str_repeat('x', 1100) . ' bot +http://x.com'));
        foreach (['http://example.com', 'www.example.com', 'example.com'] as $host) {
            $this->assertNull(Claims::named("Mozilla/5.0 (compatible; bot; +{$host}/robots.html)"), $host);
        }
        for ($pad = 960; $pad < 1024; $pad++) {
            $link = 'ClaudeBot/1.5 ' . str_repeat('x', $pad - 14) . ' (+https://example.com/bot-info/robots.html)';
            $this->assertSame('ClaudeBot', Claims::named($link), "a link cut in two {$pad} characters in");
        }
        $ends = str_repeat('x', 1024 - 6) . ' x-bot/1.0 GPTBot/1.0';
        $this->assertSame('GPTBot', Claims::named($ends), 'another name ends at the cut');
        foreach (['GPTBot!/1.4', 'GPTBot_1.4', 'GPTBot.1.4', 'Mozilla/5.0 (compatible; GPTBot; x-bot/1.0)', '+https://x.example/GPTBot/1.4'] as $agent) {
            $this->assertSame('GPTBot', Claims::named($agent), $agent);
        }
        $this->assertSame('Y!J-BRW', Claims::named('Y!J-BRW/1.0 (https://support.yahoo-net.jp/x)'));
        $this->assertSame('archive.org_bot', Claims::named('Mozilla/5.0 (compatible; archive.org_bot +http://archive.org/details/archive.org_bot)'));
        $this->assertSame('archive.org_bot', Claims::named('Mozilla/5.0 (compatible;.archive.org_bot)'));
        $this->assertSame('archive.org_bot', Claims::named('see...archive.org_bot/1.0'));
        $this->assertSame('SpecificFeeds', Claims::named('SpecificFeeds- http://www.specificfeeds.com'));
        $this->assertSame('SpecificFeeds', Claims::named('SpecificFeeds- http://www.specificfeeds.com x-bot/1.0'));
        $this->assertSame('SpecificFeeds', Claims::named('x-bot ' . str_repeat('x', 1100) . ' SpecificFeeds- http://www.specificfeeds.com'));
        $this->assertSame('GPTBot', Claims::named('Mozilla/5.0 (compatible; .GPTBot.x_bot/1.0)'));
        $this->assertSame('GPTBot', Claims::named('GPTBot-http://x.example'));
    }

    /** The store calls WordPress, which this suite has not: reaching it for a private address is an error. */
    public function testKeepsNothingForAPrivateAddress(): void
    {
        $this->expectNotToPerformAssertions();
        $claims = new Claims(new Store(), 3600);
        foreach (['10.1.2.3', 'fd00::1', '127.0.0.1'] as $ip) {
            $claims->note($ip, 'Googlebot/2.1', null);
        }
    }
}
