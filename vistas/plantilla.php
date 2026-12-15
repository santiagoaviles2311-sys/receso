<?php

/**
 * Esqueleto comun de todas las paginas.
 *
 * @var Closure $e Escapa el texto antes de imprimirlo
 * @var string $titulo
 * @var string $contenido HTML ya armado por otra vista, que escapo sus datos
 */

?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($titulo === 'Receso' ? 'Receso: tu comida llega antes que el timbre' : "$titulo · Receso") ?></title>
    <meta name="description" content="Pide a las cafeterías del campus desde tu salón y sigue tu pedido en vivo.">
    <meta name="theme-color" content="#12251b">
    <meta name="csrf" content="<?= $e($csrf ?? '') ?>">
    <link rel="icon" href="/assets/img/receso.svg" type="image/svg+xml">
    <link rel="preload" href="/assets/fuentes/gabarito.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="/assets/fuentes/figtree.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="/assets/css/receso.css">
    <?php if (in_array($guionPagina ?? '', ['cliente', 'repartidor'], true)) : ?>
        <link rel="stylesheet" href="/assets/vendor/leaflet/leaflet.css">
        <script src="/assets/vendor/leaflet/leaflet.js" defer></script>
    <?php endif; ?>
    <?php if (isset($guionPagina)) : ?>
        <script type="module" src="/assets/js/<?= $e($guionPagina) ?>.js"></script>
    <?php endif; ?>
</head>
<body class="<?= $e($cuerpo ?? '') ?>">
<a class="saltar" href="#principal">Ir al contenido</a>
<?= $contenido ?>
<div class="avisos" id="avisos" role="status" aria-live="polite"></div>
</body>
</html>
