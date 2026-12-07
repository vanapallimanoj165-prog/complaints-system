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

    public function send(
        int $complaintId,
        string $recipientEmail,
        string $eventType,
        string $subject,
        string $body,
        ?string $htmlBody = null
    ): void {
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

        $this->deliverAndRecord($notificationId, $recipientEmail, $subject, $body, $htmlBody);
    }

    public function retry(int $notificationId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT n.id, n.complaint_id, n.recipient_email, n.event_type, n.subject, n.status,
                    c.token, c.title, c.status AS complaint_status, d.name AS department_name
             FROM notifications n
             INNER JOIN complaints c ON c.id = n.complaint_id
             INNER JOIN departments d ON d.id = c.department_id
             WHERE n.id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $notificationId]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new \RuntimeException('Notification not found.');
        }

        $appUrl = rtrim((string) (Env::get('APP_URL', 'http://localhost:8000') ?? 'http://localhost:8000'), '/');
        $emailData = self::buildComplaintEmail(
            (string) $row['subject'],
            'This is a retried notification for your complaint.',
            [
                'Token' => (string) $row['token'],
                'Title' => (string) $row['title'],
                'Department' => (string) $row['department_name'],
                'Status' => (string) $row['complaint_status'],
            ],
            $appUrl . '/login.php',
            'Open Portal'
        );

        return $this->deliverAndRecord(
            (int) $row['id'],
            (string) $row['recipient_email'],
            (string) $row['subject'],
            $emailData['text'],
            $emailData['html']
        );
    }

    /**
     * Build both plain-text and HTML email bodies for complaint notifications.
     *
     * @param array<string, string> $details
     * @return array{text: string, html: string}
     */
    public static function buildComplaintEmail(
        string $heading,
        string $intro,
        array $details,
        ?string $actionUrl = null,
        string $actionLabel = 'View Complaint'
    ): array {
        $textLines = [$heading, '', $intro, ''];
        $rowsHtml = '';

        foreach ($details as $label => $value) {
            if (trim($value) === '') {
                continue;
            }
            $textLines[] = "{$label}: {$value}";
            $rowsHtml .= sprintf(
                '<tr><td style="padding:6px 12px 6px 0;color:#6c757d;font-size:14px;vertical-align:top;">%s</td><td style="padding:6px 0;color:#212529;font-size:14px;font-weight:600;">%s</td></tr>',
                htmlspecialchars($label, ENT_QUOTES, 'UTF-8'),
                nl2br(htmlspecialchars($value, ENT_QUOTES, 'UTF-8'))
            );
        }

        $buttonHtml = '';
        if ($actionUrl !== null && trim($actionUrl) !== '') {
            $textLines[] = '';
            $textLines[] = "{$actionLabel}: {$actionUrl}";
            $safeUrl = htmlspecialchars($actionUrl, ENT_QUOTES, 'UTF-8');
            $safeLabel = htmlspecialchars($actionLabel, ENT_QUOTES, 'UTF-8');
            $buttonHtml = "<div style=\"margin-top:20px;\"><a href=\"{$safeUrl}\" style=\"display:inline-block;background:#0d6efd;color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:6px;font-size:14px;font-weight:600;\">{$safeLabel}</a></div>";
        }

        $safeHeading = htmlspecialchars($heading, ENT_QUOTES, 'UTF-8');
        $safeIntro = htmlspecialchars($intro, ENT_QUOTES, 'UTF-8');

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<body style="margin:0;padding:24px;background:#f8f9fa;font-family:Arial,Helvetica,sans-serif;">
  <div style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #dee2e6;border-radius:8px;overflow:hidden;">
    <div style="background:#212529;color:#ffffff;padding:16px 24px;font-size:16px;font-weight:bold;">
      RGUKT SKLM — University Complaints System
    </div>
    <div style="padding:24px;">
      <h2 style="margin:0 0 8px 0;color:#212529;font-size:18px;">{$safeHeading}</h2>
      <p style="margin:0 0 16px 0;color:#495057;font-size:14px;line-height:1.5;">{$safeIntro}</p>
      <table style="width:100%;border-collapse:collapse;">{$rowsHtml}</table>
      {$buttonHtml}
    </div>
    <div style="background:#f8f9fa;padding:12px 24px;color:#6c757d;font-size:12px;border-top:1px solid #dee2e6;">
      This is an automated notification from the University Complaints System.
    </div>
  </div>
</body>
</html>
HTML;

        return [
            'text' => implode("\n", $textLines),
            'html' => $html,
        ];
    }

    private function deliverAndRecord(
        int $notificationId,
        string $recipientEmail,
        string $subject,
        string $body,
        ?string $htmlBody = null
    ): bool {
        try {
            if ($this->transport !== null) {
                ($this->transport)($recipientEmail, $subject, $body, $htmlBody);
            } else {
                $this->sendViaSmtp($recipientEmail, $subject, $body, $htmlBody);
            }

            $update = $this->pdo->prepare(
                "UPDATE notifications SET status = 'SENT', error_message = NULL, sent_at = CURRENT_TIMESTAMP WHERE id = :id"
            );
            $update->execute(['id' => $notificationId]);
            return true;
        } catch (Throwable $e) {
            error_log(sprintf('Notification #%d failed for %s: %s', $notificationId, $recipientEmail, $e->getMessage()));
            $update = $this->pdo->prepare(
                "UPDATE notifications SET status = 'FAILED', error_message = :error WHERE id = :id"
            );
            $update->execute([
                'error' => $e->getMessage(),
                'id' => $notificationId,
            ]);
            return false;
        }
    }

    private function sendViaSmtp(string $recipientEmail, string $subject, string $body, ?string $htmlBody = null): void
    {
        $mail = new PHPMailer(true);
        $mail->CharSet = 'UTF-8';
        $mail->isSMTP();
        $mail->Timeout = 5;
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
        if ($htmlBody !== null && trim($htmlBody) !== '') {
            $mail->isHTML(true);
            $mail->Body = $htmlBody;
            $mail->AltBody = $body;
        } else {
            $mail->Body = $body;
        }

        $mail->send();
    }
}
