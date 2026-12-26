<?php

declare(strict_types=1);

namespace App\Support;

/**
 * RFC 4648 Base32 解码（Google Authenticator 密钥的标准编码）。
 * 只需解码方向：生成密钥直接用 random_bytes，无需编码器。
 */
final class Base32
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /**
     * 解码 Base32 字符串；大小写不敏感，忽略空格与 '=' padding。
     * 含非法字符返回 null（'0'/'1'/'8'/'9' 不在字母表内）。
     */
    public static function decode(string $input): ?string
    {
        $clean = strtoupper(preg_replace('/[\s=]/', '', $input));
        if ($clean === '') {
            return '';
        }
        if (preg_match('/^[A-Z2-7]+$/', $clean) !== 1) {
            return null;
        }

        $output = '';
        $accumulator = 0;
        $bits = 0;
        for ($i = 0, $length = strlen($clean); $i < $length; $i++) {
            $accumulator = ($accumulator << 5) | strpos(self::ALPHABET, $clean[$i]);
            $bits += 5;
            if ($bits >= 8) {
                $bits -= 8;
                $output .= chr(($accumulator >> $bits) & 0xFF);
            }
        }

        return $output;
    }

    /**
     * 规范化用户输入的密钥：去空格与 padding、统一大写。不做格式校验。
     */
    public static function normalize(string $input): string
    {
        return strtoupper(preg_replace('/[\s=]/', '', $input));
    }
}
