/* Panel del repartidor, pensado para el telefono. */
import {
    $, api, avisar, cargando, contador, dinero, etiquetaTimbre, h, hacer, hora, icono, pestanas, poner,
    prepararPanel, secciones, vacio,
} from './nucleo.js';
import { conectar, escuchar, sonar } from './vivo.js';
import { camino, crearMapa } from './mapa.js';

const pantalla = $('#principal');
const PASOS_SIMULADOS = 14;
let vista = '';
let mapa = null;
let viaje = null; // pedido que lleva
let reloj = null;
let gps = null;

function pararUbicacion() {
    clearInterval(reloj);
    if (gps !== null) navigator.geolocation.clearWatch(gps);
    reloj = null;
    gps = null;
}

function limpiar() {
    mapa?.quitar();
    mapa = null;
}

// -------------------------------------------------------------- trabajo
async function verTrabajo(silencioso = false) {
    vista = 'trabajo';
    if (!silencioso) {
        limpiar();
        poner(pantalla, cargando());
    }
    await hacer(null, async () => {
        const [llevo] = (await api('GET', '/pedidos?estado=EN_CAMINO&por_pagina=1')).datos;
        if (vista !== 'trabajo') return;
        if (llevo) {
            viaje = llevo;
            contador('trabajo', 0);
            pintarViaje();
            return;
        }
        viaje = null;
        pararUbicacion();
        const disponibles = (await api('GET', '/pedidos/disponibles')).datos;
        contador('trabajo', disponibles.length);
        if (vista === 'trabajo') pintarDisponibles(disponibles);
    });
}

const tramo = (dibujo, clase, titulo, texto) => h('div', { class: `tramo ${clase}` }, icono(dibujo), h('strong', {}, titulo), h('span', {}, texto));

function pintarDisponibles(lista) {
    limpiar();
    poner(
        pantalla,
        h('div', { class: 'cabeza' }, h('h1', {}, 'Listos para llevar')),
        lista.length ? lista.map((p) => {
            const tomar = h('button', { class: 'boton boton--grande' }, icono('bike'), 'Llevar este pedido');
            tomar.addEventListener('click', async () => {
                const tomado = await hacer(tomar, async () => (await api('POST', `/pedidos/${p.id}/tomar`)).datos);
                if (tomado) avisar('Es tuyo. Recógelo en la cafetería');
                verTrabajo(true);
            });
            return h(
                'article',
                { class: 'viaje' },
                h('div', { class: 'comanda__cabeza' }, h('strong', {}, `#${p.id}, a ${p.metros} m`), etiquetaTimbre(p.timbre_en)),
                tramo('chef-hat', '', p.restaurante.nombre, p.restaurante.ubicacion),
                tramo('map-pin', 'tramo--destino', p.direccion.alias, p.direccion.detalle),
                tomar,
            );
        }) : vacio('bike', 'Nada por llevar ahora', 'Cuando una cafetería marque un pedido como listo, aparece aquí y suena un aviso.'),
    );
}

function pintarViaje() {
    const p = viaje;
    limpiar();
    const lienzo = h('div', { class: 'mapa', estilo: { 'margin-top': '0' } });
    const estadoGps = h('p', { class: 'apagado' }, 'El cliente te verá en el mapa cuando compartas tu ubicación.');
    const simular = h('button', { class: 'boton' }, icono('route'), 'Simular recorrido');
    const real = h('button', { class: 'boton boton--borde' }, icono('navigation'), 'Usar mi GPS');
    const enviar = async (lat, lng) => {
        mapa?.mover(lat, lng);
        await api('POST', `/pedidos/${p.id}/ubicacion`, { lat, lng });
    };
    const empezar = (texto) => {
        simular.disabled = true;
        real.disabled = true;
        estadoGps.textContent = texto;
    };
    const fallo = (error) => { pararUbicacion(); simular.disabled = false; real.disabled = false; avisar(error.message, 'error'); };

    simular.addEventListener('click', () => {
        empezar('Compartiendo una ruta de prueba. El cliente te ve moverte.');
        const puntos = camino(p, PASOS_SIMULADOS);
        let i = 0;
        const avanzar = () => {
            enviar(...puntos[i]).catch(fallo);
            i += 1;
            if (i >= puntos.length) {
                clearInterval(reloj);
                reloj = null;
                estadoGps.textContent = 'Llegaste. Pide el PIN para cerrar la entrega.';
                formulario.querySelector('input').focus();
            }
        };
        avanzar();
        reloj = setInterval(avanzar, 2000);
    });
    real.addEventListener('click', () => {
        if (!navigator.geolocation) {
            avisar('Este navegador no comparte ubicación.', 'error');
            return;
        }
        empezar('Compartiendo tu ubicación real.');
        let ultima = 0;
        gps = navigator.geolocation.watchPosition(({ coords }) => {
            if (Date.now() - ultima < 3000) return; // como mucho una vez cada 3 segundos
            ultima = Date.now();
            enviar(coords.latitude, coords.longitude).catch(fallo);
        }, () => fallo(new Error('No se pudo leer el GPS. Revisa el permiso de ubicación.')), { enableHighAccuracy: true });
    });

    const casillas = [0, 1, 2, 3].map((i) => h('input', {
        inputmode: 'numeric', maxlength: 1, pattern: '[0-9]', autocomplete: 'off', 'aria-label': `Número ${i + 1} del PIN`,
    }));
    const formulario = h('form', { class: 'pin-entrada' }, casillas);
    const cerrar = h('button', { class: 'boton boton--verde boton--grande', disabled: true }, icono('key-round'), 'Entregar');
    const pin = () => casillas.map((c) => c.value).join('');
    casillas.forEach((casilla, i) => {
        casilla.addEventListener('input', () => {
            casilla.value = casilla.value.replace(/\D/g, '').slice(-1);
            if (casilla.value) casillas[i + 1]?.focus();
            cerrar.disabled = pin().length < 4;
        });
        casilla.addEventListener('keydown', (e) => { if (e.key === 'Backspace' && !casilla.value) casillas[i - 1]?.focus(); });
        casilla.addEventListener('paste', (e) => {
            e.preventDefault();
            [...e.clipboardData.getData('text').replace(/\D/g, '').slice(0, 4)].forEach((n, k) => { casillas[k].value = n; });
            cerrar.disabled = pin().length < 4;
        });
    });
    const entregar = async () => {
        cerrar.disabled = true;
        try {
            await api('POST', `/pedidos/${p.id}/entregar`, { pin: pin() });
            pararUbicacion();
            avisar('Entrega cerrada. Buen trabajo');
            verTrabajo();
        } catch (error) {
            avisar(error.message, 'error');
            casillas.forEach((c) => { c.value = ''; });
            formulario.classList.remove('sacudir');
            void formulario.offsetWidth; // reinicia la animacion
            formulario.classList.add('sacudir');
            casillas[0].focus();
        }
    };
    cerrar.addEventListener('click', entregar);
    formulario.addEventListener('submit', (e) => { e.preventDefault(); if (pin().length === 4) entregar(); });

    poner(
        pantalla,
        h('div', { class: 'cabeza' }, h('h1', {}, `Llevas el #${p.id}`), etiquetaTimbre(p.timbre_en)),
        lienzo,
        h(
            'section',
            { class: 'viaje', estilo: { 'margin-top': '16px' } },
            tramo('chef-hat', '', p.restaurante.nombre, p.restaurante.ubicacion),
            tramo('map-pin', 'tramo--destino', `${p.direccion.alias}, ${p.direccion.detalle}`, `${p.cliente.nombre}${p.cliente.telefono ? `, ${p.cliente.telefono}` : ''}`),
            p.notas && h('p', { class: 'comanda__nota' }, icono('circle-alert'), p.notas),
            h('div', { class: 'filtros' }, simular, real),
            estadoGps,
        ),
        h(
            'section',
            { class: 'viaje' },
            h('h2', {}, 'PIN del cliente'),
            h('p', { class: 'apagado' }, 'Pídeselo al entregar. Sin el PIN no se puede cerrar.'),
            formulario,
            cerrar,
        ),
    );
    mapa = crearMapa(lienzo, p);
    mapa.mover(p.restaurante.lat, p.restaurante.lng);
}

// ------------------------------------------------------------- entregas
async function verEntregas() {
    vista = 'entregas';
    limpiar();
    poner(pantalla, cargando());
    const r = await hacer(null, () => api('GET', '/pedidos?estado=ENTREGADO&por_pagina=30'));
    if (!r || vista !== 'entregas') return;
    poner(
        pantalla,
        h('div', { class: 'cabeza' }, h('h1', {}, 'Mis entregas'), h('p', { class: 'apagado' }, `${r.paginacion.total} en total, ${dinero(r.datos.reduce((s, p) => s + p.envio, 0))} en envíos`)),
        r.datos.length ? h('ul', { class: 'lista-simple viaje' }, r.datos.map((p) => h(
            'li',
            {},
            h('span', {}, h('strong', {}, `#${p.id} `), `${p.restaurante.nombre} a ${p.direccion.alias}`),
            h('span', {}, hora(p.creado_en)),
        ))) : vacio('package-check', 'Todavía no has entregado', 'Tus entregas terminadas aparecerán aquí.'),
    );
}

// -------------------------------------------------------------- inicio
await prepararPanel('repartidor');
pestanas([['trabajo', 'Disponibles'], ['entregas', 'Mis entregas']]);
escuchar('repartidores');
conectar(({ tipo }) => {
    if (tipo === 'PedidoDisponible') {
        sonar();
        if (viaje) avisar('Hay otro pedido listo');
    }
    if (vista === 'trabajo' && !viaje) verTrabajo(true);
});
secciones({ trabajo: () => verTrabajo(), entregas: verEntregas }, 'trabajo');
