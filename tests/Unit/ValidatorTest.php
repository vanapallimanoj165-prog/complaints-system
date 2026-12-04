<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Auth\AuthService;
use App\Auth\Validator;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function testAllowedUniversityEmail(): void
    {
        $this->assertTrue(Validator::isAllowedEmail('s220001@rguktsklm.ac.in'));
        $this->assertTrue(Validator::isAllowedEmail('  USER@RGUKTSKLM.AC.IN  '));
        $this->assertFalse(Validator::isAllowedEmail('student@gmail.com'));
        $this->assertFalse(Validator::isAllowedEmail('student@rguktsklm.ac.in.evil.com'));
        $this->assertFalse(Validator::isAllowedEmail('not-an-email'));
    }

    public function testDefaultStudentEmail(): void
    {
        $this->assertTrue(Validator::isDefaultStudentEmail('s220001@rguktsklm.ac.in'));
        $this->assertTrue(Validator::isDefaultStudentEmail('S220001@RGUKTSKLM.AC.IN'));
        $this->assertTrue(Validator::isDefaultStudentEmail('student@rguktsklm.ac.in'));
        $this->assertFalse(Validator::isDefaultStudentEmail('admin@rguktsklm.ac.in'));
        $this->assertFalse(Validator::isDefaultStudentEmail('s220001@gmail.com'));
    }

    public function testRollNumberValidation(): void
    {
        $this->assertTrue(Validator::isValidRollNumber('S220001'));
        $this->assertTrue(Validator::isValidRollNumber('s220001'));
        $this->assertFalse(Validator::isValidRollNumber('220001'));
        $this->assertFalse(Validator::isValidRollNumber('S22001'));
        $this->assertFalse(Validator::isValidRollNumber('S2200001'));
    }

    public function testDashboardPathsForRoles(): void
    {
        $this->assertSame('/student/dashboard.php', AuthService::dashboardPathForRole('student'));
        $this->assertSame('/coordinator/dashboard.php', AuthService::dashboardPathForRole('coordinator'));
        $this->assertSame('/management/dashboard.php', AuthService::dashboardPathForRole('management'));
        $this->assertSame('/admin/dashboard.php', AuthService::dashboardPathForRole('admin'));
        $this->assertSame('/login.php', AuthService::dashboardPathForRole('unknown'));
    }
}
