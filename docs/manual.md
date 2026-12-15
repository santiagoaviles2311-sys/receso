# Manual de usuario

Abre <http://localhost:8080> y pulsa **Pedir ahora**. En modo demostración, elige un rol y entras directo.

![Elegir un rol](capturas/02-entrar.jpg)

El punto verde **En vivo**, arriba a la derecha, indica que los cambios llegan solos. Si se pone rojo, la página se está reconectando.

## Estudiante

**1. Di dónde estás y cuándo suena el timbre.** Cada cafetería muestra con cuántos minutos de sobra llegaría. En verde, llega tranquila. En amarillo, justa. En rojo, no llega.

![Cafeterías](capturas/03-cliente-cafeterias.jpg)

Si no ves tu edificio, elige **otro lugar…** y marca el punto en el mapa.

**2. Arma tu pedido.** Puedes dejar una nota para la cocina y usar un cupón.

![Menú y carrito](capturas/04-cliente-menu.jpg)

**3. Paga.** Pasas a la página del banco de prueba y apruebas. No pide ningún número de tarjeta.

![Banco](capturas/05-banco-pago.jpg)

**4. Síguelo.** La barra muestra cuánto receso te queda y el mapa, por dónde viene.

![Seguimiento](capturas/11-cliente-mapa.jpg)

**5. Entrega tu PIN.** Díselo al repartidor **solo cuando tengas la comida en la mano**. Después puedes calificar.

| Si pasa esto | Haz esto |
|---|---|
| El banco rechazó el pago | Pulsa **Intentar de nuevo**. No se cobró nada |
| Ya no lo quieres | **Cancelar pedido**, antes de pagar |
| La cafetería lo rechazó | El dinero se devuelve solo |

## Cafetería

Los pedidos pagados aparecen solos en **Nuevos**, con un sonido. Están ordenados por el timbre más cercano.

![Cocina](capturas/06-cocina-nuevo.jpg)

1. **Aceptar** o **Rechazar**.
2. **Empezar a cocinar**.
3. **Marcar listo**. Les avisa a los repartidores.

El interruptor **Abierta** deja de recibir pedidos nuevos. Los que ya entraron siguen.

En **Menú** se cambian precios y productos. Con el interruptor **Hay** se marca un producto agotado en un toque. Cambiar un precio no altera los pedidos ya hechos.

![Menú](capturas/21-cafeteria-menu.jpg)

## Repartidor

Está pensado para el teléfono.

| 1. Toma un pedido | 2. Comparte tu ubicación | 3. Pide el PIN |
|---|---|---|
| ![Disponibles](capturas/08-repartidor-disponibles.jpg) | ![Viaje](capturas/10-repartidor-viaje.jpg) | ![PIN](capturas/13-repartidor-pin.jpg) |

- **Simular recorrido** mueve la moto por una ruta de prueba. **Usar mi GPS** manda tu ubicación real; el teléfono pide permiso y la página debe abrirse con `https`.
- Solo puedes llevar un pedido a la vez.
- Con cinco PIN equivocados la entrega se bloquea y la cierra el administrador.

## Administrador

**Hoy** muestra las ventas y en qué va cada pedido, en vivo.

![Hoy](capturas/15-admin-hoy.jpg)

- **Pedidos:** todos, con filtro por estado. Pulsa el número para ver el historial o cerrar una entrega bloqueada.
- **Usuarios** y **Cafeterías:** crear, editar y desactivar. Quien se desactiva pierde el acceso al instante.
- **Avisos del banco:** cada webhook que llegó y qué se hizo con él.

![Avisos del banco](capturas/17-admin-webhooks.jpg)

**Abrir la consola del banco** lleva al simulador. Ahí se puede reenviar un pago, para ver que no se cobra dos veces, o mandar uno con firma falsa, para ver que se rechaza.

![Consola del banco](capturas/16-banco-consola.jpg)
