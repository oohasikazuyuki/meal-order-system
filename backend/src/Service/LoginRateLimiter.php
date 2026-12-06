<?php
namespace App\Service;

/**
 * ログイン失敗の簡易レート制限（ファイルベース）。
 * 同一キー（IP + ログインID）で短時間に失敗が続くと拒否する。
 */
class LoginRateLimiter
{
    private const MAX_ATTEMPTS = 8;
    private const WINDOW_SEC = 900; // 15分
    private const LOCK_SEC = 900;

    private string $dir;

    public function __construct(?string $dir = null)
    {
        $this->dir = $dir ?? (sys_get_temp_dir() . '/meal_login_rate');
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0700, true);
        }
    }

    public function isBlocked(string $key): bool
    {
        $state = $this->read($key);
        if ($state === null) {
            return false;
        }
        if (($state['locked_until'] ?? 0) > time()) {
            return true;
        }
        return false;
    }

    public function remainingLockSeconds(string $key): int
    {
        $state = $this->read($key);
        if ($state === null) {
            return 0;
        }
        return max(0, (int)($state['locked_until'] ?? 0) - time());
    }

    public function recordFailure(string $key): void
    {
        $now = time();
        $state = $this->read($key) ?? ['failures' => [], 'locked_until' => 0];
        $failures = array_values(array_filter(
            (array)($state['failures'] ?? []),
            fn($ts) => is_int($ts) && $ts > ($now - self::WINDOW_SEC)
        ));
        $failures[] = $now;
        $lockedUntil = (int)($state['locked_until'] ?? 0);
        if (count($failures) >= self::MAX_ATTEMPTS) {
            $lockedUntil = $now + self::LOCK_SEC;
            $failures = [];
        }
        $this->write($key, ['failures' => $failures, 'locked_until' => $lockedUntil]);
    }

    public function clear(string $key): void
    {
        $path = $this->path($key);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    private function read(string $key): ?array
    {
        $path = $this->path($key);
        if (!is_file($path)) {
            return null;
        }
        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    private function write(string $key, array $state): void
    {
        @file_put_contents($this->path($key), json_encode($state), LOCK_EX);
    }

    private function path(string $key): string
    {
        return $this->dir . '/' . hash('sha256', $key) . '.json';
    }
}
