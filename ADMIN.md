# Painel administrativo - LP 14 (Infraestrutura em nuvem)

Acesso: `https://SEU-DOMINIO/CAMINHO-DA-LP/admin/`

O painel não usa banco de dados. As configurações ficam em `admin/data/` (ignorado pelo Git, por isso um `git pull` nunca sobrescreve o que foi salvo no painel).

## O que dá para configurar

| Menu | Conteúdo |
| --- | --- |
| Painel | Visitas, cliques no WhatsApp, taxa de conversão, origem do tráfego, campanhas, termos, cliques por botão, rolagem e checklist de SEO |
| SEO e Google | Título, descrição, palavras-chave, URL canônica, index/noindex, Open Graph, Twitter, verificação do Search Console e Bing, sitemap e robots.txt |
| Dados estruturados | JSON-LD de Organization, WebPage, Service e FAQ (gerado a partir das perguntas da página) |
| Pixels e rastreamento | Google Tag Manager, GA4, Google Ads (com conversão), Meta Pixel, TikTok, LinkedIn, Microsoft Ads, Clarity, Hotjar e códigos personalizados |
| WhatsApp e contato | Número usado em todos os botões, telefone e e-mail exibidos, origem do anúncio na mensagem |
| E-mail (SMTP) | Servidor, porta, segurança, usuário, senha, remetente e envio de teste |
| Ferramentas | Links de teste (Rich Results, PageSpeed, Facebook), diagnóstico do servidor e cópia de configuração entre LPs |
| Acesso | Troca de usuário e senha |

Cada clique em um botão de WhatsApp dispara `Lead` (Meta), `Contact` (TikTok), conversão do Google Ads e evento no Clarity/Hotjar/Microsoft Ads.

## Requisitos do servidor

- Apache com `mod_rewrite` e `AllowOverride All` (o `.htaccess` já está no repositório).
- PHP 7.4 ou superior, com `mbstring`. Para SMTP com TLS/SSL, `openssl`.
- Permissão de escrita do usuário do servidor web na pasta `admin/data/`.

Sem o `mod_rewrite` a página continua abrindo normalmente, mas o SEO e os pixels do painel não são aplicados (e `robots.txt` / `sitemap.xml` dão 404). O painel funciona em qualquer caso.

### Se o servidor for Nginx

Acrescente ao `server` (ajuste o prefixo se a LP ficar em subpasta):

```nginx
rewrite ^/robots\.txt$  /_on/robots.php  last;
rewrite ^/sitemap\.xml$ /_on/sitemap.php last;
rewrite ^/(.*)index\.html$ /$1 permanent;
rewrite ^/(.+)\.html$ /$1 permanent;
location / {
  try_files $uri @render;
}
location @render {
  if (-f $document_root$uri.html) { rewrite ^/(.+)$ /_on/render.php?__f=$1.html last; }
  if (-f $document_root$uri/index.html) { rewrite ^/(.*)$ /_on/render.php?__f=$1index.html last; }
  return 404;
}
location ^~ /admin/data/ { deny all; }
```

## Como funciona

`.htaccess` envia as páginas `.html` para `_on/render.php`, que lê o arquivo original e aplica as configurações do painel antes de entregar ao visitante. O HTML original da LP não é alterado pelo painel.

- `_on/` núcleo: renderizador, `robots.txt`, `sitemap.xml`, coletor de eventos e cliente SMTP.
- `admin/` painel. `admin/defaults.php` guarda os padrões de SEO desta LP; o que for salvo no painel vira `admin/data/config.php`.
