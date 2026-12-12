const byId = (id) => document.getElementById(id);
const citySelect = byId('city');
const questSelect = byId('quest');
const list = byId('list');
const fitButton = byId('fit');
const mapLanguage = byId('map-language');
const workspace = byId('sights-map-workspace');
const saveButton = byId('save-coordinates');
const saveStatus = byId('save-status');
const storageKey = `quest-admin:sights-map:drafts:v1:${workspace.dataset.userId}`;
const notificationKey = `quest-admin:sight-coordinates:${workspace.dataset.userId}`;
const citiesBySlug = {
    tbilisi: [41.716, 44.797],
    yerevan: [40.182, 44.514],
    irkutsk: [52.282, 104.293],
    moscow: [55.752, 37.617],
};

const map = L.map('map', { maxZoom: 19 }).setView(citiesBySlug.tbilisi, 13);
const localMap = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    maxNativeZoom: 19,
    referrerPolicy: 'strict-origin-when-cross-origin',
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
});
let englishMap;
let englishStyle;
const layer = L.layerGroup().addTo(map);
let cities = [];
let records = [];
let active = null;
let rendered = [];
let saving = false;
const changes = new Map();

async function renderBasemap() {
    if (mapLanguage.value === 'local') {
        if (englishMap) englishMap.remove();
        localMap.addTo(map);
        return;
    }

    try {
        englishStyle ??= fetch('https://tiles.openfreemap.org/styles/liberty')
            .then((response) => {
                if (!response.ok) throw new Error('Map style unavailable');
                return response.json();
            });
        const style = await englishStyle;
        if (mapLanguage.value !== 'en' || (englishMap && map.hasLayer(englishMap))) return;
        for (const layer of style.layers) {
            const text = layer.layout?.['text-field'];
            if (Array.isArray(text) && JSON.stringify(text).includes('"name_en"')) {
                layer.layout['text-field'] = ['coalesce', ['get', 'name_en'], ['get', 'name:latin'], ['get', 'name']];
            }
        }
        if (!style.layers.some((layer) => layer['source-layer'] === 'housenumber')) {
            style.layers.push({
                id: 'house-numbers',
                type: 'symbol',
                source: 'openmaptiles',
                'source-layer': 'housenumber',
                minzoom: 15,
                layout: {
                    'text-field': ['get', 'housenumber'],
                    'text-font': ['Noto Sans Regular'],
                    'text-size': ['interpolate', ['linear'], ['zoom'], 15, 10, 18, 13],
                    'text-padding': 1,
                },
                paint: {
                    'text-color': '#484139',
                    'text-halo-color': '#fff',
                    'text-halo-width': 1,
                },
            });
        }
        englishMap ??= L.maplibreGL({
            style,
            attributionControl: {
                customAttribution: '<a href="https://openfreemap.org/">OpenFreeMap</a> · <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
            },
        });
        englishMap.addTo(map);
        localMap.remove();
    } catch {
        if (mapLanguage.value !== 'en') return;
        if (englishMap?.getMaplibreMap()) englishMap.remove();
        englishMap = undefined;
        englishStyle = undefined;
        mapLanguage.value = 'local';
        localMap.addTo(map);
        showError('Английская подложка недоступна. Показана карта с местными подписями.');
    }
}

function coordinate(latitude, longitude) {
    if ([latitude, longitude].some((value) =>
        (typeof value !== 'string' && typeof value !== 'number') || String(value).trim() === '')) {
        return null;
    }
    const pair = [Number(latitude), Number(longitude)];
    return Math.abs(pair[0]) <= 90 && Math.abs(pair[1]) <= 180 ? pair : null;
}

function showError(message) {
    byId('error').textContent = message;
    byId('error').hidden = !message;
    map.invalidateSize();
}

function restoreChanges() {
    try {
        const saved = JSON.parse(localStorage.getItem(storageKey) || '{}');
        for (const record of records) {
            const entry = saved?.[record.sight.id];
            if (!entry || !Array.isArray(entry.next)) {
                continue;
            }
            const next = coordinate(...entry.next);
            if (next && entry.coordinate_version === record.sight.coordinate_version) {
                if (!record.original || next.some((value, index) => value !== record.original[index])) {
                    changes.set(record.sight.id, entry);
                }
            } else if (next) {
                showError('Часть сохранённых перемещений устарела: координаты этих точек уже изменены в базе. На карте показаны актуальные значения.');
            }
        }
    } catch {
        showError('Не удалось восстановить несохранённые перемещения.');
    }
}

function saveChanges() {
    try {
        localStorage.setItem(storageKey, JSON.stringify(Object.fromEntries(changes)));
    } catch {
        showError('Не удалось запомнить перемещения в браузере. Сохраните координаты перед закрытием страницы.');
    }
    renderSaveState();
}

function renderSaveState() {
    const count = changedRecords().length;
    byId('changes').textContent = `Изменено в квесте: ${count}`;
    saveButton.disabled = saving || count === 0;
    saveButton.textContent = saving ? 'Сохранение…' : 'Сохранить координаты';
}

function makeElement(tag, className, content) {
    const element = document.createElement(tag);
    if (className) element.className = className;
    if (content !== undefined) element.textContent = content;
    return element;
}

function makeIcon(item) {
    const pin = makeElement('span', 'pin', item.sight.step);
    pin.classList.toggle('active', active === item);
    pin.classList.toggle('changed', changes.has(item.sight.id));
    return L.divIcon({ className: 'pin-icon', html: pin, iconSize: [32, 32], iconAnchor: [16, 16] });
}

function updatePin(item) {
    if (!item.marker) return;
    const pin = item.marker.getElement()?.firstElementChild;
    if (pin) {
        pin.classList.toggle('active', active === item);
        pin.classList.toggle('changed', changes.has(item.sight.id));
    }
    item.marker.setZIndexOffset(active === item ? 1000 : 0);
}

function currentPosition(item) {
    return changes.get(item.sight.id)?.next ?? item.original;
}

function renderCoordinates(item, position = currentPosition(item), changed = changes.has(item.sight.id)) {
    item.coords.textContent = position ? position.map((value) => value.toFixed(7)).join(', ') : 'Нет координат';
    item.coords.classList.toggle('changed', changed);
    item.undo.hidden = !changed;
    if (position) {
        item.tooltip.replaceChildren(
            makeElement('strong', '', item.sight.title),
            makeElement('div', changed ? 'tooltip-coords changed' : 'tooltip-coords', item.coords.textContent),
        );
        if (item.marker.isTooltipOpen()) item.marker.getTooltip().update();
    }
}

function select(item, scrollList) {
    const previous = active;
    active = item;
    if (previous) {
        previous.row.classList.remove('active');
        updatePin(previous);
    }
    item.row.classList.add('active');
    updatePin(item);
    byId('hint').textContent = currentPosition(item)
        ? 'Перетащите метку, чтобы изменить координаты.'
        : 'Нажмите на карту, чтобы задать координаты выбранной точки.';
    syncUrl();
    if (scrollList) {
        const listTop = list.getBoundingClientRect().top;
        const row = item.row.getBoundingClientRect();
        if (row.top < listTop || row.bottom > listTop + list.clientHeight) {
            list.scrollTop += row.top - listTop;
        }
    }
}

function addSight(sight) {
    const item = {
        sight,
        original: coordinate(sight.latitude, sight.longitude),
        row: makeElement('li', 'sight'),
        coords: makeElement('div', 'coords'),
        undo: makeElement('button', 'map-button undo', 'Отменить перемещение'),
        tooltip: makeElement('div'),
    };
    const title = makeElement('button', 'sight-title');
    title.type = item.undo.type = 'button';
    title.append(makeElement('span', 'step', sight.step), makeElement('span', '', sight.title));
    const address = makeElement('div', 'address', sight.address || 'Адрес не указан');
    const actions = makeElement('div', 'sight-actions');
    const edit = makeElement('a', '', 'Редактировать');
    edit.href = `/admin/sights/${sight.id}/edit`;
    edit.target = '_blank';
    edit.rel = 'noopener';
    actions.append(item.undo, edit);
    item.row.append(title, address, item.coords, actions);
    list.append(item.row);

    rendered.push(item);
    const position = currentPosition(item);
    if (position) createMarker(item, position);

    title.addEventListener('click', () => focusSight(item));
    item.undo.addEventListener('click', () => {
        if (saving) return;
        changes.delete(sight.id);
        if (item.original) {
            item.marker.setLatLng(item.original);
        } else if (item.marker) {
            layer.removeLayer(item.marker);
            item.marker = null;
        }
        renderCoordinates(item);
        updatePin(item);
        saveChanges();
        saveStatus.textContent = 'Изменения сохраняются кнопкой «Сохранить координаты».';
        if (active === item) select(item, false);
    });
    renderCoordinates(item);
}

function createMarker(item, position) {
    const { sight } = item;
    item.marker = L.marker(position, {
        draggable: true,
        autoPan: true,
        alt: sight.title,
        icon: makeIcon(item),
    }).addTo(layer);
    item.marker.getElement().setAttribute('aria-label', sight.title);
    item.marker.bindTooltip(item.tooltip, { direction: 'top', offset: [0, -16] });
    item.marker.on('click dragstart', () => select(item, true));
    item.marker.on('drag', () => {
        const { lat, lng } = item.marker.getLatLng();
        renderCoordinates(item, [lat, lng], true);
    });
    item.marker.on('dragend', () => {
        const { lat, lng } = map.wrapLatLng(item.marker.getLatLng());
        setPosition(item, [lat, lng]);
    });
}

function focusSight(item) {
    select(item, true);
    if (item.marker) {
        map.setView(item.marker.getLatLng(), Math.max(map.getZoom(), 17));
        item.marker.openTooltip();
    }
}

function setPosition(item, position) {
    if (saving) return;
    const next = position.map((value) => Number(value.toFixed(7)));
    if (!coordinate(...next)) {
        item.marker.setLatLng(currentPosition(item));
        showError('Точка должна находиться между 90° южной и 90° северной широты.');
        return;
    }
    if (!item.original || next.some((value, index) => value !== item.original[index])) {
        changes.set(item.sight.id, {
            coordinate_version: item.sight.coordinate_version,
            next,
        });
    } else {
        changes.delete(item.sight.id);
    }
    item.marker.setLatLng(currentPosition(item));
    renderCoordinates(item);
    updatePin(item);
    showError('');
    saveChanges();
    saveStatus.textContent = 'Есть несохранённые координаты. Нажмите «Сохранить координаты».';
}

function fitMap() {
    const markers = layer.getLayers().map((marker) => marker.getLatLng());
    if (markers.length) {
        map.fitBounds(L.latLngBounds(markers), { padding: [45, 45], maxZoom: 18 });
    } else {
        map.setView(citiesBySlug[citySelect.value] ?? citiesBySlug.tbilisi, 13);
    }
}

function syncUrl() {
    const url = new URL(window.location.href);
    url.searchParams.set('city', citySelect.value);
    if (questSelect.value) url.searchParams.set('quest', questSelect.value);
    else url.searchParams.delete('quest');
    if (active) url.searchParams.set('sight', active.sight.id);
    else url.searchParams.delete('sight');
    history.replaceState(null, '', url);
}

function renderQuest(selectedSight = '') {
    const city = cities.find((candidate) => candidate.slug === citySelect.value);
    const quest = city?.quests.find((candidate) => String(candidate.id) === questSelect.value);
    layer.clearLayers();
    active = null;
    rendered = [];
    list.replaceChildren();
    const sights = quest?.sights ?? [];
    sights.forEach(addSight);
    byId('count').textContent = sights.length;
    byId('hint').textContent = !quest ? 'Выберите квест.'
        : !sights.length ? 'В этом квесте пока нет точек.'
        : 'Перетащите метку, чтобы изменить координаты.';
    fitButton.disabled = layer.getLayers().length === 0;
    fitMap();
    renderSaveState();
    syncUrl();
    saveStatus.textContent = 'Изменения сохраняются кнопкой «Сохранить координаты».';
    const selected = rendered.find((item) => String(item.sight.id) === String(selectedSight));
    if (selected) focusSight(selected);
}

function renderCity(selectedQuest = '', selectedSight = '') {
    const city = cities.find((candidate) => candidate.slug === citySelect.value);
    questSelect.replaceChildren(new Option('Выберите квест', ''));
    for (const quest of city?.quests ?? []) {
        questSelect.add(new Option(`${quest.title} (${quest.sights.length})`, quest.id));
    }
    questSelect.disabled = !city?.quests.length;
    if ([...questSelect.options].some((option) => option.value === String(selectedQuest))) {
        questSelect.value = selectedQuest;
    }
    renderQuest(selectedSight);
}

function changedRecords() {
    return records.filter(({ city, quest, sight }) =>
        city.slug === citySelect.value && String(quest.id) === questSelect.value && changes.has(sight.id));
}

async function persistCoordinates() {
    const rows = changedRecords();
    if (saving || !rows.length) return;
    const payload = {
        quest_id: Number(questSelect.value),
        changes: rows.map(({ sight }) => {
            const entry = changes.get(sight.id);
            return {
                id: sight.id,
                latitude: entry.next[0].toFixed(7),
                longitude: entry.next[1].toFixed(7),
                coordinate_version: entry.coordinate_version,
            };
        }),
    };
    saving = true;
    citySelect.disabled = questSelect.disabled = mapLanguage.disabled = true;
    for (const item of rendered) {
        item.marker?.dragging.disable();
        item.undo.disabled = true;
    }
    renderSaveState();
    showError('');
    try {
        const response = await fetch(workspace.dataset.saveUrl, {
            method: 'PATCH',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': workspace.dataset.csrfToken,
            },
            body: JSON.stringify(payload),
        });
        const result = await response.json().catch(() => ({}));
        if (!response.ok) {
            const message = response.status === 419 ? 'Сессия истекла. Обновите страницу и повторите сохранение.'
                : response.status >= 500 ? 'Не удалось сохранить координаты. Повторите попытку.'
                : Object.values(result.errors ?? {}).flat()[0] ?? result.message ?? 'Не удалось сохранить координаты.';
            throw new Error(message);
        }
        if (!Array.isArray(result.sights)) throw new Error('Сервер не подтвердил сохранение. Обновите карту.');
        for (const saved of result.sights) {
            const record = records.find(({ sight }) => String(sight.id) === String(saved.id));
            if (!record) continue;
            Object.assign(record.sight, saved);
            record.original = coordinate(saved.latitude, saved.longitude);
            changes.delete(record.sight.id);
            const item = rendered.find(({ sight }) => sight === record.sight);
            if (item) {
                item.original = record.original;
                renderCoordinates(item);
                updatePin(item);
            }
        }
        saveChanges();
        saveStatus.textContent = `Координаты сохранены. Обновлено точек: ${result.sights.length}.`;
        const message = { sights: result.sights, time: Date.now() };
        try {
            if ('BroadcastChannel' in window) {
                const channel = new BroadcastChannel(notificationKey);
                channel.postMessage(message);
                channel.close();
            }
        } catch { /* The storage event also updates open forms. */ }
        try { localStorage.setItem(notificationKey, JSON.stringify(message)); } catch { /* Saving to the database succeeded. */ }
    } catch (error) {
        showError(error.message || 'Не удалось сохранить координаты.');
    } finally {
        saving = false;
        citySelect.disabled = !cities.length;
        questSelect.disabled = !cities.find((city) => city.slug === citySelect.value)?.quests.length;
        mapLanguage.disabled = false;
        for (const item of rendered) {
            item.marker?.dragging.enable();
            item.undo.disabled = false;
        }
        renderSaveState();
    }
}

map.on('click', ({ latlng }) => {
    if (saving || !active || active.marker) return;
    const wrapped = map.wrapLatLng(latlng);
    if (!coordinate(wrapped.lat, wrapped.lng)) return;
    createMarker(active, [wrapped.lat, wrapped.lng]);
    setPosition(active, [wrapped.lat, wrapped.lng]);
    select(active, false);
    active.marker.openTooltip();
});
citySelect.addEventListener('change', () => renderCity());
questSelect.addEventListener('change', () => renderQuest());
mapLanguage.addEventListener('change', renderBasemap);
fitButton.addEventListener('click', fitMap);
saveButton.addEventListener('click', persistCoordinates);
renderBasemap();

try {
    const requested = new URLSearchParams(location.search);
    const response = await fetch(workspace.dataset.catalogUrl, { cache: 'no-store', credentials: 'same-origin', headers: { Accept: 'application/json' } });
    const catalog = await response.json();
    if (!response.ok || !Array.isArray(catalog)) throw new Error(catalog.error ?? 'Не удалось загрузить квесты. Обновите страницу или войдите в админку заново.');
    cities = catalog;
    records = cities.flatMap((city) => city.quests.flatMap((quest) =>
        quest.sights.map((sight) => ({ city, quest, sight, original: coordinate(sight.latitude, sight.longitude) }))));
    for (const city of cities) citySelect.add(new Option(city.title, city.slug));
    citySelect.disabled = !cities.length;
    restoreChanges();
    const selected = records.find(({ sight }) => String(sight.id) === requested.get('sight'));
    const questCity = cities.find((city) => city.quests.some((quest) => String(quest.id) === requested.get('quest')));
    const initialCity = selected?.city ?? questCity ?? cities.find((city) => city.slug === (requested.get('city') || 'tbilisi')) ?? cities[0];
    if (initialCity) citySelect.value = initialCity.slug;
    renderCity(selected?.quest.id ?? requested.get('quest') ?? '', selected?.sight.id ?? '');
    if (requested.has('sight') && !selected) showError('Выбранная достопримечательность недоступна или удалена. Выберите другой квест.');
} catch (error) {
    byId('hint').textContent = 'Квесты недоступны.';
    showError(error.message || 'Не удалось загрузить квесты.');
}
