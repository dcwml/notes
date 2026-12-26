<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Support\Totp;
use PHPUnit\Framework\TestCase;

/**
 * RFC 6238 附录 B 测试向量（T0=0，X=30s，8 位验证码）
 */
final class TotpTest extends TestCase
{
    private const SHA1_VECTORS = [
        59 => '94287082',
        1111111109 => '07081804',
        1111111111 => '14050471',
        1234567890 => '89005924',
        2000000000 => '69279037',
        20000000000 => '65353130',
    ];

    private const SHA256_VECTORS = [
        59 => '46119246',
        1111111109 => '68084774',
        1111111111 => '67062674',
        1234567890 => '91819424',
        2000000000 => '90698825',
        20000000000 => '77737706',
    ];

    private const SHA512_VECTORS = [
        59 => '90693936',
        1111111109 => '25091201',
        1111111111 => '99943326',
        1234567890 => '93441116',
        2000000000 => '38618901',
        20000000000 => '47863826',
    ];

    public function testRfc6238Sha1Vectors(): void
    {
        $seed = substr(str_repeat('1234567890', 2), 0, 20);
        $this->assertVectors($seed, 'SHA1', self::SHA1_VECTORS);
    }

    public function testRfc6238Sha256Vectors(): void
    {
        $seed = substr(str_repeat('1234567890', 4), 0, 32);
        $this->assertVectors($seed, 'SHA256', self::SHA256_VECTORS);
    }

    public function testRfc6238Sha512Vectors(): void
    {
        $seed = substr(str_repeat('1234567890', 7), 0, 64);
        $this->assertVectors($seed, 'SHA512', self::SHA512_VECTORS);
    }

    public function testSixDigitsAreLastSixOfEight(): void
    {
        $seed = $this->base32Of('12345678901234567890');
        $this->assertSame('287082', Totp::code($seed, 59, 30, 6, 'SHA1'));
    }

    public function testCustomPeriodUsesItsOwnCounter(): void
    {
        $seed = $this->base32Of('12345678901234567890');
        // 60s 窗口：61 和 119 同窗口（counter=1），跨边界后不同
        $this->assertSame(Totp::code($seed, 61, 60, 6), Totp::code($seed, 119, 60, 6));
        $this->assertNotSame(Totp::code($seed, 59, 60, 6), Totp::code($seed, 61, 60, 6));
    }

    public function testExpiresIn(): void
    {
        $this->assertSame(1, Totp::expiresIn(30, 59));
        $this->assertSame(30, Totp::expiresIn(30, 60));
        $this->assertSame(15, Totp::expiresIn(45, 30));
    }

    public function testOtpauthUriContainsParams(): void
    {
        $uri = Totp::otpauthUri('GitHub', 'alice@example.com', 'JBSWY3DPEHPK3PXP', 8, 60, 'SHA256');
        $this->assertSame(
            'otpauth://totp/GitHub%3Aalice%40example.com?secret=JBSWY3DPEHPK3PXP&issuer=GitHub&algorithm=SHA256&digits=8&period=60',
            $uri,
        );

        // 无 issuer 时 label 不带冒号前缀
        $uri = Totp::otpauthUri('', 'alice', 'JBSWY3DPEHPK3PXP');
        $this->assertStringStartsWith('otpauth://totp/alice?', $uri);
    }

    public function testInvalidSecretThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Totp::code('not!valid@base32', 59);
    }

    /**
     * @param array<int, string> $vectors timestamp => code
     */
    private function assertVectors(string $asciiSeed, string $algorithm, array $vectors): void
    {
        $secret = $this->base32Of($asciiSeed);
        foreach ($vectors as $timestamp => $expected) {
            $this->assertSame(
                $expected,
                Totp::code($secret, $timestamp, 30, 8, $algorithm),
                sprintf('%s T=%d', $algorithm, $timestamp),
            );
        }
    }

    /**
     * 测试专用的标准 Base32 编码器（RFC 4648），把 RFC 的 ASCII 种子转成 Base32 密钥
     */
    private function base32Of(string $seed): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $output = '';
        $accumulator = 0;
        $bits = 0;
        for ($i = 0, $length = strlen($seed); $i < $length; $i++) {
            $accumulator = ($accumulator << 8) | ord($seed[$i]);
            $bits += 8;
            while ($bits >= 5) {
                $bits -= 5;
                $output .= $alphabet[($accumulator >> $bits) & 31];
            }
        }
        if ($bits > 0) {
            $output .= $alphabet[($accumulator << (5 - $bits)) & 31];
        }

        return $output;
    }
}
