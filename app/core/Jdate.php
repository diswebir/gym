<?php
declare(strict_types=1);

/**
 * Minimal Jalali (Shamsi) <-> Gregorian conversion, no dependencies.
 * Arithmetic algorithm (33-year cycle), valid for the practical range 1300-1500 SH.
 */
final class Jdate
{
    public const MONTHS = [
        1 => 'فروردین', 2 => 'اردیبهشت', 3 => 'خرداد', 4 => 'تیر', 5 => 'مرداد', 6 => 'شهریور',
        7 => 'مهر', 8 => 'آبان', 9 => 'آذر', 10 => 'دی', 11 => 'بهمن', 12 => 'اسفند',
    ];

    /** @return int[] [jy, jm, jd] */
    public static function toJalali(int $gy, int $gm, int $gd): array
    {
        $gdm = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
        $days = 355666 + (365 * $gy) + intdiv($gy2 + 3, 4) - intdiv($gy2 + 99, 100)
            + intdiv($gy2 + 399, 400) + $gd + $gdm[$gm - 1];
        $jy = -1595 + (33 * intdiv($days, 12053));
        $days %= 12053;
        $jy += 4 * intdiv($days, 1461);
        $days %= 1461;
        if ($days > 365) {
            $jy += intdiv($days - 1, 365);
            $days = ($days - 1) % 365;
        }
        if ($days < 186) {
            $jm = 1 + intdiv($days, 31);
            $jd = 1 + ($days % 31);
        } else {
            $jm = 7 + intdiv($days - 186, 30);
            $jd = 1 + (($days - 186) % 30);
        }
        return [$jy, $jm, $jd];
    }

    /** @return int[] [gy, gm, gd] */
    public static function toGregorian(int $jy, int $jm, int $jd): array
    {
        $jy += 1595;
        $days = -355668 + (365 * $jy) + (intdiv($jy, 33) * 8) + intdiv(($jy % 33) + 3, 4) + $jd
            + (($jm < 7) ? ($jm - 1) * 31 : (($jm - 7) * 30) + 186);
        $gy = 400 * intdiv($days, 146097);
        $days %= 146097;
        if ($days > 36524) {
            $days--;
            $gy += 100 * intdiv($days, 36524);
            $days %= 36524;
            if ($days >= 365) {
                $days++;
            }
        }
        $gy += 4 * intdiv($days, 1461);
        $days %= 1461;
        if ($days > 365) {
            $gy += intdiv($days - 1, 365);
            $days = ($days - 1) % 365;
        }
        $gd = $days + 1;
        $leap = (($gy % 4 === 0) && ($gy % 100 !== 0)) || ($gy % 400 === 0);
        $sal = [0, 31, $leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
        $gm = 0;
        for (; $gm < 13 && $gd > $sal[$gm]; $gm++) {
            $gd -= $sal[$gm];
        }
        return [$gy, $gm, $gd];
    }

    /** Gregorian 'Y-m-d' (or datetime) -> 'YYYY/MM/DD' Jalali (Latin digits). */
    public static function fromSql(?string $sqlDate): string
    {
        if ($sqlDate === null || $sqlDate === '' || strpos($sqlDate, '0000-00-00') === 0) {
            return '';
        }
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $sqlDate, $m)) {
            return '';
        }
        [$jy, $jm, $jd] = self::toJalali((int)$m[1], (int)$m[2], (int)$m[3]);
        return sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
    }

    /** Long form, e.g. "۱۰ دی ۱۴۰۵" is produced by the view helper; this returns Latin digits. */
    public static function longFromSql(?string $sqlDate): string
    {
        $j = self::fromSql($sqlDate);
        if ($j === '') {
            return '';
        }
        [$y, $m, $d] = array_map('intval', explode('/', $j));
        return $d . ' ' . self::MONTHS[$m] . ' ' . $y;
    }

    /**
     * Parse user Jalali input ("1405/10/10", "۱۴۰۵-۱۰-۱۰") into Gregorian 'Y-m-d'.
     * Returns null when the input is not a real Jalali date.
     */
    public static function toSql(string $input): ?string
    {
        $s = to_latin_digits(trim($input));
        if (!preg_match('/^(\d{4})[\/\-.](\d{1,2})[\/\-.](\d{1,2})$/', $s, $m)) {
            return null;
        }
        $jy = (int)$m[1];
        $jm = (int)$m[2];
        $jd = (int)$m[3];
        if ($jy < 1300 || $jy > 1500 || $jm < 1 || $jm > 12 || $jd < 1 || $jd > 31) {
            return null;
        }
        [$gy, $gm, $gd] = self::toGregorian($jy, $jm, $jd);
        // Round-trip check rejects e.g. 1404/07/31 or Esfand 30 in a non-leap year.
        if (self::toJalali($gy, $gm, $gd) !== [$jy, $jm, $jd]) {
            return null;
        }
        return sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
    }

    public static function today(): string
    {
        return self::fromSql(date('Y-m-d'));
    }

    /** Persian weekday index for a Gregorian date: 0=Saturday ... 6=Friday. */
    public static function weekdayIndex(string $sqlDate): int
    {
        $w = (int)date('w', strtotime($sqlDate)); // 0=Sunday
        return ($w + 1) % 7;
    }

    public static function isLeap(int $jy): bool
    {
        return self::toSql(sprintf('%04d/12/30', $jy)) !== null;
    }

    public static function monthLength(int $jy, int $jm): int
    {
        if ($jm <= 6) {
            return 31;
        }
        if ($jm <= 11) {
            return 30;
        }
        return self::isLeap($jy) ? 30 : 29;
    }

    /** @return int[] [jy, jm, jd] for a Gregorian 'Y-m-d' */
    public static function parts(string $sqlDate): array
    {
        return array_map('intval', explode('/', self::fromSql($sqlDate)));
    }

    /**
     * Add whole Jalali months to a date, keeping the day of month of $anchorDay (clamped to the
     * month length): 31 Shahrivar + 1 month -> 30 Mehr. Returns Gregorian 'Y-m-d'.
     */
    public static function addMonths(string $sqlDate, int $months, ?int $anchorDay = null): string
    {
        [$jy, $jm, $jd] = self::parts($sqlDate);
        $jd = $anchorDay ?? $jd;
        $idx = ($jy * 12 + ($jm - 1)) + $months;
        $ny = intdiv($idx, 12);
        $nm = $idx % 12 + 1;
        $nd = min($jd, self::monthLength($ny, $nm));
        [$gy, $gm, $gd] = self::toGregorian($ny, $nm, $nd);
        return sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
    }

    /** First and last Gregorian day of the Jalali month containing $sqlDate. @return string[] */
    public static function monthBounds(string $sqlDate): array
    {
        [$jy, $jm] = self::parts($sqlDate);
        $a = self::toGregorian($jy, $jm, 1);
        $b = self::toGregorian($jy, $jm, self::monthLength($jy, $jm));
        return [sprintf('%04d-%02d-%02d', ...$a), sprintf('%04d-%02d-%02d', ...$b)];
    }

    /** "دی ۱۴۰۵" style label (Latin digits) for the Jalali month of a date. */
    public static function monthLabel(string $sqlDate): string
    {
        [$jy, $jm] = self::parts($sqlDate);
        return self::MONTHS[$jm] . ' ' . $jy;
    }
}
