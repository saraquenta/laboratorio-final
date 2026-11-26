// Selector de imagen reutilizable: subir archivo, arrastrar y soltar, o elegir una de las fotos bolivianas.
import { urlAArchivo } from '../util';

export function prepararSelectorImagen(raiz) {
    const input = raiz.querySelector('input[type="file"][name="imagen"]');
    const zona = raiz.querySelector('.zona-imagen');
    const vista = raiz.querySelector('[data-vista-previa]');
    let elegido = null;

    const mostrar = (url) => {
        if (vista) vista.innerHTML = `<img src="${url}" alt="vista previa" class="img-fluid rounded" style="max-height:200px">`;
    };

    const fijar = (archivo, url = null) => {
        elegido = archivo;
        mostrar(url ?? URL.createObjectURL(archivo));
        raiz.querySelectorAll('.galeria-fotos button').forEach((b) => b.classList.toggle('activa', b.dataset.foto === url));
    };

    input?.addEventListener('change', () => input.files[0] && fijar(input.files[0]));
    zona?.addEventListener('click', () => input?.click());
    zona?.addEventListener('dragover', (e) => { e.preventDefault(); zona.classList.add('arrastrando'); });
    zona?.addEventListener('dragleave', () => zona.classList.remove('arrastrando'));
    zona?.addEventListener('drop', (e) => {
        e.preventDefault();
        zona.classList.remove('arrastrando');
        const f = e.dataTransfer.files[0];
        if (f) fijar(f);
    });
    raiz.querySelectorAll('.galeria-fotos button').forEach((b) => b.addEventListener('click', async () => {
        fijar(await urlAArchivo(b.dataset.foto, b.dataset.nombre), b.dataset.foto);
    }));

    return { obtener: async () => elegido, fijar };
}
