<?php
// Padrões desta LP (versionado). O que for salvo no painel fica em admin/data/config.php.
$json = <<<'JSON'
{
  "site": {
    "name": "ON Solutions Brasil",
    "url": "https://onsolutionsbrasil.com.br/lp/infraestrutura-em-nuvem/",
    "lang": "pt-BR",
    "locale": "pt_BR"
  },
  "seo": {
    "title": "Infraestrutura em Nuvem e Backup | ON Solutions Brasil",
    "description": "Infraestrutura em nuvem, backup e segurança para o seu sistema: servidores cuidados pela ON, com monitoramento 24 horas. Peça orçamento no WhatsApp.",
    "keywords": "infraestrutura em nuvem, servidor em nuvem, backup em nuvem, monitoramento 24 horas, segurança de servidores, gestão de servidores, cloud para empresas",
    "author": "ON Solutions Brasil",
    "robots_index": true,
    "robots_follow": true,
    "max_snippet": true,
    "hreflang": true,
    "legal_robots": "noindex,follow",
    "og_title": "Infraestrutura em Nuvem e Backup | ON Solutions Brasil",
    "og_description": "Infraestrutura em nuvem, backup e segurança para o seu sistema: servidores cuidados pela ON, com monitoramento 24 horas. Peça orçamento no WhatsApp.",
    "og_image": "og-image.png",
    "og_image_alt": "Infraestrutura em nuvem | ON Solutions Brasil",
    "og_image_wide": true
  },
  "schema": {
    "enabled": true,
    "org_name": "ON Solutions Brasil",
    "org_url": "https://onsolutionsbrasil.com.br/",
    "org_logo": "assets/icons/logo-on.png",
    "phone": "+55 11 97224-3329",
    "contact_phone": "+55 11 97224-3329",
    "email": "contato@onsolutionsbrasil.com.br",
    "country": "BR",
    "service_name": "Infraestrutura em nuvem",
    "service_type": "Infraestrutura em nuvem e backup",
    "area_served": "Brasil",
    "faq": true
  },
  "contact": {
    "wa_number": "5511972243329",
    "wa_display": "(11) 97224-3329",
    "email": "contato@onsolutionsbrasil.com.br",
    "append_origin": true,
    "display_orig": "(11) 97224-3329",
    "email_orig": "contato@onsolutionsbrasil.com.br"
  },
  "smtp": {
    "port": "587",
    "secure": "tls",
    "from_name": "ON Solutions Brasil",
    "from_email": "contato@onsolutionsbrasil.com.br",
    "reply_to": "contato@onsolutionsbrasil.com.br",
    "notify_to": "contato@onsolutionsbrasil.com.br"
  },
  "sitemap": {
    "enabled": true
  },
  "admin": {
    "user": "admin",
    "hash": "$2y$12$uXHf966Q/odpHKCo6CoqDu56OmGmMvHaMQz8gWhz2Nr1RuI61U8Jm"
  }
}
JSON;
return json_decode($json, true);
