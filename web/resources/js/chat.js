// Asistente guía (burbuja flotante en todas las vistas + vista completa /chat).
// El historial se guarda en sessionStorage para no perder la conversación al navegar entre pestañas.
import { enviarFormulario, escapar, markdownLigero } from './util';

const CLAVE = 'peaje.chat.historial';

function cargarHistorial() {
    try { return JSON.parse(sessionStorage.getItem(CLAVE) || '[]'); } catch { return []; }
}

function guardarHistorial(h) {
    sessionStorage.setItem(CLAVE, JSON.stringify(h.slice(-30)));
}

function htmlRespuesta(r) {
    const refs = (r.referencias || []).map((ref) =>
        `<a class="btn btn-sm btn-outline-primary" href="${escapar(ref.url)}"><i class="bi bi-link-45deg"></i> ${escapar(ref.titulo)}</a>`).join('');
    const sugerencias = (r.sugerencias || []).slice(0, 3).map((p) =>
        `<button type="button" class="btn btn-sm btn-warning sugerencia" data-placa="${escapar(p)}">¿${escapar(p)}?</button>`).join('');
    const fuente = r.fuente === 'ollama' ? 'LLM open-source (Ollama · RunPod)' : 'datos del sistema (respuesta determinista)';
    return `${markdownLigero(r.respuesta)}
        ${refs || sugerencias ? `<div class="refs">${sugerencias}${refs}</div>` : ''}
        <div class="fuente"><i class="bi bi-cpu"></i> ${fuente}</div>`;
}

export function crearChat(raiz) {
    const lista = raiz.querySelector('[data-chat="mensajes"]');
    const form = raiz.querySelector('[data-chat="form"]');
    const entrada = raiz.querySelector('[data-chat="texto"]');
    const archivo = raiz.querySelector('[data-chat="imagen"]');
    const etiquetaArchivo = raiz.querySelector('[data-chat="nombre-imagen"]');

    const pintar = (m) => {
        const div = document.createElement('div');
        div.className = `msg ${m.rol} ${m.tipo || ''}`;
        div.innerHTML = m.rol === 'usuario'
            ? (m.imagen ? `<img class="adjunta" src="${m.imagen}" alt="foto">` : '') + escapar(m.texto)
            : htmlRespuesta(m.datos);
        lista.appendChild(div);
        lista.scrollTop = lista.scrollHeight;
        return div;
    };

    const redibujar = () => {
        lista.innerHTML = '';
        const h = cargarHistorial();
        if (!h.length) {
            pintar({ rol: 'agente', datos: { respuesta: '¡Hola! Soy el **asistente guía** del Sistema de Control de Peaje.\nPuedo llevarte a las pestañas **General, M1, M2, M3, M4**, buscar una **placa** (texto o foto), consultar tarifas, alertas o el historial.\nPrueba: «llévame a M3» o «¿pasó la 57O5KUE?».', referencias: [], fuente: 'determinista' } });
        }
        h.forEach(pintar);
    };
    redibujar();
    window.addEventListener('peaje:chat-actualizado', (e) => { if (e.detail !== raiz) redibujar(); });

    archivo?.addEventListener('change', () => {
        if (etiquetaArchivo) etiquetaArchivo.textContent = archivo.files[0]?.name ?? '';
    });

    lista.addEventListener('click', (e) => {
        const b = e.target.closest('.sugerencia');
        if (b) { entrada.value = `¿Pasó la ${b.dataset.placa}?`; form.requestSubmit(); }
    });

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const texto = entrada.value.trim();
        const foto = archivo?.files[0];
        if (!texto && !foto) return;
        const historial = cargarHistorial();
        const miniatura = foto ? await new Promise((ok) => { const fr = new FileReader(); fr.onload = () => ok(fr.result); fr.readAsDataURL(foto); }) : null;
        const msgUsuario = { rol: 'usuario', texto: texto || '(foto de placa)', imagen: miniatura && miniatura.length < 400000 ? miniatura : null };
        pintar(msgUsuario);
        historial.push(msgUsuario);
        guardarHistorial(historial);
        entrada.value = '';
        const pensando = pintar({ rol: 'agente', datos: { respuesta: '…', referencias: [] } });
        pensando.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Consultando…';

        const fd = new FormData();
        fd.append('mensaje', texto);
        if (foto) fd.append('imagen', foto);
        fd.append('historial', JSON.stringify(historial.slice(-7, -1).map((m) => ({
            role: m.rol === 'usuario' ? 'user' : 'assistant', content: m.rol === 'usuario' ? m.texto : (m.datos?.respuesta ?? ''),
        }))));
        if (archivo) { archivo.value = ''; if (etiquetaArchivo) etiquetaArchivo.textContent = ''; }
        try {
            const r = await enviarFormulario('/chat/mensaje', fd);
            pensando.remove();
            const m = { rol: 'agente', tipo: r.tipo, datos: r };
            const div = pintar(m);
            historial.push(m);
            guardarHistorial(historial);
            window.dispatchEvent(new CustomEvent('peaje:chat-actualizado', { detail: raiz }));
            if (r.accion?.tipo === 'navegar' && r.accion.url) {
                const aviso = document.createElement('div');
                aviso.className = 'alert alert-info py-1 px-2 mt-2 mb-0 small';
                aviso.innerHTML = `<i class="bi bi-signpost-split"></i> Redirigiendo a <strong>${escapar(r.accion.etiqueta)}</strong>…`;
                div.appendChild(aviso);
                setTimeout(() => { window.location.href = r.accion.url; }, 1400);
            }
        } catch (err) {
            pensando.remove();
            pintar({ rol: 'agente', tipo: 'fuera_de_dominio', datos: { respuesta: 'No pude responder: ' + err.message, referencias: [] } });
        }
    });

    raiz.querySelector('[data-chat="limpiar"]')?.addEventListener('click', () => {
        sessionStorage.removeItem(CLAVE);
        redibujar();
        window.dispatchEvent(new CustomEvent('peaje:chat-actualizado', { detail: raiz }));
    });
}

export function iniciarChat() {
    document.querySelectorAll('[data-chat="raiz"]').forEach(crearChat);
    const boton = document.getElementById('chat-burbuja-boton');
    const panel = document.getElementById('chat-burbuja-panel');
    if (boton && panel) {
        const abrir = (v) => {
            panel.classList.toggle('abierto', v);
            sessionStorage.setItem('peaje.chat.abierto', v ? '1' : '0');
            if (v) panel.querySelector('[data-chat="texto"]')?.focus();
        };
        boton.addEventListener('click', () => abrir(!panel.classList.contains('abierto')));
        panel.querySelector('[data-chat="cerrar"]')?.addEventListener('click', () => abrir(false));
        if (sessionStorage.getItem('peaje.chat.abierto') === '1') abrir(true);
    }
}
