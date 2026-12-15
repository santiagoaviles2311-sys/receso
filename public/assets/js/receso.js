/* La barra del receso: una regla de minutos, desde que pides hasta que suena el timbre. */
import { h, hora, icono, minutosPara, plural } from './nucleo.js';

const DIBUJO = { EN_CAMINO: 'bike', LISTO: 'package-check', EN_PREPARACION: 'flame', ENTREGADO: 'check' };

export function barraReceso(pedido) {
    const inicio = new Date(pedido.creado_en).getTime();
    const entregado = pedido.historial?.find((x) => x.a === 'ENTREGADO');
    const timbre = new Date(pedido.timbre_en ?? pedido.llega_aprox).getTime();
    const ahora = entregado ? new Date(entregado.en).getTime() : Date.now();
    const fin = Math.max(timbre, ahora, inicio + 5 * 60000);
    const en = (momento) => `${Math.min(100, Math.max(0, ((momento - inicio) / (fin - inicio)) * 100)).toFixed(2)}%`;
    const minutos = Math.max(1, (fin - inicio) / 60000);

    return h(
        'section',
        { class: `receso ${timbre <= ahora ? 'receso--sono' : ''}`, 'aria-label': 'Tiempo del receso' },
        h('div', { class: 'receso__cabeza' }, h('strong', {}, frase(pedido, timbre, ahora, entregado)), h('span', {}, pedido.restaurante.nombre)),
        h(
            'div',
            { class: 'receso__pista', estilo: { '--paso': `${100 / (minutos > 45 ? minutos / 5 : minutos)}%` } },
            h('span', { class: 'receso__lleno', estilo: { '--va': parseFloat(en(ahora)) / 100 } }),
            (pedido.historial ?? []).map((x) => h('span', { class: 'receso__hito', title: `${x.a} a las ${hora(x.en)}`, estilo: { '--en': en(new Date(x.en).getTime()) } })),
            h('span', { class: 'receso__timbre', estilo: { '--en': en(timbre) } }, icono(pedido.timbre_en ? 'bell' : 'map-pin')),
            h('span', { class: 'receso__yo', estilo: { '--en': en(ahora) } }, icono(DIBUJO[pedido.estado] ?? 'shopping-bag')),
        ),
        h(
            'div',
            { class: 'receso__horas' },
            h('span', {}, `Pediste ${hora(pedido.creado_en)}`),
            h('span', {}, pedido.timbre_en ? `Timbre ${hora(pedido.timbre_en)}` : `Llega cerca de ${hora(pedido.llega_aprox)}`),
        ),
    );
}

function frase(pedido, timbre, ahora, entregado) {
    if (entregado) {
        const sobran = Math.round((timbre - ahora) / 60000);
        if (!pedido.timbre_en) return `Entregado a las ${hora(entregado.en)}`;
        return sobran >= 0 ? `Llegó ${plural(sobran, 'minuto', 'minutos')} antes del timbre` : `Llegó ${plural(-sobran, 'minuto', 'minutos')} después del timbre`;
    }
    if (!pedido.timbre_en) {
        const faltan = minutosPara(pedido.llega_aprox);
        return faltan > 0 ? `Llega en unos ${plural(faltan, 'minuto', 'minutos')}` : 'Ya casi llega';
    }
    const faltan = minutosPara(pedido.timbre_en);
    return faltan > 0 ? `Quedan ${plural(faltan, 'minuto', 'minutos')} de receso` : 'Ya sonó el timbre';
}
