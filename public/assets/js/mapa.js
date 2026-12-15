/* Mapa con Leaflet y OpenStreetMap. */
import { h, icono } from './nucleo.js';

const marca = (dibujo, clase, lado) => L.divIcon({
    html: h('div', { class: `punto-mapa ${clase}`, estilo: { width: `${lado}px`, height: `${lado}px` } }, icono(dibujo)),
    className: clase,
    iconSize: [lado, lado],
});

export function crearMapa(caja, pedido) {
    const local = [pedido.restaurante.lat, pedido.restaurante.lng];
    const destino = [pedido.direccion.lat, pedido.direccion.lng];
    const mapa = L.map(caja, { zoomControl: false, scrollWheelZoom: false, attributionControl: true });
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(mapa);
    L.polyline(camino(pedido, 24), { color: '#d3264f', weight: 5, opacity: 0.55, dashArray: '1 10', lineCap: 'round' }).addTo(mapa);
    L.marker(local, { icon: marca('chef-hat', 'local-mapa', 40), title: pedido.restaurante.nombre }).addTo(mapa);
    L.marker(destino, { icon: marca('map-pin', 'destino', 40), title: pedido.direccion.alias }).addTo(mapa);
    const encuadrar = () => mapa.fitBounds([local, destino], { padding: [48, 48], maxZoom: 18 });
    encuadrar();
    const tamano = new ResizeObserver(() => { mapa.invalidateSize(); encuadrar(); });
    tamano.observe(caja);

    let moto = null;
    return {
        mover(lat, lng) {
            if (moto) moto.setLatLng([lat, lng]);
            else moto = L.marker([lat, lng], { icon: marca('bike', 'moto', 46), zIndexOffset: 1000, title: 'Repartidor' }).addTo(mapa);
        },
        quitar() {
            tamano.disconnect();
            mapa.remove();
        },
    };
}

/** Recorrido de prueba: una curva entre la cafeteria y el destino, para la demo dentro del salon. */
export function camino(pedido, pasos) {
    const { lat: y1, lng: x1 } = pedido.restaurante;
    const { lat: y2, lng: x2 } = pedido.direccion;
    const cy = (y1 + y2) / 2 - (x2 - x1) * 0.22;
    const cx = (x1 + x2) / 2 + (y2 - y1) * 0.22;
    return Array.from({ length: pasos + 1 }, (_, i) => {
        const t = i / pasos;
        const u = 1 - t;
        return [u * u * y1 + 2 * u * t * cy + t * t * y2, u * u * x1 + 2 * u * t * cx + t * t * x2];
    });
}
