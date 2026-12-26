<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Validation\Validator;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function testRequiredFailsOnNullAndEmptyString(): void
    {
        $v = Validator::make(['a' => null])->field('a', '甲')->required();
        $this->assertFalse($v->validate());
        $this->assertSame('甲不能为空', $v->firstError());

        $v = Validator::make(['a' => ''])->field('a', '甲')->required();
        $this->assertFalse($v->validate());
    }

    public function testRequiredDoesNotTrim(): void
    {
        // 空格填充不算「空」，但也不该被偷偷去掉（密码保持原样）
        $v = Validator::make(['a' => '  '])->field('a', '甲')->required();
        $this->assertTrue($v->validate());
        $this->assertSame('  ', $v->str('a'));
    }

    public function testMinAndMaxUseMbLength(): void
    {
        $v = Validator::make(['a' => '中文内容'])
            ->field('a', '甲')->min(3)->max(6);
        $this->assertTrue($v->validate());

        $v = Validator::make(['a' => '二字'])
            ->field('a', '甲')->min(3);
        $this->assertFalse($v->validate());

        $v = Validator::make(['a' => '七个字符啊哈哈哈'])
            ->field('a', '甲')->max(6);
        $this->assertFalse($v->validate());
        $this->assertSame('甲长度不能超过 6 个字符', $v->firstError());
    }

    public function testEmail(): void
    {
        $v = Validator::make(['a' => 'a@b.com'])->field('a', '邮箱')->email();
        $this->assertTrue($v->validate());

        $v = Validator::make(['a' => 'not-an-email'])->field('a', '邮箱')->email();
        $this->assertFalse($v->validate());
        $this->assertSame('邮箱格式不正确', $v->firstError());
    }

    public function testIntAndBetween(): void
    {
        $ok = Validator::make(['a' => '12'])->field('a', '数')->int()->between(1, 100);
        $this->assertTrue($ok->validate());

        $ok = Validator::make(['a' => 0])->field('a', '数')->int()->between(0, 10);
        $this->assertTrue($ok->validate());

        $bad = Validator::make(['a' => '1a'])->field('a', '数')->int();
        $this->assertFalse($bad->validate());
        $this->assertSame('数必须是整数', $bad->firstError());

        $bad = Validator::make(['a' => 101])->field('a', '数')->int()->between(1, 100);
        $this->assertFalse($bad->validate());
    }

    public function testIn(): void
    {
        $ok = Validator::make(['a' => 6])->field('a', '位数')->int()->in([6, 8]);
        $this->assertTrue($ok->validate());

        // JSON 数字可能被发成整数字符串，应放行
        $ok = Validator::make(['a' => '8'])->field('a', '位数')->int()->in([6, 8]);
        $this->assertTrue($ok->validate());

        $ok = Validator::make(['a' => 'SHA256'])->field('a', '算法')->in(['SHA1', 'SHA256', 'SHA512']);
        $this->assertTrue($ok->validate());

        $bad = Validator::make(['a' => 7])->field('a', '位数')->int()->in([6, 8]);
        $this->assertFalse($bad->validate());
        $this->assertSame('位数的值不合法', $bad->firstError());

        // 字符串候选集区分大小写
        $bad = Validator::make(['a' => 'sha1'])->field('a', '算法')->in(['SHA1', 'SHA256']);
        $this->assertFalse($bad->validate());
    }

    public function testOnlyFirstErrorPerField(): void
    {
        $v = Validator::make(['a' => ''])
            ->field('a', '甲')->required()->min(5);
        $this->assertFalse($v->validate());
        $this->assertSame('甲不能为空', $v->firstError());
    }

    public function testIntValueHelperCastsNumericString(): void
    {
        $v = Validator::make(['a' => '42', 'b' => 'x']);
        $this->assertSame(42, $v->intValue('a'));
        $this->assertSame(7, $v->intValue('b', 7));
        $this->assertSame(0, $v->intValue('missing'));
    }
}
