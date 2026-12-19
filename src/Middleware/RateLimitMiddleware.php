<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Http\Responder;
use App\Security\RateLimiter;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * 按「桶名 + 客户端 IP」限流的固定窗口中间件
 */
final class RateLimitMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly RateLimiter $limiter,
        private readonly string $bucket,
        private readonly int $max,
        private readonly int $windowSeconds,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $ip = (string) ($request->getServerParams()['REMOTE_ADDR'] ?? 'unknown');
        $key = hash('sha256', $this->bucket . '|' . $ip);
        if (!$this->limiter->allow($key, $this->max, $this->windowSeconds)) {
            return Responder::fail(429, '请求太频繁，请稍后再试');
        }

        return $handler->handle($request);
    }
}
