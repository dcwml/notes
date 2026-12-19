<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Tests\Support\IntegrationTestCase;

/**
 * HTTP 层契约：统一响应包裹、404/405、CORS 白名单与预检
 */
final class HttpContractTest extends IntegrationTestCase
{
    public function testEnvelopeShapeOnSuccess(): void
    {
        $ret = $this->call('GET', '/health');
        $this->assertSame(200, $ret['status']);
        $this->assertSame(0, $ret['body']['code']);
        $this->assertSame('ok', $ret['body']['msg']);
        $this->assertSame('up', $ret['body']['data']['status']);
    }

    public function testUnknownRouteReturnsEnvelope404(): void
    {
        $ret = $this->call('POST', '/no/such/route', []);
        $this->assertSame(404, $ret['status']);
        $this->assertSame(404, $ret['body']['code']);
        $this->assertArrayHasKey('msg', $ret['body']);
        $this->assertArrayHasKey('data', $ret['body']);
    }

    public function testWrongMethodReturnsEnvelope405(): void
    {
        $ret = $this->call('GET', '/login'); // /login 只接受 POST
        $this->assertSame(405, $ret['status']);
        $this->assertSame(405, $ret['body']['code']);
    }

    public function testCorsEchoesOnlyWhitelistedOrigin(): void
    {
        $alice = $this->registerAndLogin();

        $allowed = $this->call('POST', '/note/get_list', [], array_merge(
            $this->authHeaders($alice['token']),
            ['Origin' => 'http://localhost:5173'],
        ));
        $this->assertSame(0, $allowed['body']['code']);
        $this->assertSame('http://localhost:5173', $allowed['headers']['access-control-allow-origin'] ?? null);
        $this->assertSame('Content-Type, Authorization', $allowed['headers']['access-control-allow-headers'] ?? null);

        $evil = $this->call('POST', '/note/get_list', [], array_merge(
            $this->authHeaders($alice['token']),
            ['Origin' => 'http://evil.example.com'],
        ));
        $this->assertSame(0, $evil['body']['code'], '业务照常处理，只是不跨域放行');
        $this->assertArrayNotHasKey('access-control-allow-origin', $evil['headers'], '非白名单 Origin 不能回显 CORS 头');
    }

    public function testPreflightShortCircuitsWith204(): void
    {
        $ret = $this->call('OPTIONS', '/login', null, [
            'Origin' => 'http://localhost:5173',
            'Access-Control-Request-Method' => 'POST',
        ]);
        $this->assertSame(204, $ret['status']);
        $this->assertSame('http://localhost:5173', $ret['headers']['access-control-allow-origin'] ?? null);

        $denied = $this->call('OPTIONS', '/login', null, [
            'Origin' => 'http://evil.example.com',
            'Access-Control-Request-Method' => 'POST',
        ]);
        $this->assertSame(204, $denied['status']);
        $this->assertArrayNotHasKey('access-control-allow-origin', $denied['headers']);
    }
}
