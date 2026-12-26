<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Security\Crypto;
use PHPUnit\Framework\TestCase;

final class CryptoTest extends TestCase
{
    public function testEncryptDecryptRoundtrip(): void
    {
        $crypto = $this->makeCrypto();
        $plaintext = 'JBSWY3DPEHPK3PXP——含中文与==符号';

        $ciphertext = $crypto->encrypt($plaintext);
        $this->assertNotSame($plaintext, $ciphertext);
        $this->assertSame($plaintext, $crypto->decrypt($ciphertext));
    }

    public function testEncryptUsesRandomNonce(): void
    {
        $crypto = $this->makeCrypto();
        $this->assertNotSame($crypto->encrypt('same'), $crypto->encrypt('same'), '同明文两次密文必须不同（随机 nonce）');
    }

    public function testTamperedCiphertextFails(): void
    {
        $crypto = $this->makeCrypto();
        $ciphertext = $crypto->encrypt('secret');
        $ciphertext[strlen($ciphertext) - 1] = chr(ord($ciphertext[strlen($ciphertext) - 1]) ^ 0x01);

        $this->expectException(\RuntimeException::class);
        $crypto->decrypt($ciphertext);
    }

    public function testWrongKeyFails(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->makeCrypto()->decrypt($this->makeCrypto()->encrypt('secret'));
    }

    public function testFromBase64RejectsInvalidKey(): void
    {
        $this->expectException(\RuntimeException::class);
        Crypto::fromBase64('not-base64!!!');
    }

    public function testFromBase64RejectsWrongLength(): void
    {
        $this->expectException(\RuntimeException::class);
        Crypto::fromBase64(base64_encode('too-short'));
    }

    public function testConstructorRejectsWrongKeyLength(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Crypto('short');
    }

    private function makeCrypto(): Crypto
    {
        return Crypto::fromBase64(base64_encode(random_bytes(32)));
    }
}
