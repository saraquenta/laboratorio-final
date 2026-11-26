import * as bootstrap from 'bootstrap';
import { iniciarArduino } from './arduino';
import { iniciarChat } from './chat';
import { iniciarModelos } from './paginas/modelos';
import { iniciarPanel } from './paginas/panel';
import { iniciarAlertas, iniciarEstado, iniciarModalEvidencia } from './paginas/varios';
import { iniciarTiempoReal } from './tiempo-real';

window.bootstrap = bootstrap;

document.addEventListener('DOMContentLoaded', () => {
    // Menú lateral en móviles
    document.getElementById('btn-menu')?.addEventListener('click', () => document.querySelector('.sidebar')?.classList.toggle('abierta'));

    if (!document.body.dataset.autenticado) return;
    iniciarTiempoReal();
    iniciarArduino();
    iniciarChat();
    iniciarModalEvidencia();
    iniciarAlertas();
    iniciarPanel();
    iniciarModelos();
    iniciarEstado();
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => new bootstrap.Tooltip(el));
});
