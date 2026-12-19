<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Security\RateLimiter;
use PHPUnit\Framework\TestCase;

final class RateLimiterTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ratelimiter-test-' . uniqid();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
    }

    public function testAllowsUpToMaxThenBlocks(): void
    {
        $limiter = new RateLimiter($this->dir);
        $this->assertTrue($limiter->allow('k1', 2, 60));
        $this->assertTrue($limiter->allow('k1', 2, 60));
        $this->assertFalse($limiter->allow('k1', 2, 60));
        // 不同 key 互不影响
        $this->assertTrue($limiter->allow('k2', 2, 60));
    }

    public function testWindowReset(): void
    {
        $now = 1000000;
        $clock = function () use (&$now): int {
            return $now;
        };
        $limiter = new RateLimiter($this->dir, $clock);

        $this->assertTrue($limiter->allow('k', 1, 60));
        $this->assertFalse($limiter->allow('k', 1, 60));

        $now += 61; // 窗口已过
        $this->assertTrue($limiter->allow('k', 1, 60));
    }
}
