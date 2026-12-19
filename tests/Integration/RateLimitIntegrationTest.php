<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application;
use App\Tests\Support\IntegrationTestCase;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * 限流：超过窗口次数后返回 429 包裹
 */
final class RateLimitIntegrationTest extends IntegrationTestCase
{
    public function testLoginRateLimited(): void
    {
        $this->call('POST', '/register', ['name' => 'alice', 'email' => 'alice@example.com', 'password' => 'secret123']);

        // 用收紧限流的独立 app 实例（登录 3 次 / 60 秒）
        $this->app = Application::create(array_replace_recursive($this->appConfig(
            (string) (getenv('TEST_DB_HOST') ?: '127.0.0.1'),
            (string) (getenv('TEST_DB_PORT') ?: '3306'),
            (string) (getenv('TEST_DB_NAME') ?: 'notes_test'),
            (string) (getenv('TEST_DB_USER') ?: 'root'),
            (string) (getenv('TEST_DB_PASSWORD') ?: ''),
        ), [
            'rate_limit' => ['login' => ['max' => 3, 'window' => 60]],
        ]));

        $codes = [];
        for ($i = 0; $i < 5; $i++) {
            $ret = $this->call('POST', '/login', ['name' => 'alice', 'password' => 'wrong-password-' . $i]);
            $codes[] = $ret['status'];
        }

        $this->assertSame([401, 401, 401, 429, 429], $codes);

        $last = $this->call('POST', '/login', ['name' => 'alice', 'password' => 'secret123']);
        $this->assertSame(429, $last['status']);
        $this->assertSame(429, $last['body']['code']);
        $this->assertStringContainsString('频繁', $last['body']['msg']);
    }

    public function testRegisterRateLimitedIndependently(): void
    {
        $this->app = Application::create(array_replace_recursive($this->appConfig(
            (string) (getenv('TEST_DB_HOST') ?: '127.0.0.1'),
            (string) (getenv('TEST_DB_PORT') ?: '3306'),
            (string) (getenv('TEST_DB_NAME') ?: 'notes_test'),
            (string) (getenv('TEST_DB_USER') ?: 'root'),
            (string) (getenv('TEST_DB_PASSWORD') ?: ''),
        ), [
            'rate_limit' => ['register' => ['max' => 2, 'window' => 3600]],
        ]));

        $ok1 = $this->call('POST', '/register', ['name' => 'u1', 'email' => 'u1@example.com', 'password' => 'secret123']);
        $ok2 = $this->call('POST', '/register', ['name' => 'u2', 'email' => 'u2@example.com', 'password' => 'secret123']);
        $blocked = $this->call('POST', '/register', ['name' => 'u3', 'email' => 'u3@example.com', 'password' => 'secret123']);

        $this->assertSame(0, $ok1['body']['code']);
        $this->assertSame(0, $ok2['body']['code']);
        $this->assertSame(429, $blocked['status']);
    }
}
