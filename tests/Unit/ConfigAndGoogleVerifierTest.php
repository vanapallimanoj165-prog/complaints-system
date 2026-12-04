<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Auth\GoogleTokenVerifier;
use App\Config\Env;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ConfigAndGoogleVerifierTest extends TestCase
{
    public function testEnvGetReturnsDefaultWhenMissing(): void
    {
        $this->assertSame('fallback_val', Env::get('NON_EXISTENT_ENV_KEY_XYZ', 'fallback_val'));
        $this->assertSame('testing', Env::get('APP_ENV'));
    }

    public function testGoogleTokenVerifierRejectsEmptyToken(): void
    {
        $verifier = new GoogleTokenVerifier();
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Missing Google ID token.');
        $verifier->verify('   ');
    }
}
