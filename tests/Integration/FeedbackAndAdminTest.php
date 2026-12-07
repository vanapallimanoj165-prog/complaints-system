<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Admin\AdminService;
use App\Complaints\ComplaintService;
use App\Config\Database;
use App\Feedback\FeedbackService;
use App\Notifications\NotificationService;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class FeedbackAndAdminTest extends TestCase
{
    private PDO $pdo;
    private AdminService $adminService;
    private FeedbackService $feedbackService;
    private ComplaintService $complaintService;

    protected function setUp(): void
    {
        Database::resetConnection();
        $this->pdo = Database::getConnection();
        $this->pdo->beginTransaction();

        $this->adminService = new AdminService($this->pdo);
        $this->feedbackService = new FeedbackService($this->pdo);
        $notifier = new NotificationService($this->pdo, static function (): void {
        });
        $this->complaintService = new ComplaintService($this->pdo, $notifier);
    }

    protected function tearDown(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    public function testAdminCreatesUsersAndAssignsDepartmentCoordinator(): void
    {
        $coordId = $this->adminService->createUser('coord.new@rguktsklm.ac.in', 'New Coord', 'coordinator');
        $deptId = $this->adminService->createDepartment('Hostel', $coordId);

        $depts = $this->adminService->getAllDepartments();
        $found = array_values(array_filter($depts, static fn (array $d): bool => (int) $d['id'] === $deptId));
        $this->assertCount(1, $found);
        $this->assertSame($coordId, (int) $found[0]['coordinator_id']);

        $this->adminService->updateDepartment($deptId, 'Hostel Maintenance', $coordId, false);
        $updated = array_values(array_filter($this->adminService->getAllDepartments(), static fn (array $d): bool => (int) $d['id'] === $deptId));
        $this->assertSame('Hostel Maintenance', $updated[0]['name']);
        $this->assertSame(0, (int) $updated[0]['is_active']);
    }

    public function testStudentCanSubmitFeedbackOnceAfterResolution(): void
    {
        $studentId = $this->adminService->createUser('s220444@rguktsklm.ac.in', 'Student 444', 'student', 'S220444');
        $coordId = $this->adminService->createUser('coord.fb@rguktsklm.ac.in', 'Coord FB', 'coordinator');
        $deptId = $this->adminService->createDepartment('Transport', $coordId);

        $complaint = $this->complaintService->submitComplaint($studentId, $deptId, 'Bus delay', 'Morning bus delayed.');
        $complaintId = (int) $complaint['id'];

        $this->complaintService->resolveByCoordinator($complaintId, $coordId, 'Schedule adjusted.');
        $this->feedbackService->submitFeedback($complaintId, $studentId, 5, 'Quick resolution!');

        $fb = $this->feedbackService->getFeedbackByComplaintId($complaintId);
        $this->assertSame(5, (int) $fb['rating']);
        $this->assertSame('Quick resolution!', $fb['comment']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Feedback has already been submitted');
        $this->feedbackService->submitFeedback($complaintId, $studentId, 4, 'Duplicate');
    }

    public function testAdminCreatesAdministratorWithPasswordAndDepartmentWithCoordinatorCredentials(): void
    {
        $adminId = $this->adminService->createUser('it.lead@rguktsklm.ac.in', 'IT Lead', 'admin', null, 'Secret@123');
        $hash = (string) $this->pdo->query("SELECT password_hash FROM users WHERE id = {$adminId}")->fetchColumn();
        $this->assertTrue(password_verify('Secret@123', $hash));

        $this->adminService->setUserPassword($adminId, 'Updated@456');
        $updatedHash = (string) $this->pdo->query("SELECT password_hash FROM users WHERE id = {$adminId}")->fetchColumn();
        $this->assertTrue(password_verify('Updated@456', $updatedHash));

        $deptId = $this->adminService->createDepartmentWithCoordinator(
            'Sanitation',
            'coord.sanitation@rguktsklm.ac.in',
            'Sanitation Coord',
            'Sanit@123'
        );

        $depts = $this->adminService->getAllDepartments();
        $found = array_values(array_filter($depts, static fn (array $d): bool => (int) $d['id'] === $deptId));
        $this->assertCount(1, $found);
        $this->assertSame('Sanitation', $found[0]['name']);
        $this->assertSame('Sanitation Coord', $found[0]['coordinator_name']);

        $coordId = (int) $found[0]['coordinator_id'];
        $coordHash = (string) $this->pdo->query("SELECT password_hash FROM users WHERE id = {$coordId}")->fetchColumn();
        $this->assertTrue(password_verify('Sanit@123', $coordHash));
    }

    public function testFeedbackValidationRules(): void
    {
        $studentId = $this->adminService->createUser('s220445@rguktsklm.ac.in', 'Student 445', 'student', 'S220445');
        $otherStudentId = $this->adminService->createUser('s220446@rguktsklm.ac.in', 'Student 446', 'student', 'S220446');
        $deptId = (int) $this->pdo->query("SELECT id FROM departments WHERE name = 'Water'")->fetchColumn();

        $complaint = $this->complaintService->submitComplaint($studentId, $deptId, 'Filter', 'Needs cleaning.');
        $complaintId = (int) $complaint['id'];

        try {
            $this->feedbackService->submitFeedback($complaintId, $studentId, 6, 'Too high');
            $this->fail('Expected RuntimeException for invalid rating.');
        } catch (RuntimeException $e) {
            $this->assertSame('Rating must be between 1 and 5.', $e->getMessage());
        }

        try {
            $this->feedbackService->submitFeedback($complaintId, $otherStudentId, 5, 'Wrong student');
            $this->fail('Expected RuntimeException for wrong student.');
        } catch (RuntimeException $e) {
            $this->assertSame('Complaint not found or access denied.', $e->getMessage());
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Feedback can only be submitted after the complaint is resolved.');
        $this->feedbackService->submitFeedback($complaintId, $studentId, 5, 'Too early');
    }

    public function testAdminValidationGuardsRejectDuplicatesAndInvalidCoordinators(): void
    {
        $studentId = $this->adminService->createUser('s220447@rguktsklm.ac.in', 'Student 447', 'student', 'S220447');

        try {
            $this->adminService->createUser('s220447@rguktsklm.ac.in', 'Dup Email', 'student', 'S220448');
            $this->fail('Expected RuntimeException for duplicate email.');
        } catch (RuntimeException $e) {
            $this->assertSame('A user with this email already exists.', $e->getMessage());
        }

        try {
            $this->adminService->createUser('s220449@rguktsklm.ac.in', 'Dup Roll', 'student', 'S220447');
            $this->fail('Expected RuntimeException for duplicate roll number.');
        } catch (RuntimeException $e) {
            $this->assertSame('A student with this roll number already exists.', $e->getMessage());
        }

        try {
            $this->adminService->setUserPassword($studentId, 'Pass@123');
            $this->fail('Expected RuntimeException when setting password for student.');
        } catch (RuntimeException $e) {
            $this->assertSame('Students sign in with Google and do not use passwords.', $e->getMessage());
        }

        try {
            $this->adminService->createDepartment('Invalid Coord Dept', $studentId);
            $this->fail('Expected RuntimeException when assigning student as coordinator.');
        } catch (RuntimeException $e) {
            $this->assertSame('Selected coordinator is invalid or inactive.', $e->getMessage());
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('A department with this name already exists.');
        $this->adminService->createDepartment('Water');
    }

    public function testAdminCannotDeactivateSelfAndCannotRenameDepartmentToDuplicate(): void
    {
        $adminId = $this->adminService->createUser('admin.self@rguktsklm.ac.in', 'Self Admin', 'admin', null, 'Secret@123');
        $deptId = $this->adminService->createDepartment('Unique Dept Test');

        try {
            $this->adminService->setUserActive($adminId, false, $adminId);
            $this->fail('Expected RuntimeException for self-deactivation.');
        } catch (RuntimeException $e) {
            $this->assertSame('You cannot deactivate your own account.', $e->getMessage());
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('A department with this name already exists.');
        $this->adminService->updateDepartment($deptId, 'Water', null, true);
    }

    public function testPasswordAuthServiceAuthenticatesActiveStaffAndRejectsInactiveOrWrongPassword(): void
    {
        $staffId = $this->adminService->createUser('staff.prod@rguktsklm.ac.in', 'Prod Staff', 'management', null, 'ProdPass@123');
        $auth = new \App\Auth\PasswordAuthService($this->pdo);

        $logged = $auth->authenticate('staff.prod@rguktsklm.ac.in', 'ProdPass@123');
        $this->assertSame('management', $logged['role']);

        try {
            $auth->authenticate('staff.prod@rguktsklm.ac.in', 'WrongPass');
            $this->fail('Expected RuntimeException for wrong password.');
        } catch (RuntimeException $e) {
            $this->assertSame('Invalid email or password.', $e->getMessage());
        }

        $this->adminService->setUserActive($staffId, false);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Your account is inactive. Please contact IT Admin.');
        $auth->authenticate('staff.prod@rguktsklm.ac.in', 'ProdPass@123');
    }
}
