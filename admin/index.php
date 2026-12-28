<?php
declare(strict_types=1);
require __DIR__ . '/../api/bootstrap.php';
require __DIR__ . '/_layout.php';

$user = require_admin();

$msg = ['unread' => 0, 'total' => 0];
$app = ['total' => 0, 'new' => 0, 'shortlisted' => 0, 'hired' => 0];
$latestApps = $latestMsgs = [];

try {
    $msg['unread'] = (int) db()->query('SELECT COUNT(*) FROM messages WHERE is_read = 0')->fetchColumn();
    $msg['total']  = (int) db()->query('SELECT COUNT(*) FROM messages')->fetchColumn();
    $latestMsgs    = db()->query('SELECT id, name, subject, is_read, created_at FROM messages ORDER BY id DESC LIMIT 4')->fetchAll();
} catch (Throwable $e1) {
    error_log('dashboard messages: ' . $e1->getMessage());
}

try {
    foreach (db()->query('SELECT status, COUNT(*) c FROM job_applications GROUP BY status')->fetchAll() as $r) {
        $app['total'] += (int) $r['c'];
        if (isset($app[$r['status']])) {
            $app[$r['status']] = (int) $r['c'];
        }
    }
    $latestApps = db()->query('SELECT id, full_name, job_title, ats_score, status, created_at FROM job_applications ORDER BY id DESC LIMIT 6')->fetchAll();
} catch (Throwable $e2) {
    error_log('dashboard applications: ' . $e2->getMessage());
    flash('Could not load applications. Import database/upgrade-job-ats.sql.', 'err');
}

admin_header('Dashboard', 'index', $user);
?>
<h2 class="section-title" style="margin-top:0">Job applications</h2>
<div class="stats">
    <div class="stat"><strong><?= $app['total'] ?></strong><span>Total applications</span></div>
    <div class="stat"><strong><?= $app['new'] ?></strong><span>New (not reviewed)</span></div>
    <div class="stat"><strong><?= $app['shortlisted'] ?></strong><span>Shortlisted</span></div>
    <div class="stat"><strong><?= $app['hired'] ?></strong><span>Hired</span></div>
</div>

<section class="panel">
    <div class="panel-head"><h2>Latest applications</h2><a href="applications.php">View all →</a></div>
    <?php if (!$latestApps): ?>
        <p class="muted">No applications yet.</p>
    <?php else: ?>
        <table>
            <thead><tr><th>Applicant</th><th>Role</th><th>ATS score</th></tr></thead>
            <tbody>
            <?php foreach ($latestApps as $a): ?>
                <tr class="<?= $a['status'] === 'new' ? 'unread' : '' ?>">
                    <td><a href="applications.php?id=<?= (int) $a['id'] ?>"><?= e($a['full_name']) ?></a><br><small><?= e($a['created_at']) ?></small></td>
                    <td><?= e($a['job_title']) ?></td>
                    <td><strong><?= (int) $a['ats_score'] ?></strong>/100</td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<section class="panel">
    <div class="panel-head">
        <h2>Customer messages <?php if ($msg['unread']): ?><em class="pill"><?= $msg['unread'] ?> unread</em><?php endif; ?></h2>
        <a href="messages.php">View all (<?= $msg['total'] ?>) →</a>
    </div>
    <?php if (!$latestMsgs): ?>
        <p class="muted">No messages yet.</p>
    <?php else: ?>
        <table>
            <tbody>
            <?php foreach ($latestMsgs as $m): ?>
                <tr class="<?= $m['is_read'] ? '' : 'unread' ?>">
                    <td><a href="messages.php?id=<?= (int) $m['id'] ?>"><?= e($m['name']) ?></a></td>
                    <td><?= e($m['subject'] !== '' ? $m['subject'] : '(no subject)') ?></td>
                    <td><?= e($m['created_at']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>
<?php admin_footer();
