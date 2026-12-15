-- =====================================================================
-- RECESO · Datos de prueba
-- Las fechas se calculan desde el momento en que se importa, asi la demo
-- siempre tiene pedidos de hoy. La clave de todos es la misma y esta en el
-- README; aqui solo aparece su hash.
-- =====================================================================
SET NAMES utf8mb4;
SET @clave = '$argon2id$v=19$m=65536,t=4,p=1$LndJZjVLczZUdWtOLjdSdA$QUMboaE82SvWbrQSOj0oVD/JnBog91G5uy9pC5QWdpk';

INSERT INTO usuarios (id, nombre, correo, clave_hash, rol, telefono) VALUES
    (1, 'Administración Receso', 'admin@receso.test', @clave, 'admin', '560-3000'),
    (2, 'Valeria Castillo', 'valeria@receso.test', @clave, 'cliente', '6567-8901'),
    (3, 'Rosa Batista', 'rosa@receso.test', @clave, 'restaurante', '6123-4567'),
    (4, 'Iván Quintero', 'ivan@receso.test', @clave, 'restaurante', '6234-5678'),
    (5, 'Dayra Pinzón', 'dayra@receso.test', @clave, 'restaurante', '6345-6789'),
    (6, 'Kevin Morales', 'kevin@receso.test', @clave, 'repartidor', '6456-7890'),
    (7, 'Yaritza Vega', 'yaritza@receso.test', @clave, 'repartidor', '6678-9012'),
    (8, 'Óscar Him', 'oscar@receso.test', @clave, 'cliente', '6789-0123'),
    (9, 'Daniela Ruiz', 'daniela@receso.test', @clave, 'cliente', '6890-1234');

-- Cafeterias ficticias, ubicadas en puntos reales del Campus Victor Levi Sasso
-- (coordenadas tomadas de OpenStreetMap)
INSERT INTO restaurantes (id, dueno_id, nombre, descripcion, ubicacion, lat, lng, imagen, minutos_cocina) VALUES
    (1, 3, 'Fonda La Pausa', 'Comida de casa, servida como en casa', 'Edificio 1, planta baja', 9.024207, -79.531670, 'ropa-vieja', 8),
    (2, 4, 'Café Entreclases', 'Café pasado al momento y algo dulce', 'Edificio 1, lado de la biblioteca', 9.023895, -79.531821, 'capuchino', 5),
    (3, 5, 'Jugos El Patio', 'Fruta fresca, batidos y cosas ligeras', 'Entrada norte, junto a la rotonda', 9.024878, -79.529809, 'frutas', 6);

INSERT INTO categorias (id, restaurante_id, nombre, orden) VALUES
    (1, 1, 'Para picar', 1), (2, 1, 'Platos fuertes', 2), (3, 1, 'Desayuno', 3),
    (4, 2, 'Bebidas', 1), (5, 2, 'Dulces', 2), (6, 2, 'Salado', 3),
    (7, 3, 'Jugos y batidos', 1), (8, 3, 'Ligero', 2);

INSERT INTO productos (id, categoria_id, nombre, descripcion, precio, imagen, disponible) VALUES
    (1, 1, 'Carimañola', 'Yuca rellena de carne, recién frita', 1.25, 'carimanola', 1),
    (2, 1, 'Empanada de carne', 'De maíz, con salsa picante aparte', 1.25, 'empanada', 1),
    (3, 1, 'Patacones', 'Orden de seis, con salsa de la casa', 1.75, 'patacones', 1),
    (4, 2, 'Ropa vieja con arroz', 'Con porotos negros y tajadas', 4.50, 'ropa-vieja', 1),
    (5, 2, 'Sancocho', 'De gallina de patio, con ñame y culantro', 3.75, 'sancocho', 1),
    (6, 2, 'Plato del día', 'Arroz, frijoles, carne y ensalada', 4.25, 'plato-del-dia', 1),
    (7, 3, 'Huevos con pan tostado', 'Dos huevos y pan con mantequilla', 2.50, 'huevos', 1),
    (8, 4, 'Café negro', 'De tierras altas, pasado al momento', 1.00, 'cafe', 1),
    (9, 4, 'Capuchino', 'Con cacao por encima', 2.00, 'capuchino', 1),
    (10, 4, 'Té frío de limón', 'Vaso grande, con mucho hielo', 1.25, 'te-helado', 1),
    (11, 5, 'Brownie', 'De chocolate oscuro', 1.75, 'brownie', 1),
    (12, 5, 'Muffin de guineo', 'Horneado esta mañana', 1.50, 'muffin', 1),
    (13, 5, 'Galletas con chispas', 'Bolsa de tres', 1.50, 'galletas', 1),
    (14, 6, 'Emparedado de queso derretido', 'En pan de molde a la plancha', 2.50, 'emparedado', 1),
    (15, 7, 'Batido de mango', 'Con leche o con agua, tú eliges en la nota', 2.25, 'batido-mango', 1),
    (16, 7, 'Jugo de sandía', 'Sin azúcar agregada', 2.00, 'jugo-sandia', 1),
    (17, 7, 'Jugo de piña', 'Colado, bien frío', 2.00, 'jugo-pina', 1),
    (18, 7, 'Pipa fría', 'Abierta cuando la pides', 1.50, 'pipa', 0),
    (19, 8, 'Ensalada de frutas', 'Seis frutas de temporada', 2.75, 'frutas', 1),
    (20, 8, 'Wrap vegetal', 'Con espinaca, tomate y queso', 3.75, 'wrap', 1),
    (21, 8, 'Yogur con frutas', 'Con arándanos y moras', 2.25, 'yogur', 1);

INSERT INTO direcciones (id, usuario_id, alias, detalle, lat, lng) VALUES
    (1, 2, 'Edificio 4', 'Segundo piso, salón 4-203', 9.023698, -79.533606),
    (2, 2, 'Biblioteca Central', 'Mesas de la entrada', 9.023372, -79.532205),
    (3, 8, 'Parque del Aljibe', 'Bancas junto al aljibe', 9.022796, -79.532549),
    (4, 9, 'Edificio 4', 'Laboratorio de redes, 4-110', 9.023698, -79.533606),
    (5, 8, 'Biblioteca Central', 'Cubículos del segundo piso', 9.023372, -79.532205);

INSERT INTO cupones (id, codigo, porcentaje, vence_en, usos_max) VALUES
    (1, 'RECESO20', 20, CURDATE() + INTERVAL 60 DAY, 200),
    (2, 'PRIMERA', 10, CURDATE() + INTERVAL 30 DAY, 100),
    (3, 'VENCIDO', 50, CURDATE() - INTERVAL 5 DAY, 100);

-- El subtotal se calcula abajo, sumando el detalle
INSERT INTO pedidos (id, cliente_id, restaurante_id, repartidor_id, direccion_id, cupon_id, estado, subtotal, envio, notas, timbre_en, pin_entrega, creado_en) VALUES
    (1, 2, 1, 6, 1, NULL, 'ENTREGADO', 0, 0.75, '', NOW() - INTERVAL 1 DAY + INTERVAL 25 MINUTE, '4821', NOW() - INTERVAL 1 DAY),
    (2, 8, 2, 7, 3, NULL, 'ENTREGADO', 0, 0.75, 'Sin azúcar', NOW() - INTERVAL 1 DAY + INTERVAL 80 MINUTE, '0937', NOW() - INTERVAL 1 DAY + INTERVAL 1 HOUR),
    (3, 9, 3, 6, 4, 1, 'ENTREGADO', 0, 0.75, '', NULL, '7710', NOW() - INTERVAL 190 MINUTE),
    (4, 2, 2, 7, 2, NULL, 'ENTREGADO', 0, 0.75, '', NOW() - INTERVAL 135 MINUTE, '3364', NOW() - INTERVAL 155 MINUTE),
    (5, 8, 1, 6, 5, 2, 'ENTREGADO', 0, 0.75, 'Con cubiertos, por favor', NOW() - INTERVAL 100 MINUTE, '5092', NOW() - INTERVAL 125 MINUTE),
    (6, 9, 1, 7, 4, NULL, 'ENTREGADO', 0, 0.75, '', NOW() - INTERVAL 77 MINUTE, '6618', NOW() - INTERVAL 90 MINUTE),
    (7, 8, 3, NULL, 3, NULL, 'RECHAZADO', 0, 0.75, 'Pipa bien fría', NULL, '1205', NOW() - INTERVAL 70 MINUTE),
    (8, 9, 2, NULL, 4, NULL, 'CANCELADO', 0, 0.75, '', NULL, '8841', NOW() - INTERVAL 60 MINUTE),
    (9, 9, 2, NULL, 4, NULL, 'PAGO_FALLIDO', 0, 0.75, '', NULL, '2279', NOW() - INTERVAL 12 MINUTE),
    (10, 8, 1, 7, 3, NULL, 'EN_CAMINO', 0, 0.75, '', NOW() + INTERVAL 9 MINUTE, '9456', NOW() - INTERVAL 13 MINUTE),
    (11, 9, 1, NULL, 4, NULL, 'LISTO', 0, 0.75, '', NOW() + INTERVAL 16 MINUTE, '3018', NOW() - INTERVAL 11 MINUTE),
    (12, 8, 1, NULL, 5, NULL, 'EN_PREPARACION', 0, 0.75, 'Sin picante', NOW() + INTERVAL 22 MINUTE, '7523', NOW() - INTERVAL 5 MINUTE),
    (13, 9, 2, NULL, 4, NULL, 'PAGADO', 0, 0.75, '', NOW() + INTERVAL 25 MINUTE, '6140', NOW() - INTERVAL 2 MINUTE);

INSERT INTO pedidos_detalle (pedido_id, producto_id, cantidad, precio_unitario)
SELECT v.pedido, v.producto, v.cantidad, p.precio FROM (
    SELECT 1 AS pedido, 4 AS producto, 1 AS cantidad UNION ALL SELECT 1, 1, 2 UNION ALL SELECT 2, 8, 2 UNION ALL
    SELECT 2, 11, 1 UNION ALL SELECT 3, 15, 1 UNION ALL SELECT 3, 20, 1 UNION ALL SELECT 4, 9, 1 UNION ALL
    SELECT 4, 12, 1 UNION ALL SELECT 5, 5, 2 UNION ALL SELECT 5, 3, 1 UNION ALL SELECT 6, 6, 1 UNION ALL
    SELECT 6, 2, 2 UNION ALL SELECT 7, 18, 2 UNION ALL SELECT 8, 14, 1 UNION ALL SELECT 9, 9, 2 UNION ALL
    SELECT 10, 4, 1 UNION ALL SELECT 10, 3, 1 UNION ALL SELECT 11, 5, 1 UNION ALL SELECT 11, 1, 1 UNION ALL
    SELECT 12, 6, 1 UNION ALL SELECT 12, 2, 3 UNION ALL SELECT 13, 10, 1 UNION ALL SELECT 13, 13, 1
) v INNER JOIN productos p ON p.id = v.producto;

UPDATE pedidos p
INNER JOIN (SELECT pedido_id, SUM(cantidad * precio_unitario) AS suma FROM pedidos_detalle GROUP BY pedido_id) d
    ON d.pedido_id = p.id
LEFT JOIN cupones c ON c.id = p.cupon_id
SET p.subtotal = d.suma, p.descuento = COALESCE(ROUND(d.suma * c.porcentaje / 100, 2), 0);

-- El historial se arma recorriendo la cadena de estados hasta donde llego cada pedido
CREATE TEMPORARY TABLE cadena (orden INT, de VARCHAR(20) NULL, a VARCHAR(20), minuto INT);
INSERT INTO cadena VALUES
    (1, NULL, 'PENDIENTE_PAGO', 0), (2, 'PENDIENTE_PAGO', 'PAGADO', 1), (3, 'PAGADO', 'ACEPTADO', 2),
    (4, 'ACEPTADO', 'EN_PREPARACION', 3), (5, 'EN_PREPARACION', 'LISTO', 9), (6, 'LISTO', 'EN_CAMINO', 11),
    (7, 'EN_CAMINO', 'ENTREGADO', 16);

INSERT INTO pedidos_historial (pedido_id, usuario_id, de_estado, a_estado, creado_en)
SELECT p.id,
       CASE WHEN c.orden = 1 THEN p.cliente_id WHEN c.orden = 2 THEN NULL WHEN c.orden <= 5 THEN r.dueno_id ELSE p.repartidor_id END,
       c.de, c.a, p.creado_en + INTERVAL c.minuto MINUTE
FROM pedidos p
INNER JOIN restaurantes r ON r.id = p.restaurante_id
INNER JOIN cadena c ON c.orden <= CASE p.estado
    WHEN 'PAGADO' THEN 2 WHEN 'RECHAZADO' THEN 2 WHEN 'EN_PREPARACION' THEN 4 WHEN 'LISTO' THEN 5
    WHEN 'EN_CAMINO' THEN 6 WHEN 'ENTREGADO' THEN 7 ELSE 1 END
ORDER BY p.creado_en, c.orden;

INSERT INTO pedidos_historial (pedido_id, usuario_id, de_estado, a_estado, creado_en)
SELECT 7, 5, 'PAGADO', 'RECHAZADO', creado_en + INTERVAL 3 MINUTE FROM pedidos WHERE id = 7 UNION ALL
SELECT 8, 9, 'PENDIENTE_PAGO', 'CANCELADO', creado_en + INTERVAL 2 MINUTE FROM pedidos WHERE id = 8 UNION ALL
SELECT 9, NULL, 'PENDIENTE_PAGO', 'PAGO_FALLIDO', creado_en + INTERVAL 1 MINUTE FROM pedidos WHERE id = 9;
DROP TEMPORARY TABLE cadena;

INSERT INTO pagos (id, pedido_id, referencia, monto, estado, creado_en, actualizado_en)
SELECT id, id, CONCAT('REC-PRUEBA', LPAD(id, 6, '0')), total,
       CASE estado WHEN 'RECHAZADO' THEN 'reembolsado' WHEN 'CANCELADO' THEN 'pendiente'
                   WHEN 'PAGO_FALLIDO' THEN 'rechazado' ELSE 'aprobado' END,
       creado_en, CASE WHEN estado = 'CANCELADO' THEN NULL ELSE creado_en + INTERVAL 1 MINUTE END
FROM pedidos;

INSERT INTO webhook_eventos (pago_id, evento_id, tipo, cuerpo, ip, firma_valida, resultado, codigo_http, recibido_en)
SELECT g.id, CONCAT('evt_prueba_', LPAD(g.id, 6, '0')),
       IF(g.estado = 'rechazado', 'pago.rechazado', 'pago.aprobado'),
       CONCAT('{"evento_id":"evt_prueba_', LPAD(g.id, 6, '0'), '","tipo":"', IF(g.estado = 'rechazado', 'pago.rechazado', 'pago.aprobado'),
              '","referencia":"', g.referencia, '","monto":"', g.monto, '"}'),
       '127.0.0.1', 1, 'procesado', 200, g.actualizado_en
FROM pagos g WHERE g.actualizado_en IS NOT NULL ORDER BY g.actualizado_en;

INSERT INTO ubicaciones_repartidor (pedido_id, lat, lng, creado_en) VALUES
    (10, 9.024207, -79.531670, NOW() - INTERVAL 2 MINUTE),
    (10, 9.023700, -79.532050, NOW() - INTERVAL 1 MINUTE);

INSERT INTO calificaciones (pedido_id, puntos_restaurante, puntos_repartidor, comentario) VALUES
    (1, 5, 5, 'Llegó caliente y antes de clase'), (2, 5, 4, ''), (3, 4, 5, 'Muy bueno el batido'),
    (5, 5, 5, 'El mejor sancocho del campus'), (6, 4, 4, '');
