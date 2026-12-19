<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Support\Like;
use PHPUnit\Framework\TestCase;

final class LikeTest extends TestCase
{
    public function testEscapeWildcards(): void
    {
        $this->assertSame('100\%', Like::escape('100%'));
        $this->assertSame('a\_b', Like::escape('a_b'));
        $this->assertSame('a\\\b', Like::escape('a\\b'));
        $this->assertSame('中文', Like::escape('中文'));
    }

    public function testContainsWrapsWithPercent(): void
    {
        $this->assertSame('%100\%%', Like::contains('100%'));
    }
}
