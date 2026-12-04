<?php
require __DIR__ . '/lib.php';
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-cache');

$base = on_base_url();
$path = (string)parse_url($base, PHP_URL_PATH);
$path = $path === '' ? '/' : $path;

$o = ['User-agent: *', 'Allow: ' . $path];
$o[] = 'Disallow: ' . $path . 'admin/';
$o[] = 'Disallow: ' . $path . '_on/';
foreach (on_lines((string)on_cfg('sitemap.robots_extra')) as $l) {
    $o[] = $l;
}
if (on_cfg('sitemap.enabled', true)) {
    $o[] = '';
    $o[] = 'Sitemap: ' . $base . 'sitemap.xml';
}
echo implode("\n", $o) . "\n";
