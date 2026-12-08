<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Complaints\ComplaintService;
use App\Config\Database;
use App\Notifications\NotificationService;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ComplaintServiceTest extends TestCase
{
    private PDO $pdo;
    private ComplaintService $service;

    protected function setUp(): void
    {
        Database::resetConnection();
        $this->pdo = Database::getConnection();
        $this->pdo->beginTransaction();
        $notifier = new NotificationService($this->pdo, static function (): void {
        });
        $this->service = new ComplaintService($this->pdo, $notifier);
    }

    protected function tearDown(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    public function testSubmitComplaintAssignsCoordinatorAndRecordsHistory(): void
    {
        $this->pdo->exec(
            "INSERT INTO users (email, name, role, roll_number, is_active) VALUES ('s220777@rguktsklm.ac.in', 'Student 777', 'student', 'S220777', 1)"
        );
        $studentId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec(
            "INSERT INTO users (email, name, role, is_active) VALUES ('coord.plumbing@rguktsklm.ac.in', 'Plumbing Coord', 'coordinator', 1)"
        );
        $coordId = (int) $this->pdo->lastInsertId();

        $deptStmt = $this->pdo->prepare("UPDATE departments SET coordinator_id = :coord WHERE name = 'Plumbing'");
        $deptStmt->execute(['coord' => $coordId]);

        $deptId = (int) $this->pdo->query("SELECT id FROM departments WHERE name = 'Plumbing'")->fetchColumn();

        $complaint = $this->service->submitComplaint($studentId, $deptId, 'Leaking pipe', 'Hostel B2 tap is leaking.');

        $this->assertStringStartsWith('CMP-', $complaint['token']);
        $this->assertSame('SUBMITTED', $complaint['status']);
        $this->assertSame($coordId, (int) $complaint['assigned_to']);

        $history = $this->service->getComplaintHistory((int) $complaint['id']);
        $this->assertCount(1, $history);
        $this->assertSame('SUBMITTED', $history[0]['to_status']);
    }

    public function testSubmitComplaintRejectsEmptyTitle(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Title is required');
        $this->service->submitComplaint(1, 1, '   ', 'Some description');
    }

    public function testCoordinatorCanMarkInProgressAndResolve(): void
    {
        $this->pdo->exec(
            "INSERT INTO users (email, name, role, roll_number, is_active) VALUES ('s220778@rguktsklm.ac.in', 'Student 778', 'student', 'S220778', 1)"
        );
        $studentId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec(
            "INSERT INTO users (email, name, role, is_active) VALUES ('coord.water@rguktsklm.ac.in', 'Water Coord', 'coordinator', 1)"
        );
        $coordId = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("UPDATE departments SET coordinator_id = :coord WHERE name = 'Water'")->execute(['coord' => $coordId]);
        $deptId = (int) $this->pdo->query("SELECT id FROM departments WHERE name = 'Water'")->fetchColumn();

        $complaint = $this->service->submitComplaint($studentId, $deptId, 'No water', 'Block A has no water.');
        $complaintId = (int) $complaint['id'];

        $this->service->markInProgressByCoordinator($complaintId, $coordId, 'Checking pump');
        $this->service->resolveByCoordinator($complaintId, $coordId, 'Pump repaired.');

        $updated = $this->service->getCoordinatorComplaintById($complaintId, $coordId);
        $this->assertSame('RESOLVED', $updated['status']);
        $this->assertNotNull($updated['resolved_at']);

        $history = $this->service->getComplaintHistory($complaintId);
        $this->assertCount(3, $history);
        $this->assertSame('IN_PROGRESS', $history[1]['to_status']);
        $this->assertSame('RESOLVED', $history[2]['to_status']);
    }

    public function testCoordinatorCanEscalateWithReason(): void
    {
        $this->pdo->exec(
            "INSERT INTO users (email, name, role, roll_number, is_active) VALUES ('s220779@rguktsklm.ac.in', 'Student 779', 'student', 'S220779', 1)"
        );
        $studentId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec(
            "INSERT INTO users (email, name, role, is_active) VALUES ('coord.elec@rguktsklm.ac.in', 'Elec Coord', 'coordinator', 1)"
        );
        $coordId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec(
            "INSERT INTO users (email, name, role, is_active) VALUES ('mgmt@rguktsklm.ac.in', 'Dean', 'management', 1)"
        );
        $mgmtId = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("UPDATE departments SET coordinator_id = :coord WHERE name = 'Electrical'")->execute(['coord' => $coordId]);
        $deptId = (int) $this->pdo->query("SELECT id FROM departments WHERE name = 'Electrical'")->fetchColumn();

        $complaint = $this->service->submitComplaint($studentId, $deptId, 'Transformer issue', 'Needs budget approval.');
        $complaintId = (int) $complaint['id'];

        $this->service->escalateByCoordinator($complaintId, $coordId, 'Requires management budget approval.');

        $row = $this->pdo->query("SELECT status, assigned_to FROM complaints WHERE id = {$complaintId}")->fetch();
        $this->assertSame('ESCALATED', $row['status']);
        $this->assertSame($mgmtId, (int) $row['assigned_to']);
    }

    public function testManagementCanReturnToCoordinatorAndResolve(): void
    {
        $this->pdo->exec(
            "INSERT INTO users (email, name, role, roll_number, is_active) VALUES ('s220780@rguktsklm.ac.in', 'Student 780', 'student', 'S220780', 1)"
        );
        $studentId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec(
            "INSERT INTO users (email, name, role, is_active) VALUES ('coord.acad@rguktsklm.ac.in', 'Acad Coord', 'coordinator', 1)"
        );
        $coordId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec(
            "INSERT INTO users (email, name, role, is_active) VALUES ('mgmt2@rguktsklm.ac.in', 'Director', 'management', 1)"
        );
        $mgmtId = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("UPDATE departments SET coordinator_id = :coord WHERE name = 'Academics'")->execute(['coord' => $coordId]);
        $deptId = (int) $this->pdo->query("SELECT id FROM departments WHERE name = 'Academics'")->fetchColumn();

        $complaint = $this->service->submitComplaint($studentId, $deptId, 'Lab equipment', 'Need new oscilloscopes.');
        $complaintId = (int) $complaint['id'];

        $this->service->escalateByCoordinator($complaintId, $coordId, 'Needs director approval.');
        $this->service->returnToCoordinatorByManagement($complaintId, $mgmtId, 'Please attach vendor quote.');

        $returned = $this->service->getComplaintById($complaintId);
        $this->assertSame('RETURNED', $returned['status']);
        $this->assertSame($coordId, (int) $returned['assigned_to']);

        $this->service->resolveByManagement($complaintId, $mgmtId, 'Approved and resolved.');
        $resolved = $this->service->getComplaintById($complaintId);
        $this->assertSame('RESOLVED', $resolved['status']);
        $this->assertNotNull($resolved['resolved_at']);
    }

    public function testSubmitComplaintRejectsInactiveDepartmentAndEmptyDescription(): void
    {
        $this->pdo->exec(
            "INSERT INTO users (email, name, role, roll_number, is_active) VALUES ('s220781@rguktsklm.ac.in', 'Student 781', 'student', 'S220781', 1)"
        );
        $studentId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO departments (name, is_active) VALUES ('Inactive Dept', 0)");
        $inactiveDeptId = (int) $this->pdo->lastInsertId();

        try {
            $this->service->submitComplaint($studentId, 1, 'Valid title', '   ');
            $this->fail('Expected RuntimeException for empty description.');
        } catch (RuntimeException $e) {
            $this->assertSame('Description is required.', $e->getMessage());
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Selected department is invalid or inactive.');
        $this->service->submitComplaint($studentId, $inactiveDeptId, 'Valid title', 'Valid description');
    }

    public function testCoordinatorCannotResolveOrReEscalateEscalatedComplaint(): void
    {
        $this->pdo->exec(
            "INSERT INTO users (email, name, role, roll_number, is_active) VALUES ('s220782@rguktsklm.ac.in', 'Student 782', 'student', 'S220782', 1)"
        );
        $studentId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec(
            "INSERT INTO users (email, name, role, is_active) VALUES ('coord.esc@rguktsklm.ac.in', 'Esc Coord', 'coordinator', 1)"
        );
        $coordId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec(
            "INSERT INTO users (email, name, role, is_active) VALUES ('mgmt.esc@rguktsklm.ac.in', 'Mgmt Esc', 'management', 1)"
        );
        $mgmtId = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("UPDATE departments SET coordinator_id = :coord WHERE name = 'Plumbing'")->execute(['coord' => $coordId]);
        $deptId = (int) $this->pdo->query("SELECT id FROM departments WHERE name = 'Plumbing'")->fetchColumn();

        $complaint = $this->service->submitComplaint($studentId, $deptId, 'Major leak', 'Pipe burst.');
        $complaintId = (int) $complaint['id'];

        try {
            $this->service->returnToCoordinatorByManagement($complaintId, $mgmtId, 'Not escalated yet');
            $this->fail('Expected RuntimeException when returning non-escalated complaint.');
        } catch (RuntimeException $e) {
            $this->assertSame('Only escalated complaints can be returned to the coordinator.', $e->getMessage());
        }

        $this->service->escalateByCoordinator($complaintId, $coordId, 'Needs management.');

        try {
            $this->service->escalateByCoordinator($complaintId, $coordId, 'Duplicate escalation');
            $this->fail('Expected RuntimeException for duplicate escalation.');
        } catch (RuntimeException $e) {
            $this->assertSame('Complaint is already escalated.', $e->getMessage());
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Cannot resolve an escalated complaint.');
        $this->service->resolveByCoordinator($complaintId, $coordId, 'Trying to bypass management');
    }

    public function testStudentIsolationAndStatusFiltering(): void
    {
        $this->pdo->exec(
            "INSERT INTO users (email, name, role, roll_number, is_active) VALUES ('s220783@rguktsklm.ac.in', 'Student A', 'student', 'S220783', 1)"
        );
        $studentA = (int) $this->pdo->lastInsertId();
        $this->pdo->exec(
            "INSERT INTO users (email, name, role, roll_number, is_active) VALUES ('s220784@rguktsklm.ac.in', 'Student B', 'student', 'S220784', 1)"
        );
        $studentB = (int) $this->pdo->lastInsertId();

        $deptId = (int) $this->pdo->query("SELECT id FROM departments WHERE name = 'Water'")->fetchColumn();
        $complaint = $this->service->submitComplaint($studentA, $deptId, 'Water cooler', 'Not cooling.');
        $complaintId = (int) $complaint['id'];

        $this->assertNull($this->service->getStudentComplaintById($complaintId, $studentB));
        $this->assertNotNull($this->service->getStudentComplaintById($complaintId, $studentA));
        $this->assertCount(1, $this->service->getStudentComplaints($studentA));

        $submitted = $this->service->getAllComplaints('SUBMITTED');
        $ids = array_map(static fn (array $r): int => (int) $r['id'], $submitted);
        $this->assertContains($complaintId, $ids);
    }

    public function testPriorityCalculationCriteria(): void
    {
        $this->assertSame('LOW', ComplaintService::calculatePriority('Loose chair', 'Chair screw loose.', 'INDIVIDUAL', 'NORMAL'));
        $this->assertSame('MEDIUM', ComplaintService::calculatePriority('Fan slow', 'Classroom fan is slow.', 'FLOOR_OR_CLASS', 'NORMAL'));
        $this->assertSame('HIGH', ComplaintService::calculatePriority('Corridor dark', 'Lights out on block.', 'WHOLE_BLOCK', 'NORMAL'));
        $this->assertSame('URGENT', ComplaintService::calculatePriority('Main gate broken', 'Gate not closing.', 'WHOLE_BLOCK', 'SOON'));
        $this->assertSame('URGENT', ComplaintService::calculatePriority('Switchboard spark', 'Seeing sparks near room.', 'INDIVIDUAL', 'NORMAL'));
        $this->assertSame('HIGH', ComplaintService::calculatePriority('No water', 'Tap dry since morning.', 'INDIVIDUAL', 'NORMAL'));
    }

    public function testComplaintsAreOrderedByPriorityAndStaffCanUpdatePriority(): void
    {
        $this->pdo->exec(
            "INSERT INTO users (email, name, role, roll_number, is_active) VALUES ('s220785@rguktsklm.ac.in', 'Student 785', 'student', 'S220785', 1)"
        );
        $studentId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec(
            "INSERT INTO users (email, name, role, is_active) VALUES ('coord.prio@rguktsklm.ac.in', 'Prio Coord', 'coordinator', 1)"
        );
        $coordId = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("UPDATE departments SET coordinator_id = :coord WHERE name = 'Electrical'")->execute(['coord' => $coordId]);
        $deptId = (int) $this->pdo->query("SELECT id FROM departments WHERE name = 'Electrical'")->fetchColumn();

        $low = $this->service->submitComplaint($studentId, $deptId, 'Dim bulb', 'Desk lamp dim.', 'INDIVIDUAL', 'NORMAL');
        $urgent = $this->service->submitComplaint($studentId, $deptId, 'Wire spark', 'Short circuit in corridor.', 'INDIVIDUAL', 'NORMAL');
        $high = $this->service->submitComplaint($studentId, $deptId, 'Block lights out', 'Whole block has no lights.', 'WHOLE_BLOCK', 'NORMAL');

        $this->assertSame('LOW', $low['priority']);
        $this->assertSame('URGENT', $urgent['priority']);
        $this->assertSame('HIGH', $high['priority']);

        $ordered = $this->service->getCoordinatorComplaints($coordId);
        $this->assertSame('URGENT', $ordered[0]['priority']);
        $this->assertSame('HIGH', $ordered[1]['priority']);
        $this->assertSame('LOW', $ordered[2]['priority']);

        $this->service->updatePriority((int) $low['id'], $coordId, 'HIGH', 'Affects study area.');
        $updated = $this->service->getComplaintById((int) $low['id']);
        $this->assertSame('HIGH', $updated['priority']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid priority level.');
        $this->service->updatePriority((int) $low['id'], $coordId, 'CRITICAL');
    }

    public function testComplaintAndResolutionImagesAreSaved(): void
    {
        $this->pdo->exec(
            "INSERT INTO users (email, name, role, roll_number, is_active) VALUES ('s220786@rguktsklm.ac.in', 'Student 786', 'student', 'S220786', 1)"
        );
        $studentId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec(
            "INSERT INTO users (email, name, role, is_active) VALUES ('coord.img@rguktsklm.ac.in', 'Img Coord', 'coordinator', 1)"
        );
        $coordId = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("UPDATE departments SET coordinator_id = :coord WHERE name = 'Plumbing'")->execute(['coord' => $coordId]);
        $deptId = (int) $this->pdo->query("SELECT id FROM departments WHERE name = 'Plumbing'")->fetchColumn();

        $complaint = $this->service->submitComplaint(
            $studentId,
            $deptId,
            'Broken tap',
            'Tap leaking.',
            'INDIVIDUAL',
            'NORMAL',
            '/uploads/complaints/before.png'
        );
        $this->assertSame('/uploads/complaints/before.png', $complaint['complaint_image']);
        $this->assertNull($complaint['resolution_image']);

        $this->service->resolveByCoordinator(
            (int) $complaint['id'],
            $coordId,
            'Replaced tap.',
            '/uploads/complaints/after.png'
        );

        $resolved = $this->service->getStudentComplaintById((int) $complaint['id'], $studentId);
        $this->assertSame('/uploads/complaints/before.png', $resolved['complaint_image']);
        $this->assertSame('/uploads/complaints/after.png', $resolved['resolution_image']);
    }

    public function testLocationFormattingAndPersistenceForHostelAndAcademic(): void
    {
        $hostelLoc = ComplaintService::formatLocation('HOSTEL', [
            'campus' => 'Girls Campus 1',
            'hostel_name' => 'Hostel G1',
            'floor_number' => '2nd Floor',
            'room_number' => '204',
        ]);
        $this->assertSame('Hostel — Girls Campus 1, Hostel G1, 2nd Floor, Room 204', $hostelLoc);

        $academicLoc = ComplaintService::formatLocation('ACADEMIC', [
            'academic_block' => 'CSE Block AB-2',
            'floor_number' => 'Floor 1',
            'classroom' => 'CSE Lab 2',
        ]);
        $this->assertSame('Academic — CSE Block AB-2, Floor 1, CSE Lab 2', $academicLoc);

        $this->pdo->exec(
            "INSERT INTO users (email, name, role, roll_number, is_active) VALUES ('s220787@rguktsklm.ac.in', 'Student 787', 'student', 'S220787', 1)"
        );
        $studentId = (int) $this->pdo->lastInsertId();
        $deptId = (int) $this->pdo->query("SELECT id FROM departments WHERE name = 'Electrical'")->fetchColumn();

        $complaint = $this->service->submitComplaint(
            $studentId,
            $deptId,
            'Projector fault',
            'Not turning on.',
            'FLOOR_OR_CLASS',
            'SOON',
            null,
            'ACADEMIC',
            [
                'academic_block' => 'Academic Block 3',
                'floor_number' => '3rd Floor',
                'classroom' => 'CR-301',
            ]
        );
        $this->assertSame('ACADEMIC', $complaint['location_type']);
        $this->assertSame('Academic — Academic Block 3, 3rd Floor, CR-301', $complaint['location_summary']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Please select a valid hostel campus.');
        ComplaintService::formatLocation('HOSTEL', ['campus' => 'Invalid Campus']);
    }
}
