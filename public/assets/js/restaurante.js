/* Panel de la cafeteria: cocina en vivo y menu. */
import {
    $, alEnviar, api, avisar, cargando, confirmar, contador, dialogo, dinero, etiqueta, etiquetaTimbre, foto, h, hacer,
    icono, pestanas, plural, poner, prepararPanel, secciones, vacio,
} from './nucleo.js';
import { conectar, escuchar, sonar } from './vivo.js';

const pantalla = $('#principal');
const usuario = await prepararPanel('restaurante');
const local = usuario.restaurante;
let pedidos = [];
let vista = '';
const nuevos = new Set();

// -------------------------------------------------------------- cocina
const PASO = {
    PAGADO: ['ACEPTADO', 'Aceptar', 'check'],
    ACEPTADO: ['EN_PREPARACION', 'Empezar a cocinar', 'flame'],
    EN_PREPARACION: ['LISTO', 'Marcar listo', 'package-check'],
};

/** Primero el que tiene el timbre mas cerca; sin timbre, por orden de llegada. */
const porTimbre = (a, b) => (a.timbre_en ? Date.parse(a.timbre_en) : Infinity) - (b.timbre_en ? Date.parse(b.timbre_en) : Infinity) || a.id - b.id;

async function cargar() {
    pedidos = (await api('GET', '/pedidos?estado=activos&por_pagina=50')).datos;
    contador('cocina', pedidos.filter((p) => p.estado === 'PAGADO').length);
    if (vista === 'cocina') pintarCocina();
}

function mover(boton, pedido, estado) {
    return hacer(boton, async () => {
        await api('PATCH', `/pedidos/${pedido.id}/estado`, { estado });
        nuevos.delete(pedido.id);
        await cargar();
    });
}

function comanda(p) {
    const paso = PASO[p.estado];
    const avanzar = paso && h('button', { class: `boton ${p.estado === 'EN_PREPARACION' ? 'boton--verde' : ''}` }, icono(paso[2]), paso[1]);
    avanzar?.addEventListener('click', () => mover(avanzar, p, paso[0]));
    const rechazar = p.estado === 'PAGADO' && h('button', { class: 'boton boton--borde', 'aria-label': `Rechazar pedido ${p.id}` }, 'Rechazar');
    if (rechazar) {
        rechazar.addEventListener('click', async () => {
            if (await confirmar(`¿Rechazar el pedido #${p.id}?`, 'Al cliente se le devuelve el dinero.', 'Sí, rechazar')) mover(rechazar, p, 'RECHAZADO');
        });
    }
    return h(
        'article',
        { class: `comanda ${nuevos.has(p.id) ? 'comanda--nueva' : ''}` },
        h('div', { class: 'comanda__cabeza' }, h('div', {}, h('strong', {}, `#${p.id}`), h('small', {}, `${p.cliente.nombre}, ${p.direccion.alias}`)), etiquetaTimbre(p.timbre_en)),
        h('ul', {}, p.detalle.map((d) => h('li', {}, h('b', {}, `${d.cantidad} ×`), d.nombre))),
        p.notas && h('p', { class: 'comanda__nota' }, icono('circle-alert'), p.notas),
        paso ? h('div', { class: 'comanda__acciones' }, avanzar, rechazar) : h(
            'p',
            { class: 'apagado' },
            etiqueta(p.estado),
            p.repartidor ? ` Lo lleva ${p.repartidor.nombre}` : ' Esperando repartidor',
        ),
    );
}

function pintarCocina() {
    const columna = (titulo, estados, nada) => {
        const suyos = pedidos.filter((p) => estados.includes(p.estado)).sort(porTimbre);
        return h('section', { class: 'columna' }, h('h2', {}, titulo, h('span', {}, suyos.length)), suyos.length ? suyos.map(comanda) : h('p', { class: 'apagado' }, nada));
    };
    const abierta = h('input', { type: 'checkbox', checked: local.abierto });
    abierta.addEventListener('change', () => hacer(abierta, async () => {
        local.abierto = (await api('PUT', `/restaurantes/${local.id}`, { abierto: abierta.checked })).datos.abierto;
        avisar(local.abierto ? 'Ya reciben pedidos' : 'Dejaron de recibir pedidos');
        pintarCocina();
    }));
    poner(
        pantalla,
        h('div', { class: 'cabeza' }, h('h1', {}, local.nombre), h('label', { class: 'interruptor' }, abierta, local.abierto ? 'Abierta' : 'Cerrada')),
        h(
            'div',
            { class: 'cocina' },
            columna('Nuevos', ['PAGADO'], 'Aquí aparecen solos los pedidos pagados.'),
            columna('En la cocina', ['ACEPTADO', 'EN_PREPARACION'], 'Nada en la cocina por ahora.'),
            columna('Por entregar', ['LISTO', 'EN_CAMINO'], 'Cuando marques uno listo, pasa aquí.'),
        ),
    );
}

async function verCocina() {
    vista = 'cocina';
    poner(pantalla, cargando());
    await hacer(null, cargar);
}

// ---------------------------------------------------------------- menu
async function verMenu() {
    vista = 'menu';
    poner(pantalla, cargando());
    const menu = await hacer(null, async () => (await api('GET', `/restaurantes/${local.id}/menu`)).datos);
    if (!menu || vista !== 'menu') return;
    const total = menu.categorias.reduce((s, c) => s + c.productos.length, 0);
    poner(
        pantalla,
        h(
            'div',
            { class: 'cabeza' },
            h('div', {}, h('h1', {}, 'Menú y precios'), h('p', { class: 'apagado' }, `${plural(total, 'producto', 'productos')} en ${plural(menu.categorias.length, 'sección', 'secciones')}`)),
            h(
                'div',
                { class: 'filtros' },
                h('button', { class: 'boton boton--borde', onclick: nuevaSeccion }, 'Nueva sección'),
                h('button', { class: 'boton', disabled: !menu.categorias.length, onclick: () => editar(menu.categorias) }, icono('plus'), 'Nuevo producto'),
            ),
        ),
        menu.categorias.map((c) => h(
            'section',
            { class: 'seccion-menu' },
            h('h2', {}, c.nombre),
            c.productos.length ? c.productos.map((p) => filaProducto(menu.categorias, c, p)) : h('p', { class: 'apagado' }, 'Sin productos todavía.'),
        )),
    );
}

function filaProducto(categorias, categoria, p) {
    const hay = h('input', { type: 'checkbox', checked: p.disponible });
    hay.addEventListener('change', () => hacer(hay, async () => {
        await api('PUT', `/productos/${p.id}`, { disponible: hay.checked });
        avisar(`${p.nombre}: ${hay.checked ? 'disponible' : 'agotado'}`);
    }));
    const quitar = h('button', { class: 'boton-icono', 'aria-label': `Quitar ${p.nombre}`, title: 'Quitar del menú' }, icono('trash-2'));
    quitar.addEventListener('click', async () => {
        if (!await confirmar(`¿Quitar ${p.nombre}?`, 'Deja de verse en el menú. Los pedidos viejos no cambian.', 'Sí, quitar')) return;
        await hacer(quitar, async () => { await api('DELETE', `/productos/${p.id}`); verMenu(); });
    });
    return h(
        'article',
        { class: 'producto' },
        foto(p.imagen, p.nombre),
        h('div', {}, h('h3', {}, p.nombre), h('p', {}, p.descripcion), h('p', { class: 'precio' }, dinero(p.precio))),
        h(
            'div',
            { class: 'filtros' },
            h('label', { class: 'interruptor' }, hay, 'Hay'),
            h('button', { class: 'boton-icono', 'aria-label': `Editar ${p.nombre}`, title: 'Editar', onclick: () => editar(categorias, categoria, p) }, icono('pencil')),
            quitar,
        ),
    );
}

function editar(categorias, categoria, p) {
    const formulario = h(
        'form',
        { class: 'formulario', novalidate: true },
        h('label', {}, 'Nombre', h('input', { name: 'nombre', value: p?.nombre ?? '', maxlength: 80 })),
        h('label', {}, 'Descripción', h('input', { name: 'descripcion', value: p?.descripcion ?? '', maxlength: 160 })),
        h(
            'div',
            { class: 'fila-campos' },
            h('label', {}, 'Precio en balboas', h('input', { name: 'precio', type: 'number', step: '0.05', min: '0.05', inputmode: 'decimal', value: p?.precio.toFixed(2) ?? '' })),
            h('label', {}, 'Sección', h('select', { name: 'categoria_id' }, categorias.map((c) => h('option', { value: c.id, selected: c.id === categoria?.id }, c.nombre)))),
        ),
        h('button', { class: 'boton', type: 'submit' }, p ? 'Guardar cambios' : 'Agregar al menú'),
    );
    const caja = dialogo(p ? `Editar ${p.nombre}` : 'Nuevo producto', formulario);
    alEnviar(formulario, async (datos) => {
        await (p ? api('PUT', `/productos/${p.id}`, { ...datos, disponible: p.disponible }) : api('POST', '/productos', datos));
        caja.close();
        avisar(p ? 'Cambios guardados' : 'Producto agregado');
        verMenu();
    });
}

function nuevaSeccion() {
    const formulario = h('form', { class: 'formulario', novalidate: true }, h('label', {}, 'Nombre', h('input', { name: 'nombre', placeholder: 'Postres', maxlength: 60 })), h('button', { class: 'boton', type: 'submit' }, 'Crear sección'));
    const caja = dialogo('Nueva sección del menú', formulario);
    alEnviar(formulario, async (datos) => {
        await api('POST', '/categorias', datos);
        caja.close();
        verMenu();
    });
}

// -------------------------------------------------------------- inicio
if (!local) {
    poner(pantalla, vacio('store', 'Todavía no tienes una cafetería', 'Pide al administrador que te asigne una.'));
} else {
    pestanas([['cocina', 'Cocina'], ['menu', 'Menú']]);
    escuchar(`restaurante.${local.id}`);
    conectar(({ tipo, datos }) => {
        if (tipo === 'NuevoPedido') {
            nuevos.add(datos.pedido_id);
            sonar();
            avisar(`Entró el pedido #${datos.pedido_id}`);
        }
        cargar().catch(() => {});
    });
    secciones({ cocina: verCocina, menu: verMenu }, 'cocina');
    setInterval(() => { if (vista === 'cocina' && !document.querySelector('dialog')) pintarCocina(); }, 30000);
}
