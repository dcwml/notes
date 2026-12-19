<?php

declare(strict_types=1);

namespace App\Repository;

use App\Support\Like;
use PDO;

final class NoteRepository
{
    public function __construct(private readonly \PDO $db)
    {
    }

    /**
     * 侧边栏数据：未删除笔记的概要（不含 content 与 user_id）
     *
     * @return array<int, array<string,mixed>>
     */
    public function listBriefByUser(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT `id`, `category_id`, `title`, `status`, `create_time`, `update_time`
             FROM `note` WHERE `user_id` = ? AND `status` = 0
             ORDER BY `update_time` DESC',
        );
        $stmt->execute([$userId]);

        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM `note` WHERE `id` = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function insert(int $userId, int $categoryId, string $title, string $content): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO `note` (`user_id`, `category_id`, `title`, `content`, `status`, `create_time`, `update_time`)
             VALUES (?, ?, ?, ?, 0, ?, ?)',
        );
        $now = date('Y-m-d H:i:s');
        $stmt->execute([$userId, $categoryId, $title, $content, $now, $now]);

        return (int) $this->db->lastInsertId();
    }

    public function updateContent(int $id, string $title, string $content): void
    {
        $stmt = $this->db->prepare('UPDATE `note` SET `title` = ?, `content` = ?, `update_time` = ? WHERE `id` = ?');
        $stmt->execute([$title, $content, date('Y-m-d H:i:s'), $id]);
    }

    public function softDelete(int $id): void
    {
        $stmt = $this->db->prepare('UPDATE `note` SET `status` = 1, `update_time` = ? WHERE `id` = ?');
        $stmt->execute([date('Y-m-d H:i:s'), $id]);
    }

    /**
     * 分页搜索。$keyword 为空字符串时不过滤关键字；keyword 已在内部做 LIKE 转义。
     *
     * @return array{total: int, list: array<int, array<string,mixed>>}
     */
    public function search(int $userId, string $keyword, int $categoryId, int $limit, int $page): array
    {
        $conditions = ['`user_id` = ?', '`status` = 0'];
        $params = [$userId];

        if ($keyword !== '') {
            $pattern = Like::contains($keyword);
            $conditions[] = '(`title` LIKE ? OR `content` LIKE ?)';
            $params[] = $pattern;
            $params[] = $pattern;
        }
        if ($categoryId > 0) {
            $conditions[] = '`category_id` = ?';
            $params[] = $categoryId;
        }
        $where = implode(' AND ', $conditions);

        $countStmt = $this->db->prepare('SELECT COUNT(*) FROM `note` WHERE ' . $where);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $offset = ($page - 1) * $limit;
        $listStmt = $this->db->prepare(
            'SELECT `id`, `category_id`, `title`, `content`, `status`, `create_time`, `update_time`
             FROM `note` WHERE ' . $where . ' ORDER BY `update_time` DESC LIMIT ' . $limit . ' OFFSET ' . $offset,
        );
        $listStmt->execute($params);

        return ['total' => $total, 'list' => $listStmt->fetchAll()];
    }
}
