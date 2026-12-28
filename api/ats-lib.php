<?php
declare(strict_types=1);

// ATS helpers: CV text extraction, keyword matching and scoring.
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'ats-lib.php') {
    http_response_code(403);
    exit;
}

const ATS_MAX_BYTES = 2097152; // 2 MB
const ATS_MIN_CHARS = 200;     // less text than this = scanned / image-only CV
const ATS_STATUS    = ['new' => 'New', 'reviewing' => 'Reviewing', 'shortlisted' => 'Shortlisted', 'interview' => 'Interview', 'hired' => 'Hired', 'rejected' => 'Rejected'];

function ats_cv_dir(): string
{
    return dirname(__DIR__) . '/uploads/cvs';
}

/** Returns plain text from a PDF or DOCX file, or '' if it cannot be read. */
function ats_extract_text(string $path, string $ext): string
{
    try {
        if ($ext === 'pdf') {
            require_once __DIR__ . '/vendor/pdfparser/autoload.php';
            $config = new \Smalot\PdfParser\Config();
            $config->setRetainImageContent(false);
            $config->setDecodeMemoryLimit(20 * 1024 * 1024);
            $text = (new \Smalot\PdfParser\Parser([], $config))->parseFile($path)->getText();
        } else {
            $text = ats_docx_text($path);
        }
    } catch (Throwable $ex) {
        error_log('ats extract: ' . $ex->getMessage());
        return '';
    }
    if (function_exists('iconv')) {
        $text = (string) @iconv('UTF-8', 'UTF-8//IGNORE', $text);
    }
    $text = str_replace("\0", '', $text);
    return trim(substr($text, 0, 200000));
}

function ats_docx_text(string $path): string
{
    if (!class_exists('ZipArchive')) {
        return '';
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        return '';
    }
    $text = '';
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        // Body, headers and footers; the size cap guards against zip bombs.
        if (!preg_match('#^word/(document|header\d*|footer\d*)\.xml$#', $stat['name']) || $stat['size'] > 8 * 1024 * 1024) {
            continue;
        }
        $xml = (string) $zip->getFromIndex($i);
        $xml = preg_replace(['#</w:p>#', '#<w:(tab|br)\b[^>]*/>#'], ["\n", ' '], $xml);
        $text .= html_entity_decode(strip_tags((string) $xml), ENT_QUOTES | ENT_XML1, 'UTF-8') . "\n";
    }
    $zip->close();
    return $text;
}

/** "React, JavaScript|JS" => ['React', 'JavaScript|JS'] */
function ats_keywords(string $list): array
{
    return array_values(array_filter(array_map('trim', preg_split('/[,\r\n]+/', $list) ?: []), 'strlen'));
}

function ats_label(string $keyword): string
{
    return trim(explode('|', $keyword)[0]);
}

/** Whole-word match; "|" separates synonyms; spaces and hyphens are interchangeable. */
function ats_has(string $text, string $keyword): bool
{
    foreach (explode('|', $keyword) as $alias) {
        $words = preg_split('/[\s\-]+/', trim($alias), -1, PREG_SPLIT_NO_EMPTY);
        if (!$words) {
            continue;
        }
        $body = implode('[\s\-]*', array_map(static fn($w) => preg_quote($w, '/'), $words));
        if (preg_match('/(?<![a-z0-9])' . $body . '(?![a-z0-9+#])/i', $text) === 1) {
            return true;
        }
    }
    return false;
}

/**
 * Score 0-100: required keywords 70, preferred keywords 20, CV readability checks 10.
 * A job without preferred (or required) keywords gives that weight to the other list.
 */
function ats_score(string $text, string $must, string $nice): array
{
    $must = ats_keywords($must);
    $nice = ats_keywords($nice);
    $hit = $miss = $bonus = [];
    foreach ($must as $k) {
        if (ats_has($text, $k)) { $hit[] = ats_label($k); } else { $miss[] = ats_label($k); }
    }
    foreach ($nice as $k) {
        if (ats_has($text, $k)) { $bonus[] = ats_label($k); }
    }

    $checks = [
        'Email address'      => preg_match('/[^\s@]+@[^\s@]+\.[a-z]{2,}/i', $text) === 1,
        'Phone number'       => preg_match('/\+?\d[\d\s()\-]{7,}\d/', $text) === 1,
        'Skills section'     => preg_match('/\b(skills|technologies|tech stack|competencies)\b/i', $text) === 1,
        'Experience/projects' => preg_match('/\b(experience|employment|work history|projects)\b/i', $text) === 1,
        'Education section'  => preg_match('/\b(education|qualifications|degree|university)\b/i', $text) === 1,
    ];

    $mustWeight = $must ? ($nice ? 70 : 90) : 0;
    $niceWeight = $nice ? ($must ? 20 : 90) : 0;
    $score = ($must ? $mustWeight * count($hit) / count($must) : 0)
           + ($nice ? $niceWeight * count($bonus) / count($nice) : 0)
           + 10 * count(array_filter($checks)) / count($checks);

    return [
        'score'        => (int) round($score),
        'matched_must' => implode(', ', $hit),
        'missing_must' => implode(', ', $miss),
        'matched_nice' => implode(', ', $bonus),
        'checks'       => implode(', ', array_keys(array_filter($checks))),
    ];
}
