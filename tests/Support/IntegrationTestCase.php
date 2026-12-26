<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Application;
use PDO;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * 集成测试基类：每个用例在 notes_test 库里重建全部表，直接调用 Slim App（不起 HTTP 服务）。
 */
abstract class IntegrationTestCase extends TestCase
{
    protected PDO $pdo;
    protected $app;
    protected string $runtimeDir;

    protected function setUp(): void
    {
        $host = getenv('TEST_DB_HOST') ?: '127.0.0.1';
        $port = getenv('TEST_DB_PORT') ?: '3306';
        $user = getenv('TEST_DB_USER') ?: 'root';
        $pass = getenv('TEST_DB_PASSWORD') ?: '';
        $name = getenv('TEST_DB_NAME') ?: 'notes_test';

        $server = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $server->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

        $this->pdo = new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4", $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        foreach (['user', 'note', 'category', 'user_token', 'otp_account'] as $table) {
            $this->pdo->exec("DROP TABLE IF EXISTS `{$table}`");
        }
        $this->pdo->exec((string) file_get_contents(dirname(__DIR__, 2) . '/database/schema.sql'));

        $this->runtimeDir = sys_get_temp_dir() . '/notes-test-' . uniqid();
        $this->app = Application::create($this->appConfig($host, $port, $name, $user, $pass));
    }

    protected function tearDown(): void
    {
        if (is_dir($this->runtimeDir)) {
            foreach (glob($this->runtimeDir . '/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($this->runtimeDir);
        }
    }

    protected function appConfig(string $host, string $port, string $name, string $user, string $pass): array
    {
        return [
            'db' => ['dsn' => "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4", 'user' => $user, 'password' => $pass],
            'app' => ['app_key' => base64_encode(random_bytes(32))],
            'cors' => ['origins' => ['http://localhost:5173']],
            'auth' => ['token_ttl_days' => 30],
            'rate_limit' => [
                // 默认放宽，避免业务用例误触限流；限流专项测试单独收紧
                'login' => ['max' => 100000, 'window' => 1],
                'register' => ['max' => 100000, 'window' => 1],
            ],
            'runtime_path' => $this->runtimeDir,
        ];
    }

    /**
     * 直接调用应用，返回 ['status' => int, 'body' => array]
     */
    protected function call(
        string $method,
        string $uri,
        ?array $body = null,
        array $headers = [],
        array $serverParams = ['REMOTE_ADDR' => '203.0.113.10'],
    ): array {
        $factory = new ServerRequestFactory();
        $request = $factory->createServerRequest($method, $uri, $serverParams);
        if ($body !== null) {
            $request = $request
                ->withHeader('Content-Type', 'application/json')
                ->withParsedBody($body);
        }
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }
        $response = $this->app->handle($request);

        $headers = [];
        foreach ($response->getHeaders() as $name => $values) {
            $headers[strtolower($name)] = $values[0] ?? '';
        }

        return [
            'status' => $response->getStatusCode(),
            'body' => json_decode((string) $response->getBody(), true),
            'headers' => $headers,
        ];
    }

    /**
     * 注册并登录，返回 ['id' => int, 'token' => string]
     */
    protected function registerAndLogin(string $name = 'alice', string $password = 'secret123'): array
    {
        $register = $this->call('POST', '/register', [
            'name' => $name,
            'email' => $name . '@example.com',
            'password' => $password,
        ]);
        self::assertSame(200, $register['status'], '注册失败: ' . json_encode($register['body'], JSON_UNESCAPED_UNICODE));

        $login = $this->call('POST', '/login', ['name' => $name, 'password' => $password]);
        self::assertSame(200, $login['status'], '登录失败: ' . json_encode($login['body'], JSON_UNESCAPED_UNICODE));

        return ['id' => (int) $login['body']['data']['id'], 'token' => (string) $login['body']['data']['token']];
    }

    protected function authHeaders(string $token): array
    {
        return ['Authorization' => 'Bearer ' . $token];
    }
}
