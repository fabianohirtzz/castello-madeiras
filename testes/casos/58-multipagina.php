<?php
declare(strict_types=1);

/**
 * Site multipagina: cinco paginas com o mesmo nav, rodape e formulario.
 *
 * Home (resumo da Casa Pronta, sem portfolio nem passo a passo), Casa Pronta
 * (modelos, incluso, passos, FAQ), Castello Flex, Portfolio (grade) e Contato
 * (formulario embutido, sem modal). Menu so com paginas, SEO por pagina e o
 * sitemap com as cinco.
 */

require_once site() . '/lib/conteudo.php';

banco_com_conteudo();

/** chave da nav => arquivo */
const MULTI_PAGINAS = [
    'home'        => 'index.php',
    'pronta'      => 'casa-pronta.php',
    'flex'        => 'flex.php',
    'portfolio'   => 'portfolio.php',
    'depoimentos' => 'depoimentos.php',
    'contato'     => 'contato.php',
];

const MENU_HREFS = [
    'home'        => './',
    'pronta'      => 'casa-pronta',
    'flex'        => 'flex',
    'portfolio'   => 'portfolio',
    'depoimentos' => 'depoimentos',
    'contato'     => 'contato',
];

function multi_pagina(string $arquivo): string
{
    static $cache = [];
    return $cache[$arquivo] ??= render(site() . '/' . $arquivo);
}

function multi_head(string $html): string
{
    return substr($html, 0, (int) strpos($html, '</head>'));
}

teste('as cinco paginas renderizam sem aviso do PHP', function (): void {
    foreach (MULTI_PAGINAS as $arquivo) {
        verdade(is_file(site() . '/' . $arquivo), "$arquivo existe");
        $html = multi_pagina($arquivo);
        contem('<!DOCTYPE html>', $html, $arquivo);
        contem('</html>', $html, $arquivo);
        foreach (['Warning:', 'Notice:', 'Deprecated:', 'Fatal error', 'Parse error', '<?php', '<?='] as $ruim) {
            nao_contem($ruim, $html, "$arquivo imprime $ruim");
        }
    }
});

teste('a nav de cada pagina tem os quatro links de pagina, o CTA e nenhuma ancora', function (): void {
    foreach (MULTI_PAGINAS as $chave => $arquivo) {
        $html = multi_pagina($arquivo);
        preg_match('#<nav class="nav__links"[^>]*>(.*?)</nav>#s', $html, $m);
        verdade(isset($m[1]), "$arquivo: bloco nav__links");
        preg_match_all('#<a href="([^"]+)"#', $m[1], $links);
        igual(['./', 'casa-pronta', 'flex', 'portfolio', 'depoimentos', 'contato'], $links[1], "$arquivo: links da nav");
        contem('class="btn btn--primary nav__cta" data-quote-open', $html, "$arquivo: CTA da nav");

        preg_match('#<div class="drawer" id="drawer"[^>]*>(.*?)</div>#s', $html, $g);
        preg_match_all('#<a href="([^"]+)"#', $g[1], $glinks);
        igual(['./', 'casa-pronta', 'flex', 'portfolio', 'depoimentos', 'contato'], $glinks[1], "$arquivo: links da gaveta");
        contem('data-quote-open>Pedir orçamento</button>', $g[1], "$arquivo: CTA da gaveta");

        // nenhum href com # dentro da nav, da gaveta ou do rodape
        foreach ([$m[1], $g[1]] as $bloco) {
            nao_contem('href="#', $bloco, "$arquivo: ancora no menu");
        }
        preg_match('#<footer class="footer"(.*?)</footer>#s', $html, $f);
        nao_contem('href="#', $f[1], "$arquivo: ancora no rodape");
        contem('<a href="./" class="nav__logo"', $html, "$arquivo: o logo leva a home");
    }
});

teste('a pagina atual recebe aria-current="page" e as outras nao', function (): void {
    foreach (MULTI_PAGINAS as $chave => $arquivo) {
        $html = multi_pagina($arquivo);
        if ($chave === 'home') {
            contem('class="nav__logo" aria-label="Castello Casas de Madeira" aria-current="page"', $html, 'home: o logo e a pagina atual');
            igual(3, substr_count($html, 'aria-current="page"'), 'home: logo, nav e gaveta');
            continue;
        }
        verdade(preg_match('#<a href="' . preg_quote(MENU_HREFS[$chave], '#') . '"[^>]*aria-current="page"[^>]*>#', $html) === 1, "$arquivo: link marcado");
        igual(2, substr_count($html, 'aria-current="page"'), "$arquivo: nav e gaveta");
        foreach (MULTI_PAGINAS as $outra => $arqOutra) {
            if ($outra !== $chave) {
                verdade(preg_match('#<a href="' . preg_quote(MENU_HREFS[$outra], '#') . '"[^>]*aria-current#', $html) === 0, "$arquivo: $outra nao pode estar marcada");
            }
        }
    }
});

teste('a home resume a Casa Pronta e nao traz mais portfolio nem passo a passo', function (): void {
    $html = multi_pagina('index.php');
    contem('id="casa-pronta"', $html);
    contem('class="prontahome__media', $html, 'a foto do modelo em destaque');
    contem('<a href="casa-pronta" class="btn btn--primary btn--lg">Ver a Casa Pronta</a>', $html);
    nao_contem('id="portfolio"', $html);
    nao_contem('id="como-funciona"', $html);
    nao_contem('class="grid grid--models"', $html, 'a grade de modelos mora em casa-pronta.php');
    nao_contem('<article class="model', $html);
    nao_contem('id="galeria"', $html);
    nao_contem('id="processSteps"', $html);
    foreach (['id="prova"', 'id="modalidades"', 'id="castello-flex"', 'id="vantagens"', 'id="depoimentos"', 'id="instagram"', 'id="faq"', 'class="cta-band"'] as $marca) {
        contem($marca, $html, "home sem $marca");
    }
    contem('<span class="hero__linha" data-hero-etapa="3"><span class="hl">No seu ritmo.</span></span>', $html, 'o subtitulo do hero com o realce');
    contem('<a href="casa-pronta" class="btn btn--primary btn--lg">Casa Pronta</a>', $html, 'o hero leva as duas modalidades');
    contem('<a href="flex" class="btn btn--ghost-light btn--lg">Casa Flex</a>', $html);
    contem('data-count="73"', $html, '73 avaliacoes');
    contem('data-count="19000"', $html, 'mais de 19.000 m2');
    contem('Desde</span> 2014', $html);
    nao_contem('emipront', $html, 'a palavra semipronta saiu do site');
});

teste('casa-pronta.php traz os 12 projetos com preco, o incluso, a linha do tempo e o FAQ', function (): void {
    $html = multi_pagina('casa-pronta.php');
    contem('class="pagehero"', $html);
    contem('id="modelos"', $html);
    contem('class="grid grid--models"', $html);
    igual(12, substr_count($html, '<article class="model'));
    foreach (['108.000', '326.000', '72.000', '135.000'] as $preco) {
        contem('<span class="price__cur">R$</span> ' . $preco, $html, "preco $preco");
    }
    contem('id="incluso"', $html);
    foreach (['Fundação e laje de piso', 'Estrutura de madeira e cobertura', 'Instalações elétricas e hidráulicas', 'Revestimentos cerâmicos', 'Portas, janelas e vidros', 'Fossa e sumidouro', 'Execução e acompanhamento da obra', 'pregos galvanizados', 'Uma casa pensada para você.'] as $item) {
        contem($item, $html, "incluso sem $item");
    }
    contem('id="como-funciona"', $html);
    igual(20, substr_count($html, '<li class="hpasso'), 'as 20 etapas, todas com foto');
    igual(0, substr_count($html, 'hpasso--ico'), 'nenhuma etapa sem foto');
    contem('data-hscroll', $html, 'a secao trava e rola na horizontal');
    contem('<div class="hscroll__track">', $html);
    contem('Pronta para morar de <strong>90 a 120 dias</strong>', $html);
    nao_contem('Pedir orçamento</button>' . "\n" . '        <a href="#modelos"', $html, 'o hero ficou so com Ver modelos e precos');
    contem('<a href="#modelos" class="btn btn--primary btn--lg">Ver modelos e preços</a>', $html);
    contem('id="modelbox"', $html, 'o Ver mais dos projetos');
    contem('id="faq"', $html);
    contem('id="faqTabs"', $html);
    verdade(substr_count($html, 'class="faq__tab') >= 5, 'abas do FAQ geral');
    contem('class="cta-band"', $html);
    contem('90 a 120 dias', $html);
});

teste('portfolio.php traz a grade com as dezoito casas cadastradas', function (): void {
    $html = multi_pagina('portfolio.php');
    contem('class="pagehero"', $html);
    contem('id="galeria"', $html);
    igual(18, substr_count($html, '<button class="galeria__item"'));
    igual(6, preg_match_all('#<span class="galeria__eyebrow">[^<]+</span>#', $html), 'as casas prontas entram sem categoria, so com a cidade no titulo');
    igual(18, preg_match_all('#<span class="galeria__title">[^<]+</span>#', $html));
    contem('data-titulo="Sobrado à beira da água"', $html);
    contem('id="fotobox"', $html, 'a foto abre em tela cheia');
    nao_contem('accordion', $html, 'o acordeao antigo saiu');
    contem('class="cta-band cta-band--bone cta-band--largo"', $html);

    // a grade cresce com o cadastro
    db()->exec("INSERT INTO portfolio (titulo, categoria, foto, foto_alt, ativo, ordem) VALUES ('Casa nova', 'Teste', 'uploads/portfolio/x.webp', 'Alt', 1, 99)");
    igual(19, substr_count(render(site() . '/portfolio.php'), '<button class="galeria__item"'));
    db()->exec("DELETE FROM portfolio WHERE titulo = 'Casa nova'");
});

teste('contato.php embute o formulario do contrato 6.1 e nao carrega o modal', function (): void {
    $html = multi_pagina('contato.php');
    contem('class="pagehero"', $html);
    contem('id="formulario"', $html);
    contem('<div class="contato__card reveal">', $html);
    contem('<form class="qform" id="quoteForm" method="post" action="enviar.php" novalidate>', $html);
    foreach (['nome', 'whatsapp', 'busca', 'modelo', 'cidade', 'mensagem', 'pagina', 'referrer',
              'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'empresa', 'ts', 'csrf', 'ddi'] as $campo) {
        igual(1, substr_count($html, 'name="' . $campo . '"'), "campo $campo, uma vez");
    }
    contem('id="quoteDone"', $html);
    contem('id="quoteBack"', $html);
    nao_contem('id="quoteModal"', $html);
    nao_contem('class="qmodal"', $html);
    nao_contem('id="wppFloat"', $html);
    nao_contem('data-quote-close', $html);
    verdade(substr_count($html, 'data-quote-open') >= 3, 'os CTAs da pagina rolam ate o formulario');

    contem('id="canais"', $html);
    igual(1, substr_count($html, 'https://wa.me/'), 'nenhum botao de WhatsApp: so o plano B escondido da tela de sucesso');
    contem('id="quoteWppLink" href="https://wa.me/', $html);
    nao_contem('Chamar no WhatsApp', $html);
    nao_contem('tel:', $html, 'o telefone fixo saiu por enquanto');
    nao_contem('3632-8743', $html);
    contem('Segunda a sexta, 8h às 12h e 13h30 às 18h', $html);
    contem('Sábado, 8h30 às 12h', $html);
    contem('Av. Severiano Albino Corrêa, 729', $html);
    nao_contem('Patrício Lima', $html, 'o endereco antigo saiu');
    contem('id="mapa"', $html);
    verdade(preg_match('#<iframe\s+src="https://www\.google\.com/maps\?q=[^"]+&amp;output=embed"\s+title="[^"]+"\s+loading="lazy"#s', $html) === 1, 'iframe do mapa com title e loading=lazy');
    nao_contem('footer__map', $html, 'o rodape da pagina de contato nao repete o mapa');
    contem('<option value="Quero a Castello Flex">', $html, 'quem chega pelo contato pode pedir a Flex');
});

teste('nenhuma pagina tem id duplicado', function (): void {
    foreach (MULTI_PAGINAS as $arquivo) {
        preg_match_all('/ id="([^"]+)"/', multi_pagina($arquivo), $ids);
        $repetidos = array_filter(array_count_values($ids[1]), static fn (int $n): bool => $n > 1);
        igual([], $repetidos, "$arquivo: ids repetidos " . json_encode(array_keys($repetidos)));
    }
});

teste('cada pagina tem title, description, canonical e og proprios', function (): void {
    $titles = $canonicals = $descs = [];
    foreach (MULTI_PAGINAS as $chave => $arquivo) {
        $head = multi_head(multi_pagina($arquivo));
        $caminho = $chave === 'home' ? '/' : '/' . MENU_HREFS[$chave];

        verdade(preg_match('#<title>([^<]+)</title>#', $head, $t) === 1, "$arquivo: title");
        verdade(preg_match('#<meta name="description" content="([^"]{50,})" />#', $head, $d) === 1, "$arquivo: description");
        contem('<link rel="canonical" href="' . CASTELLO_URL . $caminho . '" />', $head, "$arquivo: canonical");
        contem('<meta property="og:url" content="' . CASTELLO_URL . $caminho . '" />', $head, "$arquivo: og:url");
        verdade(preg_match('#<meta property="og:title" content="([^"]+)" />#', $head, $ot) === 1, "$arquivo: og:title");
        verdade(preg_match('#<meta property="og:description" content="([^"]{30,})" />#', $head) === 1, "$arquivo: og:description");
        verdade(preg_match('#<meta property="og:image" content="' . preg_quote(CASTELLO_URL, '#') . '/[^"]+" />#', $head) === 1, "$arquivo: og:image absoluto");
        igual(1, substr_count($head, '<title>'), "$arquivo: um title so");
        igual(1, substr_count($head, 'rel="canonical"'), "$arquivo: um canonical so");
        nao_contem('noindex', $head, $arquivo);

        $titles[] = $t[1];
        $descs[] = $d[1];
        $canonicals[] = CASTELLO_URL . $caminho;
        verdade(str_contains($t[1], 'Castello'), "$arquivo: o title cita a marca");
    }
    igual(6, count(array_unique($titles)), 'titles diferentes entre si');
    igual(6, count(array_unique($descs)), 'descriptions diferentes entre si');
    igual(6, count(array_unique($canonicals)), 'canonicals diferentes entre si');
});

teste('o sitemap lista as seis paginas e a politica, e o robots continua apontando para ele', function (): void {
    $xml = (string) file_get_contents(site() . '/sitemap.xml');
    foreach (['/', '/casa-pronta', '/flex', '/portfolio', '/depoimentos', '/contato', '/politica-de-privacidade'] as $caminho) {
        contem('<loc>' . CASTELLO_URL . $caminho . '</loc>', $xml, "sitemap sem $caminho");
    }
    igual(7, substr_count($xml, '<url>'));
    verdade(simplexml_load_string($xml) !== false, 'sitemap e XML valido');

    $robots = (string) file_get_contents(site() . '/robots.txt');
    contem('Sitemap: ' . CASTELLO_URL . '/sitemap.xml', $robots);
    contem('Disallow: /painel/', $robots);
});

teste('o hero mantem o titulo e entra o subtitulo em duas etapas, dividido na virgula', function (): void {
    $html = render(site() . '/index.php');
    contem('<h1 class="hero__headline">Sua casa', $html);
    contem('<span class="hero__linha" data-hero-etapa="2">Do seu jeito.</span>', $html);
    contem('<span class="hero__linha" data-hero-etapa="3"><span class="hl">No seu ritmo.</span></span>', $html);
    contem('<div class="hero__actions" data-hero-etapa="3">', $html, 'os botoes entram com a terceira linha');
    nao_contem('heroBeatTwo', $html, 'nao existe mais troca de bloco');

    db()->prepare('UPDATE blocos SET valor = ? WHERE chave = ?')->execute(['sem virgula nenhuma', 'hero_subtitulo']);
    $sem = render(site() . '/index.php');
    nao_contem('data-hero-etapa="2"', $sem, 'sem virgula nao ha segunda etapa');
    contem('<span class="hero__linha" data-hero-etapa="3">sem virgula nenhuma</span>', $sem);
    db()->prepare('UPDATE blocos SET valor = ? WHERE chave = ?')->execute(['Do seu jeito. *No seu ritmo.*', 'hero_subtitulo']);

    $main = (string) file_get_contents(site() . '/js/main.js');
    contem("var ENTRA = { 2: [0.36, 0.48], 3: [0.78, 0.9] };", $main);
});

teste('o menu nao depende mais do scroll-spy e o formulario embutido busca o token no carregamento', function (): void {
    $main = (string) file_get_contents(site() . '/js/main.js');
    nao_contem('Scroll-spy', $main);
    nao_contem("a[href^=\"#\"]", $main, 'nenhum seletor de ancora sobra no menu');
    contem('scrollIntoView', $main, 'sem modal, o CTA rola ate o formulario');
    contem("getElementById('fotobox')", $main, 'a galeria abre a foto em tela cheia');
    nao_contem('accordion', $main);

    $form = (string) file_get_contents(site() . '/js/formulario.js');
    contem('api.tokenNoCarregamento', $form);
    contem("closest('#quoteModal')", $form);
    nao_contem('csrf-token', $form);
});

teste('a pagina /link abre o formulario em popup e fica fora do Google', function (): void {
    $html = render(site() . '/link.php');
    contem('<meta name="robots" content="noindex, follow" />', $html);
    contem('<meta property="og:image" content="' . CASTELLO_URL . '/images/og-link.jpg" />', $html, 'miniatura propria no WhatsApp');
    verdade(is_file(site() . '/images/og-link.jpg'), 'a imagem da miniatura existe');
    contem('class="lk-cta lk-entra" style="--i:1" data-quote-open', $html, 'o orcamento e o primeiro botao e abre o popup');
    contem('id="quoteModal"', $html, 'o formulario vem junto, na propria pagina');
    nao_contem('id="wppFloat"', $html, 'sem botao flutuante: o orcamento ja esta no topo');
    contem('href="casa-pronta"', $html);
    contem('href="flex"', $html);
    contem('A partir de R$ 72 mil', $html, 'o menor preco da Casa Pronta, do banco');
    contem('A partir de R$ 43 mil', $html, 'o menor preco da Flex, do banco');
    contem('instagram.com/castellocasasdemadeira', $html);
    contem('facebook.com/castellomadeiras', $html);
    contem('mailto:', $html);
    contem('href="https://www.freelainhome.com.br/"', $html);
    nao_contem('wa.me/5548998244494" class', $html);
    $ht = (string) file_get_contents(site() . '/.htaccess');
    contem('RewriteRule ^([a-zA-Z0-9_-]+)$ $1.php [L,QSA]', $ht);
    falso(is_dir(site() . '/link'), 'a pasta antiga /link saiu, senao ela ganha da regra');
    $sitemap = (string) file_get_contents(site() . '/sitemap.xml');
    nao_contem('/link', $sitemap);
});

teste('a pagina depoimentos mostra todos os videos de depoimento com a tela cheia', function (): void {
    $html = multi_pagina('depoimentos.php');
    igual(count(videos(0, 'depoimentos')), substr_count($html, 'class="ivid"'), 'um card por video de depoimento');
    verdade(count(videos(0, 'depoimentos')) > 0, 'a migracao trouxe os depoimentos');
    contem('id="instaRail"', $html);
    contem('id="reelbox"', $html, 'a tela cheia dos videos vem junto');
    contem('aria-current="page"><svg class="nav__ico" viewBox="0 0 24 24" aria-hidden="true"><rect', $html, 'o menu marca Depoimentos');
    nao_contem('uploads/videos/insta-', $html, 'os reels do Instagram ficam so na home');
});

teste('toda pagina publica traz o schema da empresa em JSON valido', function (): void {
    foreach (['index.php', 'casa-pronta.php', 'flex.php', 'portfolio.php', 'depoimentos.php', 'contato.php'] as $arquivo) {
        $html = multi_pagina($arquivo);
        verdade(preg_match('#<script type="application/ld\+json">(.+?)</script>#s', $html, $m) === 1, "schema em $arquivo");
        $json = json_decode($m[1], true);
        verdade(is_array($json), "json valido em $arquivo");
        igual('GeneralContractor', $json['@graph'][0]['@type']);
        igual('88702-700', $json['@graph'][0]['address']['postalCode']);
        nao_contem('aggregateRating', $m[1], 'o Google nao aceita nota da empresa marcada no proprio site');
    }
});

teste('o schema marca o FAQ uma vez so e os modelos com preco', function (): void {
    contem('"FAQPage"', multi_pagina('index.php'));
    nao_contem('"FAQPage"', multi_pagina('casa-pronta.php'), 'o FAQ geral repetido e marcado so na home');
    contem('"FAQPage"', multi_pagina('flex.php'));

    igual(['@type' => 'AggregateOffer', 'lowPrice' => 108000], array_slice(schema_modelos('pronta', 'casa-pronta')['itemListElement'][0]['item']['offers'], 0, 2));
    igual(43000, schema_modelos('flex', 'flex')['itemListElement'][0]['item']['offers']['price']);
    nao_contem('**', schema_pagina('home'), 'o negrito do painel nao vaza para o schema');
});

teste('o schema nao deixa o conteudo do painel fechar a tag script', function (): void {
    db()->prepare("INSERT INTO faq (pergunta, resposta, icone, contexto, ativo, ordem) VALUES (?, ?, 'relogio', 'geral', 1, 99)")
        ->execute(['Pergunta </script><script>alert(1)</script>', 'Resposta']);
    nao_contem('<script>alert', schema_pagina('home'));
    db()->exec("DELETE FROM faq WHERE ordem = 99 AND contexto = 'geral'");
});

teste('sem ID no painel a pagina nao carrega Analytics nem pixel', function (): void {
    $html = multi_pagina('index.php');
    nao_contem('gtm.js', $html);
    nao_contem('googletagmanager.com', $html);
    nao_contem('fbevents.js', $html);
});

teste('com ID no painel a pagina carrega Analytics e pixel', function (): void {
    config_gravar('ga4_id', 'G-TESTE12345');
    config_gravar('meta_pixel_id', '123456789012');
    config_gravar('gtm_id', 'GTM-TESTE12');
    $html = render(site() . '/index.php');
    config_gravar('ga4_id', '');
    config_gravar('meta_pixel_id', '');
    config_gravar('gtm_id', '');
    contem("'dataLayer','GTM-TESTE12'", $html);
    contem('ns.html?id=GTM-TESTE12', $html, 'o noscript logo depois do body');
    verdade(strpos($html, 'ns.html') > strpos($html, '<body'), 'noscript dentro do body');
    contem('gtag/js?id=G-TESTE12345', $html);
    contem("fbq('init','123456789012')", $html);
});

teste('o htaccess cuida do www, do catalogo antigo e do llms.txt', function (): void {
    $ht = (string) file_get_contents(dirname(__DIR__, 2) . '/public_html/.htaccess');
    contem('^www\.(.+)$', $ht);
    contem('^catalogo(/.*)?$ /casa-pronta [R=301', $ht);
    contem('^llms\.txt$ llms.php', $ht);
});

teste('a politica de privacidade esta publicada com os dados do CNPJ', function (): void {
    verdade(legal_pronta());
    $html = multi_pagina('politica-de-privacidade.php');
    nao_contem('name="robots"', $html, 'publicada, vai para o Google');
    nao_contem('legal__falta', $html, 'nenhum campo pendente');
    contem('Castello Casas de Madeira Ltda', $html);
    contem('19.663.741/0001-80', $html);
    contem('a nossa equipe', $html, 'sem encarregado nomeado, o canal e o e-mail');
    contem('Agendor', $html);
    contem('politica-de-privacidade', multi_pagina('index.php'), 'o rodape aponta para a politica');
});
