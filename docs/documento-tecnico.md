# Receso: documento técnico

## 1. El problema y la idea

Un receso dura entre 15 y 20 minutos. Entre bajar, hacer fila, pagar y volver, muchos estudiantes no comen. Receso lleva la comida al salón y ordena todo alrededor de un dato que las aplicaciones de delivery no suelen pedir: **a qué hora suena el timbre**.

| Rol | Qué hace |
|---|---|
| Estudiante | Pide, paga, sigue el pedido en el mapa, entrega su PIN y califica |
| Cafetería | Recibe pedidos con sonido, los cocina en orden de timbre y maneja su menú |
| Repartidor | Toma un pedido listo, comparte su ubicación y cierra la entrega con el PIN |
| Administrador | Ve el día en vivo, maneja usuarios y cafeterías, audita los pagos |

## 2. Arquitectura

```mermaid
flowchart LR
    N["Navegador<br/>4 paneles"]
    subgraph Servidor
        A["API REST<br/>PHP 8.4"]
        W["Servidor WebSocket<br/>Ratchet"]
        D[("MySQL<br/>16 tablas")]
    end
    B["Banco de Prueba<br/>otro sitio"]
    N -- "1. Pide (HTTP + JWT)" --> A
    A -- "2. Guarda el pedido" --> D
    N -- "3. Paga" --> B
    B -- "4. Webhook firmado" --> A
    A -- "5. Anota el aviso" --> D
    D -- "6. Lee avisos nuevos" --> W
    W -- "7. Avisa al instante" --> N
```

Cada tecnología responde a una pregunta distinta:

- **API REST:** el usuario le pide algo al servidor.
- **Webhook:** el banco le avisa algo al servidor.
- **WebSocket:** el servidor le avisa algo al usuario.

### El puente entre la API y el WebSocket

PHP atiende una petición y se apaga. El servidor WebSocket es un proceso aparte que nunca termina. Se comunican con la tabla `eventos`: la API escribe el aviso **en la misma transacción** que el cambio, y el WebSocket lee los nuevos cuatro veces por segundo.

Con esto no hay avisos de cambios que al final no se guardaron. Si el WebSocket se cae, la API sigue funcionando y el navegador vuelve a pedir los datos al reconectarse.

El código solo conoce la interfaz `Publicador`. Para pasar a Redis bastaría con otra clase que la cumpla.

### Capas

```mermaid
flowchart LR
    P[Petición] --> R[Router] --> M["Middleware<br/>sesión, límite, rol"] --> C[Controlador] --> S[Servicio] --> Re[Repositorio] --> D[(MySQL)]
    S --> Pu[Publicador]
```

El controlador valida y responde. El servicio tiene las reglas. El repositorio tiene el SQL. El contenedor crea cada clase según lo que pide su constructor, y por eso en las pruebas se puede cambiar el `Publicador` por uno simulado.

## 3. Base de datos

```mermaid
erDiagram
    usuarios ||--o{ restaurantes : administra
    usuarios ||--o{ direcciones : guarda
    usuarios ||--o{ pedidos : "pide o reparte"
    usuarios ||--o{ refresh_tokens : abre
    restaurantes ||--o{ categorias : tiene
    categorias ||--o{ productos : agrupa
    restaurantes ||--o{ pedidos : recibe
    direcciones ||--o{ pedidos : destino
    cupones |o--o{ pedidos : descuenta
    pedidos ||--|{ pedidos_detalle : contiene
    productos ||--o{ pedidos_detalle : aparece
    pedidos ||--|{ pedidos_historial : registra
    usuarios |o--o{ pedidos_historial : cambia
    pedidos ||--|{ pagos : cobra
    pagos |o--o{ webhook_eventos : confirma
    pedidos ||--o{ ubicaciones_repartidor : rastrea
    pedidos ||--o| calificaciones : recibe

    usuarios {
        int id PK
        string correo UK
        string clave_hash
        enum rol
        bool activo
    }
    restaurantes {
        int id PK
        int dueno_id FK
        string nombre
        decimal lat
        decimal lng
        bool abierto
    }
    categorias {
        int id PK
        int restaurante_id FK
        string nombre
    }
    productos {
        int id PK
        int categoria_id FK
        decimal precio
        bool disponible
    }
    direcciones {
        int id PK
        int usuario_id FK
        string alias
        decimal lat
        decimal lng
    }
    cupones {
        int id PK
        string codigo UK
        int porcentaje
        date vence_en
    }
    pedidos {
        int id PK
        int cliente_id FK
        int restaurante_id FK
        int repartidor_id FK
        int direccion_id FK
        int cupon_id FK
        enum estado
        decimal total
        datetime timbre_en
        char pin_entrega
    }
    pedidos_detalle {
        int id PK
        int pedido_id FK
        int producto_id FK
        int cantidad
        decimal precio_unitario
    }
    pedidos_historial {
        int id PK
        int pedido_id FK
        int usuario_id FK
        string de_estado
        string a_estado
    }
    pagos {
        int id PK
        int pedido_id FK
        string referencia UK
        decimal monto
        enum estado
    }
    webhook_eventos {
        int id PK
        int pago_id FK
        string evento_id UK
        bool firma_valida
        enum resultado
    }
    ubicaciones_repartidor {
        int id PK
        int pedido_id FK
        decimal lat
        decimal lng
    }
    calificaciones {
        int pedido_id PK
        int puntos_restaurante
        int puntos_repartidor
    }
    refresh_tokens {
        int id PK
        int usuario_id FK
        string token_hash UK
    }
```

Faltan en el diagrama `eventos` (el puente) y `limites_api` (el contador de peticiones), que no se relacionan con ninguna otra.

Decisiones que vale la pena explicar:

- **`pedidos_detalle.precio_unitario` copia el precio** del momento de la compra. No es un dato repetido: si el menú sube mañana, el pedido de hoy no cambia.
- **`pedidos.total` lo calcula MySQL** con una columna generada. No puede quedar distinto a la suma de sus partes.
- **`pedidos_historial.usuario_id` en `NULL`** significa que el cambio lo hizo el webhook del banco.
- **`webhook_eventos.evento_id` es único.** La base de datos garantiza que un pago no se aplique dos veces, aunque lleguen dos avisos en el mismo instante.
- **Usuarios, cafeterías y productos se desactivan**, no se borran, porque los pedidos viejos los necesitan.
- **Índices** en las búsquedas frecuentes: pedidos por estado, por cliente, por cafetería y por repartidor.

## 4. Estados del pedido

```mermaid
stateDiagram-v2
    [*] --> PENDIENTE_PAGO
    PENDIENTE_PAGO --> PAGADO : webhook aprobado
    PENDIENTE_PAGO --> PAGO_FALLIDO : webhook rechazado
    PAGO_FALLIDO --> PENDIENTE_PAGO : otro intento
    PENDIENTE_PAGO --> CANCELADO : cliente
    PAGO_FALLIDO --> CANCELADO : cliente
    PAGADO --> ACEPTADO : cafetería
    PAGADO --> RECHAZADO : cafetería, se devuelve el dinero
    ACEPTADO --> EN_PREPARACION : cafetería
    EN_PREPARACION --> LISTO : cafetería
    LISTO --> EN_CAMINO : repartidor lo toma
    EN_CAMINO --> ENTREGADO : PIN correcto
    ENTREGADO --> [*]
    RECHAZADO --> [*]
    CANCELADO --> [*]
```

Las reglas viven en un solo lugar, `src/Dominio/EstadoPedido.php`. Cualquier otro cambio responde **409** con la lista de los que sí se permiten. Nadie puede poner `PAGADO` desde la API: solo el webhook.

## 5. Casos de uso

| # | Caso | Actor | Resultado |
|---|---|---|---|
| 1 | Hacer un pedido | Estudiante | Queda en `PENDIENTE_PAGO` con el total calculado en el servidor |
| 2 | Pagar | Estudiante, banco | El webhook lo pasa a `PAGADO` y la cocina lo ve al instante |
| 3 | Reintentar un pago rechazado | Estudiante | Se abre otra referencia de pago |
| 4 | Aceptar o rechazar | Cafetería | Si rechaza, el pago queda `reembolsado` |
| 5 | Preparar | Cafetería | El estudiante ve cada paso sin recargar |
| 6 | Tomar un pedido | Repartidor | Solo uno lo consigue; el otro recibe 409 |
| 7 | Compartir ubicación | Repartidor | El estudiante lo ve moverse en el mapa |
| 8 | Cerrar la entrega | Repartidor | Pide el PIN del estudiante. Al quinto error se bloquea |
| 9 | Calificar | Estudiante | Una vez por pedido entregado |
| 10 | Manejar el menú | Cafetería | Precios, productos y agotados |
| 11 | Manejar usuarios y cafeterías | Administrador | Crear, cambiar y desactivar |
| 12 | Auditar pagos | Administrador | Ve cada aviso del banco, también los rechazados |

## 6. Catálogo de eventos WebSocket

Conexión: `ws://localhost:8080/ws`, o `wss://` con HTTPS. El cliente manda dos mensajes:

```json
{ "tipo": "autenticar", "token": "<JWT>" }
{ "tipo": "suscribir", "canal": "pedido.14" }
```

El servidor responde `autenticado`, `suscrito` o `rechazado`. Quien no se identifica en 10 segundos queda fuera.

| Canal | Quién puede escucharlo |
|---|---|
| `pedido.{id}` | El cliente de ese pedido, su cafetería, su repartidor y el administrador |
| `restaurante.{id}` | El dueño y el administrador |
| `repartidores` | Repartidores y administrador |
| `admin` | Administrador |

| Evento | Canal | Cuándo | Datos |
|---|---|---|---|
| `NuevoPedido` | `restaurante.{id}` | Se confirmó el pago | `pedido_id`, `estado`, `anterior` |
| `EstadoPedidoActualizado` | `pedido.{id}`, `restaurante.{id}` | Cambió el estado | `pedido_id`, `estado`, `anterior` |
| `UbicacionRepartidor` | `pedido.{id}` | El repartidor se movió | `pedido_id`, `lat`, `lng` |
| `PedidoDisponible` | `repartidores` | La cocina lo marcó listo | `pedido_id`, `estado`, `anterior` |
| `PedidoTomado` | `repartidores` | Otro repartidor lo tomó | `pedido_id`, `estado`, `anterior` |
| `WebhookRecibido` | `admin` | Llegó un aviso del banco | `resultado`, `codigo` |
| `IndicadoresActualizados` | `admin` | Cambió cualquier pedido | `pedido_id`, `estado`, `anterior` |

Ejemplo:

```json
{ "tipo": "UbicacionRepartidor", "canal": "pedido.14", "datos": { "pedido_id": 14, "lat": 9.0239, "lng": -79.5325 } }
```

Los eventos llevan lo mínimo. El navegador pide el detalle a la API, que vuelve a revisar los permisos.

## 7. Webhook de pagos

`POST /webhooks/pagos`

```http
X-Signature: sha256=<HMAC-SHA256 del cuerpo con la clave compartida>
Content-Type: application/json

{ "evento_id": "evt_0123456789abcdef", "tipo": "pago.aprobado", "referencia": "REC-4824BBC036F4A631", "monto": "5.75" }
```

```mermaid
sequenceDiagram
    participant E as Estudiante
    participant R as Receso
    participant B as Banco
    participant C as Cocina
    E->>R: POST /pedidos
    R-->>E: 201 y pago_url firmado
    E->>B: Aprueba el pago
    B->>R: Webhook con X-Signature
    R->>R: ¿Firma correcta? ¿Evento nuevo? ¿Monto igual?
    R-->>B: 200 procesado
    R--)C: WebSocket: NuevoPedido
    R--)E: WebSocket: PAGADO
```

| Situación | Respuesta | Efecto |
|---|---|---|
| Firma correcta y evento nuevo | 200 `procesado` | El pedido avanza |
| El mismo `evento_id` otra vez | 200 `duplicado` | Nada. Se responde 200 para que el banco deje de insistir |
| Firma falsa o ausente | 401 `firma_invalida` | Nada, pero queda en la bitácora |
| Monto distinto, referencia inexistente o datos incompletos | 422 `error` | Nada |
| El pago ya estaba resuelto | 200 `ignorado` | Nada |

La firma se calcula sobre el cuerpo exacto que llegó, antes de interpretarlo, y se compara con `hash_equals` para no dar pistas por el tiempo de respuesta. Un aviso con firma falsa nunca ocupa el `evento_id`: si lo hiciera, alguien podría bloquear un pago verdadero antes de que llegue.

## 8. Seguridad

| Riesgo | Defensa |
|---|---|
| Robo de contraseñas | Argon2id. El login responde igual y tarda lo mismo si el correo no existe |
| Fuerza bruta | 8 intentos cada 5 minutos por correo. PIN de entrega con 5 intentos |
| Token alterado | La firma HS256 se revisa siempre, sin hacer caso al `alg` que traiga |
| Robo del refresh token | Cookie `HttpOnly` y `SameSite=Strict`. Sirve una vez; si se reusa, se cierran todas las sesiones |
| Cuenta desactivada | Se revisa en cada petición, no solo al entrar |
| Inyección SQL | Consultas preparadas en todos los casos |
| XSS | Las vistas escapan todo y el JavaScript nunca usa `innerHTML` con datos. CSP `default-src 'self'` |
| CSRF | Token firmado en las rutas que usan cookie |
| Ver pedidos ajenos | Se revisa la participación en cada pedido, en la API y en los canales |
| Cambiar el precio desde el navegador | El total se calcula en el servidor |
| Abuso de la API | 60 peticiones por minuto por usuario |
| WebSocket desde otra página | Se compara `Origin` con `Host` |

Lo que no tiene: cobros reales, verificación de correo ni recuperación de contraseña. El banco es un simulador y nunca pide datos de tarjeta.

## 9. Pruebas

75 pruebas en PHPUnit. Las de integración mandan peticiones a la aplicación completa, con su propia base de datos, dentro de una transacción que se deshace al final.

| Grupo | Qué cubre |
|---|---|
| Sesión y permisos | Login correcto e incorrecto, roles, refresh reusado, CSRF, cuenta desactivada |
| Pedidos | Total correcto, productos no válidos, recorrido completo, 409 en saltos, PIN |
| Webhook | Firma válida, falsa, evento duplicado, monto distinto, reintento, devolución |
| Avisos en vivo | `Publicador` simulado: canal y evento correctos |
| Servidor WebSocket | Canales privados, reparto, reinicio de datos, intrusos |
| API | Paginación, 404, 405, 429, inyección SQL, y que `openapi.yaml` coincida con las rutas reales |

PHPStan en nivel 8 y PSR-12, sin errores.

## 10. Cómo crecería

1. **Redis en lugar de la tabla `eventos`** si hay varios servidores WebSocket. Solo cambia la clase que cumple `Publicador`.
2. **Una pasarela real** (Yappy, por ejemplo): el webhook ya está listo; cambia quién firma.
3. **Avisos al teléfono** aunque la página esté cerrada, con Web Push.
