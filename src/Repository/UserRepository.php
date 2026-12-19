<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

final class UserRepository
{
    public function __construct(private readonly \PDO $db)
    {
    }

    public function findByName(string $name): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM `user` WHERE `name` = ? LIMIT 1');
        $stmt->execute([$name]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM `user` WHERE `id` = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @throws \PDOException 用户名或邮箱唯一键冲突时抛出
     */
    public function create(string $name, string $email, string $passwordHash): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO `user` (`name`, `email`, `password`, `status`, `failed_login_count`, `create_time`, `update_time`)
             VALUES (?, ?, ?, 1, 0, ?, ?)',
        );
        $now = date('Y-m-d H:i:s');
        $stmt->execute([$name, $email, $passwordHash, $now, $now]);

        return (int) $this->db->lastInsertId();
    }

    public function updatePassword(int $id, string $passwordHash): void
    {
        $stmt = $this->db->prepare('UPDATE `user` SET `password` = ?, `update_time` = ? WHERE `id` = ?');
        $stmt->execute([$passwordHash, date('Y-m-d H:i:s'), $id]);
    }

    public function recordLogin(int $id, string $ip): void
    {
        $stmt = $this->db->prepare(
            'UPDATE `user` SET `last_login_time` = ?, `last_login_ip` = ?, `failed_login_count` = 0, `last_failed_login_time` = NULL WHERE `id` = ?',
        );
        $stmt->execute([date('Y-m-d H:i:s'), $ip, $id]);
    }

    public function recordFailedLogin(int $id): void
    {
        $stmt = $this->db->prepare(
            'UPDATE `user` SET `failed_login_count` = `failed_login_count` + 1, `last_failed_login_time` = ? WHERE `id` = ?',
        );
        $stmt->execute([date('Y-m-d H:i:s'), $id]);
    }
}
