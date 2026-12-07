<?php

declare(strict_types=1);

namespace App\Feedback;

use PDO;
use RuntimeException;

final class FeedbackService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Submit feedback for a resolved complaint (1-5 rating, optional comment, once per complaint).
     */
    public function submitFeedback(int $complaintId, int $studentId, int $rating, string $comment = ''): void
    {
        if ($rating < 1 || $rating > 5) {
            throw new RuntimeException('Rating must be between 1 and 5.');
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, student_id, status FROM complaints WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $complaintId]);
        $complaint = $stmt->fetch();

        if (!$complaint || (int) $complaint['student_id'] !== $studentId) {
            throw new RuntimeException('Complaint not found or access denied.');
        }

        if ($complaint['status'] !== 'RESOLVED') {
            throw new RuntimeException('Feedback can only be submitted after the complaint is resolved.');
        }

        if ($this->getFeedbackByComplaintId($complaintId) !== null) {
            throw new RuntimeException('Feedback has already been submitted for this complaint.');
        }

        try {
            $insert = $this->pdo->prepare(
                'INSERT INTO feedback (complaint_id, student_id, rating, comment)
                 VALUES (:complaint_id, :student_id, :rating, :comment)'
            );
            $insert->execute([
                'complaint_id' => $complaintId,
                'student_id' => $studentId,
                'rating' => $rating,
                'comment' => trim($comment) !== '' ? trim($comment) : null,
            ]);
        } catch (\PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                throw new RuntimeException('Feedback has already been submitted for this complaint.');
            }
            throw $e;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getFeedbackByComplaintId(int $complaintId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT f.*, u.name AS student_name
             FROM feedback f
             INNER JOIN users u ON u.id = f.student_id
             WHERE f.complaint_id = :complaint_id
             LIMIT 1'
        );
        $stmt->execute(['complaint_id' => $complaintId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }
}
