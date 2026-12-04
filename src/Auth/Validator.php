<?php

declare(strict_types=1);

namespace App\Auth;

final class Validator
{
    /**
     * Check that the email is valid and belongs to the allowed university domain.
     */
    public static function isAllowedEmail(string $email, string $allowedDomain = 'rguktsklm.ac.in'): bool
    {
        $email = trim(strtolower($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $parts = explode('@', $email);
        if (count($parts) !== 2) {
            return false;
        }

        return $parts[1] === strtolower(trim($allowedDomain));
    }

    /**
     * Check if an email qualifies for default student access (starts with 's' on the allowed domain).
     */
    public static function isDefaultStudentEmail(string $email, string $allowedDomain = 'rguktsklm.ac.in'): bool
    {
        if (!self::isAllowedEmail($email, $allowedDomain)) {
            return false;
        }

        $localPart = explode('@', trim(strtolower($email)))[0];

        return str_starts_with($localPart, 's');
    }

    /**
     * Validate student roll number format: SXXYYYY (e.g., S220001).
     */
    public static function isValidRollNumber(string $rollNumber): bool
    {
        return preg_match('/^S\d{2}\d{4}$/', strtoupper(trim($rollNumber))) === 1;
    }

    public static function normalizeRollNumber(string $rollNumber): string
    {
        return strtoupper(trim($rollNumber));
    }
}
