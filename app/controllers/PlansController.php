<?php
declare(strict_types=1);

/** Membership plans & session packs (v4): plan catalogue, selling to an athlete, cancelling. Admin only. */
final class PlansController
{
    public function index(): void
    {
        $plans = DB::all(
            "SELECT p.*, s.name AS sport_name,
                (SELECT COUNT(*) FROM {memberships} m WHERE m.plan_id = p.id AND m.status = 'active' AND m.end_date >= :t1
                   AND (m.kind = 'time' OR m.sessions_used < m.sessions_total)) AS active_count,
                (SELECT COUNT(*) FROM {memberships} m WHERE m.plan_id = p.id) AS sold
             FROM {plans} p LEFT JOIN {sports} s ON s.id = p.sport_id ORDER BY p.is_active DESC, p.title",
            ['t1' => today_sql()]
        );
        view('plans/index', ['title' => 'اشتراک‌ها و بسته‌های جلسه‌ای', 'nav' => 'plans', 'plans' => $plans, 'expiring' => Membership::expiringSoon(12)]);
    }

    public function form(): void
    {
        $id = get_int('id');
        $plan = ['id' => 0, 'title' => '', 'kind' => 'time', 'duration_days' => 30, 'sessions' => '', 'price' => null, 'sport_id' => null, 'description' => '', 'is_active' => 1];
        if ($id) {
            $plan = DB::one('SELECT * FROM {plans} WHERE id = ?', [$id]) ?? abort(404);
        }
        $this->render($plan, []);
    }

    public function save(): void
    {
        require_post();
        $id = get_int('id');
        if ($id && !DB::one('SELECT id FROM {plans} WHERE id = ?', [$id])) {
            abort(404);
        }
        $kind = post_str('kind', 10) === 'sessions' ? 'sessions' : 'time';
        $data = [
            'title' => post_str('title', 150),
            'kind' => $kind,
            'duration_days' => post_num('duration_days'),
            'sessions' => post_num('sessions'),
            'price' => parse_amount(post_num('price')),
            'sport_id' => (int)post_num('sport_id') ?: null,
            'description' => post_str('description', 500),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];
        $errors = [];
        if ($data['title'] === '') {
            $errors['title'] = t('v.required');
        } elseif ((int)DB::value('SELECT COUNT(*) FROM {plans} WHERE title = ? AND id <> ?', [$data['title'], $id]) > 0) {
            $errors['title'] = 'اشتراکی با این نام وجود دارد.';
        }
        if (!ctype_digit($data['duration_days']) || (int)$data['duration_days'] < 1 || (int)$data['duration_days'] > 730) {
            $errors['duration_days'] = 'اعتبار بین ۱ تا ۷۳۰ روز.';
        }
        if ($kind === 'sessions' && (!ctype_digit($data['sessions']) || (int)$data['sessions'] < 1 || (int)$data['sessions'] > 500)) {
            $errors['sessions'] = 'تعداد جلسه بین ۱ تا ۵۰۰.';
        }
        if ($data['price'] === null || $data['price'] < 0) {
            $errors['price'] = t('v.amount');
        }
        if ($data['sport_id'] && !DB::one('SELECT id FROM {sports} WHERE id = ?', [$data['sport_id']])) {
            $errors['sport_id'] = t('v.choice');
        }
        if ($errors) {
            $this->render(array_merge(['id' => $id], $data), $errors);
            return;
        }
        $data['duration_days'] = (int)$data['duration_days'];
        $data['sessions'] = $kind === 'sessions' ? (int)$data['sessions'] : null;
        $data['description'] = $data['description'] ?: null;
        if ($id) {
            DB::update('plans', $data, $id);
            flash('success', t('flash.saved') . ' (اشتراک‌های فروخته‌شده تغییر نمی‌کنند.)');
        } else {
            $data['created_at'] = now_sql();
            $id = DB::insert('plans', $data);
            flash('success', t('flash.created'));
        }
        Activity::log('plan.save', 'اشتراک «' . $data['title'] . '» ذخیره شد', 'plans', $id);
        redirect('plans');
    }

    /** Sell a plan on the athlete profile. */
    public function sell(): void
    {
        require_post();
        $athleteId = (int)post_num('athlete_id');
        $a = DB::one('SELECT id, first_name, last_name, is_active FROM {athletes} WHERE id = ?', [$athleteId]) ?? abort(404);
        $plan = DB::one('SELECT * FROM {plans} WHERE id = ? AND is_active = 1', [(int)post_num('plan_id')]);
        $startJ = post_num('start_j');
        $start = $startJ === '' ? today_sql() : Jdate::toSql($startJ);
        $discount = post_num('discount') === '' ? 0 : parse_amount(post_num('discount'));
        $errors = [];
        if (!$plan) {
            $errors['plan_id'] = 'یک اشتراک فعال انتخاب کنید.';
        }
        if ($start === null) {
            $errors['start_j'] = t('v.date');
        } elseif ($start < date('Y-m-d', strtotime('-60 days')) || $start > date('Y-m-d', strtotime('+180 days'))) {
            $errors['start_j'] = 'شروع باید حداکثر ۶۰ روز قبل یا ۱۸۰ روز بعد باشد.';
        }
        if ($discount === null || $discount < 0 || ($plan && $discount > (int)$plan['price'])) {
            $errors['discount'] = 'تخفیف نمی‌تواند بیشتر از مبلغ اشتراک باشد.';
        }
        if ($errors) {
            $_SESSION['_plan_errors'] = $errors;
            flash('error', reset($errors));
            redirect('athletes/show', ['id' => $athleteId, 'tab' => 'plans']);
        }
        $mid = Membership::sell($athleteId, $plan, (string)$start, (int)$discount, post_str('note', 200));
        Activity::log('plan.sell', 'فروش اشتراک «' . $plan['title'] . '» به ' . $a['first_name'] . ' ' . $a['last_name'] . ' (' . money((int)$plan['price'] - (int)$discount) . ')', 'athletes/show', $athleteId);
        flash('success', 'اشتراک «' . $plan['title'] . '» ثبت شد' . ((int)$plan['price'] > 0 ? ' و صورتحساب آن صادر شد.' : '.'));
        redirect('athletes/show', ['id' => $athleteId, 'tab' => 'plans', 'm' => $mid]);
    }

    public function cancel(): void
    {
        require_post();
        $id = get_int('id') ?: (int)post_num('id');
        $m = DB::one('SELECT m.*, a.first_name, a.last_name FROM {memberships} m JOIN {athletes} a ON a.id = m.athlete_id WHERE m.id = ?', [$id]) ?? abort(404);
        $reason = post_str('reason', 200);
        if ($reason === '') {
            flash('error', 'دلیل لغو را بنویسید.');
            redirect('athletes/show', ['id' => $m['athlete_id'], 'tab' => 'plans']);
        }
        $r = Membership::cancel($id, $reason, isset($_POST['void_charge']));
        Activity::log('plan.cancel', 'لغو اشتراک «' . $m['title'] . '» ' . $m['first_name'] . ' ' . $m['last_name'] . ': ' . $reason, 'athletes/show', (int)$m['athlete_id']);
        flash('success', 'اشتراک لغو شد.' . ($r === 'paid' ? ' صورتحساب آن پرداخت شده بود و باطل نشد؛ در صورت استرداد، از بخش مالی اقدام کنید.' : ''));
        redirect('athletes/show', ['id' => $m['athlete_id'], 'tab' => 'plans']);
    }

    private function render(array $plan, array $errors): void
    {
        if ($errors) {
            flash('error', t('v.form'));
        }
        view('plans/form', [
            'title' => $plan['id'] ? 'ویرایش اشتراک' : 'اشتراک / بسته جدید', 'nav' => 'plans', 'plan' => $plan, 'errors' => $errors,
            'sports' => DB::all('SELECT id, name FROM {sports} WHERE is_active = 1 ORDER BY name'),
            'crumbs' => [['اشتراک‌ها', url('plans')]],
        ]);
    }
}
