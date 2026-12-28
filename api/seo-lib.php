<?php
declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'seo-lib.php') {
    http_response_code(403);
    exit;
}

/**
 * Market SEO for the USA, UK and Australia (backend only).
 * Nothing here is written into the .html files. seo-render.php injects the
 * output into the <head> at request time, and sitemap.php adds hreflang.
 */

/** slug => [html file, sitemap priority, sitemap changefreq] */
function seo_pages(): array
{
    return [
        'index'                => ['index.html',               '1.0', 'weekly'],
        'software-development' => ['software-development.html', '0.9', 'monthly'],
        'web-design'           => ['web-design.html',           '0.9', 'monthly'],
        'website-maintenance'  => ['website-maintenance.html',  '0.8', 'monthly'],
        'seo'                  => ['seo.html',                  '0.9', 'monthly'],
        'mobile-app'           => ['mobile-app.html',           '0.9', 'monthly'],
        'ai-solutions'         => ['ai-solutions.html',         '0.9', 'monthly'],
        'finance'              => ['finance.html',              '0.7', 'monthly'],
        'education'            => ['education.html',            '0.7', 'monthly'],
        'retail'               => ['retail.html',               '0.7', 'monthly'],
        'logistics'            => ['logistics.html',            '0.7', 'monthly'],
        'work'                 => ['work.html',                 '0.6', 'monthly'],
        'careers'              => ['careers.html',              '0.5', 'monthly'],
    ];
}

/** code => [hreflang, country name, og:locale] */
function seo_markets(): array
{
    return [
        'US' => ['en-US', 'United States', 'en_US'],
        'GB' => ['en-GB', 'United Kingdom', 'en_GB'],
        'AU' => ['en-AU', 'Australia',      'en_AU'],
    ];
}

function seo_defaults(): array
{
    return [
        'enabled'       => '1',
        'site_url'      => 'https://codecrafters.com.lk',
        'business_name' => 'CodeCrafters',
        'description'   => 'CodeCrafters is a software development, web design, mobile app development and SEO company serving businesses in the USA, UK and Australia.',
        'telephone'     => '',
        'email'         => '',
        'markets'       => 'US,GB,AU',
        'same_as'       => '',
    ];
}

function seo_selected_markets(array $s): array
{
    $all = seo_markets();
    $out = [];
    foreach (explode(',', (string) ($s['markets'] ?? '')) as $code) {
        $code = strtoupper(trim($code));
        if (isset($all[$code])) {
            $out[$code] = $all[$code];
        }
    }
    return $out;
}

function seo_cache_path(): string
{
    return __DIR__ . '/cache/market-seo.json';
}

function seo_ensure_table(): void
{
    db()->exec(
        'CREATE TABLE IF NOT EXISTS seo_settings (
            skey       VARCHAR(60) NOT NULL PRIMARY KEY,
            svalue     TEXT        NOT NULL,
            updated_at TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
}

/**
 * Removes the old Sri Lanka SEO rows, the old LKR exchange rate and the old
 * cache file. Admin pages only; safe to run repeatedly.
 */
function seo_purge_legacy(): void
{
    try {
        seo_ensure_table();
        $keys = ['usd_lkr_rate', 'enabled', 'site_url', 'business_name', 'description', 'telephone', 'email',
                 'street', 'locality', 'region', 'postal_code', 'lat', 'lng', 'service_areas', 'same_as'];
        $in = implode(',', array_fill(0, count($keys), '?'));
        db()->prepare("DELETE FROM seo_settings WHERE skey IN ($in)")->execute($keys);
    } catch (Throwable $ex) {
        error_log('seo_purge_legacy: ' . $ex->getMessage());
    }
    $old = __DIR__ . '/cache/local-seo.json';
    if (is_file($old)) {
        @unlink($old);
    }
}

function seo_cache_write(array $s): bool
{
    $dir = dirname(seo_cache_path());
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return false;
    }
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    return @file_put_contents(seo_cache_path(), json_encode($s, JSON_UNESCAPED_UNICODE), LOCK_EX) !== false;
}

/** Cache file first (no DB hit per page view), then DB, then defaults. */
function seo_load(): array
{
    $d = seo_defaults();

    $f = seo_cache_path();
    if (is_file($f)) {
        $j = json_decode((string) @file_get_contents($f), true);
        if (is_array($j)) {
            return array_merge($d, array_intersect_key($j, $d));
        }
    }

    try {
        $st = db()->prepare('SELECT svalue FROM seo_settings WHERE skey = ?');
        $st->execute(['market_seo']);
        $raw = $st->fetchColumn();
        if ($raw !== false) {
            $j = json_decode((string) $raw, true);
            if (is_array($j)) {
                $d = array_merge($d, array_intersect_key($j, $d));
                seo_cache_write($d);
            }
        }
    } catch (Throwable $ex) {
        error_log('seo_load: ' . $ex->getMessage());
    }
    return $d;
}

/** @return array{0: array, 1: string[]} [clean settings, errors] */
function seo_clean(array $in): array
{
    $errors = [];
    $s = [];

    $t = function (string $key, int $max, string $label) use ($in, &$errors): string {
        $v = trim((string) ($in[$key] ?? ''));
        $v = preg_replace('/\s+/u', ' ', $v) ?? $v;
        if (mb_strlen($v) > $max) {
            $errors[] = "$label is too long (max $max characters).";
            $v = '';
        }
        return $v;
    };

    $s['enabled']       = !empty($in['enabled']) ? '1' : '0';
    $s['business_name'] = $t('business_name', 120, 'Business name');
    $s['description']   = $t('description', 300, 'Description');

    if ($s['business_name'] === '') {
        $errors[] = 'Business name is required.';
    }

    $url = rtrim(trim((string) ($in['site_url'] ?? '')), '/');
    $parts = parse_url($url);
    if (!filter_var($url, FILTER_VALIDATE_URL) || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
        $errors[] = 'Site URL must be a full URL such as https://codecrafters.com.lk';
        $url = '';
    }
    $s['site_url'] = $url;

    $tel = trim((string) ($in['telephone'] ?? ''));
    if (!preg_match('/^[0-9+()\-\s]{0,30}$/', $tel)) {
        $errors[] = 'Phone may only contain digits, spaces, + ( ) and -.';
        $tel = '';
    }
    $s['telephone'] = $tel;

    $email = trim((string) ($in['email'] ?? ''));
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Email address is not valid.';
        $email = '';
    }
    $s['email'] = $email;

    $markets = [];
    foreach ((array) ($in['markets'] ?? []) as $code) {
        $code = strtoupper(trim((string) $code));
        if (isset(seo_markets()[$code])) {
            $markets[$code] = $code;
        }
    }
    if (!$markets) {
        $errors[] = 'Select at least one target market.';
    }
    $s['markets'] = implode(',', array_keys($markets));

    $links = [];
    foreach (preg_split('/\R/u', (string) ($in['same_as'] ?? '')) ?: [] as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        $p = parse_url($line);
        if (!filter_var($line, FILTER_VALIDATE_URL) || !in_array($p['scheme'] ?? '', ['http', 'https'], true)) {
            $errors[] = "Profile link is not a valid URL: $line";
            continue;
        }
        $links[$line] = $line;
    }
    if (count($links) > 10) {
        $errors[] = 'Maximum 10 profile links.';
    }
    $s['same_as'] = implode("\n", array_slice(array_values($links), 0, 10));

    return [$s, $errors];
}

function seo_save(array $s): bool
{
    seo_ensure_table();
    db()->prepare(
        'INSERT INTO seo_settings (skey, svalue) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)'
    )->execute(['market_seo', json_encode($s, JSON_UNESCAPED_UNICODE)]);
    return seo_cache_write($s);
}

function seo_page_url(array $s, string $slug): string
{
    $base = rtrim($s['site_url'], '/');
    return $slug === 'index' ? $base . '/' : $base . '/' . $slug . '.html';
}

function seo_lines(string $v): array
{
    return array_values(array_filter(array_map('trim', preg_split('/\R/u', $v) ?: []), 'strlen'));
}

function seo_jsonld(array $s): array
{
    $base = rtrim($s['site_url'], '/');

    $area = [];
    foreach (seo_selected_markets($s) as [, $country]) {
        $area[] = ['@type' => 'Country', 'name' => $country];
    }

    $ld = [
        '@context'          => 'https://schema.org',
        '@type'             => 'ProfessionalService',
        '@id'               => $base . '/#market-seo',
        'name'              => $s['business_name'],
        'url'               => $base . '/',
        'description'       => $s['description'],
        'logo'              => $base . '/img/logo.png',
        'image'             => $base . '/img/logo.png',
        'areaServed'        => $area,
        'availableLanguage' => 'English',
    ];
    if ($s['telephone'] !== '') {
        $ld['telephone'] = $s['telephone'];
    }
    if ($s['email'] !== '') {
        $ld['email'] = $s['email'];
    }
    $same = seo_lines($s['same_as']);
    if ($same) {
        $ld['sameAs'] = $same;
    }
    return $ld;
}

function seo_esc(string $v): string
{
    return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** The block injected before </head>. */
function seo_head_snippet(array $s, string $slug): string
{
    $url = seo_esc(seo_page_url($s, $slug));

    $o   = [];
    $o[] = '<!-- market-seo:start -->';
    foreach (seo_selected_markets($s) as [$hreflang, , $ogLocale]) {
        if ($ogLocale !== 'en_US') { // en_US is already the page's og:locale
            $o[] = '<meta property="og:locale:alternate" content="' . seo_esc($ogLocale) . '">';
        }
        $o[] = '<link rel="alternate" hreflang="' . seo_esc($hreflang) . '" href="' . $url . '">';
    }
    $o[] = '<link rel="alternate" hreflang="x-default" href="' . $url . '">';
    $o[] = '<script type="application/ld+json">' . "\n"
        . json_encode(seo_jsonld($s), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_HEX_TAG | JSON_HEX_AMP)
        . "\n    </script>";
    $o[] = '<!-- market-seo:end -->';

    return '    ' . implode("\n    ", $o) . "\n";
}
