<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Http\Responder;
use App\Repository\UserRepository;
use App\Service\AuthService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * 登录态校验：Authorization: Bearer <token>
 * 通过后把 user_id 挂到请求属性上，供下游 action 使用。
 */
final class AuthMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly UserRepository $users,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $header = $request->getHeaderLine('Authorization');
        if (preg_match('/^Bearer\s+(\S+)$/i', $header, $m) === 1) {
            $token = $m[1];
            $userId = $this->auth->resolveToken($token);
            if ($userId !== null) {
                $user = $this->users->findById($userId);
                if ($user !== null && $user['status'] === 1) {
                    return $handler->handle(
                        $request->withAttribute('user_id', $userId)->withAttribute('auth_token', $token),
                    );
                }
            }
        }

        return Responder::fail(401, '请先登录');
    }
}
