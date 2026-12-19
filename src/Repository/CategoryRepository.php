<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

final class CategoryRepository
{
    public function __construct(private readonly \PDO $db)
    {
    }

    /**
     * @return array<int, array{id:int, parent_id:int, name:string}>
     */
    public function listByUser(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT `id`, `parent_id`, `name` FROM `category` WHERE `user_id` = ? ORDER BY `parent_id` ASC, `id` ASC',
        );
        $stmt->execute([$userId]);

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'parent_id' => (int) $row['parent_id'],
            'name' => (string) $row['name'],
        ], $stmt->fetchAll());
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM `category` WHERE `id` = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function insert(int $userId, int $parentId, string $name): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO `category` (`user_id`, `parent_id`, `name`, `create_time`, `update_time`) VALUES (?, ?, ?, ?, ?)',
        );
        $now = date('Y-m-d H:i:s');
        $stmt->execute([$userId, $parentId, $name, $now, $now]);

        return (int) $this->db->lastInsertId();
    }

    public function rename(int $id, string $name): void
    {
        $stmt = $this->db->prepare('UPDATE `category` SET `name` = ?, `update_time` = ? WHERE `id` = ?');
        $stmt->execute([$name, date('Y-m-d H:i:s'), $id]);
    }

    public function move(int $id, int $parentId): void
    {
        $stmt = $this->db->prepare('UPDATE `category` SET `parent_id` = ?, `update_time` = ? WHERE `id` = ?');
        $stmt->execute([$parentId, date('Y-m-d H:i:s'), $id]);
    }
}
