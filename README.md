# Receso

**Tu comida llega antes que el timbre.** Receso es una plataforma de delivery para un campus universitario. El estudiante pide desde su salón, dice cuándo termina su receso y ve al repartidor acercarse en el mapa. La cafetería cocina primero lo que tiene el timbre más cerca.

Proyecto final de Desarrollo Web, Universidad Tecnológica de Panamá. Santiago Avilés, grupo 1S3223. Profesor Jorge Cisneros.

![El estudiante sigue su pedido en el mapa](docs/capturas/11-cliente-mapa.jpg)

## Qué tiene

| Lo que pide el proyecto | Dónde está |
|---|---|
| API REST en `/api/v1` con JWT | [src/Controladores](src/Controladores), 34 operaciones documentadas en [/docs](public/docs/openapi.yaml) |
| WebSocket con Ratchet y canales privados | [src/TiempoReal](src/TiempoReal), [bin/ws-server.php](bin/ws-server.php) |
| Webhook firmado con HMAC, idempotente y con bitácora | [src/Servicios/PagoServicio.php](src/Servicios/PagoServicio.php) |
| Simulador del banco | [banco](banco), [tools/simular_pago.php](tools/simular_pago.php) |
| Base de datos normalizada | [database/schema.sql](database/schema.sql), [database/seed.sql](database/seed.sql): las 11 tablas pedidas y 5 de apoyo |
| MVC propio, sin framework | [src/Nucleo](src/Nucleo): router, contenedor de dependencias, validador |
| Pruebas | [tests](tests): 75 pruebas con PHPUnit |
| Extras | JWT hecho a mano, calificaciones, cupones, panel en vivo, GitHub Actions |

Otros documentos: [documento técnico](docs/documento-tecnico.md) y [manual de usuario](docs/manual.md).

## Instalación

### Windows con XAMPP

Hace falta XAMPP (por MySQL y Apache), PHP 8.3 o superior en versión *thread safe* y Composer. XAMPP trae PHP 8.2, por eso PHP va en una carpeta aparte y la instalación de XAMPP no se toca.

1. Descarga PHP 8.4 *VS17 x64 Thread Safe* de <https://windows.php.net/download> y descomprímelo en `..\Herramientas\php84`, al lado de esta carpeta. Si lo pones en otro lugar, guarda la ruta en la variable de entorno `PHP84`.
2. Copia `php.ini-production` como `php.ini` y activa `curl`, `mbstring`, `openssl`, `pdo_mysql` y `pdo_sqlite`.
3. Instala las bibliotecas:

   ```powershell
   composer install
   ```

4. Abre `iniciar.bat`. Enciende MySQL, crea la base de datos si no existe, enciende el WebSocket y Apache, y abre <http://localhost:8080>.

| Archivo | Para qué |
|---|---|
| `iniciar.bat` | Enciende todo |
| `detener.bat` | Apaga Apache y el WebSocket. MySQL queda encendido |
| `reiniciar-datos.bat` | Deja los datos como recién instalados. Conviene antes de cada presentación |
| `probar.bat` | Corre las pruebas y las revisiones de calidad |
| `publicar.bat` | Da un enlace público temporal con un túnel de Cloudflare |

### Docker

```powershell
docker compose up --build
```

Queda en <http://localhost:8080>. Para borrar también los datos: `docker compose down -v`.

## Cuentas de prueba

En `/entrar` hay un botón por cada rol que entra sin escribir nada. También se puede usar el formulario. La contraseña de todas es `Receso2026`.

| Rol | Correo | Qué tiene |
|---|---|---|
| Estudiante | `valeria@receso.test` | Pedidos viejos y dos lugares de entrega |
| Cafetería | `rosa@receso.test` | Fonda La Pausa, con pedidos en la cocina |
| Cafetería | `ivan@receso.test`, `dayra@receso.test` | Café Entreclases y Jugos El Patio |
| Repartidor | `kevin@receso.test` | Libre, listo para tomar un pedido |
| Repartidor | `yaritza@receso.test` | Lleva un pedido en camino |
| Administrador | `admin@receso.test` | Todo |

Cupones: `RECESO20` (20 %), `PRIMERA` (10 %) y `VENCIDO`, que debe fallar.

Cada rol usa su propia cookie, así que los cuatro paneles se pueden abrir a la vez en el mismo navegador.

> El modo demostración (`APP_DEMO` en `.env`) deja entrar sin contraseña. Fuera de clase debe ir en `false`: desaparecen los botones, `/auth/demo` y la consola del banco.

## Probar el webhook

Desde la consola del banco, en <http://localhost:8080/banco/consola>, o desde la terminal:

```powershell
php tools/simular_pago.php aprobar
php tools/simular_pago.php duplicar
php tools/simular_pago.php firma-falsa
```

Cada uno usa el último pedido sin pagar. El primero lo paga. El segundo manda el mismo aviso dos veces y solo cuenta el primero. El tercero responde 401. Todo queda en **Administración, Avisos del banco**.

## Pruebas y calidad

En Windows basta con abrir `probar.bat`. Con Composer en la terminal:

```powershell
composer test
composer stan
composer estilo
```

Las pruebas usan otra base de datos, `receso_pruebas`, y no tocan la de la demo. PHPStan corre en nivel 8 y el estilo es PSR-12. GitHub Actions corre las tres cosas en cada cambio.

## Carpetas

```
public/       Lo único que Apache publica: index.php, estilos, JavaScript y /docs
src/
  Nucleo/        Router, petición, respuesta, contenedor, validador, PDO
  Middleware/    Sesión, rol y límite de peticiones
  Controladores/ Reciben la petición y responden
  Servicios/     Las reglas del negocio
  Repositorios/  El SQL, siempre con consultas preparadas
  Dominio/       Estados, roles y dinero
  Seguridad/     JWT, CSRF y límites
  TiempoReal/    Servidor WebSocket y permisos de canales
vistas/       Plantillas HTML
banco/        El banco simulado: otro sitio, con su propia base de datos
bin/          Instalar y encender el WebSocket
database/     schema.sql y seed.sql
tests/        Unidad e integración
```

## Créditos

Iconos de [Lucide](https://lucide.dev) (ISC), tipografías Gabarito y Figtree (OFL), mapas de [OpenStreetMap](https://www.openstreetmap.org/copyright) con [Leaflet](https://leafletjs.com), documentación con Swagger UI (Apache 2.0). Las fotos son de Wikimedia Commons: [autores y licencias](docs/creditos-fotos.md).
