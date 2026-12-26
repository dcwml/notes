<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

/**
 * TOTP 验证器条目。secret 列存 Crypto 加密后的二进制密文，明文不落库。
 */
final class OtpRepository
{
    public function __construct(private readonly \PDO $db)
    {
    }

    /**
     * 用户全部未删除条目（含 secret 密文，供服务端计算验证码）
     *
     * @return array<int, array<string,mixed>>
     */
    public function listByUser(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM `otp_account` WHERE `user_id` = ? AND `status` = 0 ORDER BY `id`',
        );
        $stmt->execute([$userId]);

        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM `otp_account` WHERE `id` = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function insert(
        int $userId,
        string $issuer,
        string $account,
        string $secret,
        int $digits,
        int $period,
        string $algorithm,
    ): int {
        $stmt = $this->db->prepare(
            'INSERT INTO `otp_account`
                (`user_id`, `issuer`, `account`, `secret`, `digits`, `period`, `algorithm`, `status`, `create_time`, `update_time`)
             VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, ?)',
        );
        $now = date('Y-m-d H:i:s');
        $stmt->execute([$userId, $issuer, $account, $secret, $digits, $period, $algorithm, $now, $now]);

        return (int) $this->db->lastInsertId();
    }

    public function updateLabel(int $id, string $issuer, string $account): void
    {
        $stmt = $this->db->prepare(
            'UPDATE `otp_account` SET `issuer` = ?, `account` = ?, `update_time` = ? WHERE `id` = ?',
        );
        $stmt->execute([$issuer, $account, date('Y-m-d H:i:s'), $id]);
    }

    public function softDelete(int $id): void
    {
        $stmt = $this->db->prepare('UPDATE `otp_account` SET `status` = 1, `update_time` = ? WHERE `id` = ?');
        $stmt->execute([date('Y-m-d H:i:s'), $id]);
    }
}
