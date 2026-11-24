const startupStartedAt = performance.now();
const configElement = document.getElementById('map-config');
const completeStartup = initializeStartup();
let mapboxgl;

if (configElement) {
    try {
        initializeMap(JSON.parse(configElement.textContent), completeStartup);
    } catch (error) {
        completeStartup();
        throw error;
    }
} else {
    completeStartup();
}

function initializeStartup() {
    const overlay = document.getElementById('startup-loading');
    const shell = document.getElementById('app-shell');
    if (!overlay || !shell) { return () => {}; }
    const minimumDuration = 2000;
    const maximumDuration = 15000;
    let dismissed = false;
    let minimumTimer;
    shell.inert = true;
    shell.setAttribute('aria-busy', 'true');

    function dismissStartup() {
        if (dismissed) { return; }
        dismissed = true;
        clearTimeout(minimumTimer);
        clearTimeout(maximumTimer);
        overlay.hidden = true;
        document.body.classList.remove('startup-active');
        shell.inert = false;
        shell.removeAttribute('aria-busy');
    }

    const maximumTimer = setTimeout(dismissStartup, maximumDuration);

    return () => {
        if (dismissed) { return; }
        clearTimeout(minimumTimer);
        minimumTimer = setTimeout(dismissStartup, Math.max(0, minimumDuration - (performance.now() - startupStartedAt)));
    };
}

function initializeMap(config, onInitialLoadComplete) {
    const byId = (id) => document.getElementById(id);
    const number = new Intl.NumberFormat('pt-BR');
    const percent = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 1 });
    const dateFormat = new Intl.DateTimeFormat('pt-BR', { day: '2-digit', month: 'short', year: 'numeric' });
    const shortDate = new Intl.DateTimeFormat('pt-BR', { month: 'short', year: 'numeric' });
    const stateBounds = [[-53.2, -25.5], [-44, -19.5]];
    const originalParameters = new URLSearchParams(window.location.search);
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const state = {
        metadata: null,
        applied: {},
        mode: originalParameters.get('mode') === 'heatmap' ? 'heatmap' : 'clusters',
        result: null,
        map: null,
        mapReady: false,
        mapInitializing: false,
        mapVisible: false,
        resizingMap: false,
        mapFailure: null,
        fitNextResult: false,
        pendingMapFit: false,
        fetching: false,
        metadataController: null,
        metadataRequestId: 0,
        dataController: null,
        dataRequestId: 0,
        failedMetadataRequest: null,
        activeDataUrl: null,
        dataPending: false,
        metadataPending: false,
        summary: null,
        renderedSummaryKey: null,
        mapData: { type: 'FeatureCollection', features: [] },
        sourceData: new Map(),
    };
    const dataCache = new Map();
    const cacheLifetime = 60_000;
    const cacheLimit = 16;
    let debounceTimer;
    let toastTimer;

    function toast(message) {
        byId('toast').textContent = message;
        byId('toast').hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { byId('toast').hidden = true; }, 4000);
    }

    function showMessage(title, message) {
        byId('map-message-title').textContent = title;
        byId('map-message-text').textContent = message;
        byId('map-message').hidden = false;
    }

    function showDataError(message) {
        byId('data-error-text').textContent = message;
        byId('data-error').hidden = false;
    }

    function setLoading(loading) {
        state.fetching = loading;
        byId('map-loading').hidden = !loading;
        byId('apply-button').disabled = state.metadataPending;
        byId('clear-filters').disabled = state.metadataPending;
        byId('retry-data').disabled = loading;
        byId('show-map-data').disabled = loading;
        byId('crime-map').setAttribute('aria-busy', String(loading));
        byId('main-content').setAttribute('aria-busy', String(loading));
        byId('exploration-grid').setAttribute('aria-busy', String(loading));
        if (loading) { byId('data-error').hidden = true; }
    }

    function setMapVisibility(visible) {
        const wasVisible = state.mapVisible;
        state.mapVisible = visible;
        byId('map-panel').hidden = !visible;
        byId('main-content').classList.toggle('numbers-only', !visible);
        if (!visible) {
            clearTimeout(debounceTimer);
            return;
        }
        if (!wasVisible && state.map) {
            state.resizingMap = true;
            try {
                state.map.resize();
            } finally {
                state.resizingMap = false;
            }
        }
    }

    function fitMapToResult() {
        if (!state.pendingMapFit || !state.mapReady || !state.mapVisible || !state.result?.features.length) { return; }
        state.pendingMapFit = false;
        if (state.applied.municipality) {
            const points = state.result.features.map((feature) => feature.geometry.coordinates);
            const fitted = new mapboxgl.LngLatBounds(points[0], points[0]);
            points.forEach((point) => fitted.extend(point));
            state.map.fitBounds(fitted, { padding: 65, maxZoom: 13, duration: reducedMotion ? 0 : 800 });
        } else {
            state.map.fitBounds(stateBounds, { padding: 35, duration: reducedMotion ? 0 : 600 });
        }
    }

    function closeFilters() {
        byId('filter-sidebar').classList.remove('open');
        byId('sidebar-backdrop').hidden = true;
        byId('open-filters').setAttribute('aria-expanded', 'false');
        document.body.style.overflow = '';
    }

    byId('open-filters').addEventListener('click', () => {
        byId('filter-sidebar').classList.add('open');
        byId('sidebar-backdrop').hidden = false;
        byId('open-filters').setAttribute('aria-expanded', 'true');
        document.body.style.overflow = 'hidden';
        byId('close-filters').focus();
    });
    byId('close-filters').addEventListener('click', closeFilters);
    byId('sidebar-backdrop').addEventListener('click', closeFilters);
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && byId('filter-sidebar').classList.contains('open')) {
            closeFilters();
            byId('open-filters').focus();
        }
    });

    const about = byId('about-dialog');
    document.querySelectorAll('[data-open-about]').forEach((button) => button.addEventListener('click', () => about.showModal()));
    byId('close-about').addEventListener('click', () => about.close());
    about.addEventListener('click', (event) => {
        if (event.target === about) {
            const bounds = about.getBoundingClientRect();
            if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) {
                about.close();
            }
        }
    });

    function updateUrl(includeView = false) {
        const url = new URL(window.location.href);
        url.search = '';
        Object.entries(state.applied).forEach(([key, value]) => {
            if (value) { url.searchParams.set(key, value); }
        });
        if (state.mode === 'heatmap') { url.searchParams.set('mode', state.mode); }
        if (includeView && state.map) {
            const center = state.map.getCenter();
            url.searchParams.set('view', [center.lng.toFixed(5), center.lat.toFixed(5), state.map.getZoom().toFixed(2)].join(','));
        }
        window.history.replaceState(null, '', url);
        return url.href;
    }

    byId('share-button').addEventListener('click', async () => {
        const url = updateUrl(true);
        try {
            await navigator.clipboard.writeText(url);
            toast('Link do recorte copiado.');
        } catch {
            try {
                const input = document.createElement('textarea');
                input.value = url;
                input.style.position = 'fixed';
                input.style.opacity = '0';
                document.body.append(input);
                input.select();
                const copied = document.execCommand('copy');
                input.remove();
                toast(copied ? 'Link do recorte copiado.' : 'O link do recorte está na barra de endereços.');
            } catch {
                toast('O link do recorte está na barra de endereços.');
            }
        }
    });

    function currentFilters() {
        return {
            dataset: byId('dataset').value,
            start_date: byId('start-date').value,
            end_date: byId('end-date').value,
            municipality: byId('municipality').value.trim(),
            nature: byId('nature').value,
        };
    }

    function updatePresets() {
        updateDateBounds();
        const full = byId('start-date').value === (state.metadata?.filter_min_date ?? '') && byId('end-date').value === (state.metadata?.filter_max_date ?? '');
        byId('full-period').classList.toggle('active', full);
        const latest = state.metadata?.filter_max_date;
        byId('latest-year').classList.toggle('active', Boolean(!full && latest && byId('start-date').value === clampDate(`${latest.substring(0, 4)}-01-01`) && byId('end-date').value === latest));
    }

    function clampDate(value) {
        if (!value || !state.metadata?.filter_min_date || !state.metadata?.filter_max_date) { return ''; }
        return value < state.metadata.filter_min_date ? state.metadata.filter_min_date : value > state.metadata.filter_max_date ? state.metadata.filter_max_date : value;
    }

    function setDateRange(start, end) {
        byId('start-date').value = clampDate(start);
        byId('end-date').value = clampDate(end);
        if (byId('start-date').value && byId('end-date').value && byId('start-date').value > byId('end-date').value) {
            byId('end-date').value = byId('start-date').value;
        }
        updatePresets();
    }

    function updateDateBounds() {
        const minimum = state.metadata?.filter_min_date ?? '';
        const maximum = state.metadata?.filter_max_date ?? '';
        const start = byId('start-date');
        const end = byId('end-date');
        const available = Boolean(minimum && maximum);
        start.disabled = !available || state.metadataPending;
        end.disabled = !available || state.metadataPending;
        start.min = minimum;
        start.max = end.value && end.value <= maximum && end.value >= minimum ? end.value : maximum;
        end.min = start.value && start.value >= minimum && start.value <= maximum ? start.value : minimum;
        end.max = maximum;
        byId('full-period').disabled = !available || state.metadataPending;
        byId('latest-year').disabled = !available || state.metadataPending;
        byId('date-range-hint').textContent = available ? `Selecione de ${dateFormat.format(new Date(`${minimum}T12:00:00`))} a ${dateFormat.format(new Date(`${maximum}T12:00:00`))}.` : 'Esta base não possui datas disponíveis a partir de 2015.';
    }

    function applyFilters(fit = true) {
        if (!state.metadata || state.metadataPending || !byId('filter-form').reportValidity()) { return; }
        const filters = currentFilters();
        if (filters.start_date && filters.end_date && filters.start_date > filters.end_date) {
            toast('A data inicial deve ser anterior ou igual à data final.');
            return;
        }
        state.fitNextResult = fit && Boolean(filters.municipality || state.applied.municipality);
        state.applied = filters;
        updatePresets();
        updateUrl();
        closeFilters();
        loadData();
    }

    byId('filter-form').addEventListener('submit', (event) => { event.preventDefault(); applyFilters(); });
    byId('dataset').addEventListener('change', () => loadMetadata(byId('dataset').value));
    byId('full-period').addEventListener('click', () => {
        setDateRange(state.metadata?.filter_min_date, state.metadata?.filter_max_date);
    });
    byId('latest-year').addEventListener('click', () => {
        if (!state.metadata?.filter_max_date) { return; }
        setDateRange(`${state.metadata.filter_max_date.substring(0, 4)}-01-01`, state.metadata.filter_max_date);
    });
    ['start-date', 'end-date'].forEach((id) => byId(id).addEventListener('change', updatePresets));
    byId('clear-filters').addEventListener('click', () => {
        if (!state.metadata || state.metadataPending) { return; }
        byId('municipality').value = '';
        byId('nature').value = '';
        byId('full-period').click();
        state.fitNextResult = true;
        state.applied = currentFilters();
        updateUrl();
        closeFilters();
        loadData();
    });
    byId('retry-data').addEventListener('click', () => {
        if (state.failedMetadataRequest) {
            loadMetadata(state.failedMetadataRequest.dataset, state.failedMetadataRequest.initial);
        } else if (state.metadata) {
            loadData(true);
        } else {
            loadMetadata(null, true);
        }
    });
    byId('show-map-data').addEventListener('click', () => {
        if (!state.metadata || state.metadataPending || state.fetching) { return; }
        state.fitNextResult = true;
        loadData();
    });
    byId('reset-map').addEventListener('click', () => {
        if (state.map) {
            state.map.fitBounds(stateBounds, { padding: 35, duration: reducedMotion ? 0 : 800 });
        }
    });

    document.querySelectorAll('[data-map-mode]').forEach((button) => button.addEventListener('click', () => {
        state.mode = button.dataset.mapMode;
        applyMapMode();
        updateUrl();
    }));

    async function loadMetadata(dataset = null, initial = false) {
        clearTimeout(debounceTimer);
        state.metadataController?.abort();
        state.dataController?.abort();
        state.dataPending = false;
        state.dataRequestId++;
        state.metadataPending = true;
        state.metadataController = new AbortController();
        const requestId = ++state.metadataRequestId;
        state.failedMetadataRequest = null;
        byId('dataset').disabled = true;
        setLoading(true);
        updateDateBounds();
        const url = new URL(config.filtersUrl, window.location.origin);
        if (dataset) { url.searchParams.set('dataset', dataset); }
        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: state.metadataController.signal });
            if (requestId !== state.metadataRequestId) { return; }
            if (response.status === 422 && dataset) {
                return loadMetadata(null, initial);
            }
            if (!response.ok) { throw new Error('metadata'); }
            const metadata = await response.json();
            if (requestId !== state.metadataRequestId) { return; }
            state.metadata = metadata;
            state.summary = null;
            state.renderedSummaryKey = null;
            dataCache.clear();
            byId('dataset').replaceChildren(...metadata.datasets.map((item) => {
                const option = document.createElement('option');
                option.value = item.id;
                option.textContent = `${item.label}${item.total === 0 ? ' · sem dados' : item.status === 'no_coordinates' ? ' · sem coordenadas' : ''}`;
                return option;
            }));
            byId('dataset').value = metadata.dataset;
            byId('dataset').disabled = false;
            const selected = metadata.datasets.find((item) => item.id === metadata.dataset);
            byId('dataset-description').textContent = selected.total === 0 ? 'Esta base ainda não possui registros importados.' : `${number.format(selected.total)} registros disponíveis nesta base.`;
            byId('municipalities').replaceChildren(...metadata.municipalities.map((name) => {
                const option = document.createElement('option');
                option.value = name;
                return option;
            }));
            const defaultNature = document.createElement('option');
            defaultNature.value = '';
            defaultNature.textContent = 'Todas as naturezas';
            byId('nature').replaceChildren(defaultNature, ...metadata.natures.map((name) => {
                const option = document.createElement('option');
                option.value = name;
                option.textContent = name;
                return option;
            }));
            setDateRange(initial ? (originalParameters.get('start_date') ?? metadata.filter_min_date) : metadata.filter_min_date, initial ? (originalParameters.get('end_date') ?? metadata.filter_max_date) : metadata.filter_max_date);
            byId('municipality').value = initial ? (originalParameters.get('municipality') ?? '') : '';
            byId('nature').value = initial ? (originalParameters.get('nature') ?? '') : '';
            byId('municipality').disabled = metadata.municipalities.length === 0;
            byId('nature').disabled = metadata.natures.length === 0;
            state.applied = currentFilters();
            state.metadataPending = false;
            state.fitNextResult = !initial || Boolean(state.applied.municipality);
            updatePresets();
            updateUrl();
            await loadData();
        } catch (error) {
            if (error.name === 'AbortError' || requestId !== state.metadataRequestId) { return; }
            state.failedMetadataRequest = { dataset, initial };
            state.metadataPending = false;
            if (state.metadata) {
                byId('dataset').value = state.metadata.dataset;
                byId('dataset').disabled = false;
            }
            setLoading(false);
            updateDateBounds();
            showDataError('Não foi possível consultar as bases neste momento. Tente novamente.');
        }
    }

    async function loadData(force = false) {
        clearTimeout(debounceTimer);
        if (!state.applied.dataset || state.metadataPending) { return; }
        const summaryKey = JSON.stringify(state.applied);
        const url = new URL(config.dataUrl, window.location.origin);
        Object.entries(state.applied).forEach(([key, value]) => { if (value) { url.searchParams.set(key, value); } });
        let bounds = stateBounds;
        if (state.map && state.mapVisible && !state.fitNextResult) {
            const viewport = state.map.getBounds();
            bounds = [[viewport.getWest(), viewport.getSouth()], [viewport.getEast(), viewport.getNorth()]];
        }
        Object.entries({ west: Math.floor(bounds[0][0] * 10000) / 10000, south: Math.floor(bounds[0][1] * 10000) / 10000, east: Math.ceil(bounds[1][0] * 10000) / 10000, north: Math.ceil(bounds[1][1] * 10000) / 10000, zoom: Math.floor(state.map?.getZoom() ?? 7) }).forEach(([key, value]) => url.searchParams.set(key, String(value)));
        if (state.dataPending && state.activeDataUrl === url.href) { return; }
        state.dataController?.abort();
        state.dataController = new AbortController();
        state.activeDataUrl = url.href;
        state.dataPending = true;
        const requestId = ++state.dataRequestId;
        setLoading(true);
        try {
            const cacheKey = url.href;
            const cached = dataCache.get(cacheKey);
            let result;
            if (!force && cached && cached.expiresAt > Date.now()) {
                result = cached.result;
                dataCache.delete(cacheKey);
            } else {
                if (!force && state.summary?.key === summaryKey && state.summary.expiresAt > Date.now()) { url.searchParams.set('include_summary', '0'); }
                const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: state.dataController.signal });
                if (!response.ok) { throw new Error(response.status === 422 ? 'validation' : 'data'); }
                result = await response.json();
            }
            if (requestId !== state.dataRequestId) { return; }
            if (result.monthly && result.top_municipalities) {
                state.summary = { key: summaryKey, meta: result.meta, monthly: result.monthly, top_municipalities: result.top_municipalities, expiresAt: !force && cached?.expiresAt > Date.now() ? cached.summaryExpiresAt : Date.now() + cacheLifetime };
            } else if (state.summary?.key === summaryKey) {
                result = { ...result, meta: { ...state.summary.meta, ...result.meta }, monthly: state.summary.monthly, top_municipalities: state.summary.top_municipalities };
            }
            dataCache.set(cacheKey, { result, expiresAt: Math.min(!force && cached?.expiresAt > Date.now() ? cached.expiresAt : Date.now() + cacheLifetime, state.summary.expiresAt), summaryExpiresAt: state.summary.expiresAt });
            if (dataCache.size > cacheLimit) { dataCache.delete(dataCache.keys().next().value); }
            state.result = result;
            state.pendingMapFit = state.fitNextResult && result.features.length > 0;
            state.fitNextResult = false;
            renderResult(result);
            setMapData(result);
            fitMapToResult();
        } catch (error) {
            if (error.name === 'AbortError' || requestId !== state.dataRequestId) { return; }
            state.result = null;
            state.renderedSummaryKey = null;
            state.pendingMapFit = false;
            setMapVisibility(false);
            byId('numbers-notice').hidden = true;
            setMapData({ type: 'FeatureCollection', features: [] });
            ['total-count', 'geocoded-count', 'missing-count', 'in-view-count', 'coverage-rate', 'coverage-text'].forEach((id) => { byId(id).textContent = '—'; });
            byId('coverage-bar').style.width = '0';
            byId('total-caption').textContent = 'Consulta não concluída';
            byId('period-caption').textContent = 'Consulta não concluída';
            renderRanking([]);
            renderTimeline([]);
            showDataError(error.message === 'validation' ? 'A consulta não foi concluída. Revise as datas e os filtros selecionados e tente novamente.' : 'Não foi possível atualizar este recorte. Tente novamente em instantes.');
            toast('O recorte não foi atualizado.');
        } finally {
            if (requestId === state.dataRequestId) { state.dataPending = false; setLoading(false); }
        }
    }

    function setMapData(data) {
        if (state.mapData.features !== data.features) {
            state.mapData = { type: 'FeatureCollection', features: data.features };
        }
        updateMapSource();
    }

    function updateMapSource() {
        if (!state.mapReady || !state.mapVisible) { return; }
        const source = state.mode === 'heatmap' ? 'crime-density-records' : 'crime-records';
        if (state.sourceData.get(source) === state.mapData) { return; }
        state.map.getSource(source).setData(state.mapData);
        state.sourceData.set(source, state.mapData);
    }

    function renderResult(result) {
        const summaryKey = `${JSON.stringify(state.applied)}:${state.summary?.expiresAt}`;
        const meta = result.meta;
        const ratio = meta.total ? (meta.geocoded / meta.total) * 100 : 0;
        byId('total-count').textContent = number.format(meta.total);
        byId('geocoded-count').textContent = number.format(meta.geocoded);
        byId('missing-count').textContent = number.format(meta.without_coordinates);
        byId('in-view-count').textContent = number.format(meta.in_view);
        byId('coverage-rate').textContent = `${percent.format(ratio)}%`;
        byId('coverage-text').textContent = `${percent.format(ratio)}%`;
        byId('coverage-bar').style.width = `${Math.min(100, ratio)}%`;
        const selected = state.metadata.datasets.find((item) => item.id === meta.dataset);
        byId('total-caption').textContent = selected.label;
        byId('map-title').textContent = state.applied.municipality || 'São Paulo';
        byId('map-subtitle').textContent = state.applied.municipality ? 'Município selecionado' : 'Todas as regiões';
        if (meta.updated_at) {
            byId('updated-at').textContent = `Importação: ${new Intl.DateTimeFormat('pt-BR', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'America/Sao_Paulo' }).format(new Date(meta.updated_at))}`;
        } else {
            byId('updated-at').textContent = 'Sem importações registradas';
        }
        if (state.renderedSummaryKey !== summaryKey) {
            renderRanking(result.top_municipalities);
            renderTimeline(result.monthly);
            state.renderedSummaryKey = summaryKey;
        }
        const hasFeatures = result.features.length > 0;
        const focusNumbers = !hasFeatures && byId('map-panel').contains(document.activeElement);
        setMapVisibility(hasFeatures);
        byId('numbers-notice').hidden = hasFeatures;
        byId('show-map-data').hidden = hasFeatures || !(meta.geocoded > 0);
        byId('map-message').hidden = true;
        if (!hasFeatures) {
            if (meta.total === 0) {
                byId('numbers-notice-title').textContent = 'Nenhum registro neste recorte';
                byId('numbers-notice-text').textContent = selected.status === 'no_data' ? 'Esta base ainda não possui registros importados. Selecione uma base com dados disponíveis.' : 'Experimente ampliar o período ou remover os filtros de município e natureza.';
            } else if (meta.geocoded === 0) {
                byId('numbers-notice-title').textContent = 'Os dados deste recorte estão disponíveis em números';
                byId('numbers-notice-text').textContent = 'Os registros não possuem coordenadas válidas para o mapa. Consulte os totais e os gráficos disponíveis para esta base.';
            } else {
                byId('numbers-notice-title').textContent = 'Nenhum ponto nesta área';
                byId('numbers-notice-text').textContent = 'Os números do recorte continuam disponíveis. Consulte todo o estado para voltar aos pontos no mapa.';
            }
            if (focusNumbers) { byId('numbers-notice').focus(); }
            return;
        }
        if (state.mapFailure) {
            showMessage('O mapa não pôde ser carregado', state.mapFailure);
        } else if (!state.map && !state.mapInitializing) {
            createMap();
        }
    }

    function renderRanking(rows) {
        const list = byId('municipality-ranking');
        list.replaceChildren();
        if (rows.length === 0) {
            const item = document.createElement('li');
            item.className = 'list-placeholder';
            item.textContent = 'Sem distribuição por município neste recorte.';
            list.append(item);
            return;
        }
        const maximum = Math.max(...rows.map((row) => row.count), 1);
        rows.slice(0, 6).forEach((row, index) => {
            const item = document.createElement('li');
            const button = document.createElement('button');
            button.type = 'button';
            button.title = `Filtrar ${row.name}: ${number.format(row.count)} registros`;
            const label = document.createElement('span');
            label.className = 'ranking-label';
            [['ranking-index', String(index + 1).padStart(2, '0')], ['ranking-name', row.name], ['ranking-count', number.format(row.count)]].forEach(([className, text]) => {
                const span = document.createElement('span');
                span.className = className;
                span.textContent = text;
                label.append(span);
            });
            const bar = document.createElement('span');
            bar.className = 'ranking-bar';
            const fill = document.createElement('i');
            fill.style.width = `${(row.count / maximum) * 100}%`;
            bar.append(fill);
            button.append(label, bar);
            if (state.metadata.municipalities.includes(row.name)) {
                button.addEventListener('click', () => { byId('municipality').value = row.name; applyFilters(); });
            } else {
                button.disabled = true;
            }
            item.append(button);
            list.append(item);
        });
    }

    function renderTimeline(monthly) {
        const chart = byId('timeline-chart');
        const axis = byId('timeline-axis');
        chart.replaceChildren();
        axis.replaceChildren();
        if (monthly.length === 0) {
            const placeholder = document.createElement('span');
            placeholder.className = 'chart-placeholder';
            placeholder.textContent = 'Sem distribuição temporal disponível neste recorte.';
            chart.append(placeholder);
            chart.setAttribute('aria-label', placeholder.textContent);
            return;
        }
        const monthSpan = (Number(monthly.at(-1).month.substring(0, 4)) - Number(monthly[0].month.substring(0, 4))) * 12 + Number(monthly.at(-1).month.substring(5, 7)) - Number(monthly[0].month.substring(5, 7));
        const yearly = monthSpan >= 120;
        let rows;
        if (yearly) {
            const years = new Map();
            monthly.forEach(({ month, count }) => years.set(month.substring(0, 4), (years.get(month.substring(0, 4)) ?? 0) + count));
            rows = [...years].map(([period, count]) => ({ period, count }));
        } else {
            const values = new Map(monthly.map(({ month, count }) => [month, count]));
            const first = new Date(`${monthly[0].month}-01T12:00:00Z`);
            const last = new Date(`${monthly.at(-1).month}-01T12:00:00Z`);
            rows = [];
            for (let cursor = first; cursor <= last && rows.length < 121; cursor = new Date(Date.UTC(cursor.getUTCFullYear(), cursor.getUTCMonth() + 1, 1, 12))) {
                const period = `${cursor.getUTCFullYear()}-${String(cursor.getUTCMonth() + 1).padStart(2, '0')}`;
                rows.push({ period, count: values.get(period) ?? 0 });
            }
        }
        document.querySelector('.timeline-label').textContent = yearly ? 'REGISTROS POR ANO' : 'REGISTROS POR MÊS';
        const maximum = Math.max(...rows.map((row) => row.count), 1);
        rows.forEach((row) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'timeline-bar';
            const label = yearly ? row.period : shortDate.format(new Date(`${row.period}-01T12:00:00`));
            button.title = `${label}: ${number.format(row.count)} registros. Clique para filtrar.`;
            button.setAttribute('aria-label', button.title);
            const bar = document.createElement('span');
            bar.style.height = row.count === 0 ? '0' : `${Math.max(4, (row.count / maximum) * 100)}%`;
            if (row.count === 0) { bar.style.minHeight = '0'; }
            button.append(bar);
            button.addEventListener('click', () => {
                const start = yearly ? `${row.period}-01-01` : `${row.period}-01`;
                const end = yearly ? `${row.period}-12-31` : new Date(Date.UTC(Number(row.period.substring(0, 4)), Number(row.period.substring(5, 7)), 0, 12)).toISOString().substring(0, 10);
                setDateRange(start, end);
                applyFilters(false);
            });
            chart.append(button);
        });
        const labels = [rows[0], rows[Math.floor(rows.length / 2)], rows.at(-1)];
        [...new Set(labels.map((row) => yearly ? row.period : shortDate.format(new Date(`${row.period}-01T12:00:00`))))].forEach((label) => {
            const span = document.createElement('span');
            span.textContent = label;
            axis.append(span);
        });
        chart.setAttribute('aria-label', `Distribuição ${yearly ? 'anual' : 'mensal'} de registros. Clique em uma barra para filtrar o período.`);
        if (state.applied.start_date && state.applied.end_date) {
            byId('period-caption').textContent = `${shortDate.format(new Date(`${state.applied.start_date}T12:00:00`))} — ${shortDate.format(new Date(`${state.applied.end_date}T12:00:00`))}`;
        }
    }

    function applyMapMode() {
        document.querySelectorAll('[data-map-mode]').forEach((button) => {
            const active = button.dataset.mapMode === state.mode;
            button.classList.toggle('active', active);
            button.setAttribute('aria-pressed', String(active));
        });
        byId('map-legend').hidden = state.mode !== 'clusters';
        byId('heatmap-legend').hidden = state.mode !== 'heatmap';
        if (state.mapReady) {
            updateMapSource();
            state.map.setLayoutProperty('record-circles', 'visibility', state.mode === 'clusters' ? 'visible' : 'none');
            state.map.setLayoutProperty('record-counts', 'visibility', state.mode === 'clusters' ? 'visible' : 'none');
            state.map.setLayoutProperty('record-density', 'visibility', state.mode === 'heatmap' ? 'visible' : 'none');
        }
    }

    function showFeaturePopup(feature) {
        const properties = feature.properties;
        const count = Number(properties.count);
        const content = document.createElement('div');
        const label = document.createElement('span');
        label.className = 'map-popup-label';
        label.textContent = count > 1 ? 'AGRUPAMENTO DE REGISTROS' : 'REGISTRO LOCALIZADO';
        const title = document.createElement('h3');
        title.className = 'map-popup-title';
        title.textContent = count > 1 ? `${number.format(count)} registros nesta região` : properties.municipality || 'Município não informado';
        const description = document.createElement('p');
        description.className = 'map-popup-description';
        description.textContent = count > 1 ? 'A contagem representa linhas da base selecionada, sem deduplicação de boletins.' : properties.nature || 'Natureza não informada';
        content.append(label, title, description);
        if (count === 1 && properties.date) {
            const date = document.createElement('p');
            date.className = 'map-popup-description';
            date.textContent = dateFormat.format(new Date(`${properties.date}T12:00:00`));
            content.append(date);
        }
        if (count > 1 && state.map.getZoom() < 17) {
            const zoom = document.createElement('button');
            zoom.type = 'button';
            zoom.className = 'map-popup-action';
            zoom.textContent = 'Aproximar esta região ↗';
            zoom.addEventListener('click', () => {
                state.map.easeTo({ center: feature.geometry.coordinates, zoom: Math.min(17, state.map.getZoom() + 2), duration: reducedMotion ? 0 : 700 });
                popup.remove();
            });
            content.append(zoom);
        }
        const popup = new mapboxgl.Popup({ offset: 18, closeButton: true, maxWidth: '270px' }).setLngLat(feature.geometry.coordinates).setDOMContent(content).addTo(state.map);
    }

    async function createMap() {
        if (state.map || state.mapInitializing || !state.mapVisible || !state.result?.features.length) { return; }
        if (!config.accessToken) {
            state.mapFailure = 'A configuração do mapa está indisponível. Os totais e filtros dos registros continuam disponíveis.';
            showMessage('Mapa indisponível', state.mapFailure);
            return;
        }
        state.mapInitializing = true;
        try {
            mapboxgl = (await import('mapbox-gl')).default;
            if (!state.mapVisible || !state.result?.features.length) { return; }
            if (!mapboxgl.supported()) {
                state.mapFailure = 'Seu navegador não oferece o suporte gráfico necessário para este mapa. Tente outro navegador ou habilite a aceleração de hardware.';
                showMessage('Mapa indisponível neste navegador', state.mapFailure);
                return;
            }
            const map = new mapboxgl.Map({
                container: 'crime-map', accessToken: config.accessToken, style: config.style,
                bounds: stateBounds, fitBoundsOptions: { padding: 30 },
                maxBounds: [[-55.5, -28], [-41.5, -17]], minZoom: 4, maxZoom: 18,
                attributionControl: false, locale: { 'NavigationControl.ZoomIn': 'Ampliar', 'NavigationControl.ZoomOut': 'Reduzir', 'NavigationControl.ResetBearing': 'Apontar para o norte', 'AttributionControl.ToggleAttribution': 'Exibir atribuições' },
                language: 'pt', cooperativeGestures: false,
            });
            state.map = map;
            map.addControl(new mapboxgl.NavigationControl({ showCompass: false }), 'top-right');
            map.addControl(new mapboxgl.AttributionControl({ compact: true }), 'bottom-right');
            map.addControl(new mapboxgl.ScaleControl({ maxWidth: 90, unit: 'metric' }), 'bottom-right');
            const initialView = originalParameters.get('view')?.split(',').map(Number);
            if (initialView?.length === 3 && initialView.every(Number.isFinite) && initialView[0] >= -53.2 && initialView[0] <= -44 && initialView[1] >= -25.5 && initialView[1] <= -19.5 && initialView[2] >= 4 && initialView[2] <= 18) {
                map.jumpTo({ center: initialView.slice(0, 2), zoom: initialView[2] });
            }
            map.on('load', () => {
                state.mapReady = true;
                state.mapFailure = null;
                const data = { type: 'FeatureCollection', features: [] };
                map.addSource('crime-records', { type: 'geojson', data, cluster: true, clusterRadius: 44, clusterMaxZoom: 14, clusterProperties: { count: ['+', ['get', 'count']] } });
                map.addSource('crime-density-records', { type: 'geojson', data });
                map.addLayer({ id: 'record-density', type: 'heatmap', source: 'crime-density-records', paint: {
                    'heatmap-weight': ['interpolate', ['linear'], ['get', 'count'], 0, 0, 100, 1, 1000, 4],
                    'heatmap-intensity': ['interpolate', ['linear'], ['zoom'], 5, 1, 15, 2.5],
                    'heatmap-color': ['interpolate', ['linear'], ['heatmap-density'], 0, 'rgba(220,232,199,0)', 0.15, 'rgba(211,222,174,0.65)', 0.35, '#dbbd74', 0.55, '#e49a55', 0.75, '#d66543', 1, '#aa3d35'],
                    'heatmap-radius': ['interpolate', ['linear'], ['zoom'], 5, 14, 13, 30], 'heatmap-opacity': 0.8,
                } });
                map.addLayer({ id: 'record-circles', type: 'circle', source: 'crime-records', paint: {
                    'circle-color': ['step', ['get', 'count'], '#e4b180', 10, '#e2945e', 100, '#d9704a', 1000, '#b94d38'],
                    'circle-radius': ['step', ['get', 'count'], 5, 2, 12, 10, 16, 100, 22, 1000, 29],
                    'circle-opacity': 0.84, 'circle-stroke-width': 1.5, 'circle-stroke-color': '#ffffff', 'circle-stroke-opacity': 0.9,
                } });
                map.addLayer({ id: 'record-counts', type: 'symbol', source: 'crime-records', filter: ['>', ['get', 'count'], 1], layout: {
                    'text-field': ['case', ['>=', ['get', 'count'], 1000000], ['concat', ['number-format', ['/', ['get', 'count'], 1000000], { locale: 'pt-BR', 'max-fraction-digits': 1 }], ' mi'], ['>=', ['get', 'count'], 10000], ['concat', ['number-format', ['/', ['get', 'count'], 1000], { locale: 'pt-BR', 'max-fraction-digits': 1 }], ' mil'], ['number-format', ['get', 'count'], { locale: 'pt-BR', 'max-fraction-digits': 0 }]],
                    'text-size': ['step', ['get', 'count'], 9, 100, 10, 1000, 11], 'text-font': ['DIN Offc Pro Medium', 'Arial Unicode MS Regular'], 'text-allow-overlap': true,
                }, paint: { 'text-color': '#ffffff' } });
                applyMapMode();
                map.on('click', 'record-circles', (event) => { if (event.features?.[0]) { showFeaturePopup(event.features[0]); } });
                map.on('mouseenter', 'record-circles', () => { map.getCanvas().style.cursor = 'pointer'; });
                map.on('mouseleave', 'record-circles', () => { map.getCanvas().style.cursor = ''; });
                if (state.result && !state.metadataPending && state.result.meta.dataset === state.applied.dataset) { renderResult(state.result); }
                fitMapToResult();
                if (state.mapVisible && state.metadata && !state.fetching) { loadData(); }
            });
            map.on('moveend', () => {
                if (!state.mapReady || !state.mapVisible || state.resizingMap || !state.metadata || state.metadataPending) { return; }
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(loadData, 260);
            });
            map.on('error', () => {
                if (!state.mapReady) {
                    state.mapFailure = 'Não foi possível carregar a cartografia do Mapbox. Verifique a conexão e as permissões de acesso ao mapa.';
                    showMessage('O mapa não pôde ser carregado', state.mapFailure);
                }
            });
        } catch {
            state.mapFailure = 'Não foi possível iniciar a visualização. Os totais e filtros dos registros continuam disponíveis.';
            showMessage('Mapa indisponível', state.mapFailure);
        } finally {
            state.mapInitializing = false;
        }
    }

    applyMapMode();
    loadMetadata(originalParameters.get('dataset'), true).finally(onInitialLoadComplete);
}
