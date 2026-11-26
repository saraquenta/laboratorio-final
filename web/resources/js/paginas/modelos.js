// Pestañas M1, M2, M3 y M4: laboratorio de cada modelo por separado
import { aviso, bs, CATEGORIAS, enviarFormulario, escapar } from '../util';
import { prepararSelectorImagen } from './selector-imagen';

const pct = (v) => (v === null || v === undefined ? '—' : Math.round(v * 100) + ' %');

function placaHtml(p, titulo = '') {
    if (!p) return `<div class="alert alert-warning mb-0">${titulo} No se detectó ninguna placa legible.</div>`;
    return `<div class="border rounded p-2 h-100">
        ${titulo ? `<div class="small text-secondary">${titulo}</div>` : ''}
        <div class="d-flex align-items-center gap-2 flex-wrap"><span class="placa-bo grande">${escapar(p.texto || '?')}</span>
          ${p.formato_bolivia ? '<span class="badge text-bg-success"><i class="bi bi-check2"></i> Formato Bolivia</span>' : '<span class="badge text-bg-warning">No cumple ^\\d{3,4}[A-Z]{3}$</span>'}</div>
        <div class="small mt-1">Lectura cruda: <code>${escapar(p.texto_crudo ?? '')}</code> · detección ${pct(p.confianza_deteccion)} · lectura ${pct(p.confianza_lectura)}</div>
      </div>`;
}

const RENDER = {
    m1(r) {
        let html = `<div class="row g-2 mb-2"><div class="col-md-7">${placaHtml(r.placa, 'Placa principal · ' + escapar(r.lector))}</div>
            <div class="col-md-5">${r.recorte_base64 ? `<div class="small text-secondary">Recorte de la placa</div><img src="${r.recorte_base64}" class="img-fluid rounded border" alt="recorte">` : ''}</div></div>`;
        if (r.placa_normalizada) {
            html += `<div class="d-flex flex-wrap gap-2 mb-2">
                <span class="badge ${r.en_bd ? 'text-bg-success' : 'text-bg-danger'} align-self-center">${r.en_bd ? 'Registrada en la BD' : 'NO registrada en la BD'}</span>
                <a class="btn btn-sm btn-outline-primary" href="${escapar(r.url_busqueda)}"><i class="bi bi-search"></i> Buscar ${escapar(r.placa_normalizada)} en vehículos</a>
                <a class="btn btn-sm btn-outline-secondary" href="${escapar(r.url_historial)}"><i class="bi bi-clock-history"></i> Historial de pasos</a></div>`;
        }
        if (r.comparativa) {
            html += `<div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Lector</th><th>Entorno</th><th>Placa</th><th>Bolivia</th><th>Confianza</th><th>Tiempo</th></tr></thead><tbody>
                ${r.comparativa.map((c) => `<tr><td>${escapar(c.lector)}</td><td><code>${escapar(c.entorno)}</code><div class="small text-secondary text-truncate" style="max-width:220px" title="${escapar(c.ejecutable || c.python)}">${escapar(c.ejecutable || c.python || '')}</div></td>
                  <td>${c.error ? `<span class="text-danger small">${escapar(c.error)}</span>` : `<span class="placa-bo">${escapar(c.placa?.texto ?? '—')}</span>`}</td>
                  <td>${c.placa?.formato_bolivia ? '✅' : '—'}</td><td>${pct(c.placa?.confianza)}</td><td>${c.latencia_ms ?? '—'} ms</td></tr>`).join('')}
                </tbody></table></div>`;
        }
        if (r.otras_placas?.length) {
            html += `<div class="small text-secondary">Otras placas en la imagen: ${r.otras_placas.map((p) => `<span class="placa-bo">${escapar(p.texto)}</span>`).join(' ')}</div>`;
        }
        return html;
    },
    m2(r) {
        if (!r.vehiculo) return '<div class="alert alert-warning">No se detectó ningún vehículo.</div>';
        const v = r.vehiculo;
        return `<div class="row g-2">
            <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="small text-secondary">Categoría</div><div class="fs-4 fw-bold">${escapar(CATEGORIAS[v.categoria] ?? v.categoria)}</div></div></div>
            <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="small text-secondary">Confianza</div><div class="fs-4 fw-bold">${pct(v.confianza)}</div></div></div>
            <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="small text-secondary">Área de máscara</div><div class="fs-4 fw-bold">${(v.area_mascara * 100).toFixed(1)} %</div></div></div>
            <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="small text-secondary">Tarifa base (2 ejes)</div><div class="fs-4 fw-bold">${bs(r.tarifa_base?.monto_bs)}</div></div></div></div>
          <div class="small text-secondary mt-2">Fuente del modelo: <code>${escapar(r.fuente_modelo)}</code> · instancias: ${r.instancias.length}
          (${r.instancias.map((i) => `${escapar(CATEGORIAS[i.categoria] ?? i.categoria)} ${pct(i.confianza)}`).join(', ')})</div>`;
    },
    m3(r) {
        const t = r.tarifa || {};
        return `<div class="row g-2">
            <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="small text-secondary">Ejes detectados</div><div class="fs-3 fw-bold">${r.ejes ?? 'N/D'}</div></div></div>
            <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="small text-secondary">Vista</div><div class="fs-5 fw-bold">${escapar(r.vista_vehiculo)}</div></div></div>
            <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="small text-secondary">Llantas (lado cercano)</div><div class="fs-3 fw-bold">${r.keypoints.length} / ${r.llantas_detalle.length}</div></div></div>
            <div class="col-6 col-md-3"><div class="border rounded p-2 bg-light"><div class="small text-secondary">Tarifa calculada</div><div class="fs-4 fw-bold">${bs(t.monto_bs)}</div>
              <div class="small">${escapar(t.detalle ?? '')}${t.ejes_supuestos ? ' (ejes no determinables: se asumen 2)' : ''}</div></div></div></div>
          ${r.nota ? `<div class="alert alert-info py-1 mt-2 small mb-1">${escapar(r.nota)}</div>` : ''}
          <div class="small mt-2">Keypoints de centros <code>[x, y, conf]</code>: <code>${escapar(JSON.stringify(r.keypoints))}</code></div>
          <div class="small text-secondary">Fuente: <code>${escapar(r.fuente_modelo)}</code> · 5 keypoints por llanta: centro, contacto, superior, izquierda, derecha</div>`;
    },
    m4(r) {
        const p = r.pasajeros || {};
        return `<div class="row g-2">
            <div class="col-6 col-md-4"><div class="border rounded p-2"><div class="small text-secondary">Pasajeros dentro del vehículo</div><div class="fs-2 fw-bold">${p.conteo ?? 0}</div></div></div>
            <div class="col-6 col-md-4"><div class="border rounded p-2"><div class="small text-secondary">Confianza promedio</div><div class="fs-2 fw-bold">${pct(p.confianza_promedio)}</div></div></div>
            <div class="col-12 col-md-4"><div class="border rounded p-2 border-success"><div class="small text-success fw-bold"><i class="bi bi-shield-check"></i> Privacidad</div>
              <div class="small">Reconocimiento facial: <strong>NO</strong><br>Recortes guardados: <strong>NO</strong><br>Rostros difuminados: <strong>SÍ</strong></div></div></div></div>
          <div class="small text-secondary mt-2">${escapar(r.nota || '')} Personas fuera del vehículo (difuminadas, no contadas): ${r.personas_fuera_del_vehiculo_difuminadas ?? 0} · fuente <code>${escapar(r.fuente_modelo)}</code></div>`;
    },
};

export function iniciarModelos() {
    const form = document.getElementById('form-modelo');
    if (!form) return;
    const modelo = form.dataset.modelo;
    const selector = prepararSelectorImagen(form);
    const salida = document.getElementById('resultado-modelo');
    const imagen = document.getElementById('imagen-modelo');
    const json = document.getElementById('json-modelo');
    const boton = form.querySelector('button[type="submit"]');
    const textoBoton = boton.innerHTML;

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const archivo = await selector.obtener();
        if (!archivo) { aviso('Seleccione una imagen.', 'warning'); return; }
        const fd = new FormData();
        fd.append('imagen', archivo);
        const lector = form.querySelector('[name="lector"]');
        if (lector) fd.append('lector', lector.value);
        boton.disabled = true;
        boton.innerHTML = `<span class="spinner-border spinner-border-sm"></span> Inferencia ${modelo.toUpperCase()} en RunPod…`;
        salida.innerHTML = '';
        try {
            const r = await enviarFormulario(`/modelos/${modelo}/inferir`, fd);
            imagen.innerHTML = r.imagen_anotada_base64 ? `<img class="resultado-img" src="${r.imagen_anotada_base64}" alt="resultado">` : '';
            salida.innerHTML = RENDER[modelo](r) + `<div class="small text-secondary mt-2"><i class="bi bi-stopwatch"></i> Latencia del servidor: ${r.latencia_ms ?? '—'} ms</div>`;
            const copia = { ...r };
            delete copia.imagen_anotada_base64;
            delete copia.recorte_base64;
            if (json) json.textContent = JSON.stringify(copia, null, 2);
        } catch (err) {
            salida.innerHTML = `<div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> ${escapar(err.message)}</div>`;
        } finally {
            boton.disabled = false;
            boton.innerHTML = textoBoton;
        }
    });
}
