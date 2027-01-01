<?php
declare(strict_types=1);

/** Global search (header): athletes, classes, coaches, in the caller's data scope. ?format=json for live suggestions. */
final class SearchController
{
    public function index(): void
    {
        $q = get_str('q', 60);
        $json = get_str('format', 5) === 'json';
        $res = mb_strlen($q) >= 2 ? self::find($q, $json ? 4 : 30) : ['athletes' => [], 'classes' => [], 'coaches' => []];
        if ($json) {
            header_remove('Content-Security-Policy');
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: private, no-store');
            header("Content-Security-Policy: default-src 'none'");
            $out = [];
            foreach ($res['athletes'] as $a) {
                $out[] = ['type' => 'ورزشکار', 'label' => $a['first_name'] . ' ' . $a['last_name'], 'sub' => fa((string)($a['national_code'] ?: $a['mobile'] ?: '')), 'url' => url('athletes/show', ['id' => $a['id']])];
            }
            foreach ($res['classes'] as $c) {
                $out[] = ['type' => 'کلاس', 'label' => $c['title'], 'sub' => $c['sport_name'] . ' · ' . fa(substr((string)$c['start_time'], 0, 5)), 'url' => url('classes/show', ['id' => $c['id']])];
            }
            foreach ($res['coaches'] as $c) {
                $out[] = ['type' => 'مربی', 'label' => $c['full_name'], 'sub' => fa((string)($c['mobile'] ?? '')), 'url' => url('coaches/form', ['id' => $c['id']])];
            }
            echo json_encode(['q' => $q, 'items' => $out, 'all' => url('search', ['q' => $q])], JSON_UNESCAPED_UNICODE);
            exit;
        }
        view('search/index', ['title' => 'جستجو', 'nav' => 'search', 'q' => $q, 'res' => $res, 'admin' => Auth::isAdmin()]);
    }

    /** @return array{athletes:array, classes:array, coaches:array} */
    public static function find(string $q, int $limit): array
    {
        $admin = Auth::isAdmin();
        $coach = Auth::coachId();
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $likeNum = '%' . addcslashes(to_latin_digits($q), '%_\\') . '%';
        $aw = '(CONCAT(a.first_name, " ", a.last_name) LIKE :q1 OR a.mobile LIKE :q2 OR a.national_code LIKE :q3)';
        $ap = ['q1' => $like, 'q2' => $likeNum, 'q3' => $likeNum, 'lim' => $limit];
        if (!$admin) {
            $aw .= " AND a.id IN (SELECT e.athlete_id FROM {enrollments} e JOIN {classes} c ON c.id = e.class_id WHERE e.status = 'active' AND c.coach_id = :coach)";
            $ap['coach'] = $coach;
        }
        $athletes = DB::all("SELECT a.id, a.first_name, a.last_name, a.national_code, a.mobile, a.photo, a.is_active FROM {athletes} a WHERE $aw ORDER BY a.is_active DESC, a.last_name, a.first_name LIMIT :lim", $ap);
        $cw = '(c.title LIKE :q1 OR s.name LIKE :q2 OR c.location LIKE :q3)';
        $cp = ['q1' => $like, 'q2' => $like, 'q3' => $like, 'lim' => $limit];
        if (!$admin) {
            $cw .= ' AND c.coach_id = :coach';
            $cp['coach'] = $coach;
        }
        $classes = DB::all("SELECT c.id, c.title, c.start_time, c.days_mask, c.is_active, s.name AS sport_name FROM {classes} c JOIN {sports} s ON s.id = c.sport_id WHERE $cw ORDER BY c.is_active DESC, c.title LIMIT :lim", $cp);
        $coaches = $admin ? DB::all('SELECT id, full_name, mobile, is_active FROM {coaches} WHERE full_name LIKE :q1 OR mobile LIKE :q2 ORDER BY is_active DESC, full_name LIMIT :lim',
            ['q1' => $like, 'q2' => $likeNum, 'lim' => $limit]) : [];
        return ['athletes' => $athletes, 'classes' => $classes, 'coaches' => $coaches];
    }
}
