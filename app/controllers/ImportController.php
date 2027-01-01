<?php
declare(strict_types=1);

/**
 * CSV import of athletes (upload -> preview with validation and duplicate detection -> commit)
 * and CSV export of athletes and attendance. Admin only.
 */
final class ImportController
{
    public const MAX_ROWS = 2000;
    private const MAX_BYTES = 2 * 1024 * 1024;

    /** canonical field => accepted header spellings (compared after normalisation) */
    public const FIELDS = [
        'first_name' => ['نام', 'first_name', 'firstname', 'first name', 'name'],
        'last_name' => ['نام خانوادگی', 'نام‌خانوادگی', 'فامیلی', 'last_name', 'lastname', 'last name', 'family'],
        'national_code' => ['کد ملی', 'کدملی', 'شماره ملی', 'national_code', 'national code', 'ncode', 'nid'],
        'mobile' => ['موبایل', 'تلفن همراه', 'شماره موبایل', 'همراه', 'mobile', 'phone', 'cell'],
        'birth_date' => ['تاریخ تولد', 'تولد', 'birth_date', 'birthdate', 'birth'],
        'gender' => ['جنسیت', 'gender', 'sex'],
        'emergency_name' => ['تماس اضطراری', 'نام تماس اضطراری', 'emergency_name'],
        'emergency_phone' => ['تلفن اضطراری', 'emergency_phone'],
        'notes' => ['یادداشت', 'توضیحات', 'notes', 'note'],
    ];
    public const LABELS = ['first_name' => 'نام', 'last_name' => 'نام خانوادگی', 'national_code' => 'کد ملی', 'mobile' => 'موبایل',
        'birth_date' => 'تاریخ تولد', 'gender' => 'جنسیت', 'emergency_name' => 'تماس اضطراری', 'emergency_phone' => 'تلفن اضطراری', 'notes' => 'یادداشت'];

    public function index(): void
    {
        redirect('backup', []);
    }

    public function template(): void
    {
        send_csv('athletes-template.csv', array_values(self::LABELS), [
            ['علی', 'محمدی', '0499370899', '09121234567', '1392/05/12', 'آقا', 'مریم احمدی', '02188776655', 'کمربند زرد'],
        ]);
    }

    public function preview(): void
    {
        require_post();
        $f = $_FILES['csv'] ?? null;
        if (!$f || !is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name'])) {
            flash('error', 'فایل CSV انتخاب نشده یا بارگذاری نشد.');
            redirect('backup');
        }
        if ((int)$f['size'] > self::MAX_BYTES) {
            flash('error', 'حجم فایل بیش از ۲ مگابایت است.');
            redirect('backup');
        }
        try {
            $parsed = self::parse((string)file_get_contents((string)$f['tmp_name']));
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
            redirect('backup');
        }
        $rows = self::validate($parsed['rows']);
        $token = bin2hex(random_bytes(12));
        file_put_contents(BackupController::tmpDir() . '/import-' . $token . '.json', json_encode($rows, JSON_UNESCAPED_UNICODE), LOCK_EX);
        $_SESSION['_import_token'] = $token;
        $sum = ['ok' => 0, 'dup' => 0, 'error' => 0];
        foreach ($rows as $r) {
            $sum[$r['status']]++;
        }
        view('import/preview', [
            'title' => 'پیش‌نمایش ورود ورزشکاران', 'nav' => 'backup', 'rows' => $rows, 'sum' => $sum, 'token' => $token,
            'mapped' => $parsed['mapped'], 'ignored' => $parsed['ignored'], 'file' => mb_substr((string)$f['name'], 0, 80),
            'crumbs' => [['پشتیبان و داده', url('backup')]],
        ]);
    }

    public function commit(): void
    {
        require_post();
        $token = post_str('token', 40);
        if (!preg_match('/^[a-f0-9]{24}$/', $token) || ($_SESSION['_import_token'] ?? '') !== $token) {
            flash('error', 'پیش‌نمایش منقضی شده است؛ فایل را دوباره بارگذاری کنید.');
            redirect('backup');
        }
        $file = BackupController::tmpDir() . '/import-' . $token . '.json';
        $rows = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
        if (!is_array($rows)) {
            flash('error', 'پیش‌نمایش منقضی شده است؛ فایل را دوباره بارگذاری کنید.');
            redirect('backup');
        }
        // Re-validate against the database at commit time (someone may have added athletes meanwhile).
        $rows = self::validate(array_map(static fn($r) => $r['raw'], $rows));
        $created = 0;
        $skipped = 0;
        DB::transaction(function () use ($rows, &$created, &$skipped) {
            foreach ($rows as $r) {
                if ($r['status'] !== 'ok') {
                    $skipped++;
                    continue;
                }
                DB::insert('athletes', $r['data'] + ['is_active' => 1, 'created_at' => now_sql()]);
                $created++;
            }
        });
        @unlink($file);
        unset($_SESSION['_import_token']);
        Activity::log('athlete.import', fa((string)$created) . ' ورزشکار از فایل CSV وارد شد' . ($skipped ? ' (' . fa((string)$skipped) . ' ردیف رد شد)' : ''), 'athletes');
        flash('success', fa((string)$created) . ' ورزشکار اضافه شد.' . ($skipped ? ' ' . fa((string)$skipped) . ' ردیف تکراری یا نامعتبر وارد نشد.' : ''));
        redirect('athletes');
    }

    public function exportAthletes(): void
    {
        $status = get_str('status', 10);
        $where = $status === 'active' ? 'WHERE a.is_active = 1' : ($status === 'inactive' ? 'WHERE a.is_active = 0' : '');
        $rows = DB::all(
            "SELECT a.*, (SELECT GROUP_CONCAT(c.title ORDER BY c.title SEPARATOR '، ') FROM {enrollments} e JOIN {classes} c ON c.id = e.class_id
                           WHERE e.athlete_id = a.id AND e.status = 'active') AS classes
             FROM {athletes} a $where ORDER BY a.last_name, a.first_name"
        );
        $out = [];
        foreach ($rows as $a) {
            $out[] = [$a['id'], $a['first_name'], $a['last_name'], $a['national_code'], $a['mobile'], Jdate::fromSql($a['birth_date']),
                $a['gender'] ? t('gender.' . $a['gender']) : '', $a['emergency_name'], $a['emergency_phone'], $a['notes'],
                (int)$a['is_active'] ? 'فعال' : 'غیرفعال', $a['classes'], Jdate::fromSql($a['created_at'])];
        }
        Activity::log('export.athletes', 'خروجی CSV ورزشکاران (' . fa((string)count($out)) . ' نفر)', 'athletes');
        send_csv('athletes-' . date('Ymd') . '.csv', ['شناسه', 'نام', 'نام خانوادگی', 'کد ملی', 'موبایل', 'تاریخ تولد', 'جنسیت', 'تماس اضطراری', 'تلفن اضطراری', 'یادداشت', 'وضعیت', 'کلاس‌های فعال', 'تاریخ عضویت'], $out);
    }

    public function exportAttendance(): void
    {
        $from = Jdate::toSql(get_str('from', 10)) ?? Jdate::monthBounds(today_sql())[0];
        $to = Jdate::toSql(get_str('to', 10)) ?? today_sql();
        $classId = get_int('class');
        $rows = DB::all(
            'SELECT t.session_date, t.status, c.title, a.first_name, a.last_name, a.national_code, u.full_name AS recorder
             FROM {attendance} t JOIN {classes} c ON c.id = t.class_id JOIN {athletes} a ON a.id = t.athlete_id
             LEFT JOIN {users} u ON u.id = t.recorded_by
             WHERE t.session_date BETWEEN ? AND ?' . ($classId ? ' AND t.class_id = ?' : '') . ' ORDER BY t.session_date, c.title, a.last_name LIMIT 50000',
            $classId ? [$from, $to, $classId] : [$from, $to]
        );
        $out = [];
        foreach ($rows as $r) {
            $out[] = [Jdate::fromSql($r['session_date']), t('day.' . Jdate::weekdayIndex($r['session_date'])), $r['title'],
                $r['first_name'] . ' ' . $r['last_name'], $r['national_code'], t('att.' . $r['status']), $r['recorder']];
        }
        Activity::log('export.attendance', 'خروجی CSV حضور و غیاب ' . jdate_fa($from) . ' تا ' . jdate_fa($to), 'backup');
        send_csv('attendance-' . str_replace('-', '', $from) . '-' . str_replace('-', '', $to) . '.csv', ['تاریخ', 'روز', 'کلاس', 'ورزشکار', 'کد ملی', 'وضعیت', 'ثبت‌کننده'], $out);
    }

    // ------------------------------------------------------------------ parsing / validation

    /**
     * Parse CSV text (UTF-8, optional BOM; comma, semicolon or tab). Also accepts Windows-1256
     * (Excel "CSV" saved on Persian Windows) when the text is not valid UTF-8.
     * @return array{rows: array<int, array<string,string>>, mapped: array<string,string>, ignored: string[]}
     */
    public static function parse(string $text): array
    {
        if (strncmp($text, "\xEF\xBB\xBF", 3) === 0) {
            $text = substr($text, 3);
        } elseif (!mb_check_encoding($text, 'UTF-8')) {
            $conv = function_exists('iconv') ? @iconv('WINDOWS-1256', 'UTF-8//IGNORE', $text) : false;
            if ($conv === false || $conv === '') {
                throw new RuntimeException('فایل با کدگذاری UTF-8 ذخیره نشده است. در اکسل «CSV UTF-8» را انتخاب کنید.');
            }
            $text = $conv;
        }
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $firstLine = strtok($text, "\n") ?: '';
        $delim = ',';
        $best = substr_count($firstLine, ',');
        foreach ([';', "\t"] as $d) {
            if (substr_count($firstLine, $d) > $best) {
                $best = substr_count($firstLine, $d);
                $delim = $d;
            }
        }
        $fh = fopen('php://temp', 'w+');
        fwrite($fh, $text);
        rewind($fh);
        $header = fgetcsv($fh, 0, $delim, '"', '');
        if (!$header || count(array_filter($header, static fn($h) => trim((string)$h) !== '')) === 0) {
            throw new RuntimeException('فایل خالی است یا سطر عنوان ستون‌ها ندارد.');
        }
        $map = [];
        $mapped = [];
        $ignored = [];
        foreach ($header as $i => $h) {
            $norm = mb_strtolower(trim(str_replace(["\u{200C}", '_'], [' ', ' '], normalize_fa((string)$h))));
            $found = null;
            foreach (self::FIELDS as $field => $aliases) {
                foreach ($aliases as $al) {
                    if ($norm === mb_strtolower(str_replace(["\u{200C}", '_'], [' ', ' '], $al))) {
                        $found = $field;
                        break 2;
                    }
                }
            }
            if ($found !== null && !in_array($found, $map, true)) {
                $map[$i] = $found;
                $mapped[$found] = trim((string)$h);
            } elseif (trim((string)$h) !== '') {
                $ignored[] = trim((string)$h);
            }
        }
        if (!in_array('first_name', $map, true) || !in_array('last_name', $map, true)) {
            fclose($fh);
            throw new RuntimeException('ستون‌های «نام» و «نام خانوادگی» در سطر اول پیدا نشد. از فایل نمونه استفاده کنید.');
        }
        $rows = [];
        while (($cells = fgetcsv($fh, 0, $delim, '"', '')) !== false) {
            if ($cells === [null] || count(array_filter($cells, static fn($c) => trim((string)$c) !== '')) === 0) {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                fclose($fh);
                throw new RuntimeException('حداکثر ' . fa((string)self::MAX_ROWS) . ' ردیف در هر بار ورود مجاز است؛ فایل را تقسیم کنید.');
            }
            $r = [];
            foreach ($map as $i => $field) {
                $r[$field] = trim((string)($cells[$i] ?? ''));
            }
            $rows[] = $r;
        }
        fclose($fh);
        if (!$rows) {
            throw new RuntimeException('فایل هیچ ردیف داده‌ای ندارد.');
        }
        return ['rows' => $rows, 'mapped' => $mapped, 'ignored' => $ignored];
    }

    /**
     * Validate rows and detect duplicates (national code in the club or repeated in the file;
     * same name + mobile already in the club). Each row: status ok | dup | error, messages, data.
     */
    public static function validate(array $raws): array
    {
        $existingN = [];
        foreach (DB::all('SELECT national_code FROM {athletes} WHERE national_code IS NOT NULL') as $r) {
            $existingN[$r['national_code']] = true;
        }
        $existingNM = [];
        foreach (DB::all('SELECT first_name, last_name, mobile FROM {athletes} WHERE mobile IS NOT NULL') as $r) {
            $existingNM[mb_strtolower(normalize_fa($r['first_name'] . ' ' . $r['last_name'])) . '|' . $r['mobile']] = true;
        }
        $seenN = [];
        $out = [];
        foreach ($raws as $i => $raw) {
            $raw = array_map('strval', $raw);
            $msgs = [];
            $status = 'ok';
            $clean = static fn(string $s, int $max) => mb_substr(normalize_fa($s), 0, $max);
            $num = static fn(string $s) => preg_replace('/[\s\-]/u', '', to_latin_digits(trim($s)));
            $d = [
                'first_name' => $clean($raw['first_name'] ?? '', 80),
                'last_name' => $clean($raw['last_name'] ?? '', 80),
                'national_code' => $num($raw['national_code'] ?? ''),
                'mobile' => $num($raw['mobile'] ?? ''),
                'birth_date' => null,
                'gender' => null,
                'emergency_name' => $clean($raw['emergency_name'] ?? '', 150),
                'emergency_phone' => $num($raw['emergency_phone'] ?? ''),
                'notes' => $clean($raw['notes'] ?? '', 3000),
            ];
            if ($d['first_name'] === '' || $d['last_name'] === '') {
                $msgs[] = 'نام و نام خانوادگی لازم است.';
            }
            if ($d['national_code'] !== '') {
                if (strlen($d['national_code']) === 9 || strlen($d['national_code']) === 8) {
                    $d['national_code'] = str_pad($d['national_code'], 10, '0', STR_PAD_LEFT); // Excel drops leading zeros
                }
                if (!valid_national_code($d['national_code'])) {
                    $msgs[] = 'کد ملی نامعتبر است.';
                }
            }
            if ($d['mobile'] === '') {
                $msgs[] = 'موبایل لازم است (نمونه: ۰۹۱۲۱۲۳۴۵۶۷).';
            } else {
                $m = Sms::normalizeMobile($d['mobile']);
                if ($m === null) {
                    $msgs[] = 'موبایل نامعتبر است (۱۱ رقم و با ۰۹ شروع شود).';
                } else {
                    $d['mobile'] = $m;
                }
            }
            if ($d['emergency_phone'] !== '' && !valid_phone($d['emergency_phone'])) {
                $msgs[] = 'تلفن اضطراری نامعتبر است.';
            }
            $b = trim($raw['birth_date'] ?? '');
            if ($b !== '') {
                $d['birth_date'] = Jdate::toSql($b);
                if ($d['birth_date'] === null || $d['birth_date'] > today_sql()) {
                    $msgs[] = 'تاریخ تولد نامعتبر است (نمونه: ۱۳۹۲/۰۵/۱۲).';
                    $d['birth_date'] = null;
                }
            }
            $g = mb_strtolower(normalize_fa($raw['gender'] ?? ''));
            if ($g !== '') {
                if (in_array($g, ['آقا', 'مرد', 'پسر', 'male', 'm', 'مذکر'], true)) {
                    $d['gender'] = 'male';
                } elseif (in_array($g, ['خانم', 'زن', 'دختر', 'female', 'f', 'مونث', 'مؤنث'], true)) {
                    $d['gender'] = 'female';
                } else {
                    $msgs[] = 'جنسیت نامشخص است (آقا / خانم).';
                }
            }
            if ($msgs) {
                $status = 'error';
            } else {
                if ($d['national_code'] !== '' && isset($existingN[$d['national_code']])) {
                    $status = 'dup';
                    $msgs[] = 'این کد ملی قبلاً در باشگاه ثبت شده است.';
                } elseif ($d['national_code'] !== '' && isset($seenN[$d['national_code']])) {
                    $status = 'dup';
                    $msgs[] = 'کد ملی تکراری در همین فایل (ردیف ' . fa((string)$seenN[$d['national_code']]) . ').';
                } elseif ($d['mobile'] !== '' && isset($existingNM[mb_strtolower($d['first_name'] . ' ' . $d['last_name']) . '|' . $d['mobile']])) {
                    $status = 'dup';
                    $msgs[] = 'ورزشکاری با همین نام و موبایل وجود دارد.';
                }
            }
            if ($d['national_code'] !== '' && !isset($seenN[$d['national_code']])) {
                $seenN[$d['national_code']] = $i + 2;
            }
            foreach (['national_code', 'mobile', 'emergency_name', 'emergency_phone', 'notes'] as $k) {
                $d[$k] = $d[$k] === '' ? null : $d[$k];
            }
            $out[] = ['line' => $i + 2, 'status' => $status, 'msgs' => $msgs, 'data' => $d, 'raw' => $raw];
        }
        return $out;
    }
}
