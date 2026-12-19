<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Env;
use PHPUnit\Framework\TestCase;

final class EnvTest extends TestCase
{
    public function testParseHandlesCommentsQuotesAndBlanks(): void
    {
        $content = <<<'ENV'
# 注释行

APP_DEBUG=true
DB_DSN="mysql:host=127.0.0.1;dbname=notes"
EMPTY=
QUOTED='有 空格 的值'
无效行（没有等号）
ENV;

        $vars = Env::parse($content);
        $this->assertSame('true', $vars['APP_DEBUG']);
        $this->assertSame('mysql:host=127.0.0.1;dbname=notes', $vars['DB_DSN']);
        $this->assertSame('', $vars['EMPTY']);
        $this->assertSame('有 空格 的值', $vars['QUOTED']);
        $this->assertArrayNotHasKey('无效行（没有等号）', $vars);
    }

    public function testGetBoolAndInt(): void
    {
        // Env::get 优先读真实环境变量；这里只测默认值路径
        $this->assertFalse(Env::getBool('SOMETHING_NOT_SET_XXX', false));
        $this->assertTrue(Env::getBool('SOMETHING_NOT_SET_XXX', true));
        $this->assertSame(7, Env::getInt('SOMETHING_NOT_SET_XXX', 7));
    }
}
