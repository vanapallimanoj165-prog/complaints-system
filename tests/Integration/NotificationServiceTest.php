<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Complaints\ComplaintService;
use App\Config\Database;
use App\Notifications\NotificationService;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class NotificationServiceTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        Database::resetConnection();
        $this->pdo = Database::getConnection();
        $this->pdo->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    public function testAllSixNotificationEventsAreRecordedAsSent(): void
    {
        $sent = [];
        $notifier = new NotificationService($this->pdo, function (string $to, string $subject, string $body) use (&$sent): void {
            $sent[] = [$to, $subject];
        });
        $service = new ComplaintService($this->pdo, $notifier);

        $this->pdo->exec(
            "INSERT INTO users (email, name, role, roll_number, is_active) VALUES ('s220555@rguktsklm.ac.in', 'Student 555', 'student', 'S220555', 1)"
        );
        $studentId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec(
            "INSERT INTO users (email, name, role, is_active) VALUES ('coord.welfare@rguktsklm.ac.in', 'Welfare Coord', 'coordinator', 1)"
        );
        $coordId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec(
            "INSERT INTO users (email, name, role, is_active) VALUES ('mgmt.notify@rguktsklm.ac.in', 'Mgmt Notify', 'management', 1)"
        );
        $mgmtId = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("UPDATE departments SET coordinator_id = :coord WHERE name = 'Student Welfare'")->execute(['coord' => $coordId]);
        $deptId = (int) $this->pdo->query("SELECT id FROM departments WHERE name = 'Student Welfare'")->fetchColumn();

        $complaint = $service->submitComplaint($studentId, $deptId, 'Mess food', 'Quality issue.');
        $complaintId = (int) $complaint['id'];

        $service->markInProgressByCoordinator($complaintId, $coordId, 'Inspecting');
        $service->escalateByCoordinator($complaintId, $coordId, 'Needs management review');
        $service->returnToCoordinatorByManagement($complaintId, $mgmtId, 'Please follow up');
        $service->resolveByCoordinator($complaintId, $coordId, 'Resolved with vendor');

        $rows = $this->pdo->query("SELECT event_type, status FROM notifications WHERE complaint_id = {$complaintId} ORDER BY id ASC")->fetchAll();
        $events = array_column($rows, 'event_type');

        $this->assertContains('COMPLAINT_SUBMITTED', $events);
        $this->assertContains('NEW_COMPLAINT_ASSIGNED', $events);
        $this->assertContains('COMPLAINT_STATUS_UPDATED', $events);
        $this->assertContains('COMPLAINT_ESCALATED', $events);
        $this->assertContains('COMPLAINT_RETURNED', $events);
        $this->assertContains('COMPLAINT_RESOLVED', $events);
        $this->assertCount(count($rows), $sent);
    }

    public function testFailedTransportRecordsFailedStatusWithoutCrashing(): void
    {
        $notifier = new NotificationService($this->pdo, function (): void {
            throw new RuntimeException('SMTP connection refused');
        });
        $service = new ComplaintService($this->pdo, $notifier);

        $this->pdo->exec(
            "INSERT INTO users (email, name, role, roll_number, is_active) VALUES ('s220556@rguktsklm.ac.in', 'Student 556', 'student', 'S220556', 1)"
        );
        $studentId = (int) $this->pdo->lastInsertId();
        $deptId = (int) $this->pdo->query("SELECT id FROM departments WHERE name = 'Plumbing'")->fetchColumn();

        $complaint = $service->submitComplaint($studentId, $deptId, 'Sink', 'Clogged sink.');
        $row = $this->pdo->query("SELECT status, error_message FROM notifications WHERE complaint_id = {$complaint['id']} LIMIT 1")->fetch();

        $this->assertSame('FAILED', $row['status']);
        $this->assertSame('SMTP connection refused', $row['error_message']);
    }

    public function testEmptyRecipientEmailIsIgnored(): void
    {
        $called = false;
        $notifier = new NotificationService($this->pdo, function () use (&$called): void {
            $called = true;
        });

        $beforeCount = (int) $this->pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn();
        $notifier->send(1, '   ', 'COMPLAINT_SUBMITTED', 'Subject', 'Body');
        $afterCount = (int) $this->pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn();

        $this->assertFalse($called);
        $this->assertSame($beforeCount, $afterCount);
    }

    public function testBuildComplaintEmailRendersHtmlAndTextWithEscaping(): void
    {
        $email = NotificationService::buildComplaintEmail(
            'Complaint Submitted',
            'Your complaint was logged.',
            [
                'Token' => 'CMP-20261207-ABC123',
                'Title' => '<script>alert(1)</script>',
                'Department' => 'Electrical',
            ],
            'http://localhost:8000/student/complaint-details.php?id=10'
        );

        $this->assertStringContainsString('CMP-20261207-ABC123', $email['text']);
        $this->assertStringContainsString('http://localhost:8000/student/complaint-details.php?id=10', $email['text']);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $email['html']);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $email['html']);
        $this->assertStringContainsString('View Complaint', $email['html']);
    }

    public function testRetryFailedNotificationSucceedsAndClearsError(): void
    {
        $shouldFail = true;
        $notifier = new NotificationService($this->pdo, function () use (&$shouldFail): void {
            if ($shouldFail) {
                throw new RuntimeException('Temporary SMTP failure');
            }
        });
        $service = new ComplaintService($this->pdo, $notifier);

        $this->pdo->exec(
            "INSERT INTO users (email, name, role, roll_number, is_active) VALUES ('s220557@rguktsklm.ac.in', 'Student 557', 'student', 'S220557', 1)"
        );
        $studentId = (int) $this->pdo->lastInsertId();
        $deptId = (int) $this->pdo->query("SELECT id FROM departments WHERE name = 'Plumbing'")->fetchColumn();

        $complaint = $service->submitComplaint($studentId, $deptId, 'Tap broken', 'Needs replacement.');
        $row = $this->pdo->query("SELECT id, status FROM notifications WHERE complaint_id = {$complaint['id']} LIMIT 1")->fetch();
        $this->assertSame('FAILED', $row['status']);

        $shouldFail = false;
        $retried = $notifier->retry((int) $row['id']);
        $this->assertTrue($retried);

        $updated = $this->pdo->query("SELECT status, error_message, sent_at FROM notifications WHERE id = {$row['id']}")->fetch();
        $this->assertSame('SENT', $updated['status']);
        $this->assertNull($updated['error_message']);
        $this->assertNotNull($updated['sent_at']);
    }
}
