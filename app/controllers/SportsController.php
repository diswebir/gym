<?php
declare(strict_types=1);

final class SportsController
{
    public function index(): void
    {
        $sports = DB::all(
            "SELECT s.*,
                (SELECT COUNT(*) FROM {athlete_sports} x WHERE x.sport_id = s.id) AS athletes,
                (SELECT COUNT(*) FROM {classes} c WHERE c.sport_id = s.id AND c.is_active = 1) AS classes,
                (SELECT COUNT(*) FROM {coach_sports} cs WHERE cs.sport_id = s.id) AS coaches
             FROM {sports} s ORDER BY s.is_active DESC, s.name"
        );
        view('sports/index', ['title' => t('nav.sports'), 'nav' => 'sports', 'sports' => $sports]);
    }

    public function form(): void
    {
        $id = get_int('id');
        $sport = ['id' => 0, 'name' => '', 'description' => '', 'is_active' => 1];
        if ($id) {
            $sport = DB::one('SELECT * FROM {sports} WHERE id = ?', [$id]) ?? abort(404);
        }
        $this->render($sport, []);
    }

    public function save(): void
    {
        require_post();
        $id = get_int('id');
        if ($id && !DB::one('SELECT id FROM {sports} WHERE id = ?', [$id])) {
            abort(404);
        }
        $data = [
            'name' => post_str('name', 100),
            'description' => post_str('description', 2000),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];
        $errors = [];
        if ($data['name'] === '') {
            $errors['name'] = t('v.required');
        } elseif ((int)DB::value('SELECT COUNT(*) FROM {sports} WHERE name = ? AND id <> ?', [$data['name'], $id]) > 0) {
            $errors['name'] = 'رشته‌ای با این نام وجود دارد.';
        }
        if ($errors) {
            $this->render(array_merge(['id' => $id], $data), $errors);
            return;
        }
        $data['description'] = $data['description'] ?: null;
        if ($id) {
            DB::update('sports', $data, $id);
            flash('success', t('flash.saved'));
        } else {
            $data['created_at'] = now_sql();
            DB::insert('sports', $data);
            flash('success', t('flash.created'));
        }
        redirect('sports');
    }

    public function delete(): void
    {
        require_post();
        $id = get_int('id');
        if ((int)DB::value('SELECT COUNT(*) FROM {athlete_sports} WHERE sport_id = ?', [$id]) > 0) {
            flash('error', t('flash.in_use'));
            redirect('sports');
        }
        try {
            DB::run('DELETE FROM {sports} WHERE id = ?', [$id]);
            flash('success', t('flash.deleted'));
        } catch (PDOException $e) {
            if (!DB::isConstraint($e)) {
                throw $e;
            }
            flash('error', t('flash.in_use'));
        }
        redirect('sports');
    }

    private function render(array $sport, array $errors): void
    {
        if ($errors) {
            flash('error', t('v.form'));
        }
        view('sports/form', [
            'title' => $sport['id'] ? 'ویرایش رشته' : 'رشته ورزشی جدید',
            'nav' => 'sports', 'sport' => $sport, 'errors' => $errors,
        ]);
    }
}
