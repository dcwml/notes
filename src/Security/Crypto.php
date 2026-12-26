<?php

declare(strict_types=1);

namespace App\Security;

/**
 * 对称加密（libsodium secretbox），用于 TOTP 密钥等敏感值落库前加密。
 * 密钥来自 APP_KEY 环境变量（base64 的 32 字节），丢失则已加密数据不可解。
 */
final class Crypto
{
    public function __construct(private readonly string $key)
    {
        if (strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new \InvalidArgumentException('加密密钥必须是 32 字节');
        }
    }

    /**
     * 从 base64 编码的 APP_KEY 构造；格式不对直接抛异常（fail-fast）
     */
    public static function fromBase64(string $encoded): self
    {
        $key = base64_decode($encoded, true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new \RuntimeException('APP_KEY 无效：必须是 base64 编码的 32 字节密钥（生成：php -r \'echo base64_encode(random_bytes(32));\'）');
        }

        return new self($key);
    }

    /**
     * 加密：随机 nonce 前置 + secretbox 密文，返回原始二进制（落 varbinary 列）
     */
    public function encrypt(string $plaintext): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return $nonce . sodium_crypto_secretbox($plaintext, $nonce, $this->key);
    }

    /**
     * 解密；密文被篡改或密钥不匹配时抛异常
     */
    public function decrypt(string $ciphertext): string
    {
        $nonce = substr($ciphertext, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $box = substr($ciphertext, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plaintext = sodium_crypto_secretbox_open($box, $nonce, $this->key);
        if ($plaintext === false) {
            throw new \RuntimeException('解密失败：密文损坏或 APP_KEY 不匹配');
        }

        return $plaintext;
    }
}
