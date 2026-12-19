<?php

declare(strict_types=1);

namespace App\Support;

/**
 * SQL LIKE 通配符转义。MySQL LIKE 默认以反斜杠为转义符。
 */
final class Like
{
    /**
     * 转义用户输入中的 % _ \，使其按字面量参与 LIKE 匹配
     */
    public static function escape(string $keyword): string
    {
        return addcslashes($keyword, '\%_');
    }

    /**
     * 构造 %keyword% 模式（已转义）
     */
    public static function contains(string $keyword): string
    {
        return '%' . self::escape($keyword) . '%';
    }
}
