<?php

/**
 * @var Closure $e
 * @var bool $demo
 * @var string $rol
 */

$icono = static fn (string $n): string => '<svg class="icono" aria-hidden="true"><use href="/assets/img/iconos.svg#' . $n . '"></use></svg>';
$papeles = [
    'cliente' => ['user', 'Estudiante', 'Pedir y seguir en vivo'],
    'restaurante' => ['chef-hat', 'Cafetería', 'Cocinar y manejar el menú'],
    'repartidor' => ['bike', 'Repartidor', 'Llevar y entregar con PIN'],
    'admin' => ['activity', 'Administración', 'Ver todo y auditar pagos'],
];
?>
<main class="entrar" id="principal" data-rol="<?= $e($rol) ?>">
    <section class="entrar__marca">
        <a class="marca" href="/"><?= $icono('bell') ?>Receso</a>
        <img src="/assets/img/menu/sancocho.webp" alt="" width="800" height="600">
        <p>Tu comida llega antes que el timbre.</p>
    </section>
    <section class="entrar__panel">
        <?php if ($demo) : ?>
            <h1>Entrar como</h1>
            <p class="apagado">Modo demostración: cada cuenta ya tiene datos de prueba.</p>
            <div class="papeles">
                <?php foreach ($papeles as $clave => [$dibujo, $nombre, $que]) : ?>
                    <button type="button" class="papel" data-demo="<?= $clave ?>">
                        <?= $icono($dibujo) ?><span><strong><?= $e($nombre) ?></strong><?= $e($que) ?></span><?= $icono('chevron-right') ?>
                    </button>
                <?php endforeach; ?>
            </div>
            <p class="separador"><span>o usa tu cuenta</span></p>
        <?php else : ?>
            <h1>Entra a tu cuenta</h1>
        <?php endif; ?>
        <form class="formulario" id="form-entrar" novalidate>
            <label>Correo<input type="email" name="correo" autocomplete="username" placeholder="nombre@utp.ac.pa" required></label>
            <label>Contraseña<input type="password" name="clave" autocomplete="current-password" required></label>
            <button class="boton boton--ancho" type="submit">Entrar</button>
        </form>
        <form class="formulario" id="form-registro" novalidate hidden>
            <label>Nombre completo<input name="nombre" autocomplete="name" required></label>
            <label>Correo<input type="email" name="correo" autocomplete="username" placeholder="nombre@utp.ac.pa" required></label>
            <label>Teléfono <small>(opcional)</small><input type="tel" name="telefono" autocomplete="tel" placeholder="6123-4567"></label>
            <label>Contraseña<input type="password" name="clave" autocomplete="new-password" required><small>Al menos 8 caracteres, con letras y un número.</small></label>
            <button class="boton boton--ancho" type="submit">Crear mi cuenta</button>
        </form>
        <p class="cambiar"><button type="button" class="enlace" id="cambiar">No tengo cuenta, quiero registrarme</button></p>
    </section>
</main>
