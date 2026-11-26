// Utilidades compartidas del panel

export const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

export async function enviarFormulario(url, formData, metodo = 'POST') {
    const resp = await fetch(url, {
        method: metodo,
        body: formData,
        headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' },
        credentials: 'same-origin',
    });
    let datos = {};
    try { datos = await resp.json(); } catch { /* respuesta no JSON */ }
    if (!resp.ok) {
        const msg = datos.message || (datos.errors ? Object.values(datos.errors).flat().join(' ') : `Error HTTP ${resp.status}`);
        throw new Error(msg);
    }
    return datos;
}

export async function obtenerJson(url) {
    const resp = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (!resp.ok) throw new Error(`Error HTTP ${resp.status}`);
    return resp.json();
}

export function escapar(texto) {
    return String(texto ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

/** Markdown mínimo: **negrita** y saltos de línea (el CSS usa white-space: pre-line). */
export function markdownLigero(texto) {
    return escapar(texto).replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
}

export function aviso(texto, tipo = 'primary', ms = 5000) {
    const cont = document.getElementById('contenedor-avisos');
    if (!cont) return;
    const el = document.createElement('div');
    el.className = `toast align-items-center text-bg-${tipo} border-0 show mb-2`;
    el.setAttribute('role', 'alert');
    el.innerHTML = `<div class="d-flex"><div class="toast-body">${texto}</div>
        <button type="button" class="btn-close btn-close-white me-2 m-auto" aria-label="Cerrar"></button></div>`;
    el.querySelector('.btn-close').onclick = () => el.remove();
    cont.appendChild(el);
    setTimeout(() => el.remove(), ms);
}

export const ESTADOS = {
    autorizado: ['Autorizado', 'success', 'bi-check-circle-fill'],
    sin_saldo: ['Sin saldo', 'danger', 'bi-wallet2'],
    evasion: ['Posible evasión', 'danger', 'bi-exclamation-octagon-fill'],
    placa_ilegible: ['Placa ilegible', 'warning', 'bi-question-octagon-fill'],
};

export const CATEGORIAS = { moto: 'Moto', auto: 'Auto', minibus: 'Minibús', bus: 'Bus', camion: 'Camión' };

export function badgeEstado(estado) {
    const [t, c, i] = ESTADOS[estado] ?? [estado, 'secondary', 'bi-circle'];
    return `<span class="badge text-bg-${c}"><i class="bi ${i}"></i> ${escapar(t)}</span>`;
}

export function bs(n) {
    return 'Bs ' + Number(n ?? 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

/** Tarjeta del feed en vivo para un paso. */
export function htmlPaso(p) {
    const img = p.imagen_url ? `<img src="${escapar(p.imagen_url)}" alt="evidencia" loading="lazy">` : '<img alt="">';
    return `<div class="feed-item estado-${escapar(p.estado_paso)} d-flex gap-2 p-2 border-bottom" data-paso="${p.id}">
        <a href="#" class="ver-evidencia" data-paso="${p.id}">${img}</a>
        <div class="flex-grow-1 small">
          <div class="d-flex justify-content-between align-items-center gap-1">
            <span class="placa-bo">${escapar(p.placa ?? '—')}</span>${badgeEstado(p.estado_paso)}
          </div>
          <div class="mt-1 text-secondary">${escapar(CATEGORIAS[p.categoria] ?? p.categoria ?? '—')} · ${p.ejes ?? 'N/D'} ejes ·
            <i class="bi bi-people"></i> ${p.pasajeros ?? '—'} · <strong class="text-dark">${bs(p.monto_bs)}</strong></div>
          <div class="text-secondary">${escapar(p.caseta ?? 'Sin caseta')} · ${escapar(p.detectado_legible ?? '')} · ${escapar(p.origen ?? '')}</div>
        </div></div>`;
}

/** Convierte la URL de una foto de la galería en un File para enviarla al servidor. */
export async function urlAArchivo(url, nombre = 'foto.jpg') {
    const r = await fetch(url);
    const blob = await r.blob();
    return new File([blob], nombre, { type: blob.type || 'image/jpeg' });
}
