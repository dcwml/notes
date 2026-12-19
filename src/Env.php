<?php

declare(strict_types=1);

namespace App;

/**
 * 极简 .env 加载器（KEY=VALUE 格式，支持 # 注释与成对引号）
 *
 * 不引入第三方依赖；容器环境可直接用系统环境变量（Env::get 会优先读取真实环境变量）。
 */
final class Env
{
    /** @var array<string,string> */
    private static array $vars = [];

    public static function load(string $file): void
    {
        if (!is_file($file)) {
            return;
        }
        self::$vars = array_merge(self::$vars, self::parse((string) file_get_contents($file)));
    }

    /**
     * 解析 .env 内容，返回键值对
     */
    public static function parse(string $content): array
    {
        $vars = [];
        foreach (explode("\n", $content) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $pos = strpos($line, '=');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($line, 0, $pos));
            $value = trim(substr($line, $pos + 1));
            $len = strlen($value);
            if ($len >= 2 && (($value[0] === '"' && $value[$len - 1] === '"') || ($value[0] === "'" && $value[$len - 1] === "'"))) {
                $value = substr($value, 1, -1);
            }
            if ($key !== '') {
                $vars[$key] = $value;
            }
        }

        return $vars;
    }

    /**
     * 取环境变量：真实环境变量优先，其次 .env
     */
    public static function get(string $name, ?string $default = null): ?string
    {
        $env = getenv($name);
        if ($env !== false && $env !== '') {
            return $env;
        }
        return self::$vars[$name] ?? $default;
    }

    public static function getBool(string $name, bool $default = false): bool
    {
        $value = self::get($name);
        if ($value === null) {
            return $default;
        }
        return in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true);
    }

    public static function getInt(string $name, int $default): int
    {
        $value = self::get($name);
        return $value === null ? $default : (int) $value;
    }
}
