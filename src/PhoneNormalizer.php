<?php

/**
 * Normalize Iranian mobile numbers to 09xxxxxxxxx format.
 */

class PhoneNormalizer
{
    public static function normalizeIran(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $phone = preg_replace('/[\s\-\(\)]+/', '', trim($phone));
        $phone = ltrim($phone, '+');

        if ($phone === '') {
            return null;
        }

        if (strpos($phone, '00') === 0) {
            $phone = substr($phone, 2);
        }

        // 989302365110 → 09302365110
        if (preg_match('/^98(9\d{9})$/', $phone, $matches)) {
            return '0' . $matches[1];
        }

        // 9302365110 → 09302365110
        if (preg_match('/^9\d{9}$/', $phone)) {
            return '0' . $phone;
        }

        // 09302365110
        if (preg_match('/^09\d{9}$/', $phone)) {
            return $phone;
        }

        return $phone;
    }

    public static function isValidIranMobile(?string $phone): bool
    {
        return $phone !== null && preg_match('/^09\d{9}$/', $phone) === 1;
    }
}
