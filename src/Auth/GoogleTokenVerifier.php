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

        $clientId = trim((string) Env::get('GOOGLE_CLIENT_ID', ''));
        if ($clientId === '' || $clientId === 'your-google-client-id.apps.googleusercontent.com') {
            throw new RuntimeException('Google Sign-In is not configured. Please contact IT Admin.');
        }

        $url = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($idToken);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
        ]);

        $response = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false || $httpCode !== 200) {
            error_log(sprintf('Google token verification failed (HTTP %d): %s', (int) $httpCode, $curlError ?: 'non-200 response'));
            throw new RuntimeException('Failed to verify Google ID token.');
        }

        $payload = json_decode($response, true);
        if (!is_array($payload)) {
            throw new RuntimeException('Invalid Google token response.');
        }

        if (($payload['aud'] ?? '') !== $clientId) {
            throw new RuntimeException('Google token audience mismatch.');
        }

        $issuer = (string) ($payload['iss'] ?? '');
        if (!in_array($issuer, ['accounts.google.com', 'https://accounts.google.com'], true)) {
            throw new RuntimeException('Google token issuer mismatch.');
        }

        $exp = (int) ($payload['exp'] ?? 0);
        if ($exp <= time()) {
            throw new RuntimeException('Google ID token has expired. Please sign in again.');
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
