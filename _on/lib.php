<?php
/**
 * ON LP Kit - núcleo compartilhado (configuração, armazenamento, validação).
 * Sem banco de dados: tudo fica em arquivos JSON dentro de admin/data/.
 */
if (!defined('ON_ROOT')) {
    define('ON_ROOT', str_replace('\\', '/', dirname(__DIR__)));
}
define('ON_DATA', ON_ROOT . '/admin/data');
define('ON_GUARD', "<?php http_response_code(403); exit; ?>\n");

function e($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/* ---------- armazenamento (arquivo .php com guarda + JSON) ---------- */

function on_store_path(string $name): string
{
    return ON_DATA . '/' . preg_replace('~[^a-z0-9_-]~i', '', $name) . '.php';
}

function on_store_decode(string $raw): array
{
    if (strncmp($raw, ON_GUARD, strlen(ON_GUARD)) === 0) {
        $raw = substr($raw, strlen(ON_GUARD));
    }
    $j = json_decode($raw, true);
    return is_array($j) ? $j : [];
}

function on_store_read(string $name): array
{
    $f = on_store_path($name);
    if (!is_file($f)) {
        return [];
    }
    $raw = @file_get_contents($f);
    return $raw === false ? [] : on_store_decode($raw);
}

function on_store_write(string $name, array $data): bool
{
    if (!is_dir(ON_DATA)) {
        @mkdir(ON_DATA, 0755, true);
    }
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    return @file_put_contents(on_store_path($name), ON_GUARD . $json, LOCK_EX) !== false;
}

/** Leitura + escrita atômica (com flock) de um arquivo de dados. */
function on_store_update(string $name, callable $fn): bool
{
    if (!is_dir(ON_DATA)) {
        @mkdir(ON_DATA, 0755, true);
    }
    $h = @fopen(on_store_path($name), 'c+');
    if (!$h) {
        return false;
    }
    flock($h, LOCK_EX);
    $raw = stream_get_contents($h);
    $data = $raw ? on_store_decode($raw) : [];
    $data = $fn($data);
    ftruncate($h, 0);
    rewind($h);
    fwrite($h, ON_GUARD . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    fflush($h);
    flock($h, LOCK_UN);
    fclose($h);
    return true;
}

/* ---------- configuração ---------- */

/** Estrutura completa com valores neutros (garante que toda chave exista). */
function on_base_defaults(): array
{
    return [
        'site' => ['name' => 'ON Solutions Brasil', 'url' => '', 'lang' => 'pt-BR', 'locale' => 'pt_BR'],
        'seo' => [
            'title' => '', 'description' => '', 'keywords' => '', 'author' => '',
            'canonical' => '', 'robots_index' => true, 'robots_follow' => true, 'max_snippet' => true,
            'hreflang' => true, 'legal_robots' => 'noindex,follow',
            'og_title' => '', 'og_description' => '', 'og_image' => '', 'og_image_alt' => '', 'og_image_wide' => false,
            'twitter_site' => '',
            'google_verification' => '', 'bing_verification' => '', 'facebook_domain_verification' => '',
        ],
        'schema' => [
            'enabled' => true, 'org_name' => '', 'org_url' => '', 'org_logo' => '', 'phone' => '', 'email' => '',
            'contact_phone' => '', 'street' => '', 'city' => '', 'region' => '', 'postal' => '', 'country' => 'BR',
            'same_as' => '', 'service_name' => '', 'service_type' => '', 'area_served' => 'Brasil', 'faq' => true,
        ],
        'contact' => [
            'wa_number' => '', 'wa_display' => '', 'email' => '', 'append_origin' => true,
            'display_orig' => '', 'email_orig' => '',
        ],
        'track' => [
            'gtm' => '', 'ga4' => '', 'gads' => '', 'gads_label' => '', 'fb_pixel' => '', 'tiktok' => '',
            'linkedin' => '', 'clarity' => '', 'hotjar' => '', 'hotjar_ver' => '6', 'uet' => '',
            'head_code' => '', 'body_open_code' => '', 'body_end_code' => '',
            'skip_admin' => true, 'click_log' => true, 'scroll' => true,
        ],
        'smtp' => [
            'host' => '', 'port' => '587', 'secure' => 'tls', 'user' => '', 'pass' => '',
            'from_email' => '', 'from_name' => '', 'reply_to' => '', 'notify_to' => '',
        ],
        'sitemap' => ['enabled' => true, 'extra_urls' => '', 'robots_extra' => ''],
        'admin' => ['user' => 'admin', 'hash' => ''],
    ];
}

function on_defaults(): array
{
    static $d = null;
    if ($d === null) {
        $f = ON_ROOT . '/admin/defaults.php';
        $d = on_merge(on_base_defaults(), is_file($f) ? (array)(require $f) : []);
    }
    return $d;
}

function on_merge(array $base, array $over): array
{
    foreach ($over as $k => $v) {
        if (is_array($v) && isset($base[$k]) && is_array($base[$k]) && $v !== [] && array_keys($v) !== range(0, count($v) - 1)) {
            $base[$k] = on_merge($base[$k], $v);
        } else {
            $base[$k] = $v;
        }
    }
    return $base;
}

function on_config(bool $fresh = false): array
{
    static $c = null;
    if ($c === null || $fresh) {
        $c = on_merge(on_defaults(), on_store_read('config'));
    }
    return $c;
}

function on_cfg(string $path, $default = '')
{
    $v = on_config();
    foreach (explode('.', $path) as $p) {
        if (!is_array($v) || !array_key_exists($p, $v)) {
            return $default;
        }
        $v = $v[$p];
    }
    return $v;
}

function on_save_config(array $cfg): bool
{
    $ok = on_store_write('config', $cfg);
    on_config(true);
    return $ok;
}

/* ---------- validação de IDs de ferramentas ---------- */

function on_id_rules(): array
{
    return [
        'gtm'        => ['~^GTM-[A-Z0-9]{4,10}$~', 'GTM-XXXXXXX'],
        'ga4'        => ['~^G-[A-Z0-9]{4,14}$~', 'G-XXXXXXXXXX'],
        'gads'       => ['~^AW-\d{6,14}$~', 'AW-123456789'],
        'gads_label' => ['~^[A-Za-z0-9_-]{6,40}$~', 'abcDEF123_xyz'],
        'fb_pixel'   => ['~^\d{8,20}$~', '1234567890123456'],
        'tiktok'     => ['~^[A-Z0-9]{8,30}$~', 'C1234567890ABCDEF'],
        'linkedin'   => ['~^\d{4,12}$~', '1234567'],
        'clarity'    => ['~^[a-z0-9]{6,14}$~', 'abcd1234ef'],
        'hotjar'     => ['~^\d{4,10}$~', '1234567'],
        'uet'        => ['~^\d{5,12}$~', '12345678'],
    ];
}

function on_id_ok(string $type, string $v): bool
{
    $r = on_id_rules();
    return $v === '' || (isset($r[$type]) && preg_match($r[$type][0], $v) === 1);
}

/* ---------- URL base ---------- */

function on_base_url(): string
{
    $u = trim((string)on_cfg('site.url'));
    if ($u === '') {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        $dir = preg_replace('~/(admin|_on)$~', '', $dir);
        $u = ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir . '/';
    }
    return rtrim($u, '/') . '/';
}

function on_abs(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    if (preg_match('~^(https?:)?//~i', $url)) {
        return $url;
    }
    return on_base_url() . ltrim($url, '/');
}

function on_lines(string $s): array
{
    $o = [];
    foreach (preg_split('~\R~', $s) as $l) {
        $l = trim($l);
        if ($l !== '') {
            $o[] = $l;
        }
    }
    return $o;
}

function on_is_bot(): bool
{
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    return $ua === '' || preg_match('~bot|crawl|spider|slurp|bing|facebookexternalhit|preview|headless|lighthouse|pagespeed|curl|wget|python|monitor|uptime~i', $ua) === 1;
}

function on_stats_inc(callable $fn): void
{
    on_store_update('stats', function (array $s) use ($fn) {
        $s['days'] = $s['days'] ?? [];
        $day = date('Y-m-d');
        $s['days'][$day] = $s['days'][$day] ?? [];
        $fn($s['days'][$day]);
        ksort($s['days']);
        while (count($s['days']) > 120) {
            array_shift($s['days']);
        }
        return $s;
    });
}

function on_bucket_inc(array &$d, string $bucket, string $key, int $max = 40): void
{
    $key = mb_substr(trim(preg_replace('~[\x00-\x1F]+~', ' ', $key)), 0, 60);
    if ($key === '') {
        return;
    }
    $d[$bucket] = $d[$bucket] ?? [];
    if (!isset($d[$bucket][$key]) && count($d[$bucket]) >= $max) {
        $key = '(outros)';
    }
    $d[$bucket][$key] = ($d[$bucket][$key] ?? 0) + 1;
}
