import { $, alEnviar, entrarCon, hacer } from './nucleo.js';

const ir = (usuario) => { location.href = `/${usuario.rol}`; };

document.querySelectorAll('[data-demo]').forEach((boton) => boton.addEventListener('click', () => hacer(
    boton,
    async () => ir(await entrarCon('demo', { rol: boton.dataset.demo })),
)));

const entrar = $('#form-entrar');
const registro = $('#form-registro');
alEnviar(entrar, async (datos) => ir(await entrarCon('login', datos)));
alEnviar(registro, async (datos) => ir(await entrarCon('registro', datos)));

$('#cambiar').addEventListener('click', (e) => {
    entrar.hidden = !entrar.hidden;
    registro.hidden = !registro.hidden;
    e.target.textContent = entrar.hidden ? 'Ya tengo cuenta, quiero entrar' : 'No tengo cuenta, quiero registrarme';
    (entrar.hidden ? registro : entrar).querySelector('input').focus();
});

// Si se abrio desde el boton de un panel, ese papel queda a mano
$(`[data-demo="${$('main').dataset.rol}"]`)?.focus();
