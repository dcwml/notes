<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Tests\Support\IntegrationTestCase;

/**
 * 注册 / 登录 / 登出 / 改密码 全流程 + 防枚举
 */
final class AuthFlowTest extends IntegrationTestCase
{
    public function testRegisterCreatesActiveUser(): void
    {
        $ret = $this->call('POST', '/register', [
            'name' => 'alice', 'email' => 'alice@example.com', 'password' => 'secret123',
        ]);
        $this->assertSame(200, $ret['status']);
        $this->assertSame(0, $ret['body']['code']);
        $this->assertGreaterThan(0, $ret['body']['data']['id']);

        $row = $this->pdo->query("SELECT status, password FROM `user` WHERE name = 'alice'")->fetch();
        $this->assertSame(1, (int) $row['status']);
        $this->assertNotSame('secret123', $row['password'], '密码不能明文落库');
    }

    public function testRegisterValidation(): void
    {
        $ret = $this->call('POST', '/register', [
            'name' => 'bob', 'email' => 'not-an-email', 'password' => 'secret123',
        ]);
        $this->assertSame(400, $ret['status']);
        $this->assertSame(400, $ret['body']['code']);

        $ret = $this->call('POST', '/register', [
            'name' => 'bob', 'email' => 'bob@example.com', 'password' => '123',
        ]);
        $this->assertSame(400, $ret['status']);
    }

    public function testRegisterDuplicateRejected(): void
    {
        $this->call('POST', '/register', ['name' => 'alice', 'email' => 'alice@example.com', 'password' => 'secret123']);
        $ret = $this->call('POST', '/register', ['name' => 'alice', 'email' => 'other@example.com', 'password' => 'secret123']);
        $this->assertSame(400, $ret['status']);
        $this->assertStringContainsString('已被使用', $ret['body']['msg']);
    }

    public function testLoginFailureMessageDoesNotEnumerateAccounts(): void
    {
        $this->call('POST', '/register', ['name' => 'alice', 'email' => 'alice@example.com', 'password' => 'secret123']);

        $wrongUser = $this->call('POST', '/login', ['name' => 'ghost', 'password' => 'secret123']);
        $wrongPass = $this->call('POST', '/login', ['name' => 'alice', 'password' => 'wrongpass']);
        $disabled = $this->call('POST', '/login', ['name' => 'nobody', 'password' => 'whatever']);

        // 用户不存在 / 密码错误必须是对外完全一致的文案
        $this->assertSame(401, $wrongUser['status']);
        $this->assertSame(401, $wrongPass['status']);
        $this->assertSame($wrongUser['body']['msg'], $wrongPass['body']['msg']);
        $this->assertStringNotContainsString('锁定', $disabled['body']['msg']);
        $this->assertStringNotContainsString('激活', $disabled['body']['msg']);
    }

    public function testDisabledUserCannotLogin(): void
    {
        $this->call('POST', '/register', ['name' => 'alice', 'email' => 'alice@example.com', 'password' => 'secret123']);
        $this->pdo->exec("UPDATE `user` SET `status` = 2 WHERE `name` = 'alice'");

        $ret = $this->call('POST', '/login', ['name' => 'alice', 'password' => 'secret123']);
        $this->assertSame(401, $ret['status']);
        $this->assertSame('用户名或密码错误', $ret['body']['msg']);
    }

    public function testLoginIssuesTokenAndLogoutRevokesIt(): void
    {
        $this->call('POST', '/register', ['name' => 'alice', 'email' => 'alice@example.com', 'password' => 'secret123']);
        $login = $this->call('POST', '/login', ['name' => 'alice', 'password' => 'secret123']);
        $token = (string) $login['body']['data']['token'];
        $this->assertSame(64, strlen($token));
        $this->assertSame('alice', $login['body']['data']['name']);

        $list = $this->call('POST', '/note/get_list', [], $this->authHeaders($token));
        $this->assertSame(0, $list['body']['code']);

        $logout = $this->call('POST', '/logout', [], $this->authHeaders($token));
        $this->assertSame(0, $logout['body']['code']);

        $afterLogout = $this->call('POST', '/note/get_list', [], $this->authHeaders($token));
        $this->assertSame(401, $afterLogout['status']);
    }

    public function testProtectedRoutesRequireToken(): void
    {
        $ret = $this->call('POST', '/note/get_list', []);
        $this->assertSame(401, $ret['status']);
        $this->assertSame(401, $ret['body']['code']);
    }

    public function testChangePasswordRevokesAllTokens(): void
    {
        $this->call('POST', '/register', ['name' => 'alice', 'email' => 'alice@example.com', 'password' => 'secret123']);
        $login1 = $this->call('POST', '/login', ['name' => 'alice', 'password' => 'secret123']);
        $login2 = $this->call('POST', '/login', ['name' => 'alice', 'password' => 'secret123']);
        $token1 = (string) $login1['body']['data']['token'];
        $token2 = (string) $login2['body']['data']['token'];

        $wrongOld = $this->call('POST', '/user/change-password', [
            'old_password' => 'wrongpass', 'new_password' => 'newpass456', 'confirm_password' => 'newpass456',
        ], $this->authHeaders($token1));
        $this->assertSame(400, $wrongOld['status']);

        $mismatch = $this->call('POST', '/user/change-password', [
            'old_password' => 'secret123', 'new_password' => 'newpass456', 'confirm_password' => 'newpass999',
        ], $this->authHeaders($token1));
        $this->assertSame(400, $mismatch['status']);

        $ok = $this->call('POST', '/user/change-password', [
            'old_password' => 'secret123', 'new_password' => 'newpass456', 'confirm_password' => 'newpass456',
        ], $this->authHeaders($token1));
        $this->assertSame(0, $ok['body']['code']);

        // 全部旧 token 失效
        $this->assertSame(401, $this->call('POST', '/note/get_list', [], $this->authHeaders($token1))['status']);
        $this->assertSame(401, $this->call('POST', '/note/get_list', [], $this->authHeaders($token2))['status']);

        // 旧密码登录失败，新密码登录成功
        $this->assertSame(401, $this->call('POST', '/login', ['name' => 'alice', 'password' => 'secret123'])['status']);
        $newLogin = $this->call('POST', '/login', ['name' => 'alice', 'password' => 'newpass456']);
        $this->assertSame(0, $newLogin['body']['code']);
    }
}
