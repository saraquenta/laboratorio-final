// Arduino Uno conectado por USB al NAVEGADOR mediante la Web Serial API (Chrome / Edge de escritorio).
// Cero servidores locales: el panel HTTPS en Render envía 1 byte por comando:
//   'B' inferencia en curso (LED azul) · 'G' paso autorizado (LED verde + beep)
//   'R' alerta (LED rojo + 3 beeps)     · 'I' reposo
// El firmware responde "ACK:<cmd>" para confirmar en la web.
import { aviso } from './util';

const BAUDIOS = 9600;

class ArduinoSerial {
    constructor() {
        this.puerto = null;
        this.escritor = null;
        this.conectado = false;
        this.ultimoAck = null;
        this.oyentes = new Set();
    }

    get soportado() {
        return 'serial' in navigator;
    }

    notificar() {
        this.oyentes.forEach((fn) => fn(this));
    }

    alCambiar(fn) {
        this.oyentes.add(fn);
        fn(this);
    }

    /** Requiere un gesto del usuario (clic en "Conectar Arduino Uno (USB)"). */
    async conectar() {
        if (!this.soportado) {
            aviso('Este navegador no soporta Web Serial. Use Google Chrome o Microsoft Edge de escritorio.', 'warning', 8000);
            return;
        }
        try {
            // Sin filtros: así aparecen el Uno original (Arduino SA) y los clones con CH340 / FTDI
            const puerto = await navigator.serial.requestPort();
            await this.abrir(puerto);
        } catch (e) {
            if (e?.name !== 'NotFoundError') aviso('No se pudo conectar el Arduino: ' + e.message, 'danger');
        }
    }

    /** Reconexión automática con un puerto ya autorizado (al cambiar de página no hace falta otro clic). */
    async reconectar() {
        if (!this.soportado || this.conectado) return;
        const puertos = await navigator.serial.getPorts();
        if (puertos.length && localStorage.getItem('peaje.arduino') === '1') {
            try { await this.abrir(puertos[0]); } catch { /* el usuario lo volverá a conectar */ }
        }
    }

    async abrir(puerto) {
        await puerto.open({ baudRate: BAUDIOS });
        this.puerto = puerto;
        this.escritor = puerto.writable.getWriter();
        this.conectado = true;
        localStorage.setItem('peaje.arduino', '1');
        puerto.addEventListener('disconnect', () => this.cerrado());
        this.leer();
        this.notificar();
        aviso('<i class="bi bi-usb-symbol"></i> Arduino Uno conectado por Web Serial', 'success');
        // El Uno se reinicia al abrir el puerto (DTR): esperar el arranque antes del primer comando
        setTimeout(() => this.enviar('I'), 2200);
    }

    async leer() {
        const decodificador = new TextDecoderStream();
        this.puerto.readable.pipeTo(decodificador.writable).catch(() => {});
        const lector = decodificador.readable.getReader();
        let bufer = '';
        try {
            while (true) {
                const { value, done } = await lector.read();
                if (done) break;
                bufer += value;
                let i;
                while ((i = bufer.indexOf('\n')) >= 0) {
                    const linea = bufer.slice(0, i).trim();
                    bufer = bufer.slice(i + 1);
                    if (linea.startsWith('ACK:')) {
                        this.ultimoAck = linea;
                        this.notificar();
                    }
                }
            }
        } catch { /* puerto cerrado */ }
    }

    cerrado() {
        this.conectado = false;
        this.escritor = null;
        this.puerto = null;
        this.notificar();
        aviso('Arduino desconectado', 'secondary');
    }

    async desconectar() {
        localStorage.removeItem('peaje.arduino');
        try {
            this.escritor?.releaseLock();
            await this.puerto?.close();
        } catch { /* ignorar */ }
        this.cerrado();
    }

    async enviar(comando) {
        window.dispatchEvent(new CustomEvent('peaje:led', { detail: comando }));
        if (!this.conectado || !this.escritor) return false;
        try {
            await this.escritor.write(new TextEncoder().encode(comando));
            return true;
        } catch (e) {
            aviso('Error al enviar al Arduino: ' + e.message, 'danger');
            return false;
        }
    }
}

export const arduino = new ArduinoSerial();

/** Simulación visual de los 3 LEDs en la web (refleja lo que hace el Arduino). */
export function iniciarLedsVirtuales() {
    const leds = { B: document.querySelectorAll('.led.azul'), G: document.querySelectorAll('.led.verde'), R: document.querySelectorAll('.led.rojo') };
    let temporizador = null;
    window.addEventListener('peaje:led', (e) => {
        const cmd = e.detail;
        Object.values(leds).forEach((ns) => ns.forEach((n) => n.classList.remove('on')));
        clearTimeout(temporizador);
        if (leds[cmd]) {
            leds[cmd].forEach((n) => n.classList.add('on'));
            temporizador = setTimeout(() => leds[cmd].forEach((n) => n.classList.remove('on')), cmd === 'B' ? 8000 : 3000);
        }
    });
}

export function iniciarArduino() {
    iniciarLedsVirtuales();
    document.querySelectorAll('[data-arduino="conectar"]').forEach((b) => b.addEventListener('click', () => arduino.conectar()));
    document.querySelectorAll('[data-arduino="desconectar"]').forEach((b) => b.addEventListener('click', () => arduino.desconectar()));
    document.querySelectorAll('[data-arduino-prueba]').forEach((b) => b.addEventListener('click', () => arduino.enviar(b.dataset.arduinoPrueba)));
    arduino.alCambiar((a) => {
        document.querySelectorAll('[data-arduino-estado]').forEach((el) => {
            el.innerHTML = a.conectado
                ? `<span class="text-success"><i class="bi bi-usb-symbol"></i> Arduino Uno conectado</span>${a.ultimoAck ? ` <code class="small">${a.ultimoAck}</code>` : ''}`
                : '<span class="text-secondary"><i class="bi bi-usb-symbol"></i> Arduino desconectado</span>';
        });
        document.querySelectorAll('[data-arduino="conectar"]').forEach((b) => b.classList.toggle('d-none', a.conectado));
        document.querySelectorAll('[data-arduino="desconectar"]').forEach((b) => b.classList.toggle('d-none', !a.conectado));
    });
    arduino.reconectar();

    // Eventos en tiempo real (también los que vienen de la app móvil)
    const procesados = new Set();
    window.addEventListener('peaje:inferencia', () => arduino.enviar('B'));
    window.addEventListener('peaje:paso', (e) => {
        const paso = e.detail?.paso;
        if (!paso || procesados.has(paso.id)) return;
        procesados.add(paso.id);
        arduino.enviar(paso.senal_arduino || (paso.estado_paso === 'autorizado' ? 'G' : 'R'));
    });
    window.peajeMarcarPasoLocal = (id) => procesados.add(id);
}
