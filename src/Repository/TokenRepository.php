<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

/**
 * 登录 token 存取。库里只存 sha256(token)，不存明文。
 */
final class TokenRepository
{
    public function __construct(private readonly \PDO $db)
    {
    }

    public function create(int $userId, string $tokenHash, string $expiresAt): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO `user_token` (`user_id`, `token_hash`, `expires_at`, `create_time`) VALUES (?, ?, ?, ?)',
        );
        $stmt->execute([$userId, $tokenHash, $expiresAt, date('Y-m-d H:i:s')]);
    }

    /**
     * 按哈希找有效 token；顺带清理已过期的同哈希记录。找不到返回 null。
     */
    public function findValidByHash(string $tokenHash): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM `user_token` WHERE `token_hash` = ? LIMIT 1');
        $stmt->execute([$tokenHash]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }
        if (strtotime((string) $row['expires_at']) <= time()) {
            $this->deleteByHash($tokenHash);

            return null;
        }

        return $row;
    }

    public function deleteByHash(string $tokenHash): void
    {
        $stmt = $this->db->prepare('DELETE FROM `user_token` WHERE `token_hash` = ?');
        $stmt->execute([$tokenHash]);
    }

    public function deleteByUserId(int $userId): void
    {
        $stmt = $this->db->prepare('DELETE FROM `user_token` WHERE `user_id` = ?');
        $stmt->execute([$userId]);
    }

    /**
     * 清理全表过期 token（登录成功时顺带调用，避免表无限增长）
     */
    public function deleteExpired(): void
    {
        $this->db->prepare('DELETE FROM `user_token` WHERE `expires_at` <= ?')->execute([date('Y-m-d H:i:s')]);
    }
}
