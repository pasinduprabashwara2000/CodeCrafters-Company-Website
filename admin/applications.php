<?php
declare(strict_types=1);
require __DIR__ . '/../api/bootstrap.php';
require __DIR__ . '/../api/ats-lib.php';
require __DIR__ . '/_layout.php';

$user = require_admin();

$find = static function (int $id): ?array {
    $s = db()->prepare('SELECT * FROM job_applications WHERE id = ?');
    $s->execute([$id]);
    return $s->fetch() ?: null;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $a = $find((int) ($_POST['id'] ?? 0));
    if ($a && $action === 'update') {
        $status = (string) ($_POST['status'] ?? '');
        if (isset(ATS_STATUS[$status])) {
            db()->prepare('UPDATE job_applications SET status = ?, notes = ? WHERE id = ?')
                ->execute([$status, substr(trim((string) ($_POST['notes'] ?? '')), 0, 4000), $a['id']]);
            flash('Application updated.');
        }
        redirect('applications.php?id=' . (int) $a['id']);
    }
    if ($a && $action === 'delete') {
        @unlink(ats_cv_dir() . '/' . basename($a['cv_file']));
        db()->prepare('DELETE FROM job_applications WHERE id = ?')->execute([$a['id']]);
        flash('Application and CV deleted.');
    }
    redirect('applications.php');
}

if (isset($_GET['cv'])) {
    $a = $find((int) $_GET['cv']);
    $path = $a ? ats_cv_dir() . '/' . basename($a['cv_file']) : '';
    if (!$a || !is_file($path)) {
        flash('CV file not found.', 'err');
        redirect('applications.php');
    }
    admin_headers();
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._ -]/', '_', $a['cv_original']) . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

if (isset($_GET['id'])) {
    $a = $find((int) $_GET['id']);
    if (!$a) {
        flash('Application not found.', 'err');
        redirect('applications.php');
    }
    admin_header('Application', 'applications', $user);
    ?>
    <section class="panel">
        <dl class="meta">
            <dt>Name</dt><dd><?= e($a['full_name']) ?></dd>
            <dt>Role</dt><dd><?= e($a['job_title']) ?></dd>
            <dt>Email</dt><dd><a href="mailto:<?= e($a['email']) ?>"><?= e($a['email']) ?></a></dd>
            <dt>Phone</dt><dd><?= e($a['phone']) ?></dd>
            <?php foreach (['linkedin' => 'LinkedIn', 'portfolio' => 'Portfolio'] as $k => $label): if ($a[$k] !== ''): ?>
                <dt><?= $label ?></dt><dd><a href="<?= e($a[$k]) ?>" target="_blank" rel="noopener noreferrer"><?= e($a[$k]) ?></a></dd>
            <?php endif; endforeach; ?>
            <dt>Note</dt><dd><?= nl2br(e($a['cover_note'] !== '' ? $a['cover_note'] : '-')) ?></dd>
            <dt>Received</dt><dd><?= e($a['created_at']) ?></dd>
            <dt>CV</dt><dd><a class="btn" href="applications.php?cv=<?= (int) $a['id'] ?>">Download CV</a></dd>
        </dl>
    </section>
    <section class="panel">
        <h2>ATS score: <?= (int) $a['ats_score'] ?>/100</h2>
        <dl class="meta">
            <dt>Required found</dt><dd><?= e($a['matched_must'] ?: '-') ?></dd>
            <dt>Required missing</dt><dd><?= e($a['missing_must'] ?: '-') ?></dd>
            <dt>Preferred found</dt><dd><?= e($a['matched_nice'] ?: '-') ?></dd>
            <dt>CV checks passed</dt><dd><?= e($a['ats_checks'] ?: '-') ?></dd>
        </dl>
        <p class="muted">Keyword matching only shows what the CV mentions. Read the CV before deciding.</p>
        <details><summary>Extracted CV text</summary><div class="msg-body"><?= nl2br(e($a['cv_text'])) ?></div></details>
    </section>
    <section class="panel">
        <form method="post" class="grid-form">
            <?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
            <label>Status<select name="status">
                <?php foreach (ATS_STATUS as $k => $label): ?><option value="<?= $k ?>" <?= $a['status'] === $k ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
            </select></label>
            <label class="wide">Private notes<textarea name="notes" rows="3" maxlength="4000"><?= e($a['notes']) ?></textarea></label>
            <div class="wide"><button class="btn">Save</button></div>
        </form>
        <form method="post" onsubmit="return confirm('Delete this application and its CV?')">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
            <button class="link-btn danger-text">Delete application</button>
        </form>
    </section>
    <?php
    admin_footer();
    exit;
}

$job    = (int) ($_GET['job'] ?? 0);
$status = (string) ($_GET['status'] ?? '');
$min    = max(0, min(100, (int) ($_GET['min'] ?? 0)));
$sql    = 'SELECT id, full_name, email, job_title, ats_score, missing_must, status, created_at FROM job_applications WHERE ats_score >= ?';
$args   = [$min];
if ($job > 0) { $sql .= ' AND job_id = ?'; $args[] = $job; }
if (isset(ATS_STATUS[$status])) { $sql .= ' AND status = ?'; $args[] = $status; }
$s = db()->prepare($sql . ' ORDER BY ats_score DESC, id DESC LIMIT 500');
$s->execute($args);
$rows = $s->fetchAll();
$jobs = db()->query('SELECT id, title FROM job_openings ORDER BY sort_order, id')->fetchAll();

admin_header('Applications', 'applications', $user);
?>
<section class="panel">
    <form method="get" class="filter-form">
        <label>Role<select name="job"><option value="0">All roles</option>
            <?php foreach ($jobs as $j): ?><option value="<?= (int) $j['id'] ?>" <?= $job === (int) $j['id'] ? 'selected' : '' ?>><?= e($j['title']) ?></option><?php endforeach; ?>
        </select></label>
        <label>Status<select name="status"><option value="">Any</option>
            <?php foreach (ATS_STATUS as $k => $label): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
        </select></label>
        <label>Minimum score<input type="number" name="min" min="0" max="100" value="<?= $min ?>"></label>
        <button class="btn">Filter</button>
    </form>
</section>
<section class="panel">
    <?php if (!$rows): ?><p class="muted">No applications found.</p><?php else: ?>
    <table>
        <thead><tr><th>Score</th><th>Applicant</th><th>Role</th><th>Missing required</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr class="<?= $r['status'] === 'new' ? 'unread' : '' ?>">
                <td><strong><?= (int) $r['ats_score'] ?></strong></td>
                <td><a href="applications.php?id=<?= (int) $r['id'] ?>"><?= e($r['full_name']) ?></a><br><small><?= e($r['email']) ?></small></td>
                <td><?= e($r['job_title']) ?></td>
                <td><small><?= e($r['missing_must'] ?: '-') ?></small></td>
                <td><?= e(ATS_STATUS[$r['status']] ?? $r['status']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</section>
<?php admin_footer();
