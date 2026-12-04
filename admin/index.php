<?php
/**
 * Painel administrativo da Landing Page (ON LP Kit).
 * Tudo em um arquivo: login, painel, SEO, rastreamento, WhatsApp, SMTP e ferramentas.
 */
require dirname(__DIR__) . '/_on/lib.php';
require dirname(__DIR__) . '/_on/smtp.php';

if (!function_exists('mb_substr')) {
    function mb_substr($s, $a, $l = null) { return $l === null ? substr($s, $a) : substr($s, $a, $l); }
}

/* ---------- sessão e cabeçalhos de segurança ---------- */
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$adminPath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/';
$sitePath = preg_replace('~admin/$~', '', $adminPath);
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');
session_name('onadm');
session_set_cookie_params(['lifetime' => 0, 'path' => $adminPath, 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
session_start();

function csrf(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['csrf'];
}
function csrf_ok(): bool
{
    return isset($_POST['_t'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string)$_POST['_t']);
}
function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = [$type, $msg];
}
function go(string $p = 'dash'): void
{
    header('Location: ?p=' . urlencode($p));
    exit;
}
function ip_key(): string
{
    return sha1(($_SERVER['REMOTE_ADDR'] ?? '') . '|onlp');
}

/* ---------- login ---------- */
$cfg = on_config(true);
$page = (string)($_GET['p'] ?? 'dash');
$logged = !empty($_SESSION['uid']) && $_SESSION['uid'] === sha1($cfg['admin']['user'] . $cfg['admin']['hash']);

if ($page === 'logout') {
    $_SESSION = [];
    session_destroy();
    header('Location: ?p=login');
    exit;
}

if (!$logged) {
    $err = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && csrf_ok()) {
        $k = ip_key();
        $att = on_store_read('login');
        $a = $att[$k] ?? ['n' => 0, 't' => 0];
        if ($a['n'] >= 5 && time() - $a['t'] < 900) {
            $err = 'Muitas tentativas. Aguarde 15 minutos e tente de novo.';
        } else {
            $u = trim((string)($_POST['user'] ?? ''));
            $pw = (string)($_POST['pass'] ?? '');
            $okUser = hash_equals(strtolower($cfg['admin']['user']), strtolower($u));
            $okPass = $cfg['admin']['hash'] !== '' && password_verify($pw, $cfg['admin']['hash']);
            if ($okUser && $okPass) {
                session_regenerate_id(true);
                $_SESSION['uid'] = sha1($cfg['admin']['user'] . $cfg['admin']['hash']);
                unset($att[$k]);
                on_store_write('login', $att);
                setcookie('on_notrack', '1', ['expires' => time() + 31536000, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
                go('dash');
            }
            $a = ['n' => ($a['t'] && time() - $a['t'] < 900 ? $a['n'] : 0) + 1, 't' => time()];
            $att[$k] = $a;
            on_store_write('login', $att);
            $err = 'Usuário ou senha incorretos.';
        }
    }
    layout_login($err);
    exit;
}

/* ---------- campos de cada página ---------- */
function fields(): array
{
    return [
        'seo' => [
            'title' => 'SEO e Google',
            'groups' => [
                ['Página principal', 'O que aparece no resultado do Google. Prévia ao vivo abaixo.', [
                    ['seo.title', 'Título (title)', 'text', ['help' => 'Ideal: 30 a 60 caracteres. Coloque a palavra-chave principal no começo.', 'count' => [30, 60], 'max' => 120]],
                    ['seo.description', 'Descrição (meta description)', 'textarea', ['help' => 'Ideal: 120 a 160 caracteres, com benefício e chamada para ação.', 'count' => [120, 160], 'max' => 320, 'rows' => 3]],
                    ['seo.keywords', 'Palavras-chave', 'textarea', ['help' => 'Separadas por vírgula. O Google ignora, mas Bing e ferramentas de SEO usam.', 'max' => 600, 'rows' => 2]],
                    ['seo.author', 'Autor / marca', 'text', ['max' => 100]],
                    ['site.url', 'URL pública da página', 'url', ['help' => 'Endereço final onde a LP fica publicada, com https:// e barra no fim. Usado no sitemap e no schema.', 'placeholder' => 'https://onsolutionsbrasil.com.br/lp/exemplo/']],
                    ['seo.canonical', 'URL canônica (opcional)', 'url', ['help' => 'Deixe vazio para usar a URL pública acima. Preencha só se a LP existir em mais de um endereço.']],
                ]],
                ['Indexação', 'Controle se o Google pode listar esta página.', [
                    ['seo.robots_index', 'Permitir que o Google indexe esta página (index)', 'bool', ['help' => 'Desmarque para campanhas que não devem aparecer no Google (noindex).']],
                    ['seo.robots_follow', 'Permitir seguir os links (follow)', 'bool'],
                    ['seo.max_snippet', 'Permitir trechos e imagens grandes nos resultados', 'bool', ['help' => 'Envia max-snippet, max-image-preview e max-video-preview.']],
                    ['seo.hreflang', 'Declarar idioma da página (hreflang)', 'bool'],
                    ['seo.legal_robots', 'Robots das páginas legais (LGPD, privacidade, cookies)', 'select', ['options' => ['noindex,follow' => 'noindex,follow (recomendado)', 'index,follow' => 'index,follow']]],
                ]],
                ['Compartilhamento (WhatsApp, Facebook, LinkedIn, X)', 'Se vazio, usa o título e a descrição acima.', [
                    ['seo.og_title', 'Título para redes sociais', 'text', ['max' => 120]],
                    ['seo.og_description', 'Descrição para redes sociais', 'textarea', ['max' => 300, 'rows' => 2]],
                    ['seo.og_image', 'Imagem de compartilhamento', 'text', ['help' => 'Caminho ou URL. Recomendado 1200x630 px.', 'placeholder' => 'og-image.png']],
                    ['seo.og_image_wide', 'A imagem é 1200x630 (cartão grande)', 'bool'],
                    ['seo.og_image_alt', 'Texto alternativo da imagem', 'text', ['max' => 200]],
                    ['seo.twitter_site', 'Usuário no X/Twitter', 'text', ['placeholder' => '@onsolutionsbr', 'max' => 40]],
                ]],
                ['Verificação de propriedade', 'Cole só o código (content) que cada ferramenta fornece.', [
                    ['seo.google_verification', 'Google Search Console', 'text', ['max' => 100]],
                    ['seo.bing_verification', 'Bing Webmaster Tools', 'text', ['max' => 100]],
                    ['seo.facebook_domain_verification', 'Verificação de domínio do Facebook', 'text', ['max' => 100]],
                ]],
                ['Sitemap e robots.txt', 'Gerados automaticamente em /sitemap.xml e /robots.txt.', [
                    ['sitemap.enabled', 'Gerar sitemap.xml', 'bool'],
                    ['sitemap.extra_urls', 'URLs extras no sitemap (uma por linha)', 'textarea', ['rows' => 3, 'max' => 2000]],
                    ['sitemap.robots_extra', 'Linhas extras no robots.txt', 'textarea', ['rows' => 3, 'max' => 2000, 'help' => 'Ex.: Disallow: /pasta-privada/']],
                ]],
            ],
        ],
        'schema' => [
            'title' => 'Dados estruturados',
            'groups' => [
                ['Empresa (Organization)', 'Ajuda o Google a entender a empresa e a exibir resultados enriquecidos.', [
                    ['schema.enabled', 'Ativar dados estruturados (JSON-LD)', 'bool'],
                    ['site.name', 'Nome do site / marca', 'text', ['max' => 100]],
                    ['schema.org_name', 'Nome da empresa', 'text', ['max' => 120]],
                    ['schema.org_url', 'Site institucional', 'url'],
                    ['schema.org_logo', 'Logotipo (URL ou caminho)', 'text'],
                    ['schema.phone', 'Telefone', 'text', ['placeholder' => '+55 11 97224-3329', 'max' => 30]],
                    ['schema.contact_phone', 'Telefone de atendimento comercial', 'text', ['max' => 30]],
                    ['schema.email', 'E-mail', 'email'],
                    ['schema.same_as', 'Perfis oficiais (um por linha)', 'textarea', ['rows' => 4, 'max' => 1500, 'help' => 'LinkedIn, Instagram, Facebook, YouTube...']],
                ]],
                ['Endereço (opcional)', '', [
                    ['schema.street', 'Rua e número', 'text', ['max' => 150]],
                    ['schema.city', 'Cidade', 'text', ['max' => 80]],
                    ['schema.region', 'Estado', 'text', ['max' => 40]],
                    ['schema.postal', 'CEP', 'text', ['max' => 20]],
                    ['schema.country', 'País (sigla)', 'text', ['max' => 3]],
                ]],
                ['Serviço e FAQ', '', [
                    ['schema.service_name', 'Nome do serviço', 'text', ['max' => 120]],
                    ['schema.service_type', 'Tipo de serviço', 'text', ['max' => 120]],
                    ['schema.area_served', 'Área atendida', 'text', ['max' => 120]],
                    ['schema.faq', 'Gerar FAQ automaticamente a partir das perguntas da página', 'bool', ['help' => 'Habilita perguntas e respostas nos resultados do Google.']],
                ]],
            ],
        ],
        'track' => [
            'title' => 'Pixels e rastreamento',
            'groups' => [
                ['Google', 'Use o Tag Manager OU o GA4 direto. Usar os dois conta tudo em dobro.', [
                    ['track.gtm', 'Google Tag Manager (ID do contêiner)', 'id:gtm'],
                    ['track.ga4', 'Google Analytics 4 (ID de métricas)', 'id:ga4'],
                    ['track.gads', 'Google Ads (ID da conta)', 'id:gads'],
                    ['track.gads_label', 'Google Ads: rótulo da conversão', 'id:gads_label', ['help' => 'Dispara a conversão a cada clique no WhatsApp.']],
                ]],
                ['Redes sociais e anúncios', 'O evento de conversão é enviado a cada clique no WhatsApp.', [
                    ['track.fb_pixel', 'Meta Pixel (Facebook/Instagram)', 'id:fb_pixel', ['help' => 'Envia PageView e Lead.']],
                    ['track.tiktok', 'TikTok Pixel', 'id:tiktok'],
                    ['track.linkedin', 'LinkedIn Insight Tag (Partner ID)', 'id:linkedin'],
                    ['track.uet', 'Microsoft Ads (UET Tag ID)', 'id:uet'],
                ]],
                ['Mapas de calor e gravações', '', [
                    ['track.clarity', 'Microsoft Clarity (Project ID)', 'id:clarity', ['help' => 'Gratuito. Mostra mapa de cliques e gravação de sessões.']],
                    ['track.hotjar', 'Hotjar (Site ID)', 'id:hotjar'],
                ]],
                ['Rastreamento próprio', 'Contadores do painel (visitas, cliques no WhatsApp, origem).', [
                    ['track.click_log', 'Registrar visitas e cliques no painel', 'bool'],
                    ['track.scroll', 'Medir profundidade de rolagem (25/50/75/100%)', 'bool'],
                    ['track.skip_admin', 'Não contar nem disparar pixels para quem está logado no painel', 'bool'],
                ]],
                ['Códigos personalizados', 'Cole aqui qualquer outro script. Vai exatamente como digitado.', [
                    ['track.head_code', 'Antes de </head>', 'code'],
                    ['track.body_open_code', 'Logo após <body>', 'code'],
                    ['track.body_end_code', 'Antes de </body>', 'code'],
                ]],
            ],
        ],
        'contact' => [
            'title' => 'WhatsApp e contato',
            'groups' => [
                ['WhatsApp', 'Todos os botões da página usam este número.', [
                    ['contact.wa_number', 'Número do WhatsApp (com DDI e DDD)', 'text', ['placeholder' => '5511972243329', 'help' => 'Só números. Ex.: 5511972243329', 'max' => 20]],
                    ['contact.wa_display', 'Telefone exibido na página', 'text', ['placeholder' => '(11) 97224-3329', 'max' => 30]],
                    ['contact.email', 'E-mail exibido na página', 'email'],
                    ['contact.append_origin', 'Enviar origem do anúncio na mensagem (termo e campanha)', 'bool', ['help' => 'Acrescenta "Origem: anúncio | Termo | Campanha" ao texto do WhatsApp.']],
                ]],
            ],
        ],
        'smtp' => [
            'title' => 'E-mail (SMTP)',
            'groups' => [
                ['Servidor de envio', 'Deixe configurado para usar quando precisar enviar avisos.', [
                    ['smtp.host', 'Servidor SMTP', 'text', ['placeholder' => 'smtp.seudominio.com.br', 'max' => 150]],
                    ['smtp.port', 'Porta', 'text', ['placeholder' => '587', 'max' => 5]],
                    ['smtp.secure', 'Segurança', 'select', ['options' => ['tls' => 'TLS / STARTTLS (587)', 'ssl' => 'SSL (465)', 'none' => 'Nenhuma (25)']]],
                    ['smtp.user', 'Usuário', 'text', ['max' => 150]],
                    ['smtp.pass', 'Senha', 'pass'],
                ]],
                ['Remetente', '', [
                    ['smtp.from_email', 'E-mail remetente', 'email'],
                    ['smtp.from_name', 'Nome do remetente', 'text', ['max' => 100]],
                    ['smtp.reply_to', 'Responder para', 'email'],
                    ['smtp.notify_to', 'E-mail que recebe os avisos', 'email'],
                ]],
            ],
        ],
    ];
}

function path_get(array $a, string $p)
{
    foreach (explode('.', $p) as $k) {
        $a = is_array($a) && array_key_exists($k, $a) ? $a[$k] : '';
    }
    return $a;
}
function path_set(array &$a, string $p, $v): void
{
    $ks = explode('.', $p);
    $r = &$a;
    foreach ($ks as $k) {
        if (!isset($r[$k]) || !is_array($r[$k])) {
            $r[$k] = $r[$k] ?? [];
        }
        $r = &$r[$k];
    }
    $r = $v;
}

function save_page(string $pg, array &$cfg): bool
{
    $F = fields()[$pg];
    $in = $_POST['f'] ?? [];
    $errors = [];
    foreach ($F['groups'] as $g) {
        foreach ($g[2] as $fd) {
            [$path, $label, $type] = $fd;
            $o = $fd[3] ?? [];
            $raw = $in[$path] ?? '';
            $raw = is_array($raw) ? '' : (string)$raw;
            if ($type === 'bool') {
                path_set($cfg, $path, $raw === '1');
                continue;
            }
            if ($type === 'pass') {
                if ($raw !== '') {
                    path_set($cfg, $path, $raw);
                } elseif (!empty($in[$path . '__clear'])) {
                    path_set($cfg, $path, '');
                }
                continue;
            }
            $v = $type === 'code' ? str_replace("\r\n", "\n", $raw) : trim(str_replace("\r\n", "\n", $raw));
            if ($type !== 'code' && $type !== 'textarea') {
                $v = preg_replace('~[\r\n]+~', ' ', $v);
            }
            if (isset($o['max']) && mb_strlen($v) > $o['max']) {
                $errors[] = "$label: máximo de {$o['max']} caracteres.";
                continue;
            }
            if (strncmp($type, 'id:', 3) === 0) {
                $v = strtoupper_if($v, substr($type, 3));
                if (!on_id_ok(substr($type, 3), $v)) {
                    $errors[] = "$label: formato inválido (exemplo: " . on_id_rules()[substr($type, 3)][1] . ').';
                    continue;
                }
            } elseif ($type === 'url' && $v !== '' && !preg_match('~^https?://[^\s<>"\']+$~i', $v)) {
                $errors[] = "$label: informe uma URL completa começando com http:// ou https://.";
                continue;
            } elseif ($type === 'email' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
                $errors[] = "$label: e-mail inválido.";
                continue;
            } elseif ($path === 'contact.wa_number') {
                $v = preg_replace('~\D~', '', $v);
                if ($v !== '' && strlen($v) < 10) {
                    $errors[] = "$label: informe com DDI e DDD (ex.: 5511972243329).";
                    continue;
                }
            } elseif ($path === 'smtp.port' && $v !== '' && !ctype_digit($v)) {
                $errors[] = "$label: use só números.";
                continue;
            } elseif ($path === 'site.url' && $v !== '') {
                $v = rtrim($v, '/') . '/';
            } elseif ($type === 'select' && !isset($o['options'][$v])) {
                $errors[] = "$label: opção inválida.";
                continue;
            } elseif (in_array($path, ['seo.og_image', 'schema.org_logo'], true) && preg_match('~[\s<>"\']~', $v)) {
                $errors[] = "$label: caminho inválido.";
                continue;
            }
            path_set($cfg, $path, $v);
        }
    }
    if ($errors) {
        foreach ($errors as $m) {
            flash('err', $m);
        }
        return false;
    }
    return true;
}

function strtoupper_if(string $v, string $type): string
{
    return in_array($type, ['gtm', 'ga4', 'gads', 'tiktok'], true) ? strtoupper($v) : $v;
}

/* ---------- estatísticas ---------- */
function stats_range(int $days): array
{
    $s = on_store_read('stats')['days'] ?? [];
    $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
    $t = ['v' => 0, 'u' => 0, 'w' => 0, 'pos' => [], 'src' => [], 'cmp' => [], 'kw' => [], 'clk' => [], 'scr' => [], 'dev' => [], 'series' => []];
    for ($i = $days - 1; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("-$i days"));
        $t['series'][$d] = ['v' => 0, 'w' => 0];
    }
    foreach ($s as $d => $row) {
        if ($d < $from) {
            continue;
        }
        $t['v'] += $row['v'] ?? 0;
        $t['u'] += $row['u'] ?? 0;
        $t['w'] += $row['w'] ?? 0;
        if (isset($t['series'][$d])) {
            $t['series'][$d] = ['v' => $row['v'] ?? 0, 'w' => $row['w'] ?? 0];
        }
        foreach (['pos', 'src', 'cmp', 'kw', 'clk', 'scr', 'dev'] as $b) {
            foreach (($row[$b] ?? []) as $k => $n) {
                $t[$b][$k] = ($t[$b][$k] ?? 0) + $n;
            }
        }
    }
    foreach (['pos', 'src', 'cmp', 'kw', 'clk', 'dev'] as $b) {
        arsort($t[$b]);
    }
    return $t;
}

function seo_checklist(array $c): array
{
    $tl = mb_strlen($c['seo']['title']);
    $dl = mb_strlen($c['seo']['description']);
    $base = on_base_url();
    return [
        [$tl >= 30 && $tl <= 60, "Título com 30 a 60 caracteres ($tl atual)", 'seo'],
        [$dl >= 120 && $dl <= 160, "Descrição com 120 a 160 caracteres ($dl atual)", 'seo'],
        [!empty($c['seo']['robots_index']), 'Página liberada para indexação do Google', 'seo'],
        [strncmp($base, 'https://', 8) === 0 && trim((string)$c['site']['url']) !== '', 'URL pública definida e com HTTPS', 'seo'],
        [trim((string)$c['seo']['og_image']) !== '', 'Imagem de compartilhamento definida', 'seo'],
        [!empty($c['schema']['enabled']), 'Dados estruturados ativos', 'schema'],
        [trim((string)$c['seo']['google_verification']) !== '', 'Google Search Console verificado', 'seo'],
        [$c['track']['ga4'] !== '' || $c['track']['gtm'] !== '', 'Google Analytics ou Tag Manager configurado', 'track'],
        [!empty($c['sitemap']['enabled']), 'Sitemap ativo', 'seo'],
        [preg_replace('~\D~', '', (string)$c['contact']['wa_number']) !== '', 'Número de WhatsApp definido', 'contact'],
    ];
}

/* ---------- ações (POST) ---------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_ok()) {
        flash('err', 'Sessão expirada. Tente de novo.');
        go($page);
    }
    $all = fields();
    if (isset($all[$page])) {
        $new = on_config(true);
        if (save_page($page, $new)) {
            if (on_save_config($new)) {
                flash('ok', 'Configurações salvas.');
            } else {
                flash('err', 'Não foi possível gravar. Dê permissão de escrita à pasta admin/data/.');
            }
        }
        go($page);
    }
    if ($page === 'smtp_test') {
        [$ok, $log] = on_send_mail(trim((string)($_POST['to'] ?? '')), 'Teste SMTP - ' . $cfg['site']['name'], "Este é um e-mail de teste enviado pelo painel da landing page.\n" . date('d/m/Y H:i:s'));
        $_SESSION['smtp_log'] = ($ok ? "ENVIADO COM SUCESSO\n\n" : "FALHA\n\n") . $log;
        flash($ok ? 'ok' : 'err', $ok ? 'E-mail de teste enviado.' : 'Falha no envio. Veja o detalhe abaixo.');
        go('smtp');
    }
    if ($page === 'account') {
        $cur = (string)($_POST['cur'] ?? '');
        $nu = trim((string)($_POST['user'] ?? ''));
        $np = (string)($_POST['np'] ?? '');
        $new = on_config(true);
        if (!password_verify($cur, $new['admin']['hash'])) {
            flash('err', 'Senha atual incorreta.');
        } elseif (!preg_match('~^[A-Za-z0-9._@-]{3,60}$~', $nu)) {
            flash('err', 'Usuário inválido (3 a 60 caracteres, sem espaços).');
        } elseif ($np !== '' && (strlen($np) < 10 || $np !== (string)($_POST['np2'] ?? ''))) {
            flash('err', 'A nova senha precisa ter 10 caracteres ou mais e ser igual à confirmação.');
        } else {
            $new['admin']['user'] = $nu;
            if ($np !== '') {
                $new['admin']['hash'] = password_hash($np, PASSWORD_DEFAULT);
            }
            if (on_save_config($new)) {
                $_SESSION['uid'] = sha1($new['admin']['user'] . $new['admin']['hash']);
                flash('ok', 'Acesso atualizado.');
            } else {
                flash('err', 'Não foi possível gravar em admin/data/.');
            }
        }
        go('account');
    }
    if ($page === 'import') {
        $j = json_decode((string)@file_get_contents($_FILES['file']['tmp_name'] ?? ''), true);
        $secs = array_intersect((array)($_POST['sec'] ?? []), ['site', 'seo', 'schema', 'contact', 'track', 'smtp', 'sitemap']);
        if (!is_array($j) || !$secs || ($_FILES['file']['size'] ?? 0) > 200000) {
            flash('err', 'Arquivo inválido ou nenhuma seção marcada.');
        } else {
            $new = on_config(true);
            foreach ($secs as $s) {
                if (isset($j[$s]) && is_array($j[$s])) {
                    $keep = $s === 'smtp' ? ($new['smtp']['pass'] ?? '') : null;
                    $new[$s] = on_merge($new[$s], $j[$s]);
                    if ($keep !== null && empty($j[$s]['pass'])) {
                        $new['smtp']['pass'] = $keep;
                    }
                }
            }
            if (on_save_config($new)) {
                flash('ok', 'Configuração importada: ' . implode(', ', $secs) . '.');
            } else {
                flash('err', 'Falha ao gravar.');
            }
        }
        go('tools');
    }
    go($page);
}

if ($page === 'export') {
    $x = on_config(true);
    unset($x['admin']);
    $x['smtp']['pass'] = '';
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="lp-config-' . date('Ymd') . '.json"');
    echo json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

/* ---------- visual ---------- */
function nav_items(): array
{
    return [
        'dash' => ['Painel', 'M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z'],
        'seo' => ['SEO e Google', 'M15.5 14h-.8l-.3-.3A6.5 6.5 0 1 0 14 15.5l.3.3v.8l5 5 1.5-1.5-5-5zm-6 0a4.5 4.5 0 1 1 0-9 4.5 4.5 0 0 1 0 9z'],
        'schema' => ['Dados estruturados', 'M9.4 16.6 4.8 12l4.6-4.6L8 6l-6 6 6 6 1.4-1.4zm5.2 0 4.6-4.6-4.6-4.6L16 6l6 6-6 6-1.4-1.4z'],
        'track' => ['Pixels e rastreamento', 'M3.5 18.5l6-6 4 4L22 7.9 20.6 6.5l-7.1 7.1-4-4L2 17l1.5 1.5z'],
        'contact' => ['WhatsApp e contato', 'M20 2H4a2 2 0 0 0-2 2v18l4-4h14a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2z'],
        'smtp' => ['E-mail (SMTP)', 'M20 4H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2zm0 4-8 5-8-5V6l8 5 8-5v2z'],
        'tools' => ['Ferramentas', 'M4 6h16v2H4zm0 5h16v2H4zm0 5h16v2H4z'],
        'account' => ['Acesso', 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm0 2c-2.700 0-8 1.300-8 4v2h16v-2c0-2.700-5.300-4-8-4z'],
    ];
}

function layout_head(string $title, string $bodyClass = ''): void
{
    ?><!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= e($title) ?> | Painel</title>
<link rel="icon" href="data:,">
<link rel="stylesheet" href="assets/admin.css?v=1">
</head>
<body class="<?= e($bodyClass) ?>">
<?php
}

function layout_login(string $err): void
{
    layout_head('Entrar', 'login');
    $name = on_cfg('site.name', 'ON Solutions Brasil');
    ?>
<main class="login">
  <form method="post" class="login-box" autocomplete="on">
    <div class="login-logo"><span class="dot"></span><?= e($name) ?></div>
    <h1>Painel da Landing Page</h1>
    <p class="muted">Entre para configurar SEO, pixels e contato.</p>
    <?php if ($err): ?><div class="alert err" role="alert"><?= e($err) ?></div><?php endif; ?>
    <input type="hidden" name="_t" value="<?= e(csrf()) ?>">
    <label>Usuário<input name="user" required autofocus autocomplete="username" maxlength="60"></label>
    <label>Senha<input name="pass" type="password" required autocomplete="current-password"></label>
    <button class="btn" type="submit">Entrar</button>
  </form>
</main>
</body></html>
<?php
}

function render_field(array $fd, array $cfg): void
{
    [$path, $label, $type] = $fd;
    $o = $fd[3] ?? [];
    $name = 'f[' . e($path) . ']';
    $id = 'f_' . preg_replace('~\W~', '_', $path);
    $val = path_get($cfg, $path);
    $help = isset($o['help']) ? '<small class="help">' . e($o['help']) . '</small>' : '';
    $ph = isset($o['placeholder']) ? ' placeholder="' . e($o['placeholder']) . '"' : '';
    $max = isset($o['max']) ? ' maxlength="' . (int)$o['max'] . '"' : '';
    $cnt = isset($o['count']) ? ' data-count="' . (int)$o['count'][0] . ',' . (int)$o['count'][1] . '"' : '';

    if ($type === 'bool') {
        echo '<div class="field check"><input type="hidden" name="' . $name . '" value="0"><label class="sw"><input type="checkbox" id="' . $id . '" name="' . $name . '" value="1"' . ($val ? ' checked' : '') . '><span class="knob"></span><span class="lbl">' . e($label) . '</span></label>' . $help . '</div>';
        return;
    }
    echo '<div class="field"><label for="' . $id . '">' . e($label) . '</label>';
    if ($type === 'textarea' || $type === 'code') {
        $rows = (int)($o['rows'] ?? ($type === 'code' ? 5 : 3));
        echo '<textarea id="' . $id . '" name="' . $name . '" rows="' . $rows . '"' . $ph . $max . $cnt . ($type === 'code' ? ' class="mono" spellcheck="false"' : '') . '>' . e($val) . '</textarea>';
    } elseif ($type === 'select') {
        echo '<select id="' . $id . '" name="' . $name . '">';
        foreach ($o['options'] as $k => $t) {
            echo '<option value="' . e($k) . '"' . ((string)$val === (string)$k ? ' selected' : '') . '>' . e($t) . '</option>';
        }
        echo '</select>';
    } elseif ($type === 'pass') {
        $has = (string)$val !== '';
        echo '<input id="' . $id . '" name="' . $name . '" type="password" autocomplete="new-password" placeholder="' . ($has ? '•••••••• (salva, deixe vazio para manter)' : '') . '">';
        if ($has) {
            echo '<label class="mini"><input type="checkbox" name="f[' . e($path) . '__clear]" value="1"> Apagar senha salva</label>';
        }
    } else {
        $t = $type === 'email' ? 'email' : ($type === 'url' ? 'url' : 'text');
        $idt = strncmp($type, 'id:', 3) === 0 ? on_id_rules()[substr($type, 3)][1] : '';
        echo '<input id="' . $id . '" name="' . $name . '" type="' . $t . '" value="' . e($val) . '"' . ($idt ? ' placeholder="' . e($idt) . '" autocomplete="off" spellcheck="false"' : $ph) . $max . $cnt . '>';
    }
    echo $help . '</div>';
}

function layout_page(string $pg, string $title, callable $body): void
{
    global $cfg, $sitePath;
    layout_head($title);
    $nav = nav_items();
    ?>
<div class="app">
  <header class="bar">
    <button class="burger" type="button" aria-label="Menu" onclick="document.body.classList.toggle('navopen')"><span></span><span></span><span></span></button>
    <div class="brand"><span class="dot"></span><span><?= e($cfg['site']['name']) ?></span><em><?= e(preg_replace('~\s*\|.*$~', '', $cfg['seo']['title']) ?: 'Landing page') ?></em></div>
    <a class="btn ghost sm" href="<?= e($sitePath) ?>" target="_blank" rel="noopener">Ver página ↗</a>
  </header>
  <nav class="side" aria-label="Seções">
    <?php foreach ($nav as $k => [$t, $d]): ?>
      <a href="?p=<?= $k ?>" class="<?= $pg === $k ? 'on' : '' ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="<?= $d ?>"/></svg><?= e($t) ?></a>
    <?php endforeach; ?>
    <a href="?p=logout" class="out">Sair</a>
  </nav>
  <main class="main">
    <h1><?= e($title) ?></h1>
    <?php foreach (($_SESSION['flash'] ?? []) as [$ty, $m]): ?><div class="alert <?= $ty === 'ok' ? 'ok' : 'err' ?>" role="status"><?= e($m) ?></div><?php endforeach; $_SESSION['flash'] = []; ?>
    <?php $body(); ?>
  </main>
</div>
<script src="assets/admin.js?v=1"></script>
</body></html>
<?php
}

function form_page(string $pg): void
{
    global $cfg;
    $F = fields()[$pg];
    layout_page($pg, $F['title'], function () use ($pg, $F, $cfg) {
        if (!is_writable(ON_DATA) && !@mkdir(ON_DATA, 0755, true) && !is_dir(ON_DATA)) {
            echo '<div class="alert err">A pasta <code>admin/data/</code> não permite gravação. Dê permissão de escrita ao usuário do servidor web.</div>';
        } elseif (!is_writable(ON_DATA)) {
            echo '<div class="alert err">A pasta <code>admin/data/</code> não permite gravação. Dê permissão de escrita ao usuário do servidor web.</div>';
        }
        if ($pg === 'seo') {
            ?>
<section class="card serp" aria-label="Prévia no Google">
  <h2>Prévia no Google</h2>
  <div class="serp-box">
    <div class="serp-url" id="serp-url"></div>
    <div class="serp-title" id="serp-title"></div>
    <div class="serp-desc" id="serp-desc"></div>
  </div>
</section>
<?php
        }
        echo '<form method="post" class="form"><input type="hidden" name="_t" value="' . e(csrf()) . '">';
        foreach ($F['groups'] as [$gt, $gd, $fs]) {
            echo '<section class="card"><h2>' . e($gt) . '</h2>' . ($gd ? '<p class="muted">' . e($gd) . '</p>' : '') . '<div class="grid">';
            foreach ($fs as $fd) {
                render_field($fd, $cfg);
            }
            echo '</div></section>';
        }
        echo '<div class="savebar"><button class="btn" type="submit">Salvar alterações</button></div></form>';
        if ($pg === 'smtp') {
            ?>
<section class="card">
  <h2>Enviar e-mail de teste</h2>
  <p class="muted">Salve as configurações antes de testar.</p>
  <form method="post" action="?p=smtp_test" class="inline">
    <input type="hidden" name="_t" value="<?= e(csrf()) ?>">
    <input type="email" name="to" required placeholder="seu@email.com.br" value="<?= e($cfg['smtp']['notify_to']) ?>">
    <button class="btn" type="submit">Enviar teste</button>
  </form>
  <?php if (!empty($_SESSION['smtp_log'])): ?><pre class="log"><?= e($_SESSION['smtp_log']) ?></pre><?php unset($_SESSION['smtp_log']); endif; ?>
</section>
<?php
        }
    });
}

/* ---------- páginas ---------- */
$allF = fields();
if (isset($allF[$page])) {
    form_page($page);
    exit;
}

if ($page === 'account') {
    layout_page('account', 'Acesso ao painel', function () use ($cfg) { ?>
<form method="post" class="form"><input type="hidden" name="_t" value="<?= e(csrf()) ?>">
  <section class="card"><h2>Usuário e senha</h2>
    <div class="grid">
      <div class="field"><label for="u">Usuário</label><input id="u" name="user" value="<?= e($cfg['admin']['user']) ?>" maxlength="60" required autocomplete="username"></div>
      <div class="field"><label for="cur">Senha atual</label><input id="cur" name="cur" type="password" required autocomplete="current-password"></div>
      <div class="field"><label for="np">Nova senha (opcional)</label><input id="np" name="np" type="password" autocomplete="new-password"><small class="help">Mínimo de 10 caracteres.</small></div>
      <div class="field"><label for="np2">Confirmar nova senha</label><input id="np2" name="np2" type="password" autocomplete="new-password"></div>
    </div>
  </section>
  <div class="savebar"><button class="btn" type="submit">Atualizar acesso</button></div>
</form>
<?php });
    exit;
}

if ($page === 'tools') {
    layout_page('tools', 'Ferramentas', function () use ($cfg) {
        $base = on_base_url();
        $u = urlencode($base);
        $checks = [
            ['PHP ' . PHP_VERSION, version_compare(PHP_VERSION, '7.4', '>=')],
            ['Extensão mbstring', function_exists('mb_strlen')],
            ['Extensão openssl (SMTP com TLS/SSL)', extension_loaded('openssl')],
            ['Pasta admin/data/ com permissão de escrita', is_dir(ON_DATA) && is_writable(ON_DATA)],
            ['Conexão HTTPS', !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')],
        ];
        ?>
<section class="card"><h2>Links úteis</h2>
  <ul class="links">
    <li><a href="<?= e($base) ?>robots.txt" target="_blank" rel="noopener">robots.txt</a></li>
    <li><a href="<?= e($base) ?>sitemap.xml" target="_blank" rel="noopener">sitemap.xml</a></li>
    <li><a href="https://search.google.com/search-console" target="_blank" rel="noopener">Google Search Console (enviar o sitemap)</a></li>
    <li><a href="https://search.google.com/test/rich-results?url=<?= $u ?>" target="_blank" rel="noopener">Testar dados estruturados</a></li>
    <li><a href="https://pagespeed.web.dev/analysis?url=<?= $u ?>" target="_blank" rel="noopener">Testar velocidade (PageSpeed)</a></li>
    <li><a href="https://developers.facebook.com/tools/debug/?q=<?= $u ?>" target="_blank" rel="noopener">Depurar compartilhamento no Facebook</a></li>
    <li><a href="https://tagassistant.google.com/" target="_blank" rel="noopener">Google Tag Assistant</a></li>
  </ul>
</section>
<section class="card"><h2>Diagnóstico do servidor</h2>
  <ul class="checks">
    <?php foreach ($checks as [$t, $ok]): ?><li class="<?= $ok ? 'ok' : 'bad' ?>"><?= $ok ? '✔' : '✖' ?> <?= e($t) ?></li><?php endforeach; ?>
  </ul>
  <p class="muted">Se o robots.txt ou o sitemap.xml acima derem erro 404, o servidor não está lendo o arquivo <code>.htaccess</code> (Apache com mod_rewrite). Veja o ADMIN.md.</p>
</section>
<section class="card"><h2>Copiar configuração entre páginas</h2>
  <p class="muted">Exporte as configurações desta LP e importe nas outras. Isso poupa digitar o mesmo Pixel e SMTP 14 vezes. A senha do SMTP e o acesso ao painel não saem no arquivo.</p>
  <p><a class="btn ghost" href="?p=export">Baixar configuração (.json)</a></p>
  <form method="post" action="?p=import" enctype="multipart/form-data" class="form">
    <input type="hidden" name="_t" value="<?= e(csrf()) ?>">
    <div class="field"><label for="file">Arquivo .json</label><input id="file" type="file" name="file" accept="application/json,.json" required></div>
    <div class="chk">
      <label><input type="checkbox" name="sec[]" value="track" checked> Pixels e rastreamento</label>
      <label><input type="checkbox" name="sec[]" value="smtp" checked> SMTP (sem a senha)</label>
      <label><input type="checkbox" name="sec[]" value="schema"> Dados estruturados</label>
      <label><input type="checkbox" name="sec[]" value="contact"> WhatsApp e contato</label>
      <label><input type="checkbox" name="sec[]" value="seo"> SEO (sobrescreve título e descrição)</label>
      <label><input type="checkbox" name="sec[]" value="site"> Nome e URL do site</label>
      <label><input type="checkbox" name="sec[]" value="sitemap"> Sitemap e robots</label>
    </div>
    <button class="btn" type="submit">Importar</button>
  </form>
</section>
<?php });
    exit;
}

// painel inicial
$per = (int)($_GET['d'] ?? 30);
$per = in_array($per, [7, 30, 90], true) ? $per : 30;
$st = stats_range($per);
$check = seo_checklist($cfg);
$done = count(array_filter($check, fn($c) => $c[0]));
layout_page('dash', 'Painel', function () use ($st, $check, $done, $per, $cfg) {
    $rate = $st['v'] > 0 ? round($st['w'] / $st['v'] * 100, 1) : 0;
    $mx = max(1, max(array_map(fn($x) => $x['v'], $st['series'])));
    ?>
<div class="range">
  <?php foreach ([7, 30, 90] as $d): ?><a href="?p=dash&d=<?= $d ?>" class="<?= $d === $per ? 'on' : '' ?>"><?= $d ?> dias</a><?php endforeach; ?>
</div>
<section class="kpis">
  <div class="kpi"><b><?= number_format($st['v'], 0, ',', '.') ?></b><span>Visitas</span></div>
  <div class="kpi"><b><?= number_format($st['u'], 0, ',', '.') ?></b><span>Visitantes (sessões)</span></div>
  <div class="kpi hl"><b><?= number_format($st['w'], 0, ',', '.') ?></b><span>Cliques no WhatsApp</span></div>
  <div class="kpi"><b><?= str_replace('.', ',', (string)$rate) ?>%</b><span>Taxa de conversão</span></div>
</section>
<section class="card"><h2>Visitas por dia</h2>
  <div class="bars" role="img" aria-label="Gráfico de visitas por dia">
    <?php foreach ($st['series'] as $d => $r): ?><span class="vb" title="<?= e(date('d/m', strtotime($d))) ?>: <?= $r['v'] ?> visitas, <?= $r['w'] ?> cliques" style="height:<?= max(2, round($r['v'] / $mx * 100)) ?>%"></span><?php endforeach; ?>
  </div>
</section>
<div class="cols">
<?php
    $lists = [
        ['Onde clicam no WhatsApp', $st['pos']],
        ['Origem do tráfego', $st['src']],
        ['Campanhas (utm_campaign)', $st['cmp']],
        ['Termos de busca (utm_term)', $st['kw']],
        ['Outros cliques na página', $st['clk']],
    ];
    foreach ($lists as [$t, $arr]) {
        echo '<section class="card"><h2>' . e($t) . '</h2>';
        if (!$arr) {
            echo '<p class="muted">Ainda sem dados no período.</p>';
        } else {
            $tot = max(1, array_sum($arr));
            echo '<ul class="rank">';
            foreach (array_slice($arr, 0, 8, true) as $k => $n) {
                echo '<li><span>' . e($k) . '</span><b>' . (int)$n . '</b><i style="width:' . round($n / $tot * 100) . '%"></i></li>';
            }
            echo '</ul>';
        }
        echo '</section>';
    }
    ?>
  <section class="card"><h2>Rolagem da página</h2>
    <?php if (!$st['scr']): ?><p class="muted">Ainda sem dados no período.</p><?php else: ?>
    <ul class="rank"><?php foreach (['25', '50', '75', '100'] as $m): $n = $st['scr'][$m] ?? 0; ?>
      <li><span>Chegaram a <?= $m ?>%</span><b><?= $n ?></b><i style="width:<?= $st['u'] ? min(100, round($n / max(1, $st['u']) * 100)) : 0 ?>%"></i></li>
    <?php endforeach; ?></ul><?php endif; ?>
  </section>
  <section class="card"><h2>Checklist de SEO <small><?= $done ?>/<?= count($check) ?></small></h2>
    <ul class="checks">
      <?php foreach ($check as [$ok, $t, $to]): ?><li class="<?= $ok ? 'ok' : 'bad' ?>"><?= $ok ? '✔' : '!' ?> <?= $ok ? e($t) : '<a href="?p=' . $to . '">' . e($t) . '</a>' ?></li><?php endforeach; ?>
    </ul>
  </section>
</div>
<?php });
