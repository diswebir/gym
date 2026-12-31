<?php
declare(strict_types=1);

final class ProgressController
{
    public function save(): void
    {
        require_post();
        $athleteId = get_int('athlete_id');
        if (!$athleteId || !Auth::canAccessAthlete($athleteId)) {
            abort(403, t('flash.forbidden'));
        }
        $dateJ = post_num('date');
        $sportId = (int)post_num('sport_id');
        $weight = post_num('weight');
        $metricName = post_str('metric_name', 80);
        $metricValue = post_num('metric_value');
        $score = post_num('score');
        $notes = post_str('notes', 3000);

        $errors = [];
        $date = $dateJ === '' ? today_sql() : Jdate::toSql($dateJ);
        if ($date === null || $date > today_sql()) {
            $errors['date'] = t('v.date');
        }
        if ($sportId && !DB::one('SELECT id FROM {sports} WHERE id = ?', [$sportId])) {
            $errors['sport_id'] = t('v.choice');
        }
        if ($weight !== '' && (!is_numeric($weight) || (float)$weight <= 0 || (float)$weight > 400)) {
            $errors['weight'] = t('v.number');
        }
        if (($metricName === '') !== ($metricValue === '')) {
            $errors['metric_name'] = t('v.metric_pair');
        } elseif ($metricValue !== '' && (!is_numeric($metricValue) || abs((float)$metricValue) >= 1e8)) {
            $errors['metric_value'] = t('v.number');
        }
        if ($score !== '' && (!ctype_digit($score) || (int)$score > 100)) {
            $errors['score'] = t('v.score');
        }
        if ($weight === '' && $metricName === '' && $score === '' && $notes === '') {
            $errors['weight'] = t('v.metric');
        }
        if ($errors) {
            $_SESSION['_progress_errors'] = $errors;
            $_SESSION['_progress_old'] = compact('dateJ', 'sportId', 'weight', 'metricName', 'metricValue', 'score', 'notes');
            flash('error', t('v.form'));
            header('Location: ' . url('athletes/show', ['id' => $athleteId]) . '#progress-form', true, 303);
            exit;
        }
        DB::insert('assessments', [
            'athlete_id' => $athleteId,
            'sport_id' => $sportId ?: null,
            'assessed_on' => $date,
            'weight' => $weight === '' ? null : round((float)$weight, 1),
            'metric_name' => $metricName ?: null,
            'metric_value' => $metricValue === '' ? null : round((float)$metricValue, 2),
            'score' => $score === '' ? null : (int)$score,
            'notes' => $notes ?: null,
            'recorded_by' => Auth::id(),
            'created_at' => now_sql(),
        ]);
        flash('success', 'ارزیابی ثبت شد.');
        header('Location: ' . url('athletes/show', ['id' => $athleteId]) . '#progress', true, 303);
        exit;
    }

    public function delete(): void
    {
        require_post();
        $id = get_int('id');
        $m = DB::one('SELECT id, athlete_id, recorded_by FROM {assessments} WHERE id = ?', [$id]) ?? abort(404);
        // Admin may delete any record; a coach only the ones they recorded, for athletes they still coach.
        $allowed = Auth::isAdmin() || ((int)$m['recorded_by'] === Auth::id() && Auth::canAccessAthlete((int)$m['athlete_id']));
        if (!$allowed) {
            abort(403, t('flash.forbidden'));
        }
        DB::run('DELETE FROM {assessments} WHERE id = ?', [$id]);
        flash('success', t('flash.deleted'));
        header('Location: ' . url('athletes/show', ['id' => (int)$m['athlete_id']]) . '#progress', true, 303);
        exit;
    }
}
