/* Panel del estudiante: elegir, pagar y seguir el pedido en vivo. */
import {
    $, alEnviar, api, avisar, cargando, confirmar, contador, dialogo, dinero, etiqueta, foto, h, hacer, hora, icono,
    pestanas, plural, poner, prepararPanel, secciones, vacio,
} from './nucleo.js';
import { conectar, dejar, escuchar, sonar } from './vivo.js';
import { barraReceso } from './receso.js';
import { crearMapa } from './mapa.js';

const pantalla = $('#principal');
const METROS_POR_MINUTO = 75;
const ACTIVOS = ['PENDIENTE_PAGO', 'PAGO_FALLIDO', 'PAGADO', 'ACEPTADO', 'EN_PREPARACION', 'LISTO', 'EN_CAMINO'];
const FRASES = {
    PENDIENTE_PAGO: ['Falta pagar', 'La cafetería lo verá apenas el banco confirme el pago.'],
    PAGO_FALLIDO: ['El banco rechazó el pago', 'No se cobró nada. Puedes intentarlo otra vez.'],
    PAGADO: ['Pago recibido', 'Esperando que la cafetería acepte tu pedido.'],
    ACEPTADO: ['Pedido aceptado', 'Ya casi entra a la cocina.'],
    EN_PREPARACION: ['En la cocina', 'Lo están preparando ahora mismo.'],
    LISTO: ['Está listo', 'Buscando quién te lo lleve.'],
    EN_CAMINO: ['Va en camino', 'Ten tu PIN a mano.'],
    ENTREGADO: ['Buen provecho', 'Tu pedido fue entregado.'],
    RECHAZADO: ['La cafetería no pudo tomarlo', 'El banco te devolverá el dinero.'],
    CANCELADO: ['Pedido cancelado', 'No se cobró nada.'],
};

const guardado = (clave, porDefecto) => {
    try { return JSON.parse(sessionStorage.getItem(clave)) ?? porDefecto; } catch { return porDefecto; }
};
const guardar = (clave, valor) => {
    try { sessionStorage.setItem(clave, JSON.stringify(valor)); } catch { /* modo privado */ }
};

let direcciones = [];
let locales = [];
let mapa = null;
let abierto = null; // id del pedido que se esta mirando
let enPantalla = null; // y sus datos
const eleccion = guardado('eleccion', { direccion: null, timbre: 20 });
const carro = guardado('carro', { local: null, items: {}, cupon: '', notas: '' });
const guardarCarro = () => guardar('carro', carro);

// ----------------------------------------------------- donde y cuando
const direccion = () => direcciones.find((d) => d.id === eleccion.direccion) ?? direcciones[0];

function metros(a, b) {
    const rad = Math.PI / 180;
    const x = Math.sin(((b.lat - a.lat) * rad) / 2) ** 2
        + Math.cos(a.lat * rad) * Math.cos(b.lat * rad) * Math.sin(((b.lng - a.lng) * rad) / 2) ** 2;
    return 2 * 6371000 * Math.asin(Math.sqrt(x));
}

function llegada(local) {
    const d = direccion();
    return d ? local.minutos_cocina + Math.ceil(metros(local, d) / METROS_POR_MINUTO) + 2 : local.minutos_cocina + 5;
}

function fraseReceso(alCambiar) {
    const opcion = (valor, texto, elegido) => h('option', { value: valor, selected: elegido }, texto);
    return h(
        'div',
        { class: 'frase' },
        'Estoy en ',
        h(
            'select',
            {
                'aria-label': 'Dónde lo recibes',
                onchange: async (e) => {
                    if (e.target.value === 'nueva') return nuevaDireccion(alCambiar);
                    eleccion.direccion = Number(e.target.value);
                    guardar('eleccion', eleccion);
                    return alCambiar();
                },
            },
            direcciones.length ? null : opcion('', 'elige un lugar', true),
            direcciones.map((d) => opcion(d.id, d.alias, d.id === direccion()?.id)),
            opcion('nueva', 'otro lugar…', false),
        ),
        ' y el timbre suena ',
        h(
            'select',
            {
                'aria-label': 'Cuándo suena el timbre',
                onchange: (e) => {
                    eleccion.timbre = Number(e.target.value) || null;
                    guardar('eleccion', eleccion);
                    alCambiar();
                },
            },
            [10, 15, 20, 30, 45].map((m) => opcion(m, `en ${m} min`, eleccion.timbre === m)),
            opcion('', 'más tarde', !eleccion.timbre),
        ),
    );
}

function nuevaDireccion(alTerminar) {
    let punto = null;
    const lienzo = h('div', { class: 'mapa', estilo: { height: '240px', margin: '0' } });
    const formulario = h(
        'form',
        { class: 'formulario', novalidate: true },
        h('label', {}, 'Nombre corto', h('input', { name: 'alias', placeholder: 'Edificio 3', maxlength: 40 })),
        h('label', {}, 'Salón o punto exacto', h('input', { name: 'detalle', placeholder: 'Primer piso, 3-104', maxlength: 120 })),
        h('div', { class: 'campo' }, 'Toca el punto en el mapa', lienzo),
        h('button', { class: 'boton', type: 'submit' }, 'Guardar lugar'),
    );
    const caja = dialogo('¿Dónde estás?', formulario);
    const m = L.map(lienzo, { zoomControl: false }).setView([9.0236, -79.5322], 17);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(m);
    m.on('click', ({ latlng }) => {
        punto ??= L.circleMarker(latlng, { radius: 11, color: '#fff', weight: 3, fillColor: '#d3264f', fillOpacity: 1 }).addTo(m);
        punto.setLatLng(latlng);
    });
    alEnviar(formulario, async (datos) => {
        if (!punto) throw new Error('Toca el mapa para marcar dónde estás.');
        const { lat, lng } = punto.getLatLng();
        const { datos: nueva } = await api('POST', '/direcciones', { ...datos, lat, lng });
        direcciones.push(nueva);
        eleccion.direccion = nueva.id;
        guardar('eleccion', eleccion);
        caja.close();
    });
    caja.addEventListener('close', () => { m.remove(); alTerminar(); });
}

// -------------------------------------------------------- cafeterias
async function verLocales() {
    limpiar();
    poner(pantalla, cargando());
    await hacer(null, async () => {
        locales = (await api('GET', '/restaurantes')).datos;
        pintarLocales();
    });
}

function pintarLocales() {
    poner(
        pantalla,
        h('h1', { class: 'frase' }, fraseReceso(pintarLocales)),
        h('div', { class: 'locales' }, locales.map((l) => {
            const minutos = llegada(l);
            const sobran = eleccion.timbre ? eleccion.timbre - minutos : null;
            return h(
                l.abierto ? 'a' : 'div',
                { class: `local ${l.abierto ? '' : 'local--cerrada'}`, href: l.abierto ? `#cafeteria/${l.id}` : null },
                foto(l.imagen),
                h(
                    'span',
                    { class: 'local__texto' },
                    h('strong', {}, l.nombre),
                    h('span', {}, l.descripcion),
                    h(
                        'span',
                        { class: 'local__dato' },
                        !l.abierto && h('span', { class: 'estado' }, 'Cerrada'),
                        l.abierto && h(
                            'span',
                            { class: `estado estado--${sobran === null || sobran >= 4 ? 'verde' : sobran >= 0 ? 'mango' : 'guayaba'}` },
                            icono('clock'),
                            sobran === null ? `Llega en ${minutos} min` : sobran >= 0 ? `Llega ${plural(sobran, 'min', 'min')} antes del timbre` : 'No llega a tiempo',
                        ),
                        l.puntos && h('span', { class: 'local__dato' }, icono('star'), `${l.puntos.toFixed(1)} (${l.opiniones})`),
                    ),
                ),
            );
        })),
    );
}

// --------------------------------------------------------------- menu
async function verMenu(id) {
    limpiar();
    poner(pantalla, cargando());
    const menu = await hacer(null, async () => (await api('GET', `/restaurantes/${id}/menu`)).datos);
    if (!menu) return location.replace('#cafeterias');
    if (carro.local !== menu.id) Object.assign(carro, { local: menu.id, items: {}, cupon: '', notas: '' });
    return pintarMenu(menu);
}

function pintarMenu(menu) {
    const productos = Object.fromEntries(menu.categorias.flatMap((c) => c.productos).map((p) => [p.id, p]));
    Object.keys(carro.items).forEach((id) => { if (!productos[id]?.disponible) delete carro.items[id]; });
    const lateral = h('aside', { class: 'carro', 'aria-label': 'Tu pedido' });
    const flotante = h('button', { class: 'boton ver-carro', type: 'button', onclick: () => abrirCarro() });
    const columnas = h('div', { class: 'comprar' });
    let cupon = null;
    let caja = null;

    const controles = (p) => {
        const numero = h('output', {}, carro.items[p.id] ?? 0);
        const cambiar = (suma) => {
            const nueva = Math.min(20, Math.max(0, (carro.items[p.id] ?? 0) + suma));
            if (nueva) carro.items[p.id] = nueva;
            else delete carro.items[p.id];
            guardarCarro();
            refrescar();
        };
        return h(
            'div',
            { class: 'pasos' },
            h('button', { class: 'boton-icono', type: 'button', 'aria-label': `Quitar ${p.nombre}`, onclick: () => cambiar(-1) }, icono('minus')),
            numero,
            h('button', { class: 'boton-icono', type: 'button', 'aria-label': `Agregar ${p.nombre}`, onclick: () => cambiar(1) }, icono('plus')),
        );
    };
    const boton = (p) => {
        if (!p.disponible) return h('span', { class: 'estado' }, 'Agotado');
        if (carro.items[p.id]) return controles(p);
        return h('button', {
            class: 'boton boton--chico', type: 'button', 'aria-label': `Agregar ${p.nombre}`,
            onclick: () => { carro.items[p.id] = 1; guardarCarro(); refrescar(); },
        }, icono('plus'), 'Agregar');
    };

    const cuenta = () => {
        const subtotal = Object.entries(carro.items).reduce((s, [id, n]) => s + Math.round(productos[id].precio * 100) * n, 0);
        const descuento = cupon ? Math.ceil((subtotal * cupon.porcentaje) / 100) : 0;
        return { subtotal: subtotal / 100, descuento: descuento / 100, envio: 0.75, total: (subtotal - descuento + 75) / 100 };
    };

    const armarCarro = () => {
        const n = cuenta();
        const minutos = llegada(menu);
        const tarde = eleccion.timbre && minutos > eleccion.timbre;
        const pagar = h('button', { class: 'boton boton--ancho boton--grande', type: 'button' }, icono('lock'), `Pagar ${dinero(n.total)}`);
        pagar.addEventListener('click', () => hacer(pagar, async () => {
            if (!direccion()) return nuevaDireccion(() => pintarMenu(menu));
            const { datos } = await api('POST', '/pedidos', {
                restaurante_id: menu.id,
                direccion_id: direccion().id,
                items: Object.entries(carro.items).map(([id, cantidad]) => ({ producto_id: Number(id), cantidad })),
                cupon: cupon?.codigo ?? '',
                notas: carro.notas,
                timbre_minutos: eleccion.timbre,
            });
            Object.assign(carro, { items: {}, cupon: '', notas: '' });
            guardarCarro();
            location.href = datos.pago_url;
            return undefined;
        }));
        const campoCupon = h('input', { value: carro.cupon, placeholder: 'RECESO20', 'aria-label': 'Código del cupón', maxlength: 20 });
        const aplicar = h('button', { class: 'boton boton--borde', type: 'button' }, cupon ? 'Quitar' : 'Aplicar');
        aplicar.addEventListener('click', () => hacer(aplicar, async () => {
            if (cupon) {
                cupon = null;
                carro.cupon = '';
            } else if (campoCupon.value.trim()) {
                cupon = (await api('GET', `/cupones/${encodeURIComponent(campoCupon.value.trim())}`)).datos;
                carro.cupon = cupon.codigo;
                avisar(`Cupón aplicado: ${cupon.porcentaje}% menos`);
            }
            guardarCarro();
            refrescar();
        }));
        return [
            h('h2', {}, 'Tu pedido'),
            h('p', { class: 'apagado' }, `${menu.nombre} a ${direccion()?.alias ?? 'elige un lugar'}`),
            h('ul', {}, Object.keys(carro.items).map((id) => h(
                'li',
                {},
                h('span', {}, productos[id].nombre),
                controles(productos[id]),
                h('span', { class: 'apagado' }, dinero(productos[id].precio * carro.items[id])),
            ))),
            h('label', { class: 'campo' }, 'Nota para la cocina', h('input', {
                value: carro.notas, maxlength: 160, placeholder: 'Sin picante, por favor',
                oninput: (e) => { carro.notas = e.target.value; guardarCarro(); },
            })),
            h('div', { class: 'campo' }, 'Cupón', h('div', { class: 'cupon' }, campoCupon, aplicar)),
            h(
                'div',
                { class: 'cuenta' },
                h('div', {}, h('span', {}, 'Productos'), h('span', {}, dinero(n.subtotal))),
                n.descuento > 0 && h('div', { class: 'ahorro' }, h('span', {}, `Cupón ${cupon.codigo}`), h('span', {}, `− ${dinero(n.descuento)}`)),
                h('div', {}, h('span', {}, 'Entrega'), h('span', {}, dinero(n.envio))),
                h('div', { class: 'total' }, h('span', {}, 'Total'), h('span', {}, dinero(n.total))),
            ),
            tarde && h('p', { class: 'error-campo' }, `Tarda unos ${minutos} min: puede llegar después del timbre.`),
            pagar,
        ];
    };
    const abrirCarro = () => {
        caja = dialogo('Tu pedido', h('div', { class: 'carro' }));
        caja.querySelector('h2').remove();
        caja.addEventListener('close', () => { caja = null; });
        refrescar();
    };

    const lista = h('div');
    function refrescar() {
        const hay = Object.keys(carro.items).length > 0;
        const foco = document.activeElement?.getAttribute('aria-label');
        poner(
            lista,
            h('a', { class: 'volver', href: '#cafeterias' }, icono('chevron-left'), 'Todas las cafeterías'),
            h(
                'div',
                { class: 'portada-local' },
                foto(menu.imagen),
                h('div', {}, h('h1', {}, menu.nombre), h('p', { class: 'apagado' }, menu.descripcion), h(
                    'p',
                    { class: 'local__dato' },
                    icono('map-pin'),
                    menu.ubicacion,
                    icono('clock'),
                    `unos ${llegada(menu)} min hasta ${direccion()?.alias ?? 'tu salón'}`,
                )),
            ),
            menu.categorias.filter((c) => c.productos.length).map((c) => h(
                'section',
                { class: 'seccion-menu' },
                h('h2', {}, c.nombre),
                c.productos.map((p) => h(
                    'article',
                    { class: `producto ${p.disponible ? '' : 'producto--agotado'}` },
                    foto(p.imagen, p.nombre),
                    h('div', {}, h('h3', {}, p.nombre), h('p', {}, p.descripcion), h('p', { class: 'precio' }, dinero(p.precio))),
                    boton(p),
                )),
            )),
        );
        columnas.classList.toggle('comprar--carro', hay);
        if (hay) poner(lateral, armarCarro());
        poner(columnas, lista, hay ? lateral : null);
        if (caja) {
            if (hay) poner($('.carro', caja), armarCarro());
            else caja.close();
        }
        flotante.hidden = !hay;
        const unidades = Object.values(carro.items).reduce((a, b) => a + b, 0);
        poner(flotante, h('span', {}, `Ver pedido (${unidades})`), h('span', {}, dinero(cuenta().total)));
        if (foco) (caja ?? pantalla).querySelector(`[aria-label="${CSS.escape(foco)}"]`)?.focus({ preventScroll: true });
    }
    poner(pantalla, columnas, flotante);
    refrescar();
    if (carro.cupon) {
        api('GET', `/cupones/${carro.cupon}`).then((r) => { cupon = r.datos; refrescar(); }).catch(() => { carro.cupon = ''; });
    }
}

// ------------------------------------------------------ seguir un pedido
function limpiar() {
    mapa?.quitar();
    mapa = null;
    abierto = null;
}

async function verPedido(id, silencioso = false) {
    if (!silencioso) {
        limpiar();
        poner(pantalla, cargando());
    }
    abierto = id;
    const pedido = await hacer(null, async () => (await api('GET', `/pedidos/${id}`)).datos);
    if (abierto !== id) return;
    if (!pedido) {
        location.replace('#pedidos');
        return;
    }
    escuchar(`pedido.${id}`);
    if (!ACTIVOS.includes(pedido.estado)) dejar(`pedido.${id}`);
    pintarPedido(pedido);
}

function pintarPedido(p) {
    enPantalla = p;
    const [titulo, texto] = FRASES[p.estado];
    const conMapa = ['PAGADO', 'ACEPTADO', 'EN_PREPARACION', 'LISTO', 'EN_CAMINO'].includes(p.estado);
    const pagado = !['PENDIENTE_PAGO', 'PAGO_FALLIDO', 'CANCELADO', 'RECHAZADO'].includes(p.estado);
    mapa?.quitar();
    mapa = null;
    const lienzo = conMapa ? h('div', { class: 'mapa', 'aria-label': 'Mapa del campus con el repartidor' }) : null;

    poner(
        pantalla,
        h('a', { class: 'volver', href: '#pedidos' }, icono('chevron-left'), 'Mis pedidos'),
        h(
            'div',
            { class: 'seguir' },
            h(
                'div',
                {},
                h('div', { class: 'seguir__titulo', role: 'status' }, h('h1', {}, titulo), h('p', {}, p.estado === 'EN_CAMINO' ? `${p.repartidor.nombre} va hacia ${p.direccion.alias}. ${texto}` : texto)),
                pagado && barraReceso(p),
                lienzo,
                accionesDe(p),
                p.estado === 'ENTREGADO' && !p.calificado && calificar(p),
            ),
            h(
                'div',
                {},
                pagado && p.estado !== 'ENTREGADO' && h(
                    'section',
                    { class: 'ficha ficha--pin' },
                    h('h2', {}, 'Tu PIN de entrega'),
                    h('p', { class: 'pin', 'aria-label': `PIN ${[...p.pin].join(' ')}` }, [...p.pin].map((n) => h('span', {}, n))),
                    h('p', {}, 'Díselo al repartidor solo cuando tengas la comida en la mano.'),
                ),
                h(
                    'section',
                    { class: 'ficha' },
                    h('h2', {}, `Pedido #${p.id}`),
                    h('ul', { class: 'lista-simple' }, p.detalle.map((d) => h('li', {}, h('span', {}, `${d.cantidad} × ${d.nombre}`), h('span', {}, dinero(d.precio * d.cantidad))))),
                    h(
                        'div',
                        { class: 'cuenta' },
                        p.descuento > 0 && h('div', { class: 'ahorro' }, h('span', {}, `Cupón ${p.cupon}`), h('span', {}, `− ${dinero(p.descuento)}`)),
                        h('div', {}, h('span', {}, 'Entrega'), h('span', {}, dinero(p.envio))),
                        h('div', { class: 'total' }, h('span', {}, 'Total'), h('span', {}, dinero(p.total))),
                    ),
                    h('p', { class: 'apagado' }, `${p.direccion.alias}, ${p.direccion.detalle}`),
                ),
                h(
                    'section',
                    { class: 'ficha' },
                    h('h2', {}, 'Lo que ha pasado'),
                    h('ul', { class: 'lista-simple' }, [...p.historial].reverse().map((x) => h('li', {}, etiqueta(x.a), h('span', {}, hora(x.en))))),
                ),
            ),
        ),
    );
    if (lienzo) {
        mapa = crearMapa(lienzo, p);
        if (p.ubicacion) mapa.mover(p.ubicacion.lat, p.ubicacion.lng);
        else if (p.estado === 'EN_CAMINO') mapa.mover(p.restaurante.lat, p.restaurante.lng);
    }
}

function accionesDe(p) {
    if (!['PENDIENTE_PAGO', 'PAGO_FALLIDO'].includes(p.estado)) return null;
    const pagar = h('button', { class: 'boton boton--grande' }, icono('lock'), p.estado === 'PAGO_FALLIDO' ? 'Intentar de nuevo' : `Pagar ${dinero(p.total)}`);
    pagar.addEventListener('click', () => hacer(pagar, async () => {
        const { datos } = p.pago_url ? { datos: p } : await api('POST', `/pedidos/${p.id}/pago`);
        location.href = datos.pago_url;
    }));
    const cancelar = h('button', { class: 'boton boton--borde boton--grande' }, 'Cancelar pedido');
    cancelar.addEventListener('click', async () => {
        if (!await confirmar('¿Cancelar este pedido?', 'No se te cobrará nada.', 'Sí, cancelar')) return;
        await hacer(cancelar, async () => {
            await api('PATCH', `/pedidos/${p.id}/estado`, { estado: 'CANCELADO' });
            verPedido(p.id, true);
        });
    });
    return h('div', { class: 'acciones', estilo: { 'justify-content': 'flex-start', margin: '0' } }, pagar, cancelar);
}

function calificar(p) {
    const puntos = { puntos_restaurante: 0, puntos_repartidor: 0 };
    const fila = (campo, texto) => {
        const botones = [1, 2, 3, 4, 5].map((n) => h('button', {
            type: 'button', 'aria-pressed': 'false', 'aria-label': plural(n, 'estrella', 'estrellas'),
            onclick: () => {
                puntos[campo] = n;
                botones.forEach((b, i) => b.setAttribute('aria-pressed', i < n));
                enviar.disabled = !puntos.puntos_restaurante || !puntos.puntos_repartidor;
            },
        }, icono('star')));
        return h('fieldset', { class: 'estrellas' }, h('legend', {}, texto), botones);
    };
    const comentario = h('input', { maxlength: 200, placeholder: 'Cuéntanos algo, si quieres', 'aria-label': 'Comentario' });
    const enviar = h('button', { class: 'boton', disabled: true }, 'Enviar calificación');
    enviar.addEventListener('click', () => hacer(enviar, async () => {
        await api('POST', `/pedidos/${p.id}/calificacion`, { ...puntos, comentario: comentario.value });
        avisar('Gracias por calificar');
        verPedido(p.id, true);
    }));
    return h(
        'section',
        { class: 'ficha', estilo: { 'margin-top': '18px' } },
        h('h2', {}, '¿Qué tal estuvo?'),
        h('div', { class: 'fila-campos', estilo: { margin: '14px 0' } }, fila('puntos_restaurante', p.restaurante.nombre), fila('puntos_repartidor', p.repartidor.nombre)),
        comentario,
        h('div', { class: 'acciones' }, enviar),
    );
}

// -------------------------------------------------------- mis pedidos
async function verPedidos() {
    limpiar();
    poner(pantalla, cargando());
    const lista = await hacer(null, async () => (await api('GET', '/pedidos?por_pagina=30')).datos) ?? [];
    marcarActivos(lista);
    poner(
        pantalla,
        h('div', { class: 'cabeza' }, h('h1', {}, 'Mis pedidos')),
        lista.length
            ? lista.map((p) => h(
                'a',
                { class: 'fila-pedido', href: `#pedido/${p.id}` },
                foto(p.detalle[0]?.imagen),
                h('span', {}, h('h3', {}, p.restaurante.nombre), h('span', { class: 'apagado' }, p.detalle.map((d) => `${d.cantidad} × ${d.nombre}`).join(', '))),
                h('span', {}, etiqueta(p.estado), h('span', { class: 'apagado' }, dinero(p.total))),
            ))
            : vacio('shopping-bag', 'Todavía no has pedido nada', 'Elige una cafetería y te lo llevamos al salón.', h('a', { class: 'boton', href: '#cafeterias' }, 'Ver cafeterías')),
    );
}

function marcarActivos(lista) {
    const activos = lista.filter((p) => ACTIVOS.includes(p.estado));
    contador('pedidos', activos.length);
    activos.forEach((p) => escuchar(`pedido.${p.id}`));
}

// -------------------------------------------------------------- inicio
await prepararPanel('cliente');
pestanas([['cafeterias cafeteria', 'Cafeterías'], ['pedidos pedido', 'Mis pedidos']]);
direcciones = (await api('GET', '/direcciones')).datos;
if (!direcciones.some((d) => d.id === eleccion.direccion)) eleccion.direccion = direcciones[0]?.id ?? null;
const contarActivos = () => api('GET', '/pedidos?estado=activos').then((r) => marcarActivos(r.datos)).catch(() => {});
contarActivos();

conectar(({ tipo, datos }) => {
    if (tipo === 'UbicacionRepartidor') {
        if (datos.pedido_id === abierto) mapa?.mover(datos.lat, datos.lng);
        return;
    }
    if (tipo === 'EstadoPedidoActualizado') {
        sonar();
        contarActivos();
        if (datos.pedido_id !== abierto) avisar(`Pedido #${datos.pedido_id}: ${FRASES[datos.estado][0]}`);
    }
    if (abierto) verPedido(abierto, true);
    else if (location.hash === '#pedidos') verPedidos();
});
secciones({ cafeterias: verLocales, cafeteria: verMenu, pedido: (id) => verPedido(id), pedidos: verPedidos }, 'cafeterias');

// Los minutos del receso avanzan aunque no llegue ningun aviso. Solo se cambia
// la barra: redibujar todo borraria una calificacion a medio llenar.
setInterval(() => {
    if (abierto && enPantalla?.id === abierto) $('.receso')?.replaceWith(barraReceso(enPantalla));
}, 20000);
