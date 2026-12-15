/* Panel del administrador: numeros en vivo, pedidos, cuentas, cafeterias y bitacora. */
import {
    $, alEnviar, api, avisar, cargando, confirmar, dialogo, dinero, ESTADOS, etiqueta, h, hacer, hora, icono, paginas,
    pestanas, plural, poner, prepararPanel, secciones, sesion, vacio,
} from './nucleo.js';
import { conectar, escuchar } from './vivo.js';

const pantalla = $('#principal');
let vista = '';
const ROLES = { cliente: 'Estudiante', restaurante: 'Cafetería', repartidor: 'Repartidor', admin: 'Administración' };

async function abrir(nombre, trabajo) {
    vista = nombre;
    poner(pantalla, cargando());
    await hacer(null, trabajo);
}
const tabla = (columnas, filas) => h(
    'div',
    { class: 'tabla' },
    h('table', {}, h('thead', {}, h('tr', {}, columnas.map((c) => h('th', { class: c.startsWith('>') ? 'num' : null }, c.replace('>', ''))))), h('tbody', {}, filas)),
);

// -------------------------------------------------------------- en vivo
const verVivo = () => abrir('vivo', pintarVivo);
async function pintarVivo() {
    const [{ datos: n }, { datos: ultimos }] = await Promise.all([api('GET', '/indicadores'), api('GET', '/pedidos?por_pagina=8')]);
    if (vista !== 'vivo') return;
    const mayor = Math.max(1, ...Object.values(n.por_estado));
    const clase = { PENDIENTE_PAGO: 'espera', PAGO_FALLIDO: 'mal', RECHAZADO: 'mal', CANCELADO: 'mal' };
    poner(
        pantalla,
        h(
            'div',
            { class: 'hoy' },
            h(
                'section',
                {},
                h('h1', {}, 'Ventas de hoy'),
                h('p', { class: 'hoy__ventas' }, dinero(n.ventas_hoy)),
                h(
                    'p',
                    { class: 'hoy__frase' },
                    h('b', {}, plural(n.pedidos_hoy, 'pedido', 'pedidos')),
                    ', ',
                    h('b', {}, n.activos),
                    ' en curso ahora mismo. ',
                    n.minutos_entrega !== null && ['Cada entrega toma ', h('b', {}, `${n.minutos_entrega} min`), ' desde el pago. '],
                    n.con_timbre > 0 && [h('b', {}, `${n.antes_del_timbre} de ${n.con_timbre}`), ' llegaron antes del timbre.'],
                ),
                h('div', { estilo: { 'margin-top': '28px' } }, h('h2', { estilo: { 'margin-bottom': '12px' } }, 'Últimos pedidos'), tablaPedidos(ultimos)),
            ),
            h(
                'section',
                {},
                h('h2', {}, 'En qué van los de hoy'),
                h('ul', { class: 'embudo' }, Object.keys(ESTADOS).filter((e) => n.por_estado[e]).map((e) => h(
                    'li',
                    { class: clase[e] },
                    h('span', {}, ESTADOS[e][0]),
                    h('i', { estilo: { '--parte': n.por_estado[e] / mayor } }),
                    h('b', {}, n.por_estado[e]),
                ))),
                h('h2', { estilo: { 'margin-top': '36px' } }, 'Por cafetería'),
                h('ul', { class: 'lista-simple' }, n.por_restaurante.map((r) => h('li', {}, h('span', {}, r.nombre), h('span', {}, `${r.pedidos} por ${dinero(r.ventas)}`)))),
                h('h2', { estilo: { 'margin-top': '36px' } }, 'Lo más pedido en la semana'),
                h('ul', { class: 'lista-simple' }, n.mas_pedidos.map((p) => h('li', {}, h('span', {}, p.nombre), h('span', {}, p.cantidad)))),
            ),
        ),
    );
}

// -------------------------------------------------------------- pedidos
const tablaPedidos = (lista) => tabla(['Pedido', 'Cafetería', 'Cliente', 'Estado', '>Total'], lista.map((p) => h(
    'tr',
    {},
    h('td', {}, h('button', { class: 'enlace', onclick: () => detalle(p.id) }, `#${p.id}`), h('small', {}, hora(p.creado_en))),
    h('td', {}, p.restaurante.nombre),
    h('td', {}, p.cliente.nombre, h('small', {}, p.direccion.alias)),
    h('td', {}, etiqueta(p.estado)),
    h('td', { class: 'num' }, dinero(p.total)),
)));

let filtroPedidos = { estado: '', pagina: 1 };
const verPedidos = () => abrir('pedidos', pintarPedidos);
async function pintarPedidos() {
    const { datos, paginacion } = await api('GET', `/pedidos?${new URLSearchParams({ ...filtroPedidos, por_pagina: 15 })}`);
    if (vista !== 'pedidos') return;
    const ir = (cambio) => { filtroPedidos = { ...filtroPedidos, ...cambio }; hacer(null, pintarPedidos); };
    poner(
        pantalla,
        h(
            'div',
            { class: 'cabeza' },
            h('h1', {}, 'Todos los pedidos'),
            h('select', { 'aria-label': 'Filtrar por estado', estilo: { width: 'auto' }, onchange: (e) => ir({ estado: e.target.value, pagina: 1 }) }, h('option', { value: '' }, 'Todos los estados'), Object.entries(ESTADOS).map(([e, [t]]) => h('option', { value: e, selected: e === filtroPedidos.estado }, t))),
        ),
        datos.length ? tablaPedidos(datos) : vacio('receipt-text', 'No hay pedidos así', 'Prueba con otro estado.'),
        paginas(paginacion, (pagina) => ir({ pagina })),
    );
}

async function detalle(id) {
    const p = await hacer(null, async () => (await api('GET', `/pedidos/${id}`)).datos);
    if (!p) return;
    const cerrar = p.estado === 'EN_CAMINO' && h('button', { class: 'boton boton--verde' }, 'Cerrar entrega sin PIN');
    const caja = dialogo(
        `Pedido #${p.id}`,
        h('p', { class: 'apagado' }, `${p.restaurante.nombre} para ${p.cliente.nombre}, en ${p.direccion.alias}. Pago ${p.pago?.estado ?? 'sin registro'} (${p.pago?.referencia ?? ''}).`),
        h('ul', { class: 'lista-simple' }, p.historial.map((x) => h('li', {}, h('span', {}, etiqueta(x.a), ` ${x.quien}`), h('span', {}, hora(x.en))))),
        h('div', { class: 'acciones' }, cerrar, h('button', { class: 'boton boton--borde', onclick: () => caja.close() }, 'Cerrar')),
    );
    if (cerrar) {
        cerrar.addEventListener('click', () => hacer(cerrar, async () => {
            await api('PATCH', `/pedidos/${id}/estado`, { estado: 'ENTREGADO' });
            caja.close();
            refrescar();
        }));
    }
}

// ------------------------------------------------------------- usuarios
let filtroUsuarios = { rol: '', buscar: '', pagina: 1 };
const verUsuarios = () => abrir('usuarios', pintarUsuarios);
async function pintarUsuarios() {
    const { datos, paginacion } = await api('GET', `/usuarios?${new URLSearchParams({ ...filtroUsuarios, por_pagina: 12 })}`);
    if (vista !== 'usuarios') return;
    const ir = (cambio) => { filtroUsuarios = { ...filtroUsuarios, ...cambio }; return hacer(null, pintarUsuarios); };
    const buscar = h('input', { type: 'search', placeholder: 'Nombre o correo', 'aria-label': 'Buscar usuarios', value: filtroUsuarios.buscar });
    let espera;
    buscar.addEventListener('input', () => {
        clearTimeout(espera);
        espera = setTimeout(async () => { await ir({ buscar: buscar.value, pagina: 1 }); const nuevo = $('input[type=search]'); nuevo?.focus(); nuevo?.setSelectionRange(99, 99); }, 350);
    });
    poner(
        pantalla,
        h('div', { class: 'cabeza' }, h('h1', {}, 'Usuarios'), h(
            'div',
            { class: 'filtros' },
            buscar,
            h('select', { 'aria-label': 'Filtrar por rol', onchange: (e) => ir({ rol: e.target.value, pagina: 1 }) }, h('option', { value: '' }, 'Todos los roles'), Object.entries(ROLES).map(([v, t]) => h('option', { value: v, selected: v === filtroUsuarios.rol }, t))),
            h('button', { class: 'boton', onclick: () => editarUsuario() }, icono('plus'), 'Nuevo usuario'),
        )),
        datos.length ? tabla(['Nombre', 'Correo', 'Rol', 'Teléfono', '>'], datos.map((u) => h(
            'tr',
            { class: u.activo ? null : 'inactivo' },
            h('td', {}, u.nombre, !u.activo && h('small', {}, 'Desactivado')),
            h('td', {}, u.correo),
            h('td', {}, ROLES[u.rol]),
            h('td', {}, u.telefono ?? ''),
            h('td', { class: 'num' }, acciones(u.nombre, () => editarUsuario(u), u.activo && u.id !== sesion.usuario.id && (() => api('DELETE', `/usuarios/${u.id}`)), 'desactivar', pintarUsuarios)),
        ))) : vacio('users', 'Nadie con esos datos', 'Prueba con otro nombre o rol.'),
        paginas(paginacion, (pagina) => ir({ pagina })),
    );
}

function acciones(nombre, editar, borrar, verbo, despues) {
    const quitar = borrar && h('button', { class: 'boton-icono', 'aria-label': `${verbo} ${nombre}`, title: 'Desactivar' }, icono('trash-2'));
    if (quitar) {
        quitar.addEventListener('click', async () => {
            if (!await confirmar(`¿Desactivar ${nombre}?`, 'Pierde el acceso al instante. Sus pedidos se conservan.', 'Sí, desactivar')) return;
            await hacer(quitar, async () => { await borrar(); avisar(`${nombre}: desactivado`); await despues(); });
        });
    }
    return [h('button', { class: 'boton-icono', 'aria-label': `Editar ${nombre}`, title: 'Editar', onclick: editar }, icono('pencil')), quitar];
}

function editarUsuario(u) {
    const formulario = h(
        'form',
        { class: 'formulario', novalidate: true },
        h('label', {}, 'Nombre completo', h('input', { name: 'nombre', value: u?.nombre ?? '' })),
        h('label', {}, 'Correo', h('input', { name: 'correo', type: 'email', value: u?.correo ?? '' })),
        h(
            'div',
            { class: 'fila-campos' },
            h('label', {}, 'Rol', h('select', { name: 'rol' }, Object.entries(ROLES).map(([v, t]) => h('option', { value: v, selected: v === u?.rol }, t)))),
            h('label', {}, 'Teléfono', h('input', { name: 'telefono', value: u?.telefono ?? '', placeholder: '6123-4567' })),
        ),
        h('label', {}, u ? 'Contraseña nueva' : 'Contraseña', h('input', { name: 'clave', type: 'password', autocomplete: 'new-password' }), u && h('small', {}, 'Déjala vacía para no cambiarla.')),
        u && h('label', { class: 'interruptor' }, h('input', { name: 'activo', type: 'checkbox', checked: u.activo }), 'Cuenta activa'),
        h('button', { class: 'boton', type: 'submit' }, u ? 'Guardar cambios' : 'Crear usuario'),
    );
    const caja = dialogo(u ? `Editar a ${u.nombre}` : 'Nuevo usuario', formulario);
    alEnviar(formulario, async (datos) => {
        const listos = { ...datos, activo: u ? 'activo' in datos : true };
        await (u ? api('PUT', `/usuarios/${u.id}`, listos) : api('POST', '/usuarios', listos));
        caja.close();
        avisar(u ? 'Cambios guardados' : 'Usuario creado');
        pintarUsuarios();
    });
}

// ----------------------------------------------------------- cafeterias
const verLocales = () => abrir('cafeterias', pintarLocales);
async function pintarLocales() {
    const { datos } = await api('GET', '/restaurantes?por_pagina=50');
    if (vista !== 'cafeterias') return;
    poner(
        pantalla,
        h('div', { class: 'cabeza' }, h('h1', {}, 'Cafeterías'), h('button', { class: 'boton', onclick: () => editarLocal() }, icono('plus'), 'Nueva cafetería')),
        tabla(['Nombre', 'Dónde queda', '>Cocina', 'Estado', '>'], datos.map((l) => h(
            'tr',
            {},
            h('td', {}, l.nombre, h('small', {}, l.descripcion)),
            h('td', {}, l.ubicacion),
            h('td', { class: 'num' }, `${l.minutos_cocina} min`),
            h('td', {}, h('span', { class: `estado ${l.abierto ? 'estado--verde' : ''}` }, l.abierto ? 'Abierta' : 'Cerrada')),
            h('td', { class: 'num' }, acciones(l.nombre, () => editarLocal(l), () => api('DELETE', `/restaurantes/${l.id}`), 'desactivar', pintarLocales)),
        ))),
    );
}

async function editarLocal(l) {
    const duenos = (await hacer(null, () => api('GET', '/usuarios?rol=restaurante&por_pagina=50')))?.datos.filter((u) => u.activo) ?? [];
    const campo = (nombre, texto, mas = {}) => h('label', {}, texto, h('input', { name: nombre, value: l?.[nombre] ?? '', ...mas }));
    const formulario = h(
        'form',
        { class: 'formulario', novalidate: true },
        campo('nombre', 'Nombre', { maxlength: 80 }),
        campo('descripcion', 'Descripción', { maxlength: 160 }),
        campo('ubicacion', 'Dónde queda', { maxlength: 100, placeholder: 'Edificio 3, planta baja' }),
        h('div', { class: 'fila-campos' }, campo('lat', 'Latitud', { value: l?.lat ?? 9.0238, inputmode: 'decimal' }), campo('lng', 'Longitud', { value: l?.lng ?? -79.5318, inputmode: 'decimal' })),
        h(
            'div',
            { class: 'fila-campos' },
            campo('minutos_cocina', 'Minutos de cocina', { type: 'number', min: 1, max: 60, value: l?.minutos_cocina ?? 8 }),
            h('label', {}, 'Quién la administra', h('select', { name: 'dueno_id' }, duenos.map((u) => h('option', { value: u.id, selected: u.id === l?.dueno_id }, u.nombre)))),
        ),
        h('button', { class: 'boton', type: 'submit' }, l ? 'Guardar cambios' : 'Crear cafetería'),
    );
    const caja = dialogo(l ? `Editar ${l.nombre}` : 'Nueva cafetería', formulario);
    alEnviar(formulario, async (datos) => {
        await (l ? api('PUT', `/restaurantes/${l.id}`, { ...datos, abierto: l.abierto, activo: true }) : api('POST', '/restaurantes', datos));
        caja.close();
        avisar(l ? 'Cambios guardados' : 'Cafetería creada');
        pintarLocales();
    });
}

// ------------------------------------------------------------- webhooks
const RESULTADO = {
    procesado: ['Procesado', 'verde'], duplicado: ['Repetido, no se cobró otra vez', 'mango'],
    firma_invalida: ['Firma falsa, rechazado', 'guayaba'], ignorado: ['Ignorado', ''], error: ['Datos incorrectos', 'guayaba'],
};
let filtroWebhooks = { resultado: '', pagina: 1 };
let ultimoVisto = 0;
const verWebhooks = () => abrir('webhooks', pintarWebhooks);
async function pintarWebhooks() {
    const { datos, paginacion } = await api('GET', `/webhook-eventos?${new URLSearchParams({ ...filtroWebhooks, por_pagina: 12 })}`);
    if (vista !== 'webhooks') return;
    const ir = (cambio) => { filtroWebhooks = { ...filtroWebhooks, ...cambio }; hacer(null, pintarWebhooks); };
    const antes = ultimoVisto;
    ultimoVisto = Math.max(ultimoVisto, ...datos.map((w) => w.id));
    poner(
        pantalla,
        h(
            'div',
            { class: 'cabeza' },
            h('div', {}, h('h1', {}, 'Avisos del banco'), h('p', { class: 'apagado' }, 'Todo lo que llega a /webhooks/pagos queda anotado, también lo que se rechaza.')),
            h(
                'div',
                { class: 'filtros' },
                h('select', { 'aria-label': 'Filtrar por resultado', onchange: (e) => ir({ resultado: e.target.value, pagina: 1 }) }, h('option', { value: '' }, 'Todos'), Object.entries(RESULTADO).map(([v, [t]]) => h('option', { value: v, selected: v === filtroWebhooks.resultado }, t))),
                h('a', { class: 'boton boton--borde', href: '/banco/consola', target: '_blank', rel: 'noopener' }, 'Abrir la consola del banco'),
            ),
        ),
        datos.length ? tabla(['Hora', 'Evento', 'Pedido', 'Resultado', '>Respuesta', '>'], datos.map((w) => {
            const [texto, tono] = RESULTADO[w.resultado];
            return h(
                'tr',
                { class: antes && w.id > antes ? 'fila-nueva' : null },
                h('td', {}, hora(w.recibido_en)),
                h('td', {}, w.tipo || 'sin tipo', h('small', {}, h('code', {}, w.evento_id ?? 'sin número'))),
                h('td', {}, w.pedido_id ? `#${w.pedido_id}` : ''),
                h('td', {}, h('span', { class: `estado ${tono && `estado--${tono}`}` }, icono(w.firma_valida ? 'shield-check' : 'circle-alert'), texto)),
                h('td', { class: 'num' }, w.codigo_http),
                h('td', { class: 'num' }, h('button', { class: 'boton-icono', 'aria-label': 'Ver el mensaje', title: 'Ver el mensaje', onclick: () => dialogo('Mensaje recibido', h('p', { class: 'apagado' }, `Desde ${w.ip}`), h('code', { estilo: { 'overflow-wrap': 'anywhere' } }, w.cuerpo)) }, icono('eye'))),
            );
        })) : vacio('webhook', 'Sin avisos', 'Cuando el banco mande uno, aparece aquí al momento.'),
        paginas(paginacion, (pagina) => ir({ pagina })),
    );
}

// -------------------------------------------------------------- inicio
const PINTAR = { vivo: pintarVivo, pedidos: pintarPedidos, webhooks: pintarWebhooks };
let pendiente = null;
function refrescar() {
    // Varios avisos seguidos se juntan en una sola recarga
    clearTimeout(pendiente);
    pendiente = setTimeout(() => PINTAR[vista]?.().catch(() => {}), 250);
}
await prepararPanel('admin');
pestanas([['vivo', 'En vivo'], ['pedidos', 'Pedidos'], ['usuarios', 'Usuarios'], ['cafeterias', 'Cafeterías'], ['webhooks', 'Avisos del banco']]);
escuchar('admin');
conectar(refrescar);
secciones({ vivo: verVivo, pedidos: verPedidos, usuarios: verUsuarios, cafeterias: verLocales, webhooks: verWebhooks }, 'vivo');
