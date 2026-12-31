<?php
/**
 * داده نمونه برای آشنایی با سامانه (اختیاری در ویزارد نصب)
 */

function seed_admin_user(array $admin): int
{
    return db_insert('users', [
        'username'      => clean($admin['username']),
        'password_hash' => password_hash($admin['password'], PASSWORD_DEFAULT),
        'full_name'     => clean($admin['full_name']),
        'role'          => 'admin',
        'related_id'    => null,
        'is_active'     => 1,
        'created_at'    => now(),
    ]);
}

function seed_demo_data(array $admin): int
{
    mt_srand(1405);

    $discData = [
        ['بدنسازی', 'تقویت عضلات و فرم‌دهی بدن با اصول علمی', '#0d9488', 60],
        ['کراس‌فیت', 'تمرینات عملکردی و استقامت ترکیبی', '#ea580c', 60],
        ['یوگا', 'انعطاف‌پذیری، تعادل و آرامش ذهن', '#7c3aed', 75],
        ['شنا', 'آموزش و بهبود تکنیک شنا و استقامت قلبی', '#0284c7', 45],
        ['فوتبال', 'مهارت‌های فنی، تاکتیک و آمادگی جسمانی', '#16a34a', 90],
        ['تکواندو', 'تکنیک، نظم و آمادگی رزمی', '#dc2626', 60],
    ];
    $discIds = [];
    foreach ($discData as $d) {
        $discIds[] = db_insert('disciplines', [
            'name' => $d[0], 'description' => $d[1], 'color' => $d[2],
            'duration_minutes' => $d[3], 'status' => 'active',
        ]);
    }

    $coachData = [
        ['محمد رضا کریمی', '0912-345-6781', 'm.karimi@club.ir', 'بدنسازی و تغذیه ورزشی', 'مربی درجه یک فدراسیون', '2019-06-05'],
        ['سارا محمدی', '0912-345-6782', 's.mohammadi@club.ir', 'یوگا و پیلاتس', 'گواهینامه RYT-500', '2020-09-22'],
        ['علی اکبری', '0912-345-6783', 'a.akbari@club.ir', 'کراس‌فیت و آمادگی جسمانی', 'CF-L2', '2021-04-09'],
        ['حسین نوری', '0912-345-6784', 'h.nouri@club.ir', 'شنا و فوتبال', 'مربی رسمی فدراسیون شنا', '2022-08-01'],
    ];
    $coachIds = [];
    foreach ($coachData as $c) {
        $coachIds[] = db_insert('coaches', [
            'full_name'      => $c[0], 'phone' => $c[1], 'email' => $c[2],
            'specialty'      => $c[3], 'certifications' => $c[4],
            'hire_date'      => $c[5],
            'status'         => 'active',
            'bio'            => 'مربی با تجربه در باشگاه و علاقه‌مند به پیشرفت ورزشکاران.',
        ]);
    }

    $athleteNames = [
        'امیر حسین زاده', 'فاطمه رحمانی', 'مهدی صادقی', 'زینب قاسمی', 'رضا پورمحمد',
        'مریم سعیدی', 'کارینا حیدری', 'مصطفی جعفری', 'نازنین ابراهیمی', 'حامد ملکی',
        'سمیه یوسفی', 'بهرام نیکزاد',
    ];
    $statuses = ['active', 'active', 'active', 'active', 'active', 'active', 'active', 'active', 'active', 'active', 'paused', 'active'];
    $memberships = ['ماهانه', 'فصلی', 'سالانه', 'ماهانه', 'فصلی', 'سالانه', 'ماهانه', 'فصلی', 'ماهانه', 'سالانه', 'ماهانه', 'فصلی'];
    $genders = ['male', 'female'];

    $athleteIds = [];
    foreach ($athleteNames as $i => $name) {
        $join = date('Y-m-d', strtotime('-' . (20 + $i * 18) . ' days'));
        $athleteIds[] = db_insert('athletes', [
            'full_name'         => $name,
            'phone'             => '0915-' . str_pad((string) (1000000 + $i * 137), 7, '0', STR_PAD_LEFT),
            'email'             => 'athlete' . ($i + 1) . '@example.ir',
            'gender'            => $genders[$i % 2],
            'birth_date'        => date('Y-m-d', strtotime('-' . (20 + ($i * 2) % 18) . ' years')),
            'join_date'         => $join,
            'membership_type'   => $memberships[$i],
            'emergency_contact' => '0919-' . str_pad((string) (2000000 + $i * 53), 7, '0', STR_PAD_LEFT),
            'medical_notes'     => ($i === 4 ? 'سابقه آسیب زانو؛ از تمرینات پرش پرهیز شود.' : ''),
            'status'            => $statuses[$i],
            'notes'             => '',
            'created_at'        => $join . ' 09:00:00',
        ]);
    }

    $levels = ['مبتدی', 'متوسط', 'پیشرفته'];
    foreach ($athleteIds as $i => $aid) {
        $d1 = $discIds[$i % count($discIds)];
        $d2 = $discIds[($i + 2) % count($discIds)];
        db_insert('athlete_disciplines', [
            'athlete_id'    => $aid,
            'discipline_id' => $d1,
            'level'         => $levels[$i % 3],
            'start_date'    => date('Y-m-d', strtotime('-' . (60 + $i * 5) . ' days')),
            'status'        => 'active',
            'notes'         => '',
        ]);
        if ($i % 2 === 0) {
            db_insert('athlete_disciplines', [
                'athlete_id'    => $aid,
                'discipline_id' => $d2,
                'level'         => 'مبتدی',
                'start_date'    => date('Y-m-d', strtotime('-' . (30 + $i * 3) . ' days')),
                'status'        => 'active',
                'notes'         => '',
            ]);
        }
    }

    $classData = [
        ['بدنسازی پیشرفته', 0, 0, 'سالن اصلی', 12, '0,2,4', '18:00', '19:15'],
        ['بدنسازی مبتدی', 0, 0, 'سالن اصلی', 14, '1,3,5', '16:00', '17:00'],
        ['کراس‌فیت صبحگاهی', 1, 2, 'سالن کراس‌فیت', 10, '0,1,2,3,4', '07:30', '08:30'],
        ['یوگا و کشش', 2, 1, 'استودیو آرامش', 16, '2,4,6', '10:00', '11:15'],
        ['شنا تکنیکی', 3, 3, 'استخر', 10, '1,3,5', '17:00', '17:45'],
        ['فوتبال جوانان', 4, 3, 'زمین مصنوعی', 20, '0,2,4', '16:30', '18:00'],
        ['تکواندو نوجوانان', 5, 1, 'سالن رزمی', 15, '1,3', '15:00', '16:00'],
        ['تمرینات عملکردی', 1, 2, 'سالن کراس‌فیت', 12, '5,6', '19:00', '20:00'],
    ];
    $classIds = [];
    foreach ($classData as $c) {
        $classIds[] = db_insert('classes', [
            'title'         => $c[0], 'discipline_id' => $discIds[$c[1]],
            'coach_id'      => $coachIds[$c[2]], 'room' => $c[3],
            'capacity'      => $c[4], 'days' => $c[5],
            'start_time'    => $c[6], 'end_time' => $c[7],
            'start_date'    => date('Y-m-d', strtotime('-120 days')),
            'end_date'      => date('Y-m-d', strtotime('+120 days')),
            'status'        => 'active',
            'description'   => 'کلاس منظم باشگاه با برنامه‌ریزی هفتگی و ثبت پیشرفت ورزشکاران.',
        ]);
    }

    // ثبت‌نام ورزشکاران در کلاس‌ها و حضور و غیاب هفته‌های اخیر
    foreach ($classIds as $ci => $classId) {
        $students = [];
        for ($k = 0; $k < 6; $k++) {
            $aid = $athleteIds[($ci * 2 + $k) % count($athleteIds)];
            if (in_array($aid, $students, true)) {
                continue;
            }
            $students[] = $aid;
            db_insert('class_enrollments', [
                'class_id'   => $classId,
                'athlete_id' => $aid,
                'enrolled_at' => date('Y-m-d H:i:s', strtotime('-' . (30 + $ci * 4 + $k) . ' days')),
                'status'     => 'active',
            ]);
        }
        $days = array_map('intval', explode(',', $classData[$ci][5]));
        for ($w = 4; $w >= 0; $w--) {
            foreach ($days as $d) {
                $offset = ($w * 7 + ((7 + $d - today_day_index()) % 7));
                if ($offset < 1 || $offset > 28) {
                    continue;
                }
                $sessionDate = date('Y-m-d', strtotime('-' . $offset . ' days'));
                foreach ($students as $aid) {
                    $r = mt_rand(1, 10);
                    $attStatus = $r <= 7 ? 'present' : ($r <= 8 ? 'late' : ($r === 9 ? 'absent' : 'excused'));
                    try {
                        db_insert('attendance', [
                            'class_id'     => $classId,
                            'athlete_id'   => $aid,
                            'session_date' => $sessionDate,
                            'status'       => $attStatus,
                        ]);
                    } catch (Throwable $e) {
                        // ردیف تکراری احتمالی
                    }
                }
            }
        }
    }

    // روند پیشرفت ورزشکاران ( چندین اندازه‌گیری در طول زمان )
    $titles = ['ارزیابی دوره‌ای', 'پیشرفت تمرینات', 'آزمون آمادگی جسمانی', 'بازبینی برنامه'];
    foreach ($athleteIds as $i => $aid) {
        for ($m = 4; $m >= 0; $m--) {
            $date = date('Y-m-d', strtotime('-' . ($m * 28 + ($i % 7)) . ' days'));
            $base = 68 - $m * 1.4 + ($i % 5);
            $strength = min(98, 40 + (4 - $m) * 9 + ($i * 3) % 15);
            $endurance = min(98, 42 + (4 - $m) * 8 + ($i * 5) % 14);
            $technique = min(98, 45 + (4 - $m) * 7 + ($i * 2) % 16);
            db_insert('progress_logs', [
                'athlete_id'      => $aid,
                'discipline_id'   => $discIds[$i % count($discIds)],
                'class_id'        => $classIds[$i % count($classIds)],
                'coach_id'        => $coachIds[$i % count($coachIds)],
                'log_date'        => $date,
                'weight_kg'       => round($base + mt_rand(-5, 5) / 10, 1),
                'body_fat_pct'    => round(24 - (4 - $m) * 1.1 + ($i % 4), 1),
                'strength_score'  => $strength,
                'endurance_score' => $endurance,
                'technique_score' => $technique,
                'rating'          => min(5, 3 + (int) ((4 - $m) / 2)),
                'title'           => $titles[$m % 4],
                'notes'           => 'بهبود قابل توجه در استقامت و کیفیت اجرای حرکات؛ ادامه برنامه پیشنهاد می‌شود.',
                'created_by'      => null,
                'created_at'      => $date . ' 12:00:00',
            ]);
        }
    }

    $goalData = [
        [0, 'کاهش ۵ کیلوگرم وزن', 70, 73.5, 'کیلوگرم', '+60 days'],
        [0, 'افزایش امتیاز قدرت به ۸۵', 85, 76, 'امتیاز', '+45 days'],
        [1, 'اجرای ۳۰ دقیقه یوگا بدون وقفه', 30, 22, 'دقیقه', '+30 days'],
        [2, 'افزایش امتیاز استقامت به ۸۰', 80, 68, 'امتیاز', '+50 days'],
        [3, '۲۰ جلسه حضور منظم', 20, 14, 'جلسه', '+40 days'],
        [4, 'بهبود تکنیک شنا (امتیاز ۹۰)', 90, 78, 'امتیاز', '+75 days'],
        [6, 'افزایش وزن تمرینی اسکات', 100, 85, 'کیلوگرم', '+90 days'],
        [8, 'تثبیت وزن و فرم بدن', 62, 64, 'کیلوگرم', '+60 days'],
    ];
    foreach ($goalData as $g) {
        db_insert('goals', [
            'athlete_id'    => $athleteIds[$g[0]],
            'title'         => $g[1],
            'target_value'  => $g[2],
            'current_value' => $g[3],
            'unit'          => $g[4],
            'deadline'      => date('Y-m-d', strtotime($g[5])),
            'status'        => 'in_progress',
        ]);
    }

    $adminId = seed_admin_user($admin);

    // حساب‌های نمونه برای مربی و ورزشکار
    db_insert('users', [
        'username'      => 'coach1',
        'password_hash' => password_hash('Coach@1234', PASSWORD_DEFAULT),
        'full_name'     => $coachData[0][0],
        'role'          => 'coach',
        'related_id'    => $coachIds[0],
        'is_active'     => 1,
    ]);
    db_insert('users', [
        'username'      => 'athlete1',
        'password_hash' => password_hash('Athlete@1234', PASSWORD_DEFAULT),
        'full_name'     => $athleteNames[0],
        'role'          => 'athlete',
        'related_id'    => $athleteIds[0],
        'is_active'     => 1,
    ]);

    return $adminId;
}
