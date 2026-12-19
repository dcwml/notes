<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\TokenRepository;
use App\Repository\UserRepository;

/**
 * 认证服务：登录/登出/token 签发与校验/改密码。
 *
 * 安全约定：
 * - token 用 random_bytes(32) 生成，库里只存 sha256 哈希；
 * - 登录失败对外统一「用户名或密码错误」，真实原因只写服务器日志（防账号枚举）；
 * - 改密码后吊销该用户全部 token；
 * - 登录成功时顺带清理全表过期 token。
 */
final class AuthService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly TokenRepository $tokens,
        private readonly int $tokenTtlDays,
    ) {
    }

    /**
     * 尝试登录。
     *
     * @return array{ok: bool, reason?: string, token?: string, user?: array}
     */
    public function attemptLogin(string $name, string $password, string $ip): array
    {
        $user = $this->users->findByName($name);
        $reason = null;
        if ($user === null) {
            // 固定耗时基线，避免「用户不存在」与「密码错误」的耗时差被用来探测账号
            password_verify($password, self::DUMMY_HASH);
            $reason = 'user not found';
        } elseif ($user['status'] !== 1) {
            $reason = 'user status=' . $user['status'];
        } elseif (!password_verify($password, (string) $user['password'])) {
            $reason = 'wrong password';
            $this->users->recordFailedLogin((int) $user['id']);
        }

        if ($reason !== null) {
            error_log(sprintf('[auth] login failed: %s (name=%s ip=%s)', $reason, $name, $ip));

            return ['ok' => false, 'reason' => $reason];
        }

        $this->users->recordLogin((int) $user['id'], $ip);
        $this->tokens->deleteExpired();

        $token = $this->issueToken((int) $user['id']);

        return [
            'ok' => true,
            'token' => $token,
            'user' => [
                'id' => (int) $user['id'],
                'name' => (string) $user['name'],
                'email' => (string) $user['email'],
            ],
        ];
    }

    public function issueToken(int $userId): string
    {
        $token = bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', time() + $this->tokenTtlDays * 86400);
        $this->tokens->create($userId, hash('sha256', $token), $expiresAt);

        return $token;
    }

    /**
     * 校验 Bearer token，返回用户 id；无效返回 null
     */
    public function resolveToken(string $token): ?int
    {
        $row = $this->tokens->findValidByHash(hash('sha256', $token));

        return $row === null ? null : (int) $row['user_id'];
    }

    public function logout(string $token): void
    {
        $this->tokens->deleteByHash(hash('sha256', $token));
    }

    /**
     * 改密码。oldPassword 校验失败或 newConfirm 不一致返回 null（调用方给统一文案）。
     * 成功后吊销该用户全部 token。
     */
    public function changePassword(int $userId, string $oldPassword, string $newPassword, string $newConfirm): ?bool
    {
        if ($newPassword !== $newConfirm) {
            return null;
        }
        $user = $this->users->findById($userId);
        if ($user === null || !password_verify($oldPassword, (string) $user['password'])) {
            return null;
        }
        $this->users->updatePassword($userId, password_hash($newPassword, PASSWORD_BCRYPT));
        $this->tokens->deleteByUserId($userId);

        return true;
    }

    /**
     * 真实用户不存在时用于拉平 password_verify 耗时的假哈希（"password" 的 bcrypt，仅作耗时基线）
     */
    private const DUMMY_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
}
