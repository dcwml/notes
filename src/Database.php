<?php

declare(strict_types=1);

namespace App;

use PDO;

/**
 * PDO 连接工厂。全部查询统一走预编译语句（见各 Repository）。
 */
final class Database
{
    public static function connect(array $conf): PDO
    {
        $pdo = new PDO($conf['dsn'], $conf['user'], $conf['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        // MySQL 下让 datetime 等以原生字符串返回即可，无需额外属性

        return $pdo;
    }
}
