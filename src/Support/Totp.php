<?php

declare(strict_types=1);

namespace App\Support;

/**
 * TOTP 时间步验证码（RFC 6238，兼容 Google Authenticator 等主流应用）。
 * 只生成不校验：密钥是我们自己保管的，无需验证用户输入的验证码。
 */
final class Totp
{
    public const ALGORITHMS = ['SHA1', 'SHA256', 'SHA512'];

    /**
     * 计算指定时刻所在窗口的验证码。
     *
     * @param string $base32Secret Base32 编码密钥（已规范化）
     * @param int|null $timestamp Unix 时间戳，null 取当前时间（测试时显式传入）
     * @param int $period 时间步长秒数
     * @param int $digits 验证码位数（6 或 8）
     * @param string $algorithm HMAC 算法（SHA1 / SHA256 / SHA512）
     */
    public static function code(
        string $base32Secret,
        ?int $timestamp = null,
        int $period = 30,
        int $digits = 6,
        string $algorithm = 'SHA1',
    ): string {
        $rawSecret = Base32::decode($base32Secret);
        if ($rawSecret === null || $rawSecret === '') {
            throw new \InvalidArgumentException('无效的 Base32 密钥');
        }

        return self::hotp($rawSecret, intdiv($timestamp ?? time(), $period), $digits, $algorithm);
    }

    /**
     * 当前窗口的剩余秒数（前端倒计时用）
     */
    public static function expiresIn(int $period, ?int $timestamp = null): int
    {
        return $period - (($timestamp ?? time()) % $period);
    }

    /**
     * 构造 otpauth:// URI（前端展示密钥时给扫码软件用）
     */
    public static function otpauthUri(
        string $issuer,
        string $account,
        string $base32Secret,
        int $digits = 6,
        int $period = 30,
        string $algorithm = 'SHA1',
    ): string {
        $label = rawurlencode(($issuer !== '' ? $issuer . ':' : '') . $account);
        $query = http_build_query(
            ['secret' => $base32Secret, 'issuer' => $issuer, 'algorithm' => $algorithm, 'digits' => $digits, 'period' => $period],
            '',
            '&',
            PHP_QUERY_RFC3986,
        );

        return 'otpauth://totp/' . $label . '?' . $query;
    }

    /**
     * HOTP（RFC 4226）：HMAC + 动态截断
     */
    private static function hotp(string $rawSecret, int $counter, int $digits, string $algorithm): string
    {
        $hash = hash_hmac($algorithm, pack('J', $counter), $rawSecret, true);
        $offset = ord($hash[strlen($hash) - 1]) & 0x0F;
        $value = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($value % 10 ** $digits), $digits, '0', STR_PAD_LEFT);
    }
}
