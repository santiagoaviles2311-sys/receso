<?php

/**
 * Paginas del banco: 'pago', 'consola' y 'error'. Cada una usa solo sus datos.
 *
 * @var Closure $e
 * @var string $vista
 * @var array{ref: string, monto: string, volver: string} $pago
 * @var string $firma
 * @var ?string $estado
 * @var list<array<string, mixed>> $avisos
 * @var string $mensaje
 */

?><!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Banco de Prueba</title>
    <link rel="stylesheet" href="banco.css">
</head>
<body>
<header>
    <strong>Banco de Prueba</strong>
    <span>Simulador. No se mueve dinero real.</span>
</header>
<?php if ($vista === 'pago') : ?>
    <main class="pago">
        <?php if ($estado !== null) : ?>
            <h1>Este pago ya fue <?= $e($estado) ?></h1>
            <p>Cada cobro se decide una sola vez.</p>
            <a class="boton" href="<?= $e($pago['volver']) ?>">Volver a Receso</a>
        <?php else : ?>
            <h1>Receso te cobra</h1>
            <p class="monto">B/. <?= $e($pago['monto']) ?></p>
            <dl>
                <div><dt>Referencia</dt><dd><?= $e($pago['ref']) ?></dd></div>
                <div><dt>Cuenta</dt><dd>Cuenta de prueba</dd></div>
            </dl>
            <form method="post" action="./">
                <?php foreach ($pago + ['firma' => $firma] as $campo => $valor) : ?>
                    <input type="hidden" name="<?= $e($campo) ?>" value="<?= $e($valor) ?>">
                <?php endforeach; ?>
                <button class="boton" name="decision" value="aprobar">Aprobar el pago</button>
                <button class="boton liso" name="decision" value="rechazar">Rechazar</button>
            </form>
            <p class="nota">No pedimos ningún número de tarjeta.</p>
        <?php endif; ?>
    </main>
<?php elseif ($vista === 'consola') : ?>
    <main class="consola">
        <h1>Avisos enviados a Receso</h1>
        <p>Cada fila es un webhook. Reenvía uno para ver que no se cobra dos veces, o manda uno con firma falsa.</p>
        <?php if (!$avisos) : ?>
            <p class="vacio">Todavía no se ha enviado ningún aviso. Paga un pedido y aparecerá aquí.</p>
        <?php else : ?>
            <div class="tabla"><table>
                <thead><tr><th>Hora</th><th>Aviso</th><th>Evento</th><th>Respondió</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($avisos as $a) : ?>
                    <?php $c = json_decode((string) $a['cuerpo'], true); ?>
                    <tr>
                        <td><?= $e($a['hora']) ?></td>
                        <td><?= $e($a['nota']) ?><small><?= $e($c['tipo'] ?? '') ?>, B/. <?= $e($c['monto'] ?? '') ?></small></td>
                        <td><code><?= $e(substr((string) ($c['evento_id'] ?? ''), 0, 16)) ?></code></td>
                        <td><b class="c<?= $e(intdiv((int) $a['codigo'], 100)) ?>"><?= $e($a['codigo'] ?: 'sin respuesta') ?></b>
                            <small><?= $e(json_decode((string) $a['respuesta'], true)['mensaje'] ?? '') ?> (<?= $e($a['ms']) ?> ms)</small></td>
                        <td class="acciones"><form method="post" action="consola">
                            <input type="hidden" name="id" value="<?= $e($a['id']) ?>">
                            <button name="accion" value="reenviar">Reenviar</button>
                            <button name="accion" value="falsa">Firma falsa</button>
                        </form></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </main>
<?php else : ?>
    <main class="pago"><h1>No se puede continuar</h1><p><?= $e($mensaje) ?></p><a class="boton" href="/cliente">Volver a Receso</a></main>
<?php endif; ?>
</body>
</html>
