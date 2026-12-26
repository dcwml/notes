<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Support\Base32;
use PHPUnit\Framework\TestCase;

final class Base32Test extends TestCase
{
    public function testDecodeRfc4648Vectors(): void
    {
        // RFC 4648 §10 测试向量（Base32 无 padding 形式）
        $this->assertSame('', Base32::decode(''));
        $this->assertSame('f', Base32::decode('MY'));
        $this->assertSame('fo', Base32::decode('MZXQ'));
        $this->assertSame('foo', Base32::decode('MZXW6'));
        $this->assertSame('foob', Base32::decode('MZXW6YQ'));
        $this->assertSame('fooba', Base32::decode('MZXW6YTB'));
        $this->assertSame('foobar', Base32::decode('MZXW6YTBOI'));
    }

    public function testDecodeIsCaseInsensitiveAndIgnoresPaddingAndSpaces(): void
    {
        $this->assertSame('foobar', Base32::decode('mzxw6ytboi'));
        $this->assertSame('foobar', Base32::decode('MZXW6YTBOI======'));
        $this->assertSame('foobar', Base32::decode('mzxw6ytb oi'));
    }

    public function testDecodeRejectsInvalidCharacters(): void
    {
        // '0'/'1'/'8'/'9' 与符号都不在字母表内
        $this->assertNull(Base32::decode('MZXW6YTB01'));
        $this->assertNull(Base32::decode('MZXW6!TB'));
        $this->assertNull(Base32::decode('密钥'));
    }

    public function testNormalizeUppercasesAndStripsPadding(): void
    {
        $this->assertSame('JBSWY3DPEHPK3PXP', Base32::normalize(' jbsw y3dp ehpk 3pxp == '));
    }
}
