<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Support\Totp;
use App\Tests\Support\IntegrationTestCase;

/**
 * 验证器（TOTP）接口：增删改查 / 试算 / 查看密钥 / 归属校验 / 密钥加密落库
 */
final class OtpApiTest extends IntegrationTestCase
{
    /** 经典示例密钥（RFC 文档常用），Base32 解码后正好 10 字节 */
    private const SECRET = 'JBSWY3DPEHPK3PXP';

    public function testOtpRoutesRequireToken(): void
    {
        $this->assertSame(401, $this->call('GET', '/otp/list')['status']);
        $this->assertSame(401, $this->call('POST', '/otp/create', [])['status']);
        $this->assertSame(401, $this->call('POST', '/otp/preview', [])['status']);
        $this->assertSame(401, $this->call('GET', '/otp/secret')['status']);
    }

    public function testCreateAndList(): void
    {
        $alice = $this->registerAndLogin();

        $create = $this->call('POST', '/otp/create', [
            'issuer' => 'GitHub',
            'account' => 'alice@example.com',
            'secret' => self::SECRET,
        ], $this->authHeaders($alice['token']));
        $this->assertSame(200, $create['status']);
        $this->assertGreaterThan(0, $create['body']['data']['id']);

        $list = $this->call('GET', '/otp/list', null, $this->authHeaders($alice['token']));
        $this->assertSame(0, $list['body']['code']);
        $this->assertCount(1, $list['body']['data']['list']);

        $entry = $list['body']['data']['list'][0];
        $this->assertSame('GitHub', $entry['issuer']);
        $this->assertSame('alice@example.com', $entry['account']);
        $this->assertSame(6, $entry['digits']);
        $this->assertSame(30, $entry['period']);
        $this->assertSame('SHA1', $entry['algorithm']);
        $this->assertArrayNotHasKey('secret', $entry, '列表响应绝不能带密钥');
        $this->assertArrayNotHasKey('user_id', $entry);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $entry['code']);
        $this->assertContains($entry['code'], $this->candidateCodes(self::SECRET), '验证码应等于独立计算的 TOTP');
        $this->assertContains($entry['expires_in'], $this->candidateExpiresIn(30));

        $this->assertSecretEncryptedAtRest((int) $create['body']['data']['id']);
    }

    public function testCreateNormalizesLowercaseAndSpaces(): void
    {
        $alice = $this->registerAndLogin();

        $create = $this->call('POST', '/otp/create', [
            'issuer' => 'Test',
            'account' => 'a@x.com',
            'secret' => ' jbsw y3dp ehpk 3pxp ',
        ], $this->authHeaders($alice['token']));
        $this->assertSame(200, $create['status']);

        $secretView = $this->call('GET', '/otp/secret?id=' . $create['body']['data']['id'], null, $this->authHeaders($alice['token']));
        $this->assertSame(self::SECRET, $secretView['body']['data']['secret'], '落库前应规范化为大写无空格');
    }

    public function testPreviewComputesWithoutSaving(): void
    {
        $alice = $this->registerAndLogin();

        $preview = $this->call('POST', '/otp/preview', [
            'secret' => self::SECRET,
            'digits' => 6,
            'period' => 30,
            'algorithm' => 'SHA1',
        ], $this->authHeaders($alice['token']));
        $this->assertSame(200, $preview['status']);
        $this->assertContains($preview['body']['data']['code'], $this->candidateCodes(self::SECRET));

        $count = (int) $this->pdo->query('SELECT COUNT(*) FROM `otp_account`')->fetchColumn();
        $this->assertSame(0, $count, 'preview 不能落库');
    }

    public function testUpdateOnlyChangesLabels(): void
    {
        $alice = $this->registerAndLogin();
        $id = $this->createEntry($alice['token'], 'GitHub', 'a@x.com', self::SECRET);

        $update = $this->call('POST', '/otp/update', [
            'id' => $id,
            'issuer' => 'GitLab',
            'account' => 'bob@x.com',
        ], $this->authHeaders($alice['token']));
        $this->assertSame(200, $update['status']);

        $list = $this->call('GET', '/otp/list', null, $this->authHeaders($alice['token']));
        $entry = $list['body']['data']['list'][0];
        $this->assertSame('GitLab', $entry['issuer']);
        $this->assertSame('bob@x.com', $entry['account']);
        $this->assertContains($entry['code'], $this->candidateCodes(self::SECRET), '改名不能影响验证码');
    }

    public function testDeleteSoftDeletes(): void
    {
        $alice = $this->registerAndLogin();
        $id = $this->createEntry($alice['token'], 'GitHub', 'a@x.com', self::SECRET);

        $delete = $this->call('POST', '/otp/delete', ['id' => $id], $this->authHeaders($alice['token']));
        $this->assertSame(0, $delete['body']['code']);

        $row = $this->pdo->query("SELECT status FROM `otp_account` WHERE id = {$id}")->fetch();
        $this->assertSame(1, (int) $row['status'], '应软删除（status=1）');

        $list = $this->call('GET', '/otp/list', null, $this->authHeaders($alice['token']));
        $this->assertSame([], $list['body']['data']['list']);

        $secretView = $this->call('GET', '/otp/secret?id=' . $id, null, $this->authHeaders($alice['token']));
        $this->assertSame(404, $secretView['status']);
    }

    public function testOwnershipEnforcedWith404(): void
    {
        $alice = $this->registerAndLogin('alice');
        $bob = $this->registerAndLogin('bob');
        $id = $this->createEntry($alice['token'], 'GitHub', 'a@x.com', self::SECRET);

        $this->assertSame(404, $this->call('POST', '/otp/update', ['id' => $id, 'issuer' => 'X', 'account' => 'y'], $this->authHeaders($bob['token']))['status']);
        $this->assertSame(404, $this->call('POST', '/otp/delete', ['id' => $id], $this->authHeaders($bob['token']))['status']);
        $this->assertSame(404, $this->call('GET', '/otp/secret?id=' . $id, null, $this->authHeaders($bob['token']))['status']);

        $bobList = $this->call('GET', '/otp/list', null, $this->authHeaders($bob['token']));
        $this->assertSame([], $bobList['body']['data']['list'], '越权者列表不能看到他人条目');

        // alice 不受影响
        $aliceList = $this->call('GET', '/otp/list', null, $this->authHeaders($alice['token']));
        $this->assertCount(1, $aliceList['body']['data']['list']);
    }

    public function testSecretEndpointReturnsOriginalAndOtpauthUri(): void
    {
        $alice = $this->registerAndLogin();
        $id = $this->createEntry($alice['token'], 'GitHub', 'alice@example.com', self::SECRET);

        $ret = $this->call('GET', '/otp/secret?id=' . $id, null, $this->authHeaders($alice['token']));
        $this->assertSame(200, $ret['status']);
        $this->assertSame(self::SECRET, $ret['body']['data']['secret']);
        $this->assertStringStartsWith('otpauth://totp/GitHub%3Aalice%40example.com?', $ret['body']['data']['otpauth_uri']);
        $this->assertStringContainsString('secret=' . self::SECRET, $ret['body']['data']['otpauth_uri']);
    }

    public function testCreateValidation(): void
    {
        $alice = $this->registerAndLogin();
        $headers = $this->authHeaders($alice['token']);
        $base = ['issuer' => 'GitHub', 'account' => 'a@x.com', 'secret' => self::SECRET];

        // 缺 issuer
        $this->assertSame(400, $this->call('POST', '/otp/create', ['account' => 'a@x.com', 'secret' => self::SECRET], $headers)['status']);
        // 非法 Base32 字符（'1' 不在字母表）
        $this->assertSame(400, $this->call('POST', '/otp/create', ['issuer' => 'G', 'account' => 'a', 'secret' => 'ABC1DEFG23456789'], $headers)['status']);
        // 解码后不足 10 字节
        $this->assertSame(400, $this->call('POST', '/otp/create', ['issuer' => 'G', 'account' => 'a', 'secret' => 'MFRA'], $headers)['status']);
        // digits 越界
        $this->assertSame(400, $this->call('POST', '/otp/create', $base + ['digits' => 7], $headers)['status']);
        // period 越界
        $this->assertSame(400, $this->call('POST', '/otp/create', $base + ['period' => 5], $headers)['status']);
        // 非法算法
        $this->assertSame(400, $this->call('POST', '/otp/create', $base + ['algorithm' => 'MD5'], $headers)['status']);

        $count = (int) $this->pdo->query('SELECT COUNT(*) FROM `otp_account`')->fetchColumn();
        $this->assertSame(0, $count, '全部校验失败都不应落库');
    }

    public function testCreateSupportsEightDigitsAndCustomParams(): void
    {
        $alice = $this->registerAndLogin();
        $create = $this->call('POST', '/otp/create', [
            'issuer' => 'Fortress',
            'account' => 'a@x.com',
            'secret' => self::SECRET,
            'digits' => 8,
            'period' => 60,
            'algorithm' => 'SHA256',
        ], $this->authHeaders($alice['token']));
        $this->assertSame(200, $create['status']);

        $list = $this->call('GET', '/otp/list', null, $this->authHeaders($alice['token']));
        $entry = $list['body']['data']['list'][0];
        $this->assertSame(8, $entry['digits']);
        $this->assertSame(60, $entry['period']);
        $this->assertSame('SHA256', $entry['algorithm']);
        $this->assertMatchesRegularExpression('/^\d{8}$/', $entry['code']);
        $this->assertContains($entry['code'], $this->candidateCodes(self::SECRET, 8, 60, 'SHA256'));
    }

    /**
     * 请求与断言之间可能跨越窗口边界，接受当前与上一个窗口的验证码
     *
     * @return array<int, string>
     */
    private function candidateCodes(string $secret, int $digits = 6, int $period = 30, string $algorithm = 'SHA1'): array
    {
        $now = time();

        return [
            Totp::code($secret, $now, $period, $digits, $algorithm),
            Totp::code($secret, $now - 1, $period, $digits, $algorithm),
        ];
    }

    /**
     * @return array<int, int>
     */
    private function candidateExpiresIn(int $period): array
    {
        $in = Totp::expiresIn($period);

        return $in === $period ? [$in] : [$in, $in + 1];
    }

    private function createEntry(string $token, string $issuer, string $account, string $secret): int
    {
        $create = $this->call('POST', '/otp/create', [
            'issuer' => $issuer, 'account' => $account, 'secret' => $secret,
        ], $this->authHeaders($token));
        self::assertSame(200, $create['status'], '建条目失败: ' . json_encode($create['body'], JSON_UNESCAPED_UNICODE));

        return (int) $create['body']['data']['id'];
    }

    private function assertSecretEncryptedAtRest(int $id): void
    {
        $row = $this->pdo->query("SELECT secret FROM `otp_account` WHERE id = {$id}")->fetch();
        $hex = bin2hex((string) $row['secret']);
        $this->assertStringNotContainsString(bin2hex(self::SECRET), $hex, '密钥明文不能落库');
        $this->assertStringNotContainsString(bin2hex('JBSWY3DP'), $hex);
        $this->assertTrue(strlen((string) $row['secret']) > strlen(self::SECRET), '密文应为 nonce+secretbox 结构');
    }
}
