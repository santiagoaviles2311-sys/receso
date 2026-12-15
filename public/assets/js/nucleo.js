/* Piezas que usan todos los paneles: DOM, API, sesion y avisos. */

export const $ = (selector, dentro = document) => dentro.querySelector(selector);

/**
 * Crea un elemento. Los textos entran como nodos de texto y nunca como HTML:
 * si alguien llama a un producto "<script>", se ve escrito y no se ejecuta.
 */
export function h(etiqueta, propiedades = {}, ...hijos) {
    const nodo = document.createElement(etiqueta);
    for (const [clave, valor] of Object.entries(propiedades ?? {})) {
        if (valor === null || valor === undefined || valor === false) continue;
        if (clave.startsWith('on')) nodo.addEventListener(clave.slice(2), valor);
        else if (clave === 'estilo') Object.entries(valor).forEach(([k, v]) => nodo.style.setProperty(k, v));
        else if (clave === 'datos') Object.assign(nodo.dataset, valor);
        else if (clave === 'value') nodo.value = valor;
        else nodo.setAttribute(clave, valor === true ? '' : valor);
    }
    nodo.append(...hijos.flat(Infinity).filter((x) => x !== null && x !== undefined && x !== false));
    return nodo;
}

export function icono(nombre) {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('class', 'icono');
    svg.setAttribute('aria-hidden', 'true');
    const uso = document.createElementNS('http://www.w3.org/2000/svg', 'use');
    uso.setAttribute('href', `/assets/img/iconos.svg#${nombre}`);
    svg.append(uso);
    return svg;
}

export const poner = (donde, ...hijos) => donde.replaceChildren(...hijos.flat(Infinity).filter(Boolean));
export const dinero = (n) => `B/. ${Number(n).toFixed(2)}`;
export const hora = (iso) => new Date(iso).toLocaleTimeString('es-PA', { hour: 'numeric', minute: '2-digit' });
export const minutosPara = (iso) => Math.round((new Date(iso) - Date.now()) / 60000);
export const plural = (n, uno, varios) => `${n} ${n === 1 ? uno : varios}`;
export const foto = (nombre, texto = '') => nombre
    ? h('img', { src: `/assets/img/menu/${nombre}.webp`, alt: texto, loading: 'lazy' })
    : h('span', { class: 'sin-foto' }, icono('utensils'));

// ------------------------------------------------------------- estados
export const ESTADOS = {
    PENDIENTE_PAGO: ['Falta pagar', 'mango', 'credit-card'],
    PAGO_FALLIDO: ['Pago rechazado', 'guayaba', 'circle-alert'],
    PAGADO: ['Pagado', 'mango', 'receipt-text'],
    ACEPTADO: ['Aceptado', 'mango', 'check'],
    EN_PREPARACION: ['En la cocina', 'mango', 'flame'],
    LISTO: ['Listo', 'verde', 'package-check'],
    EN_CAMINO: ['En camino', 'verde', 'bike'],
    ENTREGADO: ['Entregado', '', 'check'],
    RECHAZADO: ['Rechazado', 'guayaba', 'x'],
    CANCELADO: ['Cancelado', '', 'x'],
};
export const etiqueta = (estado) => {
    const [texto, tono, dibujo] = ESTADOS[estado];
    return h('span', { class: `estado ${tono && `estado--${tono}`}` }, icono(dibujo), texto);
};

/** Cuanto falta para el timbre, con color segun la urgencia. */
export function etiquetaTimbre(iso) {
    if (!iso) return h('span', { class: 'estado' }, 'Sin apuro');
    const faltan = minutosPara(iso);
    const tono = faltan <= 5 ? 'guayaba' : faltan <= 12 ? 'mango' : 'verde';
    return h('span', { class: `estado estado--${tono}` }, icono('bell'), faltan > 0 ? `Timbre en ${faltan} min` : 'Ya sonó');
}

// ----------------------------------------------------------------- API
export class ErrorApi extends Error {
    constructor(estado, error) {
        super(error.mensaje ?? 'Algo falló. Intenta otra vez.');
        this.estado = estado;
        this.codigo = error.codigo ?? '';
        this.campos = error.campos ?? {};
        this.datos = error;
    }
}

/** El JWT vive solo en esta variable: no se guarda en localStorage, donde un XSS podria robarlo. */
export const sesion = { token: null, usuario: null, rol: null };
const csrf = $('meta[name=csrf]')?.content ?? '';

async function pedir(metodo, ruta, datos) {
    let respuesta;
    try {
        respuesta = await fetch(`/api/v1${ruta}`, {
            method: metodo,
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrf,
                ...(sesion.token && { Authorization: `Bearer ${sesion.token}` }),
            },
            body: datos === undefined ? undefined : JSON.stringify(datos),
        });
    } catch {
        throw new ErrorApi(0, { mensaje: 'No hay conexión con Receso. Revisa tu internet.' });
    }
    const cuerpo = respuesta.status === 204 ? {} : await respuesta.json().catch(() => ({}));
    if (!respuesta.ok) throw new ErrorApi(respuesta.status, cuerpo.error ?? {});
    return cuerpo;
}

let renovando = null;
/** Pide una sesion nueva con la cookie HttpOnly. Varias llamadas a la vez comparten la misma. */
export function renovar(rol = sesion.rol) {
    renovando ??= pedir('POST', '/auth/refresh', { rol })
        .then(({ datos }) => abrirSesion(datos))
        .finally(() => { renovando = null; });
    return renovando;
}

export function abrirSesion(datos) {
    Object.assign(sesion, { token: datos.token, usuario: datos.usuario, rol: datos.usuario.rol });
    return datos.usuario;
}

/** Llama a la API. Si el JWT vencio, lo renueva una vez y repite la llamada. */
export async function api(metodo, ruta, datos) {
    try {
        return await pedir(metodo, ruta, datos);
    } catch (error) {
        if (error.estado !== 401 || !sesion.token) throw error;
        try {
            await renovar();
        } catch {
            location.href = `/entrar?rol=${sesion.rol}`;
            throw error;
        }
        return pedir(metodo, ruta, datos);
    }
}

export const entrarCon = (ruta, datos) => pedir('POST', `/auth/${ruta}`, datos).then((r) => abrirSesion(r.datos));

/** Arranque comun de los paneles: recupera la sesion o manda a la pagina de entrada. */
export async function prepararPanel(rol) {
    try {
        await renovar(rol);
    } catch {
        location.replace(`/entrar?rol=${rol}`);
        return new Promise(() => {});
    }
    $('#quien').textContent = sesion.usuario.nombre;
    $('#salir').addEventListener('click', async () => {
        await pedir('POST', '/auth/logout', { rol }).catch(() => {});
        location.href = '/';
    });
    return sesion.usuario;
}

// -------------------------------------------------------------- avisos
export function avisar(texto, tipo = 'bien') {
    const caja = $('#avisos');
    const aviso = h('div', { class: `aviso aviso--${tipo}` }, icono(tipo === 'error' ? 'circle-alert' : 'check'), texto);
    caja.append(aviso);
    while (caja.children.length > 3) caja.firstElementChild.remove();
    setTimeout(() => {
        aviso.classList.add('aviso--sale');
        setTimeout(() => aviso.remove(), 350);
    }, tipo === 'error' ? 5500 : 3500);
}

/** Corre algo con el boton bloqueado y muestra el error si falla. */
export async function hacer(boton, trabajo) {
    if (boton) boton.disabled = true;
    try {
        return await trabajo();
    } catch (error) {
        if (!(error instanceof ErrorApi)) console.error(error);
        avisar(error.message, 'error');
        return undefined;
    } finally {
        if (boton) boton.disabled = false;
    }
}

export function dialogo(titulo, ...contenido) {
    const caja = h('dialog', { 'aria-label': titulo }, h('h2', {}, titulo), ...contenido);
    caja.addEventListener('close', () => caja.remove());
    caja.addEventListener('click', (e) => { if (e.target === caja) caja.close(); });
    document.body.append(caja);
    caja.showModal();
    return caja;
}

export function confirmar(titulo, texto, accion) {
    return new Promise((resolver) => {
        const caja = dialogo(titulo, h('p', { class: 'apagado' }, texto), h(
            'div',
            { class: 'acciones' },
            h('button', { class: 'boton boton--borde', onclick: () => caja.close() }, 'No, volver'),
            h('button', { class: 'boton', onclick: () => { resolver(true); caja.close(); } }, accion),
        ));
        caja.addEventListener('close', () => resolver(false));
    });
}

// --------------------------------------------------------- formularios
export const leer = (formulario) => Object.fromEntries(new FormData(formulario));

export function marcarErrores(formulario, campos = {}) {
    formulario.querySelectorAll('.error-campo').forEach((x) => x.remove());
    formulario.querySelectorAll('[aria-invalid]').forEach((x) => x.removeAttribute('aria-invalid'));
    Object.entries(campos).forEach(([nombre, mensaje]) => {
        const campo = formulario.elements[nombre];
        if (!campo) return;
        campo.setAttribute('aria-invalid', 'true');
        campo.after(h('span', { class: 'error-campo' }, mensaje));
    });
    formulario.querySelector('[aria-invalid=true]')?.focus();
}

/** Envia un formulario y pinta los errores debajo de cada campo. */
export function alEnviar(formulario, trabajo) {
    formulario.addEventListener('submit', async (e) => {
        e.preventDefault();
        const boton = formulario.querySelector('[type=submit]');
        boton.disabled = true;
        marcarErrores(formulario);
        try {
            await trabajo(leer(formulario));
        } catch (error) {
            marcarErrores(formulario, error.campos);
            if (!Object.keys(error.campos ?? {}).some((c) => formulario.elements[c])) avisarEn(formulario, error.message);
        } finally {
            boton.disabled = false;
        }
    });
}

function avisarEn(formulario, texto) {
    formulario.append(h('p', { class: 'error-campo', role: 'alert' }, texto));
}

// ----------------------------------------------------------- secciones
/** Navegacion con # en la direccion: el boton Atras funciona y se puede compartir el enlace. */
export function secciones(rutas, porDefecto) {
    const mostrar = () => {
        const [nombre, id] = location.hash.slice(1).split('/');
        const actual = rutas[nombre] ? nombre : porDefecto;
        document.querySelectorAll('#pestanas a').forEach((a) => {
            if (a.dataset.para.split(' ').includes(actual)) a.setAttribute('aria-current', 'page');
            else a.removeAttribute('aria-current');
        });
        scrollTo({ top: 0, behavior: 'instant' });
        rutas[actual](Number(id) || 0);
    };
    addEventListener('hashchange', mostrar);
    mostrar();
}

export function pestanas(lista) {
    poner($('#pestanas'), lista.map(([para, texto]) => h(
        'a',
        { href: `#${para.split(' ')[0]}`, datos: { para } },
        texto,
        h('b', { hidden: true }),
    )));
}

export function contador(para, cantidad) {
    const b = $(`#pestanas a[data-para^="${para}"] b`);
    if (b) {
        b.hidden = !cantidad;
        b.textContent = cantidad;
    }
}

export const cargando = () => h('div', { class: 'cargando', role: 'status' }, h('span'), 'Cargando');
export const vacio = (dibujo, titulo, texto, ...mas) => h(
    'div',
    { class: 'vacio' },
    icono(dibujo),
    h('h3', {}, titulo),
    h('p', {}, texto),
    ...mas,
);

export function paginas(p, ir) {
    if (p.paginas <= 1) return null;
    return h(
        'div',
        { class: 'paginas' },
        `Página ${p.pagina} de ${p.paginas}`,
        h('button', { class: 'boton boton--borde boton--chico', disabled: p.pagina <= 1, onclick: () => ir(p.pagina - 1) }, 'Anterior'),
        h('button', { class: 'boton boton--borde boton--chico', disabled: p.pagina >= p.paginas, onclick: () => ir(p.pagina + 1) }, 'Siguiente'),
    );
}
