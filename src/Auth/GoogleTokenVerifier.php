<?php

declare(strict_types=1);

namespace App\Auth;

use App\Config\Env;
use RuntimeException;

class GoogleTokenVerifier
{
    /**
     * Verify a Google ID token and return its claims (email, name, email_verified).
     *
     * @return array{email: string, name: string, email_verified: bool}
     */
    public function verify(string $idToken): array
    {
        $idToken = trim($idToken);
        if ($idToken === '') {
            throw new RuntimeException('Missing Google ID token.');
        }

        $url = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($idToken);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false || $httpCode !== 200) {
            throw new RuntimeException('Failed to verify Google ID token.');
        }

        $payload = json_decode($response, true);
        if (!is_array($payload)) {
            throw new RuntimeException('Invalid Google token response.');
        }

        $clientId = Env::get('GOOGLE_CLIENT_ID', '');
        if ($clientId !== '' && ($payload['aud'] ?? '') !== $clientId) {
            throw new RuntimeException('Google token audience mismatch.');
        }

        $emailVerified = ($payload['email_verified'] ?? false) === true || ($payload['email_verified'] ?? '') === 'true';
        if (!$emailVerified) {
            throw new RuntimeException('Google email is not verified.');
        }

        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $allowedDomain = Env::get('ALLOWED_EMAIL_DOMAIN', 'rguktsklm.ac.in') ?? 'rguktsklm.ac.in';
        if (!Validator::isAllowedEmail($email, $allowedDomain)) {
            throw new RuntimeException('Only @' . $allowedDomain . ' accounts are allowed.');
        }

        return [
            'email' => $email,
            'name' => trim((string) ($payload['name'] ?? $email)),
            'email_verified' => true,
        ];
    }
}
