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
}
