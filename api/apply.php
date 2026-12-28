<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/ats-lib.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    json_out(['ok' => false, 'error' => 'Method not allowed.'], 405);
}
if (!empty($_POST['website'])) { // honeypot
    json_out(['ok' => true]);
}

function fail(string $msg, int $code = 422): void
{
    json_out(['ok' => false, 'error' => $msg], $code);
}

function field(string $name): string
{
    $v = $_POST[$name] ?? '';
    return is_string($v) ? trim($v) : '';
}

$jobId = (int) field('job_id');
$name  = field('full_name');
$email = field('email');
$phone = field('phone');
$links = ['linkedin' => field('linkedin'), 'portfolio' => field('portfolio')];
$note  = field('cover_note');

if ($name === '' || mb_strlen($name) > 120) { fail('Please enter your full name.'); }
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) { fail('Please enter a valid email address.'); }
if (!preg_match('/^[0-9+()\-\s]{7,20}$/', $phone)) { fail('Please enter a valid phone number.'); }
foreach ($links as $url) {
    if ($url !== '' && (strlen($url) > 190 || !preg_match('#^https?://#i', $url) || !filter_var($url, FILTER_VALIDATE_URL))) {
        fail('Links must start with http:// or https://');
    }
}
if (mb_strlen($note) > 2000) { fail('Your note is too long (2000 characters maximum).'); }
if (field('consent') !== '1') { fail('Please agree to the processing of your CV.'); }

$file = $_FILES['cv'] ?? null;
if (!$file || !is_int($file['error']) || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
    fail('Please attach your CV (PDF or DOCX, up to 2 MB).');
}
if ($file['size'] > ATS_MAX_BYTES) { fail('Your CV must be 2 MB or smaller.'); }
$ext  = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
$head = (string) file_get_contents($file['tmp_name'], false, null, 0, 4);
if (!(($ext === 'pdf' && $head === '%PDF') || ($ext === 'docx' && $head === "PK\x03\x04"))) {
    fail('Only real PDF or DOCX files are accepted.');
}

try {
    $s = db()->prepare('SELECT * FROM job_openings WHERE id = ? AND is_open = 1');
    $s->execute([$jobId]);
    $job = $s->fetch();
    if (!$job) { fail('This role is no longer open.'); }

    $ip = client_ip();
    $s = db()->prepare('SELECT COUNT(*) FROM job_applications WHERE ip = ? AND created_at > (NOW() - INTERVAL 1 HOUR)');
    $s->execute([$ip]);
    if ((int) $s->fetchColumn() >= (int) cfg('apply_rate_limit', 5)) {
        fail('Too many applications from this connection. Please try again later.', 429);
    }
    $s = db()->prepare('SELECT COUNT(*) FROM job_applications WHERE job_id = ? AND email = ?');
    $s->execute([$jobId, $email]);
    if ((int) $s->fetchColumn() > 0) { fail('You have already applied for this role with this email address.', 409); }

    $text = ats_extract_text($file['tmp_name'], $ext);
    if (strlen($text) < ATS_MIN_CHARS) {
        fail('We could not read text from your CV. Upload a text-based PDF or DOCX (not a scan or image).');
    }
    $r = ats_score($text, $job['must_keywords'], $job['nice_keywords']);

    $stored = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!is_dir(ats_cv_dir()) && !mkdir(ats_cv_dir(), 0755, true)) {
        throw new RuntimeException('Cannot create CV folder');
    }
    if (!move_uploaded_file($file['tmp_name'], ats_cv_dir() . '/' . $stored)) {
        throw new RuntimeException('Cannot save CV');
    }

    try {
        db()->prepare(
            'INSERT INTO job_applications (job_id, job_title, full_name, email, phone, linkedin, portfolio, cover_note,
                cv_file, cv_original, cv_text, ats_score, matched_must, missing_must, matched_nice, ats_checks, ip)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $jobId, $job['title'], $name, $email, $phone, $links['linkedin'], $links['portfolio'], $note,
            $stored, substr(basename((string) $file['name']), -190), $text,
            $r['score'], $r['matched_must'], $r['missing_must'], $r['matched_nice'], $r['checks'], $ip,
        ]);
    } catch (Throwable $ex) {
        @unlink(ats_cv_dir() . '/' . $stored);
        throw $ex;
    }
} catch (Throwable $ex) {
    error_log('apply.php: ' . $ex->getMessage());
    fail('Something went wrong. Please try again later.', 500);
}

$notify = (string) cfg('notify_email', '');
if ($notify !== '') {
    $one = static fn(string $s): string => str_replace(["\r", "\n"], ' ', $s);
    @mail(
        $notify,
        'New job application: ' . $one($job['title']),
        "Name: {$one($name)}\nEmail: {$one($email)}\nATS score: {$r['score']}/100\n\nView it in Admin > Applications.\n",
        'From: ' . $one((string) cfg('from_email')) . "\r\nContent-Type: text/plain; charset=utf-8"
    );
}

json_out(['ok' => true]);
