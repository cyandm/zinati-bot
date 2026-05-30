<?php

/**
 * Gregorian to Jalali (Shamsi) date formatting.
 */

class JalaliDate
{
    public static function format(?string $datetime, string $pattern = 'Y/m/d H:i', bool $persianDigits = true): string
    {
        if ($datetime === null || trim($datetime) === '') {
            return '—';
        }

        try {
            $date = new DateTime($datetime);
        } catch (Exception $e) {
            return $datetime;
        }

        [$jy, $jm, $jd] = self::toJalali(
            (int) $date->format('Y'),
            (int) $date->format('m'),
            (int) $date->format('d')
        );

        $map = [
            'Y' => str_pad((string) $jy, 4, '0', STR_PAD_LEFT),
            'm' => str_pad((string) $jm, 2, '0', STR_PAD_LEFT),
            'd' => str_pad((string) $jd, 2, '0', STR_PAD_LEFT),
            'H' => $date->format('H'),
            'i' => $date->format('i'),
            's' => $date->format('s'),
        ];

        $formatted = $pattern;
        foreach ($map as $token => $value) {
            $formatted = str_replace($token, $value, $formatted);
        }

        return $persianDigits ? self::toPersianDigits($formatted) : $formatted;
    }

    public static function today(string $pattern = 'Y-m-d', bool $persianDigits = false): string
    {
        return self::format(date('Y-m-d H:i:s'), $pattern, $persianDigits);
    }

    public static function toPersianDigits(string $value): string
    {
        return strtr($value, [
            '0' => '۰',
            '1' => '۱',
            '2' => '۲',
            '3' => '۳',
            '4' => '۴',
            '5' => '۵',
            '6' => '۶',
            '7' => '۷',
            '8' => '۸',
            '9' => '۹',
        ]);
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private static function toJalali(int $gy, int $gm, int $gd): array
    {
        $gDaysInMonth = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        $jy = $gy <= 1600 ? 0 : 979;
        $gy -= $gy <= 1600 ? 621 : 1600;
        $gy2 = $gm > 2 ? $gy + 1 : $gy;
        $days = (365 * $gy)
            + (int) (($gy2 + 3) / 4)
            - (int) (($gy2 + 99) / 100)
            + (int) (($gy2 + 399) / 400)
            - 80
            + $gd
            + $gDaysInMonth[$gm - 1];

        $jy += 33 * (int) ($days / 12053);
        $days %= 12053;
        $jy += 4 * (int) ($days / 1461);
        $days %= 1461;

        if ($days > 365) {
            $jy += (int) (($days - 1) / 365);
            $days = ($days - 1) % 365;
        }

        if ($days < 186) {
            $jm = 1 + (int) ($days / 31);
            $jd = 1 + ($days % 31);
        } else {
            $jm = 7 + (int) (($days - 186) / 30);
            $jd = 1 + (($days - 186) % 30);
        }

        return [$jy, $jm, $jd];
    }
}
