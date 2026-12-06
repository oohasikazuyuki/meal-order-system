<?php
declare(strict_types=1);

namespace App\Test\Service;

use App\Service\AuthService;
use PHPUnit\Framework\TestCase;

class AuthTokenHashTest extends TestCase
{
    public function testHashTokenIsStableSha256(): void
    {
        $token = 'abc123';
        $this->assertSame(hash('sha256', $token), AuthService::hashToken($token));
        $this->assertNotSame($token, AuthService::hashToken($token));
    }
}
