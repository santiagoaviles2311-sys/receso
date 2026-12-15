/* Conexion en vivo con el servidor WebSocket. */
import { $, renovar, sesion } from './nucleo.js';

const canales = new Set();
const oyentes = [];
let socket = null;
let intentos = 0;
let yaConecto = false;

function pintar(estado, texto) {
    const marca = $('#vivo');
    if (!marca) return;
    marca.dataset.estado = estado;
    marca.lastElementChild.textContent = texto;
}

const mandar = (datos) => socket?.readyState === WebSocket.OPEN && socket.send(JSON.stringify(datos));

/**
 * Abre la conexion y la mantiene. Si se cae, vuelve a intentar con esperas
 * cada vez mas largas, se identifica de nuevo y retoma los mismos canales.
 */
export function conectar(alEvento) {
    if (alEvento) oyentes.push(alEvento);
    if (socket && socket.readyState <= WebSocket.OPEN) return;
    socket = new WebSocket(`${location.protocol === 'https:' ? 'wss' : 'ws'}://${location.host}/ws`);

    // El token va en el primer mensaje y no en la direccion: las direcciones quedan en los registros
    socket.onopen = () => mandar({ tipo: 'autenticar', token: sesion.token });
    socket.onmessage = ({ data }) => {
        const mensaje = JSON.parse(data);
        if (mensaje.tipo === 'autenticado') {
            intentos = 0;
            pintar('vivo', 'En vivo');
            canales.forEach((canal) => mandar({ tipo: 'suscribir', canal }));
            // Mientras estuvo caido pudo perderse algun aviso: se vuelve a pedir todo
            if (yaConecto) oyentes.forEach((f) => f({ tipo: 'Reconectado', datos: {} }));
            yaConecto = true;
        } else if (mensaje.canal && mensaje.datos) {
            oyentes.forEach((f) => f(mensaje));
        }
    };
    socket.onclose = async () => {
        pintar('caido', 'Reconectando');
        const espera = Math.min(1000 * 2 ** intentos++, 10000);
        await new Promise((r) => setTimeout(r, espera));
        await renovar().catch(() => {});
        conectar();
    };
}

export function escuchar(canal) {
    if (canales.has(canal)) return;
    canales.add(canal);
    mandar({ tipo: 'suscribir', canal });
}

export function dejar(canal) {
    if (canales.delete(canal)) mandar({ tipo: 'dejar', canal });
}

/** Timbre de dos notas, hecho con el navegador para no cargar un archivo de audio. */
let audio = null;
addEventListener('pointerdown', () => { audio ??= new AudioContext(); }, { once: true });
export function sonar() {
    if (!audio) return;
    [[880, 0], [1175, 0.16]].forEach(([nota, cuando]) => {
        const tono = audio.createOscillator();
        const volumen = audio.createGain();
        tono.frequency.value = nota;
        tono.type = 'triangle';
        volumen.gain.setValueAtTime(0.0001, audio.currentTime + cuando);
        volumen.gain.exponentialRampToValueAtTime(0.25, audio.currentTime + cuando + 0.02);
        volumen.gain.exponentialRampToValueAtTime(0.0001, audio.currentTime + cuando + 0.5);
        tono.connect(volumen).connect(audio.destination);
        tono.start(audio.currentTime + cuando);
        tono.stop(audio.currentTime + cuando + 0.55);
    });
}
