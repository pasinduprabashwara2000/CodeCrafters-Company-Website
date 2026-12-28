<?php
declare(strict_types=1);
require __DIR__ . '/../api/bootstrap.php';
require __DIR__ . '/../api/ats-lib.php';
require __DIR__ . '/_layout.php';

$user = require_admin();
$textFields = [
    'title' => 160, 'department' => 100, 'location' => 120, 'work_mode' => 40, 'employment_type' => 40, 'experience' => 120,
    'summary' => 1000, 'responsibilities' => 4000, 'requirements' => 4000, 'must_keywords' => 2000, 'nice_keywords' => 2000,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $id     = (int) ($_POST['id'] ?? 0);
    try {
        if ($action === 'delete' && $id > 0) {
            db()->prepare('DELETE FROM job_openings WHERE id = ?')->execute([$id]);
            flash('Role deleted. Its applications are kept.');
        } elseif ($action === 'save') {
            $v = [];
            foreach ($textFields as $f => $max) {
                $v[$f] = trim((string) ($_POST[$f] ?? ''));
                if (mb_strlen($v[$f]) > $max) { flash("Field '$f' is too long.", 'err'); redirect('jobs.php' . ($id ? "?id=$id" : '?new=1')); }
            }
            if ($v['title'] === '' || $v['must_keywords'] === '') {
                flash('Title and required keywords are needed.', 'err');
                redirect('jobs.php' . ($id ? "?id=$id" : '?new=1'));
            }
            $v['is_open']    = isset($_POST['is_open']) ? 1 : 0;
            $v['sort_order'] = (int) ($_POST['sort_order'] ?? 0);
            $cols = array_keys($v);
            if ($id > 0) {
                db()->prepare('UPDATE job_openings SET ' . implode(', ', array_map(static fn($c) => "$c = ?", $cols)) . ' WHERE id = ?')
                    ->execute([...array_values($v), $id]);
                // Keywords may have changed: re-score everyone who applied for this role.
                $s = db()->prepare('SELECT id, cv_text FROM job_applications WHERE job_id = ?');
                $s->execute([$id]);
                $u = db()->prepare('UPDATE job_applications SET ats_score = ?, matched_must = ?, missing_must = ?, matched_nice = ?, ats_checks = ? WHERE id = ?');
                foreach ($s->fetchAll() as $a) {
                    $r = ats_score($a['cv_text'], $v['must_keywords'], $v['nice_keywords']);
                    $u->execute([$r['score'], $r['matched_must'], $r['missing_must'], $r['matched_nice'], $r['checks'], $a['id']]);
                }
                flash('Role saved and applications re-scored.');
            } else {
                db()->prepare('INSERT INTO job_openings (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')')
                    ->execute(array_values($v));
                flash('Role created.');
            }
        }
    } catch (Throwable $ex) {
        error_log('jobs: ' . $ex->getMessage());
        flash('Action failed.', 'err');
    }
    redirect('jobs.php');
}

$editing = isset($_GET['new']) || isset($_GET['id']);
$job = ['id' => 0, 'is_open' => 1, 'sort_order' => 0] + array_fill_keys(array_keys($textFields), '');
if (isset($_GET['id'])) {
    $s = db()->prepare('SELECT * FROM job_openings WHERE id = ?');
    $s->execute([(int) $_GET['id']]);
    $job = $s->fetch() ?: $job;
}

admin_header('Job Openings', 'jobs', $user);
if ($editing):
    $input = static function (string $name, string $label) use ($job, $textFields): void {
        echo '<label>' . e($label) . '<input type="text" name="' . $name . '" maxlength="' . $textFields[$name] . '" value="' . e($job[$name]) . '"></label>';
    };
    $area = static function (string $name, string $label, int $rows) use ($job, $textFields): void {
        echo '<label class="wide">' . e($label) . '<textarea name="' . $name . '" rows="' . $rows . '" maxlength="' . $textFields[$name] . '">' . e($job[$name]) . '</textarea></label>';
    };
    ?>
    <section class="panel">
        <form method="post" class="grid-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= (int) $job['id'] ?>">
            <?php
            $input('title', 'Job title'); $input('department', 'Department'); $input('location', 'Location');
            $input('work_mode', 'Work mode'); $input('employment_type', 'Employment type'); $input('experience', 'Experience');
            $area('summary', 'Summary', 3);
            $area('responsibilities', 'Responsibilities (one per line)', 6);
            $area('requirements', 'Requirements (one per line)', 6);
            $area('must_keywords', 'Required ATS keywords (comma separated, use | for synonyms, e.g. JavaScript|JS)', 4);
            $area('nice_keywords', 'Preferred ATS keywords', 4);
            ?>
            <label>Sort order<input type="number" name="sort_order" value="<?= (int) $job['sort_order'] ?>"></label>
            <label class="check"><input type="checkbox" name="is_open" <?= $job['is_open'] ? 'checked' : '' ?>> Open for applications</label>
            <div class="wide actions"><button class="btn" type="submit">Save role</button> <a class="btn ghost" href="jobs.php">Cancel</a></div>
        </form>
    </section>
<?php else:
    $rows = db()->query('SELECT j.*, (SELECT COUNT(*) FROM job_applications a WHERE a.job_id = j.id) AS apps FROM job_openings j ORDER BY sort_order, id DESC')->fetchAll();
    ?>
    <div class="toolbar"><p><?= count($rows) ?> role(s)</p><a class="btn" href="jobs.php?new=1">+ New role</a></div>
    <section class="panel">
        <table>
            <thead><tr><th>Role</th><th>Status</th><th>Applications</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><strong><?= e($r['title']) ?></strong><br><small><?= e($r['department']) ?></small></td>
                    <td><span class="badge <?= $r['is_open'] ? 'on' : 'off' ?>"><?= $r['is_open'] ? 'Open' : 'Closed' ?></span></td>
                    <td><a href="applications.php?job=<?= (int) $r['id'] ?>"><?= (int) $r['apps'] ?></a></td>
                    <td class="row-actions">
                        <a href="jobs.php?id=<?= (int) $r['id'] ?>">Edit</a>
                        <form method="post" onsubmit="return confirm('Delete this role?')">
                            <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                            <button class="link-btn danger-text">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>
<?php endif;
admin_footer();
