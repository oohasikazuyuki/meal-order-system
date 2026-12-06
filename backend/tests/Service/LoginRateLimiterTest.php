<?php
declare(strict_types=1);

namespace App\Test\Service;

use App\Service\LoginRateLimiter;
use PHPUnit\Framework\TestCase;

class LoginRateLimiterTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/meal_login_rate_test_' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0700, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
    }

    public function testBlocksAfterMaxFailures(): void
    {
        $limiter = new LoginRateLimiter($this->dir);
        $key = 'admin|127.0.0.1';

        $this->assertFalse($limiter->isBlocked($key));
        for ($i = 0; $i < 8; $i++) {
            $limiter->recordFailure($key);
        }
        $this->assertTrue($limiter->isBlocked($key));
        $this->assertGreaterThan(0, $limiter->remainingLockSeconds($key));
    }

    public function testClearRemovesBlock(): void
    {
        $limiter = new LoginRateLimiter($this->dir);
        $key = 'user|10.0.0.1';
        for ($i = 0; $i < 8; $i++) {
            $limiter->recordFailure($key);
        }
        $this->assertTrue($limiter->isBlocked($key));
        $limiter->clear($key);
        $this->assertFalse($limiter->isBlocked($key));
    }
}
