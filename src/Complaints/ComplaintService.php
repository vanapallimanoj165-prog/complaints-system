<?php

declare(strict_types=1);

namespace App\Complaints;

use App\Config\Env;
use App\Notifications\NotificationService;
use PDO;
use RuntimeException;

final class ComplaintService
{
    private readonly NotificationService $notifier;

    public const PRIORITIES = ['LOW', 'MEDIUM', 'HIGH', 'URGENT'];
    public const IMPACT_SCOPES = ['INDIVIDUAL', 'FLOOR_OR_CLASS', 'WHOLE_BLOCK'];
    public const URGENCIES = ['NORMAL', 'SOON', 'EMERGENCY'];
    public const HOSTEL_CAMPUSES = ['Boys Campus', 'Girls Campus 1', 'Girls Campus 2'];
    public const ACADEMIC_BLOCKS = [
        'Academic Block 1',
        'Academic Block 2',
        'Academic Block 3',
        'Academic Block 4',
        'Academic Block 5',
        'Academic Block 6',
        'Academic Block 7',
        'Academic Block 8',
    ];
    public const FLOORS = ['Ground Floor', '1st Floor', '2nd Floor', '3rd Floor', '4th Floor'];

    public function __construct(
        private readonly PDO $pdo,
        ?NotificationService $notifier = null
    ) {
        $this->notifier = $notifier ?? new NotificationService($pdo);
    }

    public static function calculatePriority(
        string $title,
        string $description,
        string $impactScope = 'INDIVIDUAL',
        string $urgency = 'NORMAL'
    ): string {
        $text = mb_strtolower($title . ' ' . $description);

        $urgentKeywords = ['fire', 'spark', 'short circuit', 'electric shock', 'shock', 'flood', 'burst', 'smoke', 'gas leak', 'collapse', 'medical'];
        foreach ($urgentKeywords as $kw) {
            if (str_contains($text, $kw)) {
                return 'URGENT';
            }
        }

        $score = match ($impactScope) {
            'WHOLE_BLOCK' => 2,
            'FLOOR_OR_CLASS' => 1,
            default => 0,
        };

        $score += match ($urgency) {
            'EMERGENCY' => 2,
            'SOON' => 1,
            default => 0,
        };

        $highKeywords = ['no water', 'water outage', 'power cut', 'no power', 'blackout', 'sewage', 'overflow', 'broken lock'];
        foreach ($highKeywords as $kw) {
            if (str_contains($text, $kw)) {
                $score = max($score, 2);
                break;
            }
        }

        return match (true) {
            $score >= 3 => 'URGENT',
            $score === 2 => 'HIGH',
            $score === 1 => 'MEDIUM',
            default => 'LOW',
        };
    }

    /**
     * List all active departments.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getActiveDepartments(): array
    {
        $stmt = $this->pdo->query('SELECT id, name, coordinator_id FROM departments WHERE is_active = 1 ORDER BY name ASC');
        return $stmt->fetchAll();
    }

    /**
     * Validate and format location details into a human-readable summary.
     *
     * @param array<string, mixed> $data
     */
    public static function formatLocation(?string $locationType, array $data): ?string
    {
        if ($locationType === null || trim($locationType) === '') {
            return null;
        }

        $type = strtoupper(trim($locationType));
        if ($type === 'HOSTEL') {
            $campus = trim((string) ($data['campus'] ?? ''));
            if (!in_array($campus, self::HOSTEL_CAMPUSES, true)) {
                throw new RuntimeException('Please select a valid hostel campus.');
            }
            $hostelName = trim((string) ($data['hostel_name'] ?? ''));
            if ($hostelName === '') {
                throw new RuntimeException('Hostel name is required.');
            }
            $floor = trim((string) ($data['floor_number'] ?? ''));
            if ($floor === '') {
                throw new RuntimeException('Floor number is required.');
            }
            $room = trim((string) ($data['room_number'] ?? ''));

            $parts = ["Hostel — {$campus}", $hostelName, $floor];
            if ($room !== '') {
                $parts[] = 'Room ' . preg_replace('/^room\s+/i', '', $room);
            }
            return mb_substr(implode(', ', $parts), 0, 255);
        }

        if ($type === 'ACADEMIC') {
            $block = trim((string) ($data['academic_block'] ?? ''));
            if ($block === '') {
                throw new RuntimeException('Academic block name is required.');
            }
            $floor = trim((string) ($data['floor_number'] ?? ''));
            if ($floor === '') {
                throw new RuntimeException('Floor number is required.');
            }
            $classroom = trim((string) ($data['classroom'] ?? ''));
            if ($classroom === '') {
                throw new RuntimeException('Classroom name or number is required.');
            }

            return mb_substr("Academic — {$block}, {$floor}, {$classroom}", 0, 255);
        }

        throw new RuntimeException('Invalid location type.');
    }

    /**
     * Submit a new complaint for a student, auto-assign to the department's primary coordinator,
     * and record the initial SUBMITTED history entry.
     *
     * @param array<string, mixed> $locationData
     * @return array<string, mixed>
     */
    public function submitComplaint(
        int $studentId,
        int $departmentId,
        string $title,
        string $description,
        string $impactScope = 'INDIVIDUAL',
        string $urgency = 'NORMAL',
        ?string $complaintImage = null,
        ?string $locationType = null,
        array $locationData = []
    ): array {
        $title = trim($title);
        $description = trim($description);

        if ($title === '' || mb_strlen($title) > 255) {
            throw new RuntimeException('Title is required and must be 255 characters or fewer.');
        }

        if ($description === '') {
            throw new RuntimeException('Description is required.');
        }

        if (!in_array($impactScope, self::IMPACT_SCOPES, true)) {
            $impactScope = 'INDIVIDUAL';
        }
        if (!in_array($urgency, self::URGENCIES, true)) {
            $urgency = 'NORMAL';
        }

        $priority = self::calculatePriority($title, $description, $impactScope, $urgency);
        $normalizedLocationType = ($locationType !== null && trim($locationType) !== '') ? strtoupper(trim($locationType)) : null;
        $locationSummary = self::formatLocation($normalizedLocationType, $locationData);

        $deptStmt = $this->pdo->prepare(
            'SELECT d.id, d.is_active, u.id AS active_coordinator_id
             FROM departments d
             LEFT JOIN users u ON u.id = d.coordinator_id AND u.is_active = 1
             WHERE d.id = :id LIMIT 1'
        );
        $deptStmt->execute(['id' => $departmentId]);
        $department = $deptStmt->fetch();

        if (!$department || (int) $department['is_active'] !== 1) {
            throw new RuntimeException('Selected department is invalid or inactive.');
        }

        $assignedTo = $department['active_coordinator_id'] !== null ? (int) $department['active_coordinator_id'] : null;
        $token = $this->generateUniqueToken();

        $ownTransaction = !$this->pdo->inTransaction();
        if ($ownTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            $insertStmt = $this->pdo->prepare(
                'INSERT INTO complaints (token, student_id, department_id, assigned_to, title, description, priority, impact_scope, urgency, location_type, location_summary, complaint_image, status)
                 VALUES (:token, :student_id, :department_id, :assigned_to, :title, :description, :priority, :impact_scope, :urgency, :location_type, :location_summary, :complaint_image, :status)'
            );
            $insertStmt->execute([
                'token' => $token,
                'student_id' => $studentId,
                'department_id' => $departmentId,
                'assigned_to' => $assignedTo,
                'title' => $title,
                'description' => $description,
                'priority' => $priority,
                'impact_scope' => $impactScope,
                'urgency' => $urgency,
                'location_type' => $normalizedLocationType,
                'location_summary' => $locationSummary,
                'complaint_image' => $complaintImage,
                'status' => 'SUBMITTED',
            ]);

            $complaintId = (int) $this->pdo->lastInsertId();

            $historyStmt = $this->pdo->prepare(
                'INSERT INTO complaint_history (complaint_id, changed_by, from_status, to_status, from_owner, to_owner, remarks)
                 VALUES (:complaint_id, :changed_by, NULL, :to_status, NULL, :to_owner, :remarks)'
            );
            $historyStmt->execute([
                'complaint_id' => $complaintId,
                'changed_by' => $studentId,
                'to_status' => 'SUBMITTED',
                'to_owner' => $assignedTo,
                'remarks' => 'Complaint submitted.',
            ]);

            if ($ownTransaction) {
                $this->pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($ownTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $created = $this->getStudentComplaintById($complaintId, $studentId)
            ?? throw new RuntimeException('Failed to load created complaint.');

        $appUrl = rtrim((string) (Env::get('APP_URL', 'http://localhost:8000') ?? 'http://localhost:8000'), '/');
        $locationText = (string) ($created['location_summary'] ?? '');

        $studentEmail = $this->getUserEmailById($studentId);
        if ($studentEmail !== null) {
            $email = NotificationService::buildComplaintEmail(
                'Complaint Submitted',
                'Your complaint has been received and logged.',
                [
                    'Token' => (string) $created['token'],
                    'Title' => (string) $created['title'],
                    'Department' => (string) $created['department_name'],
                    'Location' => $locationText,
                    'Priority' => (string) $created['priority'],
                    'Status' => 'SUBMITTED',
                ],
                "{$appUrl}/student/complaint-details.php?id={$complaintId}"
            );
            $this->notifier->send(
                $complaintId,
                $studentEmail,
                'COMPLAINT_SUBMITTED',
                "Complaint Submitted: {$created['token']}",
                $email['text'],
                $email['html']
            );
        }

        if ($assignedTo !== null) {
            $coordEmail = $this->getUserEmailById($assignedTo);
            if ($coordEmail !== null) {
                $email = NotificationService::buildComplaintEmail(
                    'New Complaint Assigned',
                    'A new student complaint has been assigned to your department.',
                    [
                        'Token' => (string) $created['token'],
                        'Title' => (string) $created['title'],
                        'Department' => (string) $created['department_name'],
                        'Location' => $locationText,
                        'Priority' => (string) $created['priority'],
                        'Status' => 'SUBMITTED',
                    ],
                    "{$appUrl}/coordinator/complaint-details.php?id={$complaintId}"
                );
                $this->notifier->send(
                    $complaintId,
                    $coordEmail,
                    'NEW_COMPLAINT_ASSIGNED',
                    "New Complaint Assigned: {$created['token']}",
                    $email['text'],
                    $email['html']
                );
            }
        }

        return $created;
    }

    /**
     * List all complaints submitted by a specific student.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getStudentComplaints(int $studentId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.id, c.token, c.title, c.priority, c.status, c.created_at, c.updated_at, c.resolved_at,
                    d.name AS department_name
             FROM complaints c
             INNER JOIN departments d ON d.id = c.department_id
             WHERE c.student_id = :student_id
             ORDER BY c.created_at DESC, c.id DESC'
        );
        $stmt->execute(['student_id' => $studentId]);
        return $stmt->fetchAll();
    }

    /**
     * Get a single complaint belonging to a student.
     *
     * @return array<string, mixed>|null
     */
    public function getStudentComplaintById(int $complaintId, int $studentId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.*, d.name AS department_name, u.name AS assigned_to_name
             FROM complaints c
             INNER JOIN departments d ON d.id = c.department_id
             LEFT JOIN users u ON u.id = c.assigned_to
             WHERE c.id = :id AND c.student_id = :student_id
             LIMIT 1'
        );
        $stmt->execute(['id' => $complaintId, 'student_id' => $studentId]);
        $complaint = $stmt->fetch();

        return $complaint ?: null;
    }

    /**
     * Get history timeline for a complaint.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getComplaintHistory(int $complaintId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT h.*, u.name AS changed_by_name, u.role AS changed_by_role
             FROM complaint_history h
             INNER JOIN users u ON u.id = h.changed_by
             WHERE h.complaint_id = :complaint_id
             ORDER BY h.created_at ASC, h.id ASC'
        );
        $stmt->execute(['complaint_id' => $complaintId]);
        return $stmt->fetchAll();
    }

    /**
     * List complaints assigned to a coordinator's department(s).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getCoordinatorComplaints(int $coordinatorId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT c.id, c.token, c.title, c.priority, c.status, c.created_at, c.updated_at,
                    d.name AS department_name, s.name AS student_name, s.roll_number AS student_roll_number
             FROM complaints c
             INNER JOIN departments d ON d.id = c.department_id
             INNER JOIN users s ON s.id = c.student_id
             WHERE d.coordinator_id = :coordinator_id OR c.assigned_to = :assigned_to
             ORDER BY FIELD(c.priority, 'URGENT', 'HIGH', 'MEDIUM', 'LOW') ASC, c.created_at DESC, c.id DESC"
        );
        $stmt->execute([
            'coordinator_id' => $coordinatorId,
            'assigned_to' => $coordinatorId,
        ]);
        return $stmt->fetchAll();
    }

    /**
     * Get a single complaint accessible to a coordinator.
     *
     * @return array<string, mixed>|null
     */
    public function getCoordinatorComplaintById(int $complaintId, int $coordinatorId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.*, d.name AS department_name, s.name AS student_name, s.roll_number AS student_roll_number,
                    u.name AS assigned_to_name
             FROM complaints c
             INNER JOIN departments d ON d.id = c.department_id
             INNER JOIN users s ON s.id = c.student_id
             LEFT JOIN users u ON u.id = c.assigned_to
             WHERE c.id = :id AND (d.coordinator_id = :coordinator_id OR c.assigned_to = :assigned_to)
             LIMIT 1'
        );
        $stmt->execute([
            'id' => $complaintId,
            'coordinator_id' => $coordinatorId,
            'assigned_to' => $coordinatorId,
        ]);
        $complaint = $stmt->fetch();

        return $complaint ?: null;
    }

    /**
     * Coordinator marks a complaint as IN_PROGRESS.
     */
    public function markInProgressByCoordinator(int $complaintId, int $coordinatorId, string $remarks = ''): void
    {
        $complaint = $this->getCoordinatorComplaintById($complaintId, $coordinatorId);
        if ($complaint === null) {
            throw new RuntimeException('Complaint not found or access denied.');
        }

        if (in_array($complaint['status'], ['RESOLVED', 'ESCALATED'], true)) {
            throw new RuntimeException('Cannot mark a resolved or escalated complaint as in progress.');
        }

        $this->transitionComplaint(
            $complaint,
            $coordinatorId,
            'IN_PROGRESS',
            $coordinatorId,
            trim($remarks) !== '' ? trim($remarks) : 'Marked as in progress.'
        );
    }

    /**
     * Coordinator resolves a complaint with mandatory resolution remarks.
     */
    public function resolveByCoordinator(
        int $complaintId,
        int $coordinatorId,
        string $remarks,
        ?string $resolutionImage = null
    ): void {
        $remarks = trim($remarks);
        if ($remarks === '') {
            throw new RuntimeException('Resolution remarks are required.');
        }

        $complaint = $this->getCoordinatorComplaintById($complaintId, $coordinatorId);
        if ($complaint === null) {
            throw new RuntimeException('Complaint not found or access denied.');
        }

        if ($complaint['status'] === 'RESOLVED') {
            throw new RuntimeException('Complaint is already resolved.');
        }

        if ($complaint['status'] === 'ESCALATED') {
            throw new RuntimeException('Cannot resolve an escalated complaint.');
        }

        $this->transitionComplaint($complaint, $coordinatorId, 'RESOLVED', $coordinatorId, $remarks, true, $resolutionImage);
    }

    /**
     * Coordinator escalates a complaint to College Management with a mandatory reason.
     */
    public function escalateByCoordinator(int $complaintId, int $coordinatorId, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new RuntimeException('Escalation reason is required.');
        }

        $complaint = $this->getCoordinatorComplaintById($complaintId, $coordinatorId);
        if ($complaint === null) {
            throw new RuntimeException('Complaint not found or access denied.');
        }

        if ($complaint['status'] === 'RESOLVED') {
            throw new RuntimeException('Cannot escalate a resolved complaint.');
        }

        if ($complaint['status'] === 'ESCALATED') {
            throw new RuntimeException('Complaint is already escalated.');
        }

        $mgmtStmt = $this->pdo->query("SELECT id FROM users WHERE role = 'management' AND is_active = 1 ORDER BY id ASC LIMIT 1");
        $mgmtId = $mgmtStmt->fetchColumn();
        $newOwner = $mgmtId !== false ? (int) $mgmtId : null;

        $this->transitionComplaint($complaint, $coordinatorId, 'ESCALATED', $newOwner, $reason);
    }

    /**
     * @param array<string, mixed> $complaint
     */
    private function transitionComplaint(
        array $complaint,
        int $changedBy,
        string $toStatus,
        ?int $toOwner,
        string $remarks,
        bool $markResolved = false,
        ?string $resolutionImage = null
    ): void {
        $ownTransaction = !$this->pdo->inTransaction();
        if ($ownTransaction) {
            $this->pdo->beginTransaction();
        }

        try {
            $lockStmt = $this->pdo->prepare('SELECT status, assigned_to FROM complaints WHERE id = :id FOR UPDATE');
            $lockStmt->execute(['id' => (int) $complaint['id']]);
            $locked = $lockStmt->fetch();
            if (!$locked || $locked['status'] !== $complaint['status']) {
                throw new RuntimeException('This complaint was updated by another user. Please refresh and try again.');
            }

            $sql = 'UPDATE complaints SET status = :status, assigned_to = :assigned_to'
                . ($markResolved ? ', resolved_at = CURRENT_TIMESTAMP' : '')
                . ($resolutionImage !== null ? ', resolution_image = :resolution_image' : '')
                . ' WHERE id = :id';
            $params = [
                'status' => $toStatus,
                'assigned_to' => $toOwner,
                'id' => (int) $complaint['id'],
            ];
            if ($resolutionImage !== null) {
                $params['resolution_image'] = $resolutionImage;
            }
            $updateStmt = $this->pdo->prepare($sql);
            $updateStmt->execute($params);

            $historyStmt = $this->pdo->prepare(
                'INSERT INTO complaint_history (complaint_id, changed_by, from_status, to_status, from_owner, to_owner, remarks)
                 VALUES (:complaint_id, :changed_by, :from_status, :to_status, :from_owner, :to_owner, :remarks)'
            );
            $historyStmt->execute([
                'complaint_id' => (int) $complaint['id'],
                'changed_by' => $changedBy,
                'from_status' => $complaint['status'],
                'to_status' => $toStatus,
                'from_owner' => $complaint['assigned_to'] !== null ? (int) $complaint['assigned_to'] : null,
                'to_owner' => $toOwner,
                'remarks' => $remarks,
            ]);

            if ($ownTransaction) {
                $this->pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($ownTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->notifyTransition($complaint, $toStatus, $toOwner, $remarks);
    }

    /**
     * @param array<string, mixed> $complaint
     */
    private function notifyTransition(array $complaint, string $toStatus, ?int $toOwner, string $remarks): void
    {
        $complaintId = (int) $complaint['id'];
        $token = (string) $complaint['token'];
        $title = (string) ($complaint['title'] ?? '');
        $department = (string) ($complaint['department_name'] ?? '');
        $appUrl = rtrim((string) (Env::get('APP_URL', 'http://localhost:8000') ?? 'http://localhost:8000'), '/');
        $studentEmail = $this->getUserEmailById((int) $complaint['student_id']);

        if ($toStatus === 'RESOLVED' && $studentEmail !== null) {
            $email = NotificationService::buildComplaintEmail(
                'Complaint Resolved',
                'Your complaint has been marked as resolved.',
                [
                    'Token' => $token,
                    'Title' => $title,
                    'Department' => $department,
                    'Status' => 'RESOLVED',
                    'Resolution Remarks' => $remarks,
                ],
                "{$appUrl}/student/complaint-details.php?id={$complaintId}",
                'View & Give Feedback'
            );
            $this->notifier->send(
                $complaintId,
                $studentEmail,
                'COMPLAINT_RESOLVED',
                "Complaint Resolved: {$token}",
                $email['text'],
                $email['html']
            );
            return;
        }

        if ($toStatus === 'ESCALATED' && $toOwner !== null) {
            $mgmtEmail = $this->getUserEmailById($toOwner);
            if ($mgmtEmail !== null) {
                $email = NotificationService::buildComplaintEmail(
                    'Complaint Escalated to Management',
                    'A department coordinator has escalated a complaint for management review.',
                    [
                        'Token' => $token,
                        'Title' => $title,
                        'Department' => $department,
                        'Status' => 'ESCALATED',
                        'Reason' => $remarks,
                    ],
                    "{$appUrl}/management/complaint-details.php?id={$complaintId}"
                );
                $this->notifier->send(
                    $complaintId,
                    $mgmtEmail,
                    'COMPLAINT_ESCALATED',
                    "Complaint Escalated: {$token}",
                    $email['text'],
                    $email['html']
                );
            }
        } elseif ($toStatus === 'RETURNED' && $toOwner !== null) {
            $coordEmail = $this->getUserEmailById($toOwner);
            if ($coordEmail !== null) {
                $email = NotificationService::buildComplaintEmail(
                    'Complaint Returned by Management',
                    'College Management has returned this complaint to your department.',
                    [
                        'Token' => $token,
                        'Title' => $title,
                        'Department' => $department,
                        'Status' => 'RETURNED',
                        'Reason' => $remarks,
                    ],
                    "{$appUrl}/coordinator/complaint-details.php?id={$complaintId}"
                );
                $this->notifier->send(
                    $complaintId,
                    $coordEmail,
                    'COMPLAINT_RETURNED',
                    "Complaint Returned: {$token}",
                    $email['text'],
                    $email['html']
                );
            }
        }

        if ($studentEmail !== null) {
            $email = NotificationService::buildComplaintEmail(
                'Complaint Status Updated',
                'There is an update on your complaint.',
                [
                    'Token' => $token,
                    'Title' => $title,
                    'Department' => $department,
                    'Status' => $toStatus,
                    'Remarks' => $remarks,
                ],
                "{$appUrl}/student/complaint-details.php?id={$complaintId}"
            );
            $this->notifier->send(
                $complaintId,
                $studentEmail,
                'COMPLAINT_STATUS_UPDATED',
                "Complaint Status Updated: {$token}",
                $email['text'],
                $email['html']
            );
        }
    }

    private function getUserEmailById(int $userId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT email FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]);
        $email = $stmt->fetchColumn();
        return $email !== false ? (string) $email : null;
    }

    /**
     * List all complaints for College Management, optionally filtered by status.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAllComplaints(?string $statusFilter = null): array
    {
        $sql = 'SELECT c.id, c.token, c.title, c.priority, c.status, c.created_at, c.updated_at,
                       d.name AS department_name, s.name AS student_name, s.roll_number AS student_roll_number,
                       u.name AS assigned_to_name
                FROM complaints c
                INNER JOIN departments d ON d.id = c.department_id
                INNER JOIN users s ON s.id = c.student_id
                LEFT JOIN users u ON u.id = c.assigned_to';

        $params = [];
        if ($statusFilter !== null && $statusFilter !== '') {
            $sql .= ' WHERE c.status = :status';
            $params['status'] = $statusFilter;
        }

        $sql .= " ORDER BY FIELD(c.priority, 'URGENT', 'HIGH', 'MEDIUM', 'LOW') ASC, c.created_at DESC, c.id DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * Get any complaint by ID (for College Management).
     *
     * @return array<string, mixed>|null
     */
    public function getComplaintById(int $complaintId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.*, d.name AS department_name, d.coordinator_id AS department_coordinator_id,
                    s.name AS student_name, s.roll_number AS student_roll_number,
                    u.name AS assigned_to_name
             FROM complaints c
             INNER JOIN departments d ON d.id = c.department_id
             INNER JOIN users s ON s.id = c.student_id
             LEFT JOIN users u ON u.id = c.assigned_to
             WHERE c.id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $complaintId]);
        $complaint = $stmt->fetch();

        return $complaint ?: null;
    }

    /**
     * College Management resolves a complaint with mandatory resolution remarks.
     */
    public function resolveByManagement(
        int $complaintId,
        int $managementId,
        string $remarks,
        ?string $resolutionImage = null
    ): void {
        $remarks = trim($remarks);
        if ($remarks === '') {
            throw new RuntimeException('Resolution remarks are required.');
        }

        $complaint = $this->getComplaintById($complaintId);
        if ($complaint === null) {
            throw new RuntimeException('Complaint not found.');
        }

        if ($complaint['status'] === 'RESOLVED') {
            throw new RuntimeException('Complaint is already resolved.');
        }

        $this->transitionComplaint($complaint, $managementId, 'RESOLVED', $managementId, $remarks, true, $resolutionImage);
    }

    /**
     * College Management returns a complaint to the department coordinator with a mandatory reason.
     */
    public function returnToCoordinatorByManagement(int $complaintId, int $managementId, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new RuntimeException('Return reason is required.');
        }

        $complaint = $this->getComplaintById($complaintId);
        if ($complaint === null) {
            throw new RuntimeException('Complaint not found.');
        }

        if ($complaint['status'] === 'RESOLVED') {
            throw new RuntimeException('Cannot return a resolved complaint.');
        }

        if ($complaint['status'] !== 'ESCALATED') {
            throw new RuntimeException('Only escalated complaints can be returned to the coordinator.');
        }

        $coordinatorId = $complaint['department_coordinator_id'] !== null
            ? (int) $complaint['department_coordinator_id']
            : null;

        $this->transitionComplaint($complaint, $managementId, 'RETURNED', $coordinatorId, $reason);
    }

    /**
     * Allow coordinator or management to adjust complaint priority and log it in history.
     */
    public function updatePriority(int $complaintId, int $actorId, string $newPriority, string $remarks = ''): void
    {
        $newPriority = strtoupper(trim($newPriority));
        if (!in_array($newPriority, self::PRIORITIES, true)) {
            throw new RuntimeException('Invalid priority level.');
        }

        $complaint = $this->getComplaintById($complaintId);
        if ($complaint === null) {
            throw new RuntimeException('Complaint not found.');
        }

        $oldPriority = (string) ($complaint['priority'] ?? 'MEDIUM');
        if ($oldPriority === $newPriority) {
            return;
        }

        $ownTransaction = !$this->pdo->inTransaction();
        if ($ownTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            $stmt = $this->pdo->prepare('UPDATE complaints SET priority = :priority WHERE id = :id');
            $stmt->execute(['priority' => $newPriority, 'id' => $complaintId]);

            $note = "Priority changed from {$oldPriority} to {$newPriority}."
                . (trim($remarks) !== '' ? ' ' . trim($remarks) : '');
            $historyStmt = $this->pdo->prepare(
                'INSERT INTO complaint_history (complaint_id, changed_by, from_status, to_status, from_owner, to_owner, remarks)
                 VALUES (:complaint_id, :changed_by, :from_status, :to_status, :from_owner, :to_owner, :remarks)'
            );
            $historyStmt->execute([
                'complaint_id' => $complaintId,
                'changed_by' => $actorId,
                'from_status' => $complaint['status'],
                'to_status' => $complaint['status'],
                'from_owner' => $complaint['assigned_to'] !== null ? (int) $complaint['assigned_to'] : null,
                'to_owner' => $complaint['assigned_to'] !== null ? (int) $complaint['assigned_to'] : null,
                'remarks' => $note,
            ]);

            if ($ownTransaction) {
                $this->pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($ownTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function generateUniqueToken(): string
    {
        for ($i = 0; $i < 5; $i++) {
            $token = 'CMP-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $stmt = $this->pdo->prepare('SELECT id FROM complaints WHERE token = :token LIMIT 1');
            $stmt->execute(['token' => $token]);
            if (!$stmt->fetch()) {
                return $token;
            }
        }

        throw new RuntimeException('Failed to generate unique complaint token.');
    }
}
