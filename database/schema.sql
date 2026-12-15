-- =====================================================================
-- RECESO · Esquema de la base de datos
-- Compatible con MySQL 8 y con MariaDB 10.4 (XAMPP).
-- 11 tablas del nucleo + 5 de apoyo. Todas InnoDB, para que las claves
-- foraneas se cumplan de verdad.
-- =====================================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS limites_api, eventos, calificaciones, ubicaciones_repartidor, webhook_eventos,
    pagos, pedidos_historial, pedidos_detalle, pedidos, cupones, direcciones, productos, categorias,
    restaurantes, refresh_tokens, usuarios;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------- 1
CREATE TABLE usuarios (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nombre      VARCHAR(100) NOT NULL,
    correo      VARCHAR(120) NOT NULL,
    clave_hash  VARCHAR(255) NOT NULL COMMENT 'Argon2id, nunca texto plano',
    rol         ENUM('cliente', 'restaurante', 'repartidor', 'admin') NOT NULL DEFAULT 'cliente',
    telefono    VARCHAR(15) NULL,
    activo      TINYINT(1) NOT NULL DEFAULT 1,
    creado_en   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_usuarios_correo (correo),
    KEY ix_usuarios_rol (rol, activo)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_spanish_ci;

-- ---------------------------------------------------------------- 2
CREATE TABLE restaurantes (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    dueno_id       INT UNSIGNED NOT NULL,
    nombre         VARCHAR(80) NOT NULL,
    descripcion    VARCHAR(160) NOT NULL DEFAULT '',
    ubicacion      VARCHAR(100) NOT NULL,
    lat            DECIMAL(9, 6) NOT NULL,
    lng            DECIMAL(9, 6) NOT NULL,
    imagen         VARCHAR(80) NOT NULL DEFAULT '',
    minutos_cocina TINYINT UNSIGNED NOT NULL DEFAULT 8,
    abierto        TINYINT(1) NOT NULL DEFAULT 1,
    activo         TINYINT(1) NOT NULL DEFAULT 1,
    KEY ix_restaurantes_dueno (dueno_id),
    CONSTRAINT fk_restaurante_dueno FOREIGN KEY (dueno_id) REFERENCES usuarios (id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_spanish_ci;

-- ---------------------------------------------------------------- 3
CREATE TABLE categorias (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    restaurante_id INT UNSIGNED NOT NULL,
    nombre         VARCHAR(60) NOT NULL,
    orden          TINYINT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY uq_categoria_nombre (restaurante_id, nombre),
    CONSTRAINT fk_categoria_restaurante FOREIGN KEY (restaurante_id) REFERENCES restaurantes (id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_spanish_ci;

-- ---------------------------------------------------------------- 4
-- No guarda restaurante_id: la categoria ya dice de quien es (3FN).
CREATE TABLE productos (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    categoria_id INT UNSIGNED NOT NULL,
    nombre       VARCHAR(80) NOT NULL,
    descripcion  VARCHAR(160) NOT NULL DEFAULT '',
    precio       DECIMAL(6, 2) NOT NULL,
    imagen       VARCHAR(80) NOT NULL DEFAULT '',
    disponible   TINYINT(1) NOT NULL DEFAULT 1,
    activo       TINYINT(1) NOT NULL DEFAULT 1 COMMENT '0 = quitado del menu; se conserva por los pedidos viejos',
    KEY ix_productos_categoria (categoria_id, activo),
    CONSTRAINT fk_producto_categoria FOREIGN KEY (categoria_id) REFERENCES categorias (id),
    CONSTRAINT ck_producto_precio CHECK (precio > 0)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_spanish_ci;

-- ---------------------------------------------------------------- 5
CREATE TABLE direcciones (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    alias      VARCHAR(40) NOT NULL,
    detalle    VARCHAR(120) NOT NULL,
    lat        DECIMAL(9, 6) NOT NULL,
    lng        DECIMAL(9, 6) NOT NULL,
    KEY ix_direcciones_usuario (usuario_id),
    CONSTRAINT fk_direccion_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_spanish_ci;

-- ---------------------------------------------------------------- apoyo
CREATE TABLE cupones (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    codigo     VARCHAR(20) NOT NULL,
    porcentaje TINYINT UNSIGNED NOT NULL,
    vence_en   DATE NOT NULL,
    usos_max   INT UNSIGNED NOT NULL DEFAULT 100,
    UNIQUE KEY uq_cupones_codigo (codigo),
    CONSTRAINT ck_cupon_porcentaje CHECK (porcentaje BETWEEN 1 AND 90)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_spanish_ci;

-- ---------------------------------------------------------------- 6
-- Tabla central. Su campo estado es lo que viaja por WebSocket.
CREATE TABLE pedidos (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    cliente_id     INT UNSIGNED NOT NULL,
    restaurante_id INT UNSIGNED NOT NULL,
    repartidor_id  INT UNSIGNED NULL COMMENT 'NULL hasta que alguien lo toma',
    direccion_id   INT UNSIGNED NOT NULL,
    cupon_id       INT UNSIGNED NULL,
    estado         ENUM('PENDIENTE_PAGO', 'PAGO_FALLIDO', 'PAGADO', 'RECHAZADO', 'CANCELADO', 'ACEPTADO',
                        'EN_PREPARACION', 'LISTO', 'EN_CAMINO', 'ENTREGADO') NOT NULL DEFAULT 'PENDIENTE_PAGO',
    subtotal       DECIMAL(8, 2) NOT NULL,
    envio          DECIMAL(6, 2) NOT NULL,
    descuento      DECIMAL(8, 2) NOT NULL DEFAULT 0,
    total          DECIMAL(8, 2) GENERATED ALWAYS AS (subtotal + envio - descuento) STORED,
    notas          VARCHAR(160) NOT NULL DEFAULT '',
    timbre_en      DATETIME NULL COMMENT 'Hora en que termina el receso del cliente',
    pin_entrega    CHAR(4) NOT NULL,
    intentos_pin   TINYINT UNSIGNED NOT NULL DEFAULT 0,
    creado_en      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_pedidos_estado (estado, creado_en),
    KEY ix_pedidos_cliente (cliente_id, creado_en),
    KEY ix_pedidos_restaurante (restaurante_id, estado),
    KEY ix_pedidos_repartidor (repartidor_id, estado),
    CONSTRAINT fk_pedido_cliente FOREIGN KEY (cliente_id) REFERENCES usuarios (id),
    CONSTRAINT fk_pedido_restaurante FOREIGN KEY (restaurante_id) REFERENCES restaurantes (id),
    CONSTRAINT fk_pedido_repartidor FOREIGN KEY (repartidor_id) REFERENCES usuarios (id),
    CONSTRAINT fk_pedido_direccion FOREIGN KEY (direccion_id) REFERENCES direcciones (id),
    CONSTRAINT fk_pedido_cupon FOREIGN KEY (cupon_id) REFERENCES cupones (id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_spanish_ci;

-- ---------------------------------------------------------------- 7
-- precio_unitario se copia al comprar: si el menu cambia, el pedido viejo no.
CREATE TABLE pedidos_detalle (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    pedido_id       INT UNSIGNED NOT NULL,
    producto_id     INT UNSIGNED NOT NULL,
    cantidad        TINYINT UNSIGNED NOT NULL,
    precio_unitario DECIMAL(6, 2) NOT NULL,
    UNIQUE KEY uq_detalle_producto (pedido_id, producto_id),
    KEY ix_detalle_producto (producto_id),
    CONSTRAINT fk_detalle_pedido FOREIGN KEY (pedido_id) REFERENCES pedidos (id) ON DELETE CASCADE,
    CONSTRAINT fk_detalle_producto FOREIGN KEY (producto_id) REFERENCES productos (id),
    CONSTRAINT ck_detalle_cantidad CHECK (cantidad BETWEEN 1 AND 20)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_spanish_ci;

-- ---------------------------------------------------------------- 8
CREATE TABLE pedidos_historial (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    pedido_id  INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NULL COMMENT 'NULL = lo hizo el webhook del banco',
    de_estado  VARCHAR(20) NULL,
    a_estado   VARCHAR(20) NOT NULL,
    creado_en  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_historial_pedido (pedido_id, id),
    KEY ix_historial_usuario (usuario_id),
    CONSTRAINT fk_historial_pedido FOREIGN KEY (pedido_id) REFERENCES pedidos (id) ON DELETE CASCADE,
    CONSTRAINT fk_historial_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_spanish_ci;

-- ---------------------------------------------------------------- 9
CREATE TABLE pagos (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    pedido_id      INT UNSIGNED NOT NULL,
    referencia     VARCHAR(40) NOT NULL COMMENT 'Lo unico que el banco conoce del pedido',
    monto          DECIMAL(8, 2) NOT NULL,
    estado         ENUM('pendiente', 'aprobado', 'rechazado', 'reembolsado') NOT NULL DEFAULT 'pendiente',
    creado_en      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NULL,
    UNIQUE KEY uq_pagos_referencia (referencia),
    KEY ix_pagos_pedido (pedido_id, id),
    CONSTRAINT fk_pago_pedido FOREIGN KEY (pedido_id) REFERENCES pedidos (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_spanish_ci;

-- ---------------------------------------------------------------- 10
-- evento_id es UNIQUE: la base de datos garantiza la idempotencia.
-- Queda NULL si la firma es falsa o si es un reenvio, para que nadie pueda
-- "quemar" el numero de un evento verdadero que todavia no llega.
CREATE TABLE webhook_eventos (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    pago_id      INT UNSIGNED NULL,
    evento_id    VARCHAR(64) NULL,
    tipo         VARCHAR(40) NOT NULL DEFAULT '',
    cuerpo       TEXT NOT NULL,
    ip           VARCHAR(45) NOT NULL,
    firma_valida TINYINT(1) NOT NULL,
    resultado    ENUM('procesado', 'duplicado', 'firma_invalida', 'ignorado', 'error') NOT NULL,
    codigo_http  SMALLINT UNSIGNED NOT NULL,
    recibido_en  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_webhook_evento (evento_id),
    KEY ix_webhook_pago (pago_id),
    CONSTRAINT fk_webhook_pago FOREIGN KEY (pago_id) REFERENCES pagos (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_spanish_ci;

-- ---------------------------------------------------------------- 11
-- No guarda repartidor_id: el pedido ya dice quien lo lleva (3FN).
CREATE TABLE ubicaciones_repartidor (
    id        INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    pedido_id INT UNSIGNED NOT NULL,
    lat       DECIMAL(9, 6) NOT NULL,
    lng       DECIMAL(9, 6) NOT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_ubicaciones_pedido (pedido_id, id),
    CONSTRAINT fk_ubicacion_pedido FOREIGN KEY (pedido_id) REFERENCES pedidos (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_spanish_ci;

-- ================================================== tablas de apoyo
CREATE TABLE calificaciones (
    pedido_id          INT UNSIGNED NOT NULL PRIMARY KEY,
    puntos_restaurante TINYINT UNSIGNED NOT NULL,
    puntos_repartidor  TINYINT UNSIGNED NOT NULL,
    comentario         VARCHAR(200) NOT NULL DEFAULT '',
    creado_en          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_calificacion_pedido FOREIGN KEY (pedido_id) REFERENCES pedidos (id) ON DELETE CASCADE,
    CONSTRAINT ck_calificacion CHECK (puntos_restaurante BETWEEN 1 AND 5 AND puntos_repartidor BETWEEN 1 AND 5)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_spanish_ci;

-- Del refresh token solo se guarda su hash: si roban la tabla, no sirve.
CREATE TABLE refresh_tokens (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    usuario_id  INT UNSIGNED NOT NULL,
    token_hash  CHAR(64) NOT NULL,
    expira_en   DATETIME NOT NULL,
    revocado_en DATETIME NULL,
    UNIQUE KEY uq_refresh_hash (token_hash),
    KEY ix_refresh_usuario (usuario_id),
    CONSTRAINT fk_refresh_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_spanish_ci;

-- Puente API -> WebSocket. La API escribe aqui y el servidor WebSocket lee.
CREATE TABLE eventos (
    id        INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    canal     VARCHAR(60) NOT NULL,
    tipo      VARCHAR(40) NOT NULL,
    datos     TEXT NOT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_spanish_ci;

-- Cuenta las peticiones de cada usuario por ventana de tiempo (rate limiting).
CREATE TABLE limites_api (
    clave    VARCHAR(120) NOT NULL,
    ventana  INT UNSIGNED NOT NULL,
    contador INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (clave, ventana)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_spanish_ci;
