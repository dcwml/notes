<?php

declare(strict_types=1);

namespace App\Security;

/**
 * 固定窗口限流器，状态存本地文件（runtime/ratelimit/）。
 *
 * 只用于登录/注册这类低频保护，key 由调用方先做 sha256。
 */
final class RateLimiter
{
    /** @var \Closure(): int 返回当前时间戳，测试时可注入 */
    private \Closure $clock;

    public function __construct(
        private readonly string $dir,
        ?\Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn (): int => time();
    }

    /**
     * 本次调用是否放行。放行则计数 +1。
     */
    public function allow(string $hashedKey, int $max, int $windowSeconds): bool
    {
        if (!is_dir($this->dir)) {
            mkdir($this->dir, 0775, true);
        }
        $file = $this->dir . '/' . $hashedKey . '.json';
        $now = ($this->clock)();

        $state = ['start' => $now, 'count' => 0];
        if (is_file($file)) {
            $decoded = json_decode((string) file_get_contents($file), true);
            if (is_array($decoded) && isset($decoded['start'], $decoded['count'])) {
                if ($now - (int) $decoded['start'] < $windowSeconds) {
                    $state = ['start' => (int) $decoded['start'], 'count' => (int) $decoded['count']];
                }
            }
        }

        if ($state['count'] >= $max) {
            return false;
        }

        $state['count']++;
        file_put_contents($file, json_encode($state), LOCK_EX);

        return true;
    }
}
