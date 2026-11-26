// Historial (modal de evidencia), alertas en tiempo real y estado del sistema
import { aviso, badgeEstado, bs, CATEGORIAS, escapar, obtenerJson } from '../util';

export function iniciarModalEvidencia() {
    const modalEl = document.getElementById('modal-evidencia');
    if (!modalEl) return;
    const modal = new window.bootstrap.Modal(modalEl);
    document.addEventListener('click', async (e) => {
        const a = e.target.closest('.ver-evidencia');
        if (!a) return;
        e.preventDefault();
        const cuerpo = modalEl.querySelector('.modal-body');
        cuerpo.innerHTML = '<div class="text-center p-4"><span class="spinner-border"></span></div>';
        modal.show();
        try {
            const p = await obtenerJson(`/pasos/${a.dataset.paso}`);
            const inf = p.datos_inferencia || {};
            cuerpo.innerHTML = `
              ${p.imagen_url ? `<img class="resultado-img mb-3" src="${escapar(p.imagen_url)}" alt="evidencia">` : '<div class="alert alert-secondary">Sin imagen de evidencia.</div>'}
              <div class="d-flex flex-wrap gap-2 align-items-center mb-2"><span class="placa-bo grande">${escapar(p.placa ?? '—')}</span>${badgeEstado(p.estado_paso)}
                <span class="ms-auto fs-5 fw-bold">${bs(p.monto_bs)}</span></div>
              <table class="table table-sm small mb-0"><tbody>
                <tr><th>Fecha</th><td>${escapar(p.detectado_legible)}</td><th>Caseta</th><td>${escapar(p.caseta ?? '—')}</td></tr>
                <tr><th>Categoría (M2)</th><td>${escapar(CATEGORIAS[p.categoria] ?? p.categoria ?? '—')}</td><th>Ejes (M3)</th><td>${p.ejes_detectados ?? 'N/D'} detectados · ${p.ejes ?? '—'} cobrados</td></tr>
                <tr><th>Vista</th><td>${escapar(p.vista_vehiculo ?? '—')}</td><th>Pasajeros (M4)</th><td>${p.pasajeros ?? '—'}</td></tr>
                <tr><th>Saldo</th><td>${p.saldo_antes_bs != null ? bs(p.saldo_antes_bs) + ' → ' + bs(p.saldo_despues_bs) : '—'}</td><th>Origen</th><td>${escapar(p.origen)} · ${p.latencia_ms ?? '—'} ms</td></tr>
                ${inf.tarifa_detalle ? `<tr><th>Tarifa</th><td colspan="3">${escapar(inf.tarifa_detalle)}</td></tr>` : ''}
                ${(p.alertas || []).map((al) => `<tr class="table-danger"><th>Alerta</th><td colspan="3">${escapar(al.mensaje)}</td></tr>`).join('')}
              </tbody></table>`;
        } catch (err) {
            cuerpo.innerHTML = `<div class="alert alert-danger">${escapar(err.message)}</div>`;
        }
    });
}

export function iniciarAlertas() {
    const tabla = document.getElementById('tabla-alertas');
    window.addEventListener('peaje:alerta', (e) => {
        const a = e.detail.alerta;
        document.querySelectorAll('[data-badge-alertas]').forEach((b) => { b.textContent = e.detail.alertasActivas; b.classList.remove('d-none'); });
        if (!tabla) {
            aviso(`<i class="bi bi-bell-fill"></i> ${escapar(a.mensaje)}`, 'danger', 7000);
            return;
        }
        tabla.querySelector('.fila-vacia')?.remove();
        tabla.insertAdjacentHTML('afterbegin', `<tr class="table-warning"><td>${escapar(a.creada_legible)}</td>
            <td><span class="badge text-bg-danger">${escapar(a.tipo_etiqueta)}</span></td><td><span class="placa-bo">${escapar(a.placa ?? '—')}</span></td>
            <td>${escapar(a.mensaje)}</td><td>${escapar(a.caseta ?? '—')}</td>
            <td>${a.paso_id ? `<a href="#" class="ver-evidencia btn btn-sm btn-outline-secondary" data-paso="${a.paso_id}"><i class="bi bi-image"></i></a>` : ''}</td>
            <td><span class="text-secondary small">recargue para atender</span></td></tr>`);
        if (document.getElementById('sonido-alertas')?.checked) {
            try {
                const ctx = new AudioContext();
                [0, 0.25, 0.5].forEach((t) => { const o = ctx.createOscillator(); o.frequency.value = 880; o.connect(ctx.destination); o.start(ctx.currentTime + t); o.stop(ctx.currentTime + t + 0.15); });
            } catch { /* sin audio */ }
        }
    });
    window.addEventListener('peaje:alerta-atendida', (e) => {
        document.querySelectorAll('[data-badge-alertas]').forEach((b) => { b.textContent = e.detail.alertasActivas; });
    });
}

export function iniciarEstado() {
    const caja = document.getElementById('salud-inferencia');
    if (!caja) return;
    const cargar = async () => {
        caja.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Consultando /health…';
        try {
            const h = await obtenerJson('/estado/health');
            if (!h.ok) {
                caja.innerHTML = `<div class="alert alert-danger mb-0"><i class="bi bi-x-octagon"></i> Servidor de inferencia NO disponible: ${escapar(h.error)}</div>`;
                return;
            }
            const d = h.datos;
            const v = d.versiones || {};
            const fila = (k, m) => {
                const fuente = m?.fuente ?? (m?.cargado ? 'yolov9-t-onnx + fast-plate-ocr' : 'no disponible');
                const propio = fuente === 'propio' || (k === 'm1' && m?.cargado);
                return `<tr><td class="fw-bold">${k.toUpperCase()}</td><td><span class="badge ${propio ? 'text-bg-success' : (String(fuente).startsWith('fallback') ? 'text-bg-warning' : 'text-bg-secondary')}">${escapar(fuente)}</span></td>
                  <td class="small">${escapar(m?.pesos ?? m?.detector ?? '')}</td><td class="small text-danger">${escapar(m?.error ?? m?.error_yoloe ?? '')}</td></tr>`;
            };
            const ent = d.modelos?.m1?.entornos_ocr || {};
            caja.innerHTML = `<div class="alert alert-success py-2"><i class="bi bi-check-circle-fill"></i> En línea · plataforma <strong>${escapar(d.plataforma)}</strong>
                · latencia de red ${h.latencia_red_ms} ms · latencia base ${d.latencia_base_ms ?? '—'} ms · uptime ${Math.round((d.uptime_s || 0) / 60)} min</div>
              <div class="row g-3"><div class="col-lg-6"><h6>Modelos cargados</h6><table class="table table-sm"><tbody>
                ${['m1', 'm2', 'm3', 'm4'].map((k) => fila(k, d.modelos?.[k])).join('')}</tbody></table>
                ${d.usa_fallback_preentrenado ? '<div class="small text-warning-emphasis"><i class="bi bi-info-circle"></i> Algún modelo usa el <strong>fallback preentrenado</strong> (YOLOE / yolo11s-seg) porque aún no se subieron los pesos propios.</div>' : ''}
                <h6 class="mt-3">Entornos OCR (bono +5)</h6><table class="table table-sm small"><tbody>
                ${Object.entries(ent).map(([k, e]) => `<tr><td><code>${k}</code></td><td>${escapar(e.script)}</td><td class="text-truncate" style="max-width:240px">${escapar(e.python)}</td><td>${e.existe ? '✅' : '❌'}</td></tr>`).join('')}
                </tbody></table></div>
                <div class="col-lg-6"><h6>Ollama (LLM open-source)</h6>
                  <p>${d.ollama_disponible ? `<span class="badge text-bg-success">disponible</span> modelo <code>${escapar(d.ollama_modelo)}</code> ${d.ollama_modelo_descargado ? '✅ descargado' : '⚠️ no descargado'}` : `<span class="badge text-bg-danger">no disponible</span> <span class="small">${escapar(d.ollama_error ?? '')}</span>`}</p>
                  <h6>Versiones del entorno</h6><table class="table table-sm small"><tbody>
                  ${['python', 'torch', 'cuda', 'cuda_disponible', 'gpu', 'ultralytics', 'onnxruntime', 'opencv', 'fastapi', 'so'].map((k) => `<tr><th>${k}</th><td>${escapar(String(v[k] ?? '—'))}</td></tr>`).join('')}
                  </tbody></table></div></div>`;
        } catch (err) {
            caja.innerHTML = `<div class="alert alert-danger mb-0">${escapar(err.message)}</div>`;
        }
    };
    document.getElementById('btn-recargar-salud')?.addEventListener('click', cargar);
    cargar();
}
