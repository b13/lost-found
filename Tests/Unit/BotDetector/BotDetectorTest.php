<?php
declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "link_monitor" by b13.
 */

namespace B13\LinkMonitor\Tests\Unit\BotDetector;

use B13\LinkMonitor\BotDetector\BotDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BotDetectorTest extends TestCase
{
    private BotDetector $subject;

    protected function setUp(): void
    {
        $this->subject = new BotDetector();
    }

    #[Test]
    public function emptyUserAgentIsDetectedAsBot(): void
    {
        self::assertTrue($this->subject->isBot(''));
    }

    #[DataProvider('botUserAgents')]
    #[Test]
    public function knownBotUserAgentsAreDetected(string $userAgent): void
    {
        self::assertTrue($this->subject->isBot($userAgent));
    }

    public static function botUserAgents(): array
    {
        return [
            'Googlebot' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'],
            'Bingbot' => ['Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)'],
            'Scrapy spider' => ['Scrapy/2.11 (+https://scrapy.org)'],
            'curl' => ['curl/7.88.1'],
            'python-requests' => ['python-requests/2.31.0'],
            'Lighthouse' => ['Mozilla/5.0 (Macintosh) Chrome/114 lighthouse/11.0'],
            'Twitterbot' => ['Twitterbot/1.0'],
            'LinkedInBot' => ['LinkedInBot/1.0 (compatible; Mozilla/5.0)'],
        ];
    }

    #[DataProvider('humanUserAgents')]
    #[Test]
    public function realUserAgentsAreNotDetectedAsBots(string $userAgent): void
    {
        self::assertFalse($this->subject->isBot($userAgent));
    }

    public static function humanUserAgents(): array
    {
        return [
            'Chrome on macOS' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36'],
            'Firefox on Windows' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:109.0) Gecko/20100101 Firefox/121.0'],
            'Safari on iPhone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_2 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.2 Mobile/15E148 Safari/604.1'],
        ];
    }
}
