<?php
require __DIR__ . '/lib.php';

if (!on_cfg('sitemap.enabled', true) || !on_cfg('seo.robots_index', true)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Sitemap desativado.\n";
    exit;
}

$canon = trim((string)on_cfg('seo.canonical'));
$main = $canon !== '' ? on_abs($canon) : on_base_url();
$mtimes = [@filemtime(ON_ROOT . '/index.html'), @filemtime(on_store_path('config'))];
$last = date('Y-m-d', (int)max($mtimes));

$urls = [[$main, $last]];
foreach (on_lines((string)on_cfg('sitemap.extra_urls')) as $u) {
    $abs = on_abs($u);
    if ($abs !== '' && $abs !== $main) {
        $urls[] = [$abs, $last];
    }
}

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: no-cache');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as [$u, $d]) {
    echo "  <url>\n    <loc>" . e($u) . "</loc>\n    <lastmod>" . $d . "</lastmod>\n    <changefreq>monthly</changefreq>\n    <priority>1.0</priority>\n  </url>\n";
}
echo "</urlset>\n";
