<?php

/**
 * Portada: vende la idea y lleva a cada panel.
 *
 * @var Closure $e
 * @var list<array<string, mixed>> $locales
 * @var bool $demo
 */

$icono = static fn (string $n): string => '<svg class="icono" aria-hidden="true"><use href="/assets/img/iconos.svg#' . $n . '"></use></svg>';
$paradas = [
    [0, 'shopping-bag', 'Pides y pagas'],
    [9, 'chef-hat', 'Sale de la cocina'],
    [14, 'package-check', 'Te la entregan'],
];
$platos = [
    ['sancocho', 'Sancocho'], ['capuchino', 'Capuchino'], ['patacones', 'Patacones'],
    ['wrap', 'Wrap vegetal'], ['frutas', 'Ensalada de frutas'], ['brownie', 'Brownie'], ['carimanola', 'Carimañola'],
];
?>
<header class="portada">
    <nav class="portada__nav" aria-label="Principal">
        <a class="marca" href="/"><?= $icono('bell') ?>Receso</a>
        <a class="boton boton--claro" href="/entrar">Entrar</a>
    </nav>
    <div class="portada__escena" id="principal">
        <div class="portada__texto">
            <h1>Tu comida llega antes que el timbre</h1>
            <p>Pides a la cafetería del campus desde tu salón, la ves venir en el mapa y el receso te alcanza para comértela.</p>
            <a class="boton boton--mango boton--grande" href="/entrar?rol=cliente">Pedir ahora<?= $icono('arrow-right') ?></a>
        </div>
        <img class="portada__plato" src="/assets/img/menu/ropa-vieja.webp" alt="Ropa vieja con arroz, porotos y tajadas" width="800" height="600" fetchpriority="high">
    </div>
    <div class="regla" role="img" aria-label="En un receso de 20 minutos: pides y pagas en el minuto 0, sale de la cocina en el 9, te la entregan en el 14 y el timbre suena en el 20.">
        <div class="regla__pista"><span class="regla__avance"></span></div>
        <?php foreach ($paradas as [$minuto, $dibujo, $texto]) : ?>
            <div class="regla__parada" data-minuto="<?= $minuto ?>">
                <span class="regla__punto"><?= $icono($dibujo) ?></span>
                <b><?= $minuto ?> min</b><span><?= $e($texto) ?></span>
            </div>
        <?php endforeach; ?>
        <div class="regla__parada regla__parada--timbre" data-minuto="20">
            <span class="regla__punto"><?= $icono('bell-ring') ?></span>
            <b>20 min</b><span>Suena el timbre</span>
        </div>
    </div>
</header>

<div class="mesa" aria-label="Algunos platos del menú">
    <?php foreach ($platos as [$archivo, $nombre]) : ?>
        <figure><img src="/assets/img/menu/<?= $e($archivo) ?>.webp" alt="<?= $e($nombre) ?>" width="800" height="600" loading="lazy"></figure>
    <?php endforeach; ?>
</div>

<main class="portada__cuerpo">
    <section class="reparto-papeles">
        <div>
            <h2>Un pedido, cuatro pantallas a la vez</h2>
            <p>Nadie llama para preguntar cómo va. Cuando algo cambia, a todos les cambia en el mismo segundo, sin recargar.</p>
        </div>
        <dl>
            <div><dt><?= $icono('user') ?>Estudiante</dt><dd>Pide, paga y ve al repartidor acercarse en el mapa del campus.</dd></div>
            <div><dt><?= $icono('chef-hat') ?>Cafetería</dt><dd>Recibe el pedido con sonido y cocina primero lo que tiene el timbre más cerca.</dd></div>
            <div><dt><?= $icono('bike') ?>Repartidor</dt><dd>Toma un pedido listo, comparte su ubicación y entrega con el PIN.</dd></div>
            <div><dt><?= $icono('activity') ?>Administración</dt><dd>Ve las ventas en vivo y revisa cada aviso que manda el banco.</dd></div>
        </dl>
    </section>
</main>

<section class="pin-banda">
    <div>
        <p class="pin-grande" aria-label="PIN de ejemplo: 4 8 2 1"><span>4</span><span>8</span><span>2</span><span>1</span></p>
        <div>
            <h2>Sin tu PIN no hay entrega</h2>
            <p>Cada pedido trae un PIN que solo ves tú. El repartidor no puede marcarlo como entregado hasta que se lo digas con la comida en la mano.</p>
        </div>
    </div>
</section>

<section class="portada__cuerpo">
    <h2>Abiertas en el campus</h2>
    <div class="locales">
        <?php foreach ($locales as $local) : ?>
            <a class="local" href="/entrar?rol=cliente">
                <img src="/assets/img/menu/<?= $e($local['imagen']) ?>.webp" alt="" width="800" height="600" loading="lazy">
                <span class="local__texto">
                    <strong><?= $e($local['nombre']) ?></strong>
                    <span><?= $e($local['descripcion']) ?></span>
                    <span class="local__dato"><?= $icono('map-pin') ?><?= $e($local['ubicacion']) ?></span>
                </span>
            </a>
        <?php endforeach; ?>
    </div>
</section>

<footer class="pie">
    <p>Proyecto final de Desarrollo Web, Universidad Tecnológica de Panamá. Las cafeterías son ficticias y no se mueve dinero real.</p>
    <p><a href="/docs/">Documentación de la API</a> <a href="https://www.openstreetmap.org/copyright">Mapa © OpenStreetMap</a> Fotos: Wikimedia Commons</p>
</footer>
