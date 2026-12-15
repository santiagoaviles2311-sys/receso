<?php

/**
 * Marco de los cuatro paneles. El contenido lo arma el JavaScript de cada rol
 * con los datos que pide a la API.
 *
 * @var Closure $e
 * @var string $rol
 * @var string $titulo
 */

$icono = static fn (string $n): string => '<svg class="icono" aria-hidden="true"><use href="/assets/img/iconos.svg#' . $n . '"></use></svg>';
?>
<header class="barra" data-rol="<?= $e($rol) ?>">
    <a class="marca" href="/"><?= $icono('bell') ?>Receso</a>
    <nav class="pestanas" id="pestanas" aria-label="Secciones"></nav>
    <div class="barra__fin">
        <span class="vivo" id="vivo" data-estado="conectando"><i></i><span>Conectando</span></span>
        <span class="barra__quien" id="quien"></span>
        <button type="button" class="boton-icono" id="salir" aria-label="Cerrar sesión" title="Cerrar sesión"><?= $icono('log-out') ?></button>
    </div>
</header>
<main class="panel panel--<?= $e($rol) ?>" id="principal" aria-live="off">
    <div class="cargando" role="status"><span></span>Cargando</div>
</main>
<noscript><p class="vacio">Receso necesita JavaScript para mostrar los pedidos en vivo.</p></noscript>
