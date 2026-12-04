<?php
/** Recebe eventos do track.js (visita, clique, rolagem) e soma nos contadores diários. */
require __DIR__ . '/lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !on_cfg('track.click_log', true) || on_is_bot() || !empty($_COOKIE['on_notrack'])) {
    http_response_code(204);
    exit;
}
$raw = file_get_contents('php://input', false, null, 0, 2048);
$d = json_decode((string)$raw, true);
if (!is_array($d)) {
    http_response_code(204);
    exit;
}

$type = (string)($d['t'] ?? '');
$clean = static function ($v, $n = 60): string {
    return mb_substr(trim(preg_replace('~[^\p{L}\p{N} ._:/@#|+-]+~u', '', (string)$v)), 0, $n);
};
$label = $clean($d['l'] ?? '');
$src = $clean($d['s'] ?? '');
$cmp = $clean($d['c'] ?? '');
$kw = $clean($d['k'] ?? '');
$dev = ($d['m'] ?? '') ? 'mobile' : 'desktop';

on_stats_inc(function (array &$day) use ($type, $label, $src, $cmp, $kw, $dev, $d) {
    switch ($type) {
        case 'view':
            $day['v'] = ($day['v'] ?? 0) + 1;
            if (!empty($d['u'])) {
                $day['u'] = ($day['u'] ?? 0) + 1;
                on_bucket_inc($day, 'src', $src !== '' ? $src : '(direto)');
                if ($cmp !== '') {
                    on_bucket_inc($day, 'cmp', $cmp);
                }
                if ($kw !== '') {
                    on_bucket_inc($day, 'kw', $kw);
                }
                on_bucket_inc($day, 'dev', $dev);
            }
            break;
        case 'wa':
            $day['w'] = ($day['w'] ?? 0) + 1;
            on_bucket_inc($day, 'pos', $label !== '' ? $label : 'link');
            if ($cmp !== '') {
                on_bucket_inc($day, 'wcmp', $cmp);
            }
            break;
        case 'click':
            on_bucket_inc($day, 'clk', $label, 60);
            break;
        case 'scroll':
            if (in_array($label, ['25', '50', '75', '100'], true)) {
                on_bucket_inc($day, 'scr', $label, 4);
            }
            break;
    }
});
echo '{"ok":true}';
