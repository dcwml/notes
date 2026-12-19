<?php

declare(strict_types=1);

namespace App\Action;

use App\Http\Responder;
use App\Repository\UserRepository;
use App\Service\AuthService;
use App\Validation\Validator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * 用户相关：注册 / 登录 / 登出 / 改密码
 */
final class UserAction
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly UserRepository $users,
    ) {
    }

    public function register(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody() ?? [];
        $v = Validator::make($body)
            ->field('name', '用户名')->required()->min(1)->max(32)
            ->field('email', '邮箱')->required()->email()->max(100)
            ->field('password', '密码')->required()->min(6)->max(32);
        if (!$v->validate()) {
            return Responder::fail(400, $v->firstError());
        }

        try {
            $id = $this->users->create(
                $v->str('name'),
                $v->str('email'),
                password_hash($v->str('password'), PASSWORD_BCRYPT),
            );
        } catch (\PDOException) {
            // name/email 唯一键冲突
            return Responder::fail(400, '用户名或邮箱已被使用');
        }

        return Responder::ok(['id' => $id]);
    }

    public function login(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody() ?? [];
        $v = Validator::make($body)
            ->field('name', '用户名')->required()->max(32)
            ->field('password', '密码')->required()->max(32);
        if (!$v->validate()) {
            return Responder::fail(400, $v->firstError());
        }

        $ip = (string) ($request->getServerParams()['REMOTE_ADDR'] ?? 'unknown');
        $result = $this->auth->attemptLogin($v->str('name'), $v->str('password'), $ip);
        if (!$result['ok']) {
            // 防账号枚举：无论用户不存在、被禁用还是密码错误，对外都是同一句话
            return Responder::fail(401, '用户名或密码错误');
        }

        return Responder::ok([
            'token' => $result['token'],
            'id' => $result['user']['id'],
            'name' => $result['user']['name'],
            'email' => $result['user']['email'],
        ]);
    }

    public function logout(ServerRequestInterface $request): ResponseInterface
    {
        $token = (string) $request->getAttribute('auth_token', '');
        if ($token !== '') {
            $this->auth->logout($token);
        }

        return Responder::ok();
    }

    public function changePassword(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody() ?? [];
        $v = Validator::make($body)
            ->field('old_password', '原密码')->required()->min(6)->max(32)
            ->field('new_password', '新密码')->required()->min(6)->max(32)
            ->field('confirm_password', '确认密码')->required()->min(6)->max(32);
        if (!$v->validate()) {
            return Responder::fail(400, $v->firstError());
        }

        $userId = (int) $request->getAttribute('user_id');
        $result = $this->auth->changePassword(
            $userId,
            $v->str('old_password'),
            $v->str('new_password'),
            $v->str('confirm_password'),
        );
        if ($result === null) {
            return Responder::fail(400, '原密码不正确，或两次输入的新密码不一致');
        }

        return Responder::ok();
    }
}
