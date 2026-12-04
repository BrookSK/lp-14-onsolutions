<?php
/**
 * Entrega as páginas .html aplicando SEO, schema.org, pixels e códigos
 * configurados no painel (/admin). Se algo falhar, entrega o HTML original.
 */
require __DIR__ . '/lib.php';

function on_page_url(string $rel, bool $main): string
{
    if ($main) {
        $c = trim((string)on_cfg('seo.canonical'));
        return $c !== '' ? on_abs($c) : on_base_url();
    }
    $p = preg_replace('~(index)?\.html$~i', '', $rel);
    return on_base_url() . ltrim($p, '/');
}

function on_head_block(string $html, string $rel, bool $main, array $c): string
{
    $s = $c['seo'];
    $site = $c['site'];
    $url = on_page_url($rel, $main);

    // título e descrição: nas páginas legais mantém o que já existe no arquivo
    $title = $s['title'];
    $desc = $s['description'];
    if (!$main) {
        $title = preg_match('~<title>(.*?)</title>~is', $html, $m) ? trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8')) : $title;
        $desc = preg_match('~<meta\s+name="description"\s+content="([^"]*)"~i', $html, $m) ? html_entity_decode($m[1], ENT_QUOTES, 'UTF-8') : '';
    }

    $robots = [];
    if ($main) {
        $robots[] = !empty($s['robots_index']) ? 'index' : 'noindex';
        $robots[] = !empty($s['robots_follow']) ? 'follow' : 'nofollow';
        if (!empty($s['robots_index']) && !empty($s['max_snippet'])) {
            $robots[] = 'max-snippet:-1';
            $robots[] = 'max-image-preview:large';
            $robots[] = 'max-video-preview:-1';
        }
        $robotsStr = implode(',', $robots);
    } else {
        $robotsStr = trim((string)$s['legal_robots']) ?: 'noindex,follow';
    }

    $o = [];
    $o[] = '<title>' . e($title) . '</title>';
    if ($desc !== '') {
        $o[] = '<meta name="description" content="' . e($desc) . '">';
    }
    if ($main && trim((string)$s['keywords']) !== '') {
        $o[] = '<meta name="keywords" content="' . e($s['keywords']) . '">';
    }
    $o[] = '<meta name="robots" content="' . e($robotsStr) . '">';
    if (trim((string)$s['author']) !== '') {
        $o[] = '<meta name="author" content="' . e($s['author']) . '">';
    }
    $o[] = '<link rel="canonical" href="' . e($url) . '">';
    if ($main && !empty($s['hreflang'])) {
        $o[] = '<link rel="alternate" hreflang="' . e($site['lang']) . '" href="' . e($url) . '">';
        $o[] = '<link rel="alternate" hreflang="x-default" href="' . e($url) . '">';
    }

    // Open Graph / Twitter
    $ogTitle = $main && trim((string)$s['og_title']) !== '' ? $s['og_title'] : $title;
    $ogDesc = $main && trim((string)$s['og_description']) !== '' ? $s['og_description'] : $desc;
    $img = on_abs((string)$s['og_image']);
    $o[] = '<meta property="og:type" content="website">';
    $o[] = '<meta property="og:site_name" content="' . e($site['name']) . '">';
    $o[] = '<meta property="og:locale" content="' . e($site['locale']) . '">';
    $o[] = '<meta property="og:title" content="' . e($ogTitle) . '">';
    if ($ogDesc !== '') {
        $o[] = '<meta property="og:description" content="' . e($ogDesc) . '">';
    }
    $o[] = '<meta property="og:url" content="' . e($url) . '">';
    if ($img !== '') {
        $o[] = '<meta property="og:image" content="' . e($img) . '">';
        if (trim((string)$s['og_image_alt']) !== '') {
            $o[] = '<meta property="og:image:alt" content="' . e($s['og_image_alt']) . '">';
        }
        if (!empty($s['og_image_wide'])) {
            $o[] = '<meta property="og:image:width" content="1200">';
            $o[] = '<meta property="og:image:height" content="630">';
        }
    }
    $o[] = '<meta name="twitter:card" content="' . ($img !== '' && !empty($s['og_image_wide']) ? 'summary_large_image' : 'summary') . '">';
    $o[] = '<meta name="twitter:title" content="' . e($ogTitle) . '">';
    if ($ogDesc !== '') {
        $o[] = '<meta name="twitter:description" content="' . e($ogDesc) . '">';
    }
    if ($img !== '') {
        $o[] = '<meta name="twitter:image" content="' . e($img) . '">';
    }
    if (trim((string)$s['twitter_site']) !== '') {
        $o[] = '<meta name="twitter:site" content="' . e($s['twitter_site']) . '">';
    }

    // verificações de propriedade
    foreach ([
        'google_verification' => 'google-site-verification',
        'bing_verification' => 'msvalidate.01',
        'facebook_domain_verification' => 'facebook-domain-verification',
    ] as $k => $n) {
        if (trim((string)$s[$k]) !== '') {
            $o[] = '<meta name="' . $n . '" content="' . e($s[$k]) . '">';
        }
    }

    // schema.org
    if ($main && !empty($c['schema']['enabled'])) {
        $o[] = on_jsonld($html, $url, $title, $desc, $img, $c);
    }

    return implode("\n", $o);
}

function on_jsonld(string $html, string $url, string $title, string $desc, string $img, array $c): string
{
    $sc = $c['schema'];
    $orgId = rtrim(on_base_url(), '/') . '/#organization';
    $org = [
        '@type' => 'Organization',
        '@id' => $orgId,
        'name' => $sc['org_name'] ?: $c['site']['name'],
        'url' => $sc['org_url'] ?: on_base_url(),
    ];
    if (trim((string)$sc['org_logo']) !== '') {
        $org['logo'] = on_abs($sc['org_logo']);
    }
    if (trim((string)$sc['phone']) !== '') {
        $org['telephone'] = $sc['phone'];
    }
    if (trim((string)$sc['email']) !== '') {
        $org['email'] = $sc['email'];
    }
    $sameAs = on_lines((string)$sc['same_as']);
    if ($sameAs) {
        $org['sameAs'] = $sameAs;
    }
    if (trim((string)$sc['city']) !== '' || trim((string)$sc['street']) !== '') {
        $org['address'] = array_filter([
            '@type' => 'PostalAddress',
            'streetAddress' => $sc['street'],
            'addressLocality' => $sc['city'],
            'addressRegion' => $sc['region'],
            'postalCode' => $sc['postal'],
            'addressCountry' => $sc['country'] ?: 'BR',
        ], 'strlen');
    }
    if (trim((string)$sc['contact_phone']) !== '') {
        $org['contactPoint'] = [
            '@type' => 'ContactPoint',
            'telephone' => $sc['contact_phone'],
            'contactType' => 'sales',
            'areaServed' => 'BR',
            'availableLanguage' => ['Portuguese'],
        ];
    }

    $graph = [$org];
    $page = [
        '@type' => 'WebPage',
        '@id' => $url . '#webpage',
        'url' => $url,
        'name' => $title,
        'description' => $desc,
        'inLanguage' => $c['site']['lang'],
        'isPartOf' => ['@type' => 'WebSite', 'name' => $c['site']['name'], 'url' => on_base_url()],
        'about' => ['@id' => $orgId],
    ];
    if ($img !== '') {
        $page['primaryImageOfPage'] = ['@type' => 'ImageObject', 'url' => $img];
    }
    $graph[] = $page;

    if (trim((string)$sc['service_name']) !== '') {
        $svc = [
            '@type' => 'Service',
            '@id' => $url . '#service',
            'name' => $sc['service_name'],
            'serviceType' => $sc['service_type'] ?: $sc['service_name'],
            'description' => $desc,
            'provider' => ['@id' => $orgId],
            'areaServed' => $sc['area_served'] ?: 'Brasil',
            'url' => $url,
        ];
        $graph[] = $svc;
    }

    if (!empty($sc['faq']) && preg_match_all('~<details[^>]*>\s*<summary[^>]*>(.*?)</summary>\s*<p[^>]*>(.*?)</p>~is', $html, $m, PREG_SET_ORDER)) {
        $qa = [];
        foreach ($m as $x) {
            $q = trim(html_entity_decode(strip_tags($x[1]), ENT_QUOTES, 'UTF-8'));
            $a = trim(html_entity_decode(strip_tags($x[2]), ENT_QUOTES, 'UTF-8'));
            if ($q !== '' && $a !== '') {
                $qa[] = ['@type' => 'Question', 'name' => $q, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $a]];
            }
        }
        if ($qa) {
            $graph[] = ['@type' => 'FAQPage', '@id' => $url . '#faq', 'mainEntity' => $qa];
        }
    }

    $json = json_encode(['@context' => 'https://schema.org', '@graph' => $graph],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    return '<script type="application/ld+json">' . $json . '</script>';
}

function on_tracking_head(array $t): string
{
    $o = [];
    if ($t['fb_pixel'] !== '') {
        $id = $t['fb_pixel'];
        $o[] = "<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','{$id}');fbq('track','PageView');</script>";
    }
    if ($t['tiktok'] !== '') {
        $id = $t['tiktok'];
        $o[] = "<script>!function(w,d,t){w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=['page','track','identify','instances','debug','on','off','once','ready','alias','group','enableCookie','disableCookie'],ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);ttq.load=function(e){var i='https://analytics.tiktok.com/i18n/pixel/events.js';ttq._i=ttq._i||{},ttq._i[e]=[],ttq._i[e]._u=i,ttq._t=ttq._t||{},ttq._t[e]=+new Date,ttq._o=ttq._o||{},ttq._o[e]={};var o=document.createElement('script');o.type='text/javascript',o.async=!0,o.src=i+'?sdkid='+e+'&lib='+t;var a=document.getElementsByTagName('script')[0];a.parentNode.insertBefore(o,a)};ttq.load('{$id}');ttq.page()}(window,document,'ttq');</script>";
    }
    if ($t['linkedin'] !== '') {
        $id = $t['linkedin'];
        $o[] = "<script>_linkedin_partner_id='{$id}';window._linkedin_data_partner_ids=window._linkedin_data_partner_ids||[];window._linkedin_data_partner_ids.push(_linkedin_partner_id);(function(l){if(!l){window.lintrk=function(a,b){window.lintrk.q.push([a,b])};window.lintrk.q=[]}var s=document.getElementsByTagName('script')[0];var b=document.createElement('script');b.type='text/javascript';b.async=true;b.src='https://snap.licdn.com/li.lms-analytics/insight.min.js';s.parentNode.insertBefore(b,s)})(window.lintrk);</script>";
    }
    if ($t['clarity'] !== '') {
        $id = $t['clarity'];
        $o[] = "<script>(function(c,l,a,r,i,t,y){c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};t=l.createElement(r);t.async=1;t.src='https://www.clarity.ms/tag/'+i;y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y)})(window,document,'clarity','script','{$id}');</script>";
    }
    if ($t['hotjar'] !== '') {
        $id = $t['hotjar'];
        $v = (int)($t['hotjar_ver'] ?: 6);
        $o[] = "<script>(function(h,o,t,j,a,r){h.hj=h.hj||function(){(h.hj.q=h.hj.q||[]).push(arguments)};h._hjSettings={hjid:{$id},hjsv:{$v}};a=o.getElementsByTagName('head')[0];r=o.createElement('script');r.async=1;r.src=t+h._hjSettings.hjid+j+h._hjSettings.hjsv;a.appendChild(r)})(window,document,'https://static.hotjar.com/c/hotjar-','.js?sv=');</script>";
    }
    if ($t['uet'] !== '') {
        $id = $t['uet'];
        $o[] = "<script>(function(w,d,t,r,u){var f,n,i;w[u]=w[u]||[],f=function(){var o={ti:'{$id}',enableAutoSpaTracking:true};o.q=w[u],w[u]=new UET(o),w[u].push('pageLoad')},n=d.createElement(t),n.src=r,n.async=1,n.onload=n.onreadystatechange=function(){var s=this.readyState;s&&s!=='loaded'&&s!=='complete'||(f(),n.onload=n.onreadystatechange=null)},i=d.getElementsByTagName(t)[0],i.parentNode.insertBefore(n,i)})(window,document,'script','//bat.bing.com/bat.js','uetq');</script>";
    }
    if (trim((string)$t['head_code']) !== '') {
        $o[] = $t['head_code'];
    }
    return implode("\n", $o);
}

function on_tracking_body_open(array $t): string
{
    $o = [];
    if ($t['gtm'] !== '') {
        $o[] = '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . e($t['gtm']) . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>';
    }
    if ($t['fb_pixel'] !== '') {
        $o[] = '<noscript><img height="1" width="1" style="display:none" alt="" src="https://www.facebook.com/tr?id=' . e($t['fb_pixel']) . '&amp;ev=PageView&amp;noscript=1"></noscript>';
    }
    if (trim((string)$t['body_open_code']) !== '') {
        $o[] = $t['body_open_code'];
    }
    return implode("\n", $o);
}

function on_render(string $html, string $rel): string
{
    $c = on_config();
    $main = (bool)preg_match('~^(index|lp/[^/]+/index)\.html$~i', $rel);
    $up = str_repeat('../', substr_count($rel, '/'));
    $t = $c['track'];
    $skip = !empty($t['skip_admin']) && !empty($_COOKIE['on_notrack']);

    $block = on_head_block($html, $rel, $main, $c); // lê título/descrição originais antes de remover

    // 1) remove o que será reescrito
    $html = preg_replace('~<title>.*?</title>\s*~is', '', $html, 1);
    $html = preg_replace('~<meta\s+name="(description|robots|keywords|author)"[^>]*>\s*~i', '', $html);
    $html = preg_replace('~<link\s+rel="canonical"[^>]*>\s*~i', '', $html);

    // 2) bloco do <head>
    $cfgJs = [
        'root' => $up,
        'wa' => preg_replace('~\D~', '', (string)$c['contact']['wa_number']),
        'origin' => !empty($c['contact']['append_origin']),
        't' => $skip ? ['gtmId' => '', 'ga4Id' => '', 'gadsId' => '', 'gadsConversionLabel' => '']
            : ['gtmId' => $t['gtm'], 'ga4Id' => $t['ga4'], 'gadsId' => $t['gads'], 'gadsConversionLabel' => $t['gads_label']],
        'log' => !$skip && !empty($t['click_log']),
        'scroll' => !empty($t['scroll']),
        'page' => $main ? 'lp' : 'legal',
    ];
    $block .= "\n<script>window.ON_CFG=" . json_encode($cfgJs, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . ";</script>";
    if (!$skip) {
        $block .= "\n" . on_tracking_head($t);
    }
    $count = 0;
    $html = preg_replace('~</head>~i', str_replace(['\\', '$'], ['\\\\', '\\$'], $block) . "\n</head>", $html, 1, $count);

    // 3) <body>
    if (!$skip) {
        $bo = on_tracking_body_open($t);
        if ($bo !== '') {
            $html = preg_replace('~(<body[^>]*>)~i', '$1' . "\n" . str_replace(['\\', '$'], ['\\\\', '\\$'], $bo), $html, 1);
        }
    }

    // 4) fim do <body>: rastreador próprio + código personalizado
    $end = '';
    if (!$skip) {
        $end .= '<script src="' . e($up) . '_on/track.js?v=1" defer></script>' . "\n";
        if (trim((string)$t['body_end_code']) !== '') {
            $end .= $t['body_end_code'] . "\n";
        }
    }
    if ($end !== '') {
        $html = preg_replace('~</body>~i', str_replace(['\\', '$'], ['\\\\', '\\$'], $end) . '</body>', $html, 1);
    }

    // 5) telefone e e-mail exibidos
    $ct = $c['contact'];
    foreach ([['display_orig', 'wa_display'], ['email_orig', 'email']] as [$from, $to]) {
        if ($ct[$from] !== '' && $ct[$to] !== '' && $ct[$from] !== $ct[$to]) {
            $html = str_replace($ct[$from], e($ct[$to]), $html);
        }
    }
    return $html;
}

/* ---------- ponto de entrada ---------- */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $f = ltrim(str_replace('\\', '/', (string)($_GET['__f'] ?? '')), '/');
    $root = realpath(ON_ROOT);
    $path = ($f !== '' && substr(strtolower($f), -5) === '.html' && !preg_match('~(^|/)\.|\.\.|^(admin|_on)/~', $f))
        ? realpath(ON_ROOT . '/' . $f) : false;
    if ($path === false || strpos($path, $root . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><meta charset="utf-8"><title>404</title><h1>Página não encontrada</h1>';
        exit;
    }
    $html = (string)file_get_contents($path);
    try {
        $out = on_render($html, $f);
    } catch (Throwable $ex) {
        $out = $html;
    }
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-cache');
    header('Vary: Cookie');
    echo $out;
}
