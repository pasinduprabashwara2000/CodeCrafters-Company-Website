<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

// Public list of open roles. Screening keywords are deliberately not exposed.
try {
    $rows = db()->query(
        'SELECT id, title, department, location, work_mode, employment_type, experience, summary, responsibilities, requirements, created_at
         FROM job_openings WHERE is_open = 1 ORDER BY sort_order, id DESC'
    )->fetchAll();
    json_out(['ok' => true, 'jobs' => $rows]);
} catch (Throwable $ex) {
    error_log('jobs.php: ' . $ex->getMessage());
    json_out(['ok' => false, 'error' => 'Could not load open roles.'], 500);
}
