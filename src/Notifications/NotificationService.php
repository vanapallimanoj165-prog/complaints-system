<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Config\Env;
use PDO;
use PHPMailer\PHPMailer\PHPMailer;
use Throwable;

class NotificationService
{
    /** @var callable|null */
    private $transport;

    public function __construct(
        private readonly PDO $pdo,
        ?callable $transport = null
    ) {
        $this->transport = $transport;
    }

    public function send(int $complaintId, string $recipientEmail, string $eventType, string $subject, string $body): void
    {
        $recipientEmail = trim($recipientEmail);
        if ($recipientEmail === '') {
            return;
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO notifications (complaint_id, recipient_email, event_type, subject, status)
             VALUES (:complaint_id, :recipient_email, :event_type, :subject, :status)'
        );
        $stmt->execute([
            'complaint_id' => $complaintId,
            'recipient_email' => $recipientEmail,
            'event_type' => $eventType,
            'subject' => $subject,
            'status' => 'PENDING',
        ]);
        $notificationId = (int) $this->pdo->lastInsertId();

        try {
            if ($this->transport !== null) {
                ($this->transport)($recipientEmail, $subject, $body);
            } else {
                $this->sendViaSmtp($recipientEmail, $subject, $body);
            }

            $update = $this->pdo->prepare(
                "UPDATE notifications SET status = 'SENT', sent_at = CURRENT_TIMESTAMP WHERE id = :id"
            );
            $update->execute(['id' => $notificationId]);
        } catch (Throwable $e) {
            error_log(sprintf('Notification #%d failed for %s: %s', $notificationId, $recipientEmail, $e->getMessage()));
            $update = $this->pdo->prepare(
                "UPDATE notifications SET status = 'FAILED', error_message = :error WHERE id = :id"
            );
            $update->execute([
                'error' => $e->getMessage(),
                'id' => $notificationId,
            ]);
        }
    }

    private function sendViaSmtp(string $recipientEmail, string $subject, string $body): void
    {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Timeout = 5;
        $mail->Timelimit = 5;
        $mail->Host = Env::get('MAIL_HOST', '127.0.0.1') ?? '127.0.0.1';
        $mail->Port = (int) (Env::get('MAIL_PORT', '587') ?? '587');

        $username = Env::get('MAIL_USERNAME', '');
        $password = Env::get('MAIL_PASSWORD', '');
        if ($username !== '' && $username !== null) {
            $mail->SMTPAuth = true;
            $mail->Username = $username;
            $mail->Password = (string) $password;
        }

        $encryption = Env::get('MAIL_ENCRYPTION', '');
        if ($encryption === 'tls') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        } elseif ($encryption === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        }

        $fromAddress = Env::get('MAIL_FROM_ADDRESS', 'noreply@rguktsklm.ac.in') ?? 'noreply@rguktsklm.ac.in';
        $fromName = Env::get('MAIL_FROM_NAME', 'RGUKT SKLM Complaints') ?? 'RGUKT SKLM Complaints';

        $mail->setFrom($fromAddress, $fromName);
        $mail->addAddress($recipientEmail);
        $mail->Subject = $subject;
        $mail->Body = $body;

        $mail->send();
    }
}
