<?php
declare(strict_types=1);
require __DIR__ . '/../api/bootstrap.php';
require __DIR__ . '/../api/seo-lib.php';
require __DIR__ . '/_layout.php';

$user = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    [$clean, $errors] = seo_clean($_POST);

    if ($errors) {
        flash(implode(' ', $errors), 'err');
        redirect('market-seo.php');
    }

    try {
        $cached = seo_save($clean);
        seo_purge_legacy();
        flash($cached
            ? 'Market SEO saved. It is live on all pages now.'
            : 'Saved to the database, but api/cache/ is not writable, so pages read the database on every visit. Make api/cache/ writable.',
            $cached ? 'ok' : 'err');
    } catch (Throwable $ex) {
        error_log('market-seo save: ' . $ex->getMessage());
        flash('Database error. Nothing was saved.', 'err');
    }
    redirect('market-seo.php');
}

$s = seo_defaults();
try {
    seo_ensure_table();
    seo_purge_legacy(); // drops the old Sri Lanka SEO rows, LKR rate and cache file
    $s = seo_load();
} catch (Throwable $ex) {
    error_log('market-seo load: ' . $ex->getMessage());
    flash('Could not reach the database. Showing defaults.', 'err');
}

$selected = array_keys(seo_selected_markets($s));
$preview = $s['site_url'] !== ''
    ? seo_head_snippet($s, 'index')
    : 'Set a valid Site URL to see the preview.';

admin_header('Market SEO (USA · UK · Australia)', 'marketseo', $user);
?>
<p class="muted">Added to every page's <code>&lt;head&gt;</code> by the server at request time (hreflang, locale and structured data), and to the sitemap. The HTML files are not edited. Leave phone and email empty if you don't want them published.</p>

<section class="panel">
    <h2>Settings</h2>
    <form method="post" autocomplete="off">
        <?= csrf_field() ?>
        <div class="grid-form">
            <label class="check wide"><input type="checkbox" name="enabled" value="1" <?= $s['enabled'] === '1' ? 'checked' : '' ?>> Enable market SEO (head tags, structured data and sitemap hreflang)</label>

            <label>Business name<input name="business_name" value="<?= e($s['business_name']) ?>" maxlength="120" required></label>
            <label>Site URL<input name="site_url" value="<?= e($s['site_url']) ?>" maxlength="190" required placeholder="https://codecrafters.com.lk"></label>

            <label class="wide">Description<textarea name="description" rows="2" maxlength="300"><?= e($s['description']) ?></textarea></label>

            <label>Phone<input name="telephone" value="<?= e($s['telephone']) ?>" maxlength="30" placeholder="+1 555 123 4567"></label>
            <label>Email<input name="email" type="email" value="<?= e($s['email']) ?>" maxlength="190"></label>

            <div class="wide">
                <strong>Target markets</strong><br>
                <?php foreach (seo_markets() as $code => [$hreflang, $country]): ?>
                    <label class="check" style="display:inline-flex;margin-right:18px">
                        <input type="checkbox" name="markets[]" value="<?= e($code) ?>" <?= in_array($code, $selected, true) ? 'checked' : '' ?>>
                        <?= e($country) ?> (<?= e($hreflang) ?>)
                    </label>
                <?php endforeach; ?>
            </div>

            <label class="wide">Profile links (one per line: Google Business Profile, Facebook, LinkedIn…)
                <textarea name="same_as" rows="3" placeholder="https://"><?= e($s['same_as']) ?></textarea>
            </label>
        </div>
        <div class="actions"><button class="btn" type="submit">Save Market SEO</button></div>
    </form>
</section>

<section class="panel">
    <h2>Preview (home page head block)</h2>
    <textarea readonly rows="22" style="font-family:ui-monospace,Consolas,monospace;font-size:13px"><?= e($preview) ?></textarea>
    <p class="muted">Check it with Google's Rich Results Test after saving.</p>
</section>
<?php admin_footer();
