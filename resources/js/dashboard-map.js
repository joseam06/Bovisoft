// One map for the normal dashboard and its authorized Workspace projection.
// Geographic tiles are network-only; account records never enter Cache API.
import {visualLibrary} from './visual-libraries.js';
const maps = new Map(),loads=new WeakMap();
// Static inline geometry: a rebuilt offline map must not fetch its marker image.
const markerGraphic = '<svg xmlns="http://www.w3.org/2000/svg" width="25" height="41" viewBox="0 0 25 41" aria-hidden="true" focusable="false"><path fill="#b91c1c" stroke="#7f1d1d" d="M12.5 40C10 33 1 23 1 13a11.5 11.5 0 0 1 23 0c0 10-9 20-11.5 27Z"/><circle cx="12.5" cy="13" r="5" fill="#fff"/></svg>';

export function farmLocation(farm) {
    if (farm.deleted || !farm.activa) return null;
    const number = value => !['number','string'].includes(typeof value) || String(value).trim() === '' ? NaN : Number(value);
    const lat = number(farm.latitud), lng = number(farm.longitud);
    return Number.isFinite(lat) && Number.isFinite(lng) && Math.abs(lat) <= 90 && Math.abs(lng) <= 180 ? [lat, lng] : null;
}

const node = (tag, value, className = '') => {
    const element = document.createElement(tag); element.textContent = value; element.className = className; return element;
};

function note(state, message) {
    state.note.textContent = message; state.note.hidden = !message;
}

function ensureLocationsVisible(state) {
    if (!state.container.isConnected || !state.locations.length) return;
    state.map.stop(); state.map.invalidateSize({animate: false});
    if (!state.locations.some(r => state.map.getBounds().contains(r.coordinates))) {
        state.map.fitBounds(window.L.latLngBounds(state.locations.map(r => r.coordinates)), {padding: [35, 35], maxZoom: 14, animate: false});
    }
}

function background(state, retry = false) {
    if (!state.container.isConnected) return;
    if (!navigator.onLine || !state.locations.length) {
        if (state.tiles) state.map.removeLayer(state.tiles);
        state.tiles = null; state.failed = false;
        note(state, state.locations.length ? 'Sin conexión: se muestran las ubicaciones guardadas sobre un fondo neutro. Las calles y el terreno necesitan Internet.' : 'Las fincas con coordenadas válidas aparecerán aquí.');
        return;
    }
    if (state.tiles || state.failed && !retry) return;
    state.failed = false;
    const tiles = window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>', maxZoom: 18,
    });
    state.tiles = tiles;
    note(state, 'Cargando el mapa de fondo. Las ubicaciones registradas ya están disponibles.');
    tiles.on('tileload', () => { if (state.tiles === tiles) note(state, ''); });
    tiles.on('tileerror', () => {
        if (state.tiles !== tiles) return;
        state.failed = true; state.tiles = null;
        // Removing a grid during its own update can interrupt Leaflet's tile loop.
        queueMicrotask(() => { if (maps.get(state.container) === state) state.map.removeLayer(tiles); });
        note(state, 'No se pudo cargar el fondo geográfico. Tus ubicaciones siguen visibles sobre un fondo neutro.');
    });
    tiles.addTo(state.map);
}

export function clearDashboardMap(main = document) {
    for (const [container, state] of maps) {
        if (!container.isConnected || main.contains(container)) {
            state.observer?.disconnect(); state.map.remove(); state.note.remove();
            container.replaceChildren(); delete container.dataset.mapReady; delete container.dataset.mapLocations;
            maps.delete(container);
        }
    }
}

export function renderDashboardMap(main, farms, {accountId = document.body.dataset.boviAccount, local = true} = {}) {
    const container = main.querySelector('#map');
    if (!container) return;
    if(!window.L){
        const token={};loads.set(container,token);
        visualLibrary('leaflet').then(()=>{if(container.isConnected&&loads.get(container)===token&&String(document.body.dataset.boviAccount)===String(accountId))renderDashboardMap(main,farms,{accountId,local});}).catch(()=>{if(container.isConnected&&loads.get(container)===token)container.textContent='No se pudo cargar el mapa. Las coordenadas permanecen en las fichas de tus fincas.';});
        return;
    }
    // Discard detached maps before building a new one during offline navigation.
    for (const [old] of maps) if (!old.isConnected) clearDashboardMap(old);
    let state = maps.get(container);
    if (state && state.accountId !== String(accountId)) { clearDashboardMap(main); state = null; }
    if (!state) {
        main.querySelectorAll('.dashboard-map-note').forEach(n => n.remove());
        container.replaceChildren(); container.setAttribute('aria-label', 'Ubicaciones de tus fincas');
        const map = window.L.map(container, {scrollWheelZoom: false, maxZoom: 18}).setView([8.7479, -75.8814], 8);
        const message = node('p', '', 'dashboard-map-note'); message.setAttribute('role', 'status'); container.before(message);
        state = {container, map, note: message, markers: window.L.layerGroup().addTo(map), locations: [], signature: null, tiles: null, accountId: String(accountId)};
        if (window.ResizeObserver) {
            state.observer = new ResizeObserver(() => {
                if (!container.isConnected) return;
                map.invalidateSize({animate: false});
                if (!navigator.onLine) ensureLocationsVisible(state);
                state.markers.eachLayer(marker => { const popup = marker.getPopup(); if (popup?.isOpen()) popup.update(); });
            });
            state.observer.observe(container);
        }
        maps.set(container, state);
    }
    const available = farms.filter(f => !f.deleted), active = available.filter(f => f.activa);
    const locations = active.map(farm => ({farm, coordinates: farmLocation(farm)})).filter(r => r.coordinates);
    const missing = active.length - locations.length, inactive = available.length - active.length;
    const caption = main.querySelector('#contador-fincas');
    if (caption) caption.textContent = locations.length + (locations.length === 1 ? ' finca con ubicación' : ' fincas con ubicación');
    const title = main.querySelector('#mapa-info-titulo'), description = main.querySelector('#mapa-info-desc');
    if (title) title.textContent = !available.length ? 'Agrega tu primera finca' : locations.length ? 'Ubicaciones de tus fincas activas' : active.length ? 'Faltan coordenadas válidas' : 'Tus fincas están inactivas';
    if (description) description.textContent = !available.length ? 'Registra una finca y guarda sus coordenadas para verla en el mapa.' :
        [local ? 'Datos guardados en este dispositivo.' : 'Datos de tu cuenta.', locations.length ? 'Selecciona un marcador para consultar la finca.' : '', missing ? `${missing} ${missing === 1 ? 'finca activa sin ubicación válida' : 'fincas activas sin ubicación válida'}.` : '', inactive ? `${inactive} ${inactive === 1 ? 'finca inactiva no se muestra' : 'fincas inactivas no se muestran'}.` : ''].filter(Boolean).join(' ');
    const signature = JSON.stringify(locations.map(({farm, coordinates}) => [farm.record_uuid || farm.client_uuid || farm.id, farm.id, farm.nombre, farm.codigo, farm.area, farm.direccion, ...coordinates]));
    state.locations = locations;
    if (signature !== state.signature) {
        state.signature = signature; state.markers.clearLayers();
        const icon = window.L.divIcon({html: markerGraphic, className: 'dashboard-farm-marker', iconSize: [25, 41], iconAnchor: [12, 41], popupAnchor: [1, -34]});
        for (const {farm, coordinates} of locations) {
            const popup = node('div', '', 'dashboard-map-popup');
            popup.append(node('strong', farm.nombre || 'Finca'), node('p', 'Código: ' + (farm.codigo || 'Pendiente de sincronizar')), node('p', 'Coordenadas: ' + coordinates.map(n => n.toFixed(5)).join(', ')));
            if (farm.area !== null && farm.area !== undefined) popup.append(node('p', 'Área: ' + farm.area + ' ha'));
            if (farm.direccion) popup.append(node('p', farm.direccion));
            const id = farm.id || farm.record_uuid || farm.client_uuid;
            if (id) { const link = node('a', 'Ver finca'); link.href = '/fincas/' + encodeURIComponent(id); popup.append(link); }
            window.L.marker(coordinates, {icon, title: farm.nombre || 'Finca', alt: farm.nombre || 'Finca'}).addTo(state.markers).bindPopup(popup);
        }
        if (locations.length) state.map.fitBounds(window.L.latLngBounds(locations.map(r => r.coordinates)), {padding: [35, 35], maxZoom: 14, animate: false});
        else state.map.setView([8.7479, -75.8814], 8, {animate: false});
    }
    container.dataset.mapReady = 'true'; container.dataset.mapLocations = String(locations.length);
    background(state);
}

function initialize() {
    const main = document.querySelector('main'), payload = main?.querySelector('[data-dashboard-map-data]');
    if (!payload) return;
    try { renderDashboardMap(main, JSON.parse(payload.textContent), {local: false}); }
    finally { payload.remove(); }
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, {once: true}); else initialize();
window.addEventListener('offline', () => {
    for (const state of maps.values()) {
        background(state);
        requestAnimationFrame(() => { if (maps.get(state.container) === state) ensureLocationsVisible(state); });
    }
});
window.addEventListener('online', () => { for (const state of maps.values()) background(state, true); });
window.addEventListener('focus', () => { for (const state of maps.values()) if (state.failed) background(state, true); });
window.addEventListener('bovi:security', event => {
    for (const state of maps.values()) if (event.detail?.pendingLogout || event.detail?.accountId !== state.accountId) clearDashboardMap(state.container.closest('main') || document);
});
