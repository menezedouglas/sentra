<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#183e35">
    <meta name="description" content="Explore os registros criminais de São Paulo em um mapa interativo. Sentra é uma aplicação independente, sem vínculo com órgãos públicos, que utiliza informações disponibilizadas pela SSP/SP.">
    <title>Sentra — Mapa criminal de São Paulo</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="startup-active">
<div class="startup-loading" id="startup-loading" role="status" aria-live="polite" aria-label="Carregando o Sentra">
    <div class="startup-content">
        <div class="startup-logo" aria-hidden="true">
            <span class="brand-mark"><span></span><span></span><span></span><i></i></span>
            <span class="brand-name">sentra<span class="brand-dot">.</span></span>
        </div>
        <p class="startup-tagline">Um olhar sobre o território.</p>
        <div class="startup-progress" aria-hidden="true"><span></span><span></span><span></span></div>
        <p class="startup-message">Preparando sua leitura…</p>
    </div>
</div>
<noscript><style>body.startup-active { overflow: auto; } body.startup-active #app-shell { visibility: visible; } .startup-loading { display: none !important; }</style></noscript>
<div id="app-shell">
<svg class="icon-definitions" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
    <symbol id="i-pin" viewBox="0 0 24 24"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/></symbol>
    <symbol id="i-arrow" viewBox="0 0 24 24"><path d="M5 12h14m-6-6 6 6-6 6"/></symbol>
    <symbol id="i-external" viewBox="0 0 24 24"><path d="M14 4h6v6m0-6L10 14m0-10H5a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-5"/></symbol>
    <symbol id="i-info" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 11v6m0-10v.5"/></symbol>
    <symbol id="i-filter" viewBox="0 0 24 24"><path d="M4 7h16M4 17h16"/><circle cx="8" cy="7" r="2"/><circle cx="16" cy="17" r="2"/></symbol>
    <symbol id="i-layers" viewBox="0 0 24 24"><path d="m12 3 10 5-10 5L2 8l10-5Zm-9 9 9 5 9-5M3 16l9 5 9-5"/></symbol>
    <symbol id="i-calendar" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 11h18m-13 4h1m6 0h1"/></symbol>
    <symbol id="i-close" viewBox="0 0 24 24"><path d="m6 6 12 12M6 18 18 6"/></symbol>
    <symbol id="i-share" viewBox="0 0 24 24"><path d="M12 16V3m-5 5 5-5 5 5M4 14v6a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-6"/></symbol>
    <symbol id="i-target" viewBox="0 0 24 24"><circle cx="12" cy="12" r="7"/><circle cx="12" cy="12" r="2"/><path d="M12 2v3m0 14v3M2 12h3m14 0h3"/></symbol>
    <symbol id="i-eye" viewBox="0 0 24 24"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></symbol>
    <symbol id="i-chart" viewBox="0 0 24 24"><path d="M4 3v17h17M8 15V9m5 6V5m5 10v-4"/></symbol>
</svg>
<a class="skip-link" href="#main-content">Ir para os resultados</a>

<header class="site-header">
    <a class="brand" href="{{ route('mapa.index') }}" aria-label="Sentra, início">
        <span class="brand-mark" aria-hidden="true"><span></span><span></span><span></span><i></i></span>
        <span class="brand-name">sentra<span class="brand-dot">.</span></span>
        <span class="brand-divider"></span>
        <span class="brand-description">Um olhar sobre<br>o território.</span>
    </a>
    <nav class="header-nav" aria-label="Navegação principal">
        <a class="nav-active" href="{{ route('mapa.index') }}">Mapa criminal</a>
        <button type="button" data-open-about>Sobre os dados <svg class="icon"><use href="#i-external"/></svg></button>
    </nav>
    <div class="header-actions">
        <span class="independent-tag"><span class="status-dot"></span> Observatório independente</span>
        <button type="button" class="icon-button share-button" id="share-button" aria-label="Copiar link deste recorte" title="Copiar link deste recorte"><svg class="icon"><use href="#i-share"/></svg></button>
    </div>
</header>

<div class="independence-notice">
    <svg class="icon"><use href="#i-info"/></svg>
    <p><strong>Aplicação independente, sem vínculo com órgãos públicos.</strong> Utiliza informações disponibilizadas pela Secretaria de Segurança Pública do Estado de São Paulo.</p>
    <a href="{{ $mapConfig['source']['url'] }}" target="_blank" rel="noopener noreferrer">Fonte SSP/SP <svg class="icon"><use href="#i-external"/></svg></a>
</div>

<div class="app-layout">
    <aside class="filter-sidebar" id="filter-sidebar" aria-label="Filtros do mapa">
        <div class="sidebar-heading">
            <div><span class="eyebrow">SUA EXPLORAÇÃO</span><h2>Um recorte mais claro.</h2></div>
            <button class="icon-button mobile-only" type="button" id="close-filters" aria-label="Fechar filtros"><svg class="icon"><use href="#i-close"/></svg></button>
        </div>
        <form id="filter-form">
            <div class="filter-section">
                <label class="field-heading" for="dataset"><svg class="icon"><use href="#i-layers"/></svg> Base de dados <span class="field-step">01</span></label>
                <select name="dataset" id="dataset" class="form-control" disabled><option>Carregando bases…</option></select>
                <p class="field-hint" id="dataset-description">Consultando os registros disponíveis.</p>
            </div>
            <div class="filter-section">
                <label class="field-heading" for="municipality"><svg class="icon"><use href="#i-pin"/></svg> Território <span class="field-step">02</span></label>
                <span class="field-label">Município</span>
                <input id="municipality" name="municipality" class="form-control" type="search" list="municipalities" placeholder="Todo o estado de São Paulo" autocomplete="off" maxlength="255">
                <datalist id="municipalities"></datalist>
                <p class="field-hint">Digite para encontrar um município na base.</p>
            </div>
            <div class="filter-section">
                <span class="field-heading"><svg class="icon"><use href="#i-calendar"/></svg> Período <span class="field-step">03</span></span>
                <div class="date-fields">
                    <label for="start-date"><span class="field-label">De</span><input class="form-control" id="start-date" name="start_date" type="date" aria-describedby="date-range-hint" disabled></label>
                    <label for="end-date"><span class="field-label">Até</span><input class="form-control" id="end-date" name="end_date" type="date" aria-describedby="date-range-hint" disabled></label>
                </div>
                <p class="field-hint" id="date-range-hint">Consultando o período disponível.</p>
                <div class="period-presets"><button type="button" id="full-period" class="preset active" disabled>Todo o período</button><button type="button" id="latest-year" class="preset" disabled>Último ano disponível</button></div>
            </div>
            <div class="filter-section nature-section">
                <label class="field-heading" for="nature"><svg class="icon"><use href="#i-filter"/></svg> Natureza do registro <span class="field-step">04</span></label>
                <select class="form-control" name="nature" id="nature"><option value="">Todas as naturezas</option></select>
            </div>
            <div class="filter-actions">
                <button class="apply-button" id="apply-button" type="submit">Aplicar filtros <svg class="icon"><use href="#i-arrow"/></svg></button>
                <button class="clear-button" id="clear-filters" type="button">Limpar filtros</button>
            </div>
        </form>
        <div class="reading-note"><span class="note-icon"><svg class="icon"><use href="#i-eye"/></svg></span><div><h3>Contexto faz diferença.</h3><p>Registros não equivalem a crimes únicos. A localização e a cobertura dependem das informações da fonte.</p><button type="button" data-open-about>Entenda esta leitura <span aria-hidden="true">↗</span></button></div></div>
        <div class="sidebar-footer"><span class="tiny-mark" aria-hidden="true">✳</span> Dados públicos. Leitura independente.</div>
    </aside>
    <div class="sidebar-backdrop" id="sidebar-backdrop" hidden></div>

    <main class="main-content numbers-only" id="main-content">
        <div class="page-heading">
            <div><div class="eyebrow"><span class="eyebrow-line"></span> EXPLORAÇÃO TERRITORIAL</div><h1>Mapa criminal de São Paulo<span>.</span></h1><p>Dados no mapa. Mais contexto para a sua leitura.</p></div>
            <div class="page-heading-actions">
                <div class="heading-status"><span class="status-dot"></span><div><strong>Informações da SSP/SP</strong><span id="updated-at">Consultando atualização…</span></div></div>
                <div class="data-loading" id="map-loading" role="status"><span class="loading-spinner" aria-hidden="true"></span> Consultando dados…</div>
                <button type="button" class="mobile-filter-button" id="open-filters" aria-controls="filter-sidebar" aria-expanded="false"><svg class="icon"><use href="#i-filter"/></svg> Filtros</button>
            </div>
        </div>

        <div class="data-quality-notice" role="note" aria-label="Aviso sobre os dados">
            <svg class="icon" aria-hidden="true"><use href="#i-info"/></svg>
            <p><strong>Aviso sobre os dados</strong> A base de dados pode estar incompleta devido a um erro na importação dos dados. O problema será resolvido o mais rápido possível.</p>
        </div>

        <div class="metrics" aria-label="Resumo dos filtros aplicados" aria-live="polite">
            <article class="metric"><div class="metric-label">Registros no recorte <svg class="icon"><use href="#i-layers"/></svg></div><strong id="total-count" class="metric-value">—</strong><span class="metric-caption" id="total-caption">Na base e no período selecionados</span></article>
            <article class="metric"><div class="metric-label">Com localização válida <svg class="icon"><use href="#i-pin"/></svg></div><div class="metric-value-row"><strong id="geocoded-count" class="metric-value">—</strong><span class="percentage-tag" id="coverage-rate">—</span></div><span class="metric-caption">Coordenadas dentro da região de São Paulo</span></article>
            <article class="metric"><div class="metric-label">Sem localização válida <svg class="icon"><use href="#i-eye"/></svg></div><strong id="missing-count" class="metric-value metric-muted">—</strong><span class="metric-caption">Contabilizados, mas não exibidos no mapa</span></article>
        </div>

        <div class="numbers-notice" id="numbers-notice" role="status" tabindex="-1" hidden>
            <svg class="icon" aria-hidden="true"><use href="#i-chart"/></svg>
            <div><strong id="numbers-notice-title"></strong><p id="numbers-notice-text"></p></div>
            <button type="button" id="show-map-data" hidden>Ver registros no mapa <svg class="icon" aria-hidden="true"><use href="#i-arrow"/></svg></button>
        </div>

        <div class="data-error" id="data-error" role="status" hidden>
            <svg class="icon" aria-hidden="true"><use href="#i-info"/></svg>
            <div><strong>Não foi possível consultar os dados</strong><p id="data-error-text"></p></div>
            <button type="button" id="retry-data">Tentar novamente</button>
        </div>

        <div class="exploration-grid" id="exploration-grid">
            <section class="map-panel" id="map-panel" aria-label="Mapa interativo de registros criminais" hidden>
                <div class="map-toolbar">
                    <div class="map-title"><span class="map-title-dot"></span><strong id="map-title">São Paulo</strong><span class="map-title-separator">/</span><span id="map-subtitle">Todas as regiões</span></div>
                    <div class="map-toolbar-actions"><div class="map-mode-control" role="group" aria-label="Visualização do mapa"><button type="button" class="active" data-map-mode="clusters" aria-pressed="true">Agrupamentos</button><button type="button" data-map-mode="heatmap" aria-pressed="false">Densidade</button></div></div>
                </div>
                <div class="map-stage">
                    <div id="crime-map" role="region" aria-label="Mapa Mapbox, use os controles para ampliar ou reduzir"></div>
                    <div class="viewport-badge"><span class="status-dot"></span><span><strong id="in-view-count">—</strong> registros nesta área</span></div>
                    <button type="button" class="reset-map-button" id="reset-map" title="Enquadrar o estado de São Paulo" aria-label="Enquadrar o estado de São Paulo"><svg class="icon"><use href="#i-target"/></svg></button>
                    <div class="map-message" id="map-message" role="status" hidden><span class="map-message-icon"><svg class="icon"><use href="#i-pin"/></svg></span><h3 id="map-message-title"></h3><p id="map-message-text"></p></div>
                    <div class="map-legend" id="map-legend"><span class="legend-label">REGISTROS POR AGRUPAMENTO</span><div class="legend-scale"><span><i class="legend-dot small"></i> 1</span><span><i class="legend-dot medium"></i> 10+</span><span><i class="legend-dot large"></i> 100+</span><span><i class="legend-dot largest"></i> 1.000+</span></div><p>Clique nos círculos para explorar.</p></div>
                    <div class="heatmap-legend" id="heatmap-legend" hidden><span class="legend-label">CONCENTRAÇÃO DE REGISTROS</span><div class="heatmap-gradient"></div><div class="heatmap-labels"><span>Menor</span><span>Maior</span></div><p>Concentração visual, não uma taxa de risco.</p></div>
                </div>
                <div class="map-footer"><span><svg class="icon"><use href="#i-info"/></svg> Apenas registros com coordenadas válidas são exibidos.</span><button type="button" data-open-about>Limites da informação <span aria-hidden="true">↗</span></button></div>
            </section>

            <aside class="insights-panel" aria-label="Leitura do recorte selecionado">
                <div class="insights-heading"><span class="eyebrow">ALÉM DOS PONTOS</span><h2>O recorte em números.</h2><p>Uma leitura da base e dos filtros selecionados.</p></div>
                <div class="insight-block"><div class="insight-title"><h3>Municípios em destaque</h3><svg class="icon"><use href="#i-chart"/></svg></div><p class="insight-subtitle">Por volume de registros, sem ajuste populacional.</p><ol class="municipality-ranking" id="municipality-ranking"><li class="list-placeholder">Consultando os municípios…</li></ol></div>
                <div class="coverage-block"><div class="insight-title"><h3>Cobertura geográfica</h3><span id="coverage-text">—</span></div><div class="coverage-track"><span id="coverage-bar"></span></div><p>Fração dos registros do recorte com coordenadas válidas para o mapa.</p></div>
                <div class="insight-source"><span class="source-monogram" aria-hidden="true">SP</span><div><span>ORIGEM DOS DADOS</span><strong>Secretaria de Segurança Pública</strong><a href="{{ $mapConfig['source']['url'] }}" target="_blank" rel="noopener noreferrer">Estado de São Paulo <svg class="icon"><use href="#i-external"/></svg></a></div></div>
            </aside>
        </div>

        <section class="timeline-panel" aria-label="Distribuição dos registros ao longo do tempo">
            <div class="timeline-heading"><div><svg class="icon"><use href="#i-calendar"/></svg><h2>O tempo também conta.</h2><span id="period-caption">Distribuição mensal do recorte</span></div><span class="timeline-label">REGISTROS POR MÊS</span></div>
            <div class="timeline-chart" id="timeline-chart" aria-label="Carregando a distribuição mensal"><span class="chart-placeholder">A distribuição mensal aparecerá aqui.</span></div>
            <div class="timeline-axis" id="timeline-axis"></div>
        </section>
        <footer class="content-footer"><span><strong>sentra.</strong> Um projeto independente para explorar informações públicas.</span><button type="button" data-open-about>Fonte, metodologia e limitações <span aria-hidden="true">↗</span></button></footer>
    </main>
</div>

<dialog class="about-dialog" id="about-dialog" aria-labelledby="about-title">
    <div class="dialog-heading"><span class="eyebrow">TRANSPARÊNCIA EM PRIMEIRO LUGAR</span><button type="button" class="icon-button" id="close-about" aria-label="Fechar informações"><svg class="icon"><use href="#i-close"/></svg></button></div>
    <h2 id="about-title">Informação pública.<br>Uma leitura independente.</h2>
    <p class="dialog-lead"><strong>O Sentra é uma aplicação independente e não possui vínculo, parceria, representação ou afiliação com nenhum órgão público.</strong></p>
    <div class="dialog-section"><h3>De onde vêm os dados</h3><p>Esta aplicação utiliza informações disponibilizadas pela <strong>Secretaria de Segurança Pública do Estado de São Paulo (SSP/SP)</strong>, conforme a referência registrada no arquivo <code>FONTE.txt</code> que acompanha os dados.</p><a class="source-link" href="{{ $mapConfig['source']['url'] }}" target="_blank" rel="noopener noreferrer">Acessar a fonte original da SSP/SP <svg class="icon"><use href="#i-external"/></svg></a></div>
    <div class="dialog-section"><h3>Como interpretar o mapa</h3><ul><li>As contagens representam <strong>registros da base selecionada</strong>. Um boletim pode aparecer em mais de uma linha, natureza ou base. As bases não são somadas como crimes únicos.</li><li>Somente coordenadas válidas dentro da região de São Paulo aparecem no mapa. Registros sem localização continuam incluídos nos totais do recorte.</li><li>Os círculos agrupam registros por proximidade conforme o nível de zoom. A densidade mostra concentração visual, sem ajuste populacional, e <strong>não constitui uma taxa de criminalidade ou de risco</strong>.</li><li>O período e a atualização refletem os arquivos importados. Os dados podem conter lacunas, imprecisões ou revisões da fonte; não representam informações em tempo real.</li><li>A base de óbitos do IML não contém coordenadas e, por isso, não produz pontos no mapa.</li></ul></div>
    <p class="dialog-footnote">Este mapa é uma ferramenta de exploração. A SSP/SP é a fonte das informações, sem endosso ou responsabilidade pela aplicação independente.</p>
</dialog>
<div class="toast" id="toast" role="status" hidden></div>
</div>
<noscript><div class="noscript-message">Ative o JavaScript para usar o mapa interativo. Esta aplicação é independente e utiliza informações disponibilizadas pela SSP/SP.</div></noscript>
<script type="application/json" id="map-config">@json($mapConfig)</script>
</body>
</html>
