// Pestaña GENERAL: contadores y feed en vivo + probador del pipeline completo (M1+M2+M3+M4)
import { arduino } from '../arduino';
import { aviso, badgeEstado, bs, CATEGORIAS, enviarFormulario, escapar, htmlPaso, urlAArchivo } from '../util';
import { prepararSelectorImagen } from './selector-imagen';

function actualizarContadores(c) {
    if (!c) return;
    const set = (k, v) => document.querySelectorAll(`[data-kpi="${k}"]`).forEach((el) => { el.textContent = v; });
    set('pasos_hoy', c.pasos_hoy);
    set('recaudacion_hoy_bs', bs(c.recaudacion_hoy_bs));
    set('alertas_activas', c.alertas_activas);
    set('pasajeros_hoy', c.pasajeros_hoy);
}

function agregarAlFeed(paso) {
    const feed = document.getElementById('feed-pasos');
    if (!feed || feed.querySelector(`[data-paso="${paso.id}"]`)) return;
    feed.querySelector('.feed-vacio')?.remove();
    feed.insertAdjacentHTML('afterbegin', htmlPaso(paso));
    const nuevo = feed.firstElementChild;
    nuevo.classList.add('nuevo');
    setTimeout(() => nuevo.classList.remove('nuevo'), 2500);
    while (feed.children.length > 15) feed.lastElementChild.remove();
}

function htmlResultado(r) {
    if (!r.registrado) {
        return `<div class="alert alert-${r.duplicado ? 'info' : 'warning'} mb-2"><i class="bi bi-info-circle"></i> ${escapar(r.motivo)}</div>`
            + (r.paso ? htmlPaso(r.paso) : '');
    }
    const p = r.paso;
    const inf = r.inferencia || {};
    return `<div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <span class="placa-bo grande">${escapar(p.placa ?? 'SIN PLACA')}</span> ${badgeEstado(p.estado_paso)}
            <span class="fs-5 fw-bold ms-auto">${bs(p.monto_bs)}</span></div>
        <div class="row g-2 small">
          <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="text-secondary">M1 · Placa</div>
            <strong>${escapar(p.placa ?? '—')}</strong> ${p.formato_bolivia ? '<span class="badge text-bg-success">Bolivia</span>' : '<span class="badge text-bg-warning">formato no válido</span>'}</div></div>
          <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="text-secondary">M2 · Categoría</div>
            <strong>${escapar(CATEGORIAS[inf.vehiculo?.categoria] ?? inf.vehiculo?.categoria ?? 'no detectada')}</strong>
            ${inf.vehiculo ? `(${Math.round(inf.vehiculo.confianza * 100)} %)` : ''}</div></div>
          <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="text-secondary">M3 · Ejes</div>
            <strong>${inf.ejes ?? 'N/D'}</strong> · ${escapar(inf.vista_vehiculo ?? '')}<br><span class="text-secondary">cobrados: ${p.ejes}</span></div></div>
          <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="text-secondary">M4 · Pasajeros</div>
            <strong>${p.pasajeros ?? 0}</strong></div></div>
        </div>
        <div class="small text-secondary mt-2">${escapar(r.tarifa?.detalle ?? '')} · ${r.vehiculo_registrado ? `saldo restante ${bs(r.vehiculo_registrado.saldo_bs)}` : 'vehículo no registrado'}
          · latencia inferencia ${inf.latencia_ms ?? '—'} ms · señal Arduino <code>${p.senal_arduino}</code></div>
        ${r.alerta ? `<div class="alert alert-danger mt-2 mb-0 py-2"><i class="bi bi-bell-fill"></i> ${escapar(r.alerta.mensaje)}</div>` : ''}`;
}

export function iniciarPanel() {
    window.addEventListener('peaje:paso', (e) => {
        agregarAlFeed(e.detail.paso);
        actualizarContadores(e.detail.contadores);
    });
    window.addEventListener('peaje:alerta', (e) => {
        aviso(`<i class="bi bi-bell-fill"></i> ${escapar(e.detail.alerta.mensaje)}`, 'danger', 8000);
        actualizarContadores({ ...leerContadores(), alertas_activas: e.detail.alertasActivas });
    });

    const form = document.getElementById('form-pipeline');
    if (!form) return;
    const selector = prepararSelectorImagen(form);
    const salida = document.getElementById('resultado-pipeline');
    const imagen = document.getElementById('imagen-pipeline');
    const boton = form.querySelector('button[type="submit"]');

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const archivo = await selector.obtener();
        if (!archivo) { aviso('Seleccione una foto o una imagen de la galería.', 'warning'); return; }
        const fd = new FormData();
        fd.append('imagen', archivo);
        fd.append('caseta_id', form.querySelector('[name="caseta_id"]').value);
        boton.disabled = true;
        boton.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Procesando M1+M2+M3+M4…';
        salida.innerHTML = '';
        arduino.enviar('B');
        try {
            const r = await enviarFormulario('/panel/procesar', fd);
            if (r.paso?.id) window.peajeMarcarPasoLocal?.(r.paso.id);
            salida.innerHTML = htmlResultado(r);
            if (r.imagen_anotada_url) imagen.innerHTML = `<img class="resultado-img" src="${escapar(r.imagen_anotada_url)}" alt="Imagen anotada">`;
            if (r.registrado) {
                arduino.enviar(r.senal_arduino);
                agregarAlFeed(r.paso);
                actualizarContadores(r.contadores);
            } else {
                arduino.enviar('I');
            }
        } catch (err) {
            arduino.enviar('R');
            salida.innerHTML = `<div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> ${escapar(err.message)}</div>`;
        } finally {
            boton.disabled = false;
            boton.innerHTML = '<i class="bi bi-play-fill"></i> Ejecutar pipeline completo y registrar paso';
        }
    });

    // Atajo: elegir una foto de la galería y procesarla de inmediato
    document.querySelectorAll('[data-procesar-foto]').forEach((b) => b.addEventListener('click', async () => {
        selector.fijar(await urlAArchivo(b.dataset.procesarFoto, b.dataset.nombre), b.dataset.procesarFoto);
        form.requestSubmit();
    }));
}

function leerContadores() {
    const v = (k) => Number(document.querySelector(`[data-kpi="${k}"]`)?.textContent ?? 0);
    return { pasos_hoy: v('pasos_hoy'), alertas_activas: v('alertas_activas'), pasajeros_hoy: v('pasajeros_hoy') };
}
