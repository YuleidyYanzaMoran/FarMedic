# Seguridad del módulo de autenticación y autorización — bitácora de implementación

Documento único del endurecimiento del módulo de autenticación y autorización de FarMedic. Reúne el alcance, la bitácora por requisito, las decisiones de diseño, las justificaciones de lo que quedó fuera, el diagnóstico de rutas y lo que depende del despliegue.

## 1. Alcance y estados

Se implementaron 12 de 17 requisitos de seguridad (RS-01 a RS-17), derivados del análisis SQUARE del informe del proyecto. Los otros 5 se declaran fuera de alcance con justificación (sección 6).

| Estado | Referencia | Commit |
|---|---|---|
| **Antes** | etiqueta `baseline-seguridad` (rama `main`) | `2350767` |
| **Después** | rama `seguridad/modulo-auth`, 13 commits sobre el estado anterior | `a79e6d0` |

La etiqueta no se mueve: permite observar el sistema tal como estaba y probar cada requisito dos veces con la misma petición, una en cada estado. La rama no se une a `main` hasta terminar la verificación del estado anterior (al unirse se dispara el despliegue).

Convenciones:
- Un requisito = un commit = una prueba automática = una entrada de esta bitácora.
- Mensajes de commit en inglés, con sufijo `- RS-nn` (convención del repositorio).
- No se modificó el frontend.
- Las pruebas automáticas usan SQLite en memoria (`phpunit.xml`); el sistema real usa PostgreSQL.

| Commit | RS | Cambio |
|---|---|---|
| `2872cf8` | preparación | Seeder de 4 cuentas de prueba por variables de entorno |
| `8eaec1e` | RS-10 | Sin credenciales por defecto; administrador desde `SEED_ADMIN_PASSWORD` |
| `33490a4` | RS-01 | `UsuarioPolicy`: solo el administrador o el propio usuario modifica |
| `afd4174` | RS-02 | Consulta de usuario: dueño o administrador; empleado solo contacto con pedido activo a domicilio |
| `5fd7879` | RS-03 | `RecetaPolicy`: propiedad derivada de la venta o el pedido |
| `7255846` | RS-06 | 5 fallos por correo e IP → bloqueo de 15 minutos (429) |
| `d35941e` | RS-08 | 3 registros de cliente por IP por hora |
| `fc849ba` | RS-11 | Token con expiración de 480 minutos y poda |
| `5efe2fe` | RS-04 | Filtro `activo` (401) y revocación de tokens al desactivar |
| `91ecc5e` | RS-05 | No se puede desactivar al último administrador activo (422) |
| `3483168` | RS-07 | Contraseña de al menos 8 caracteres y fuera de una lista local de 10 000 comunes |
| `9c465c3` | RS-15 | Tabla `eventos_seguridad` y registro de eventos |
| `a79e6d0` | RS-14 | Se cierran `/sanctum/csrf-cookie` y `storage/{path}` |

Resultado: suite completa en verde, 89 pruebas (el estado anterior tenía 15).

## 2. Trazabilidad riesgo → requisito

| Riesgo | Descripción | Nivel | RS |
|---|---|---|---|
| R1 | Captura de la cuenta de administrador por `PUT` | Crítico | RS-01 |
| R2 | Acceso a recetas ajenas | Crítico | RS-03 |
| R3 | Teléfono y dirección de otros usuarios | Alto | RS-02 |
| R4 | Usuario desactivado conserva acceso | Alto | RS-04 (y RS-01) |
| R5 | Fuerza bruta | Alto | RS-06, RS-07 (RS-17 fuera) |
| R6 | Robo o reutilización de token | Alto | RS-11 (RS-12 y RS-13 fuera) |
| R7 | Credenciales por defecto | Alto | RS-10 |
| R8 | Toma de cuenta vía Google | Medio | RS-09 (fuera) |
| R9 | Sin registro de accesos | Medio | RS-15 |
| R10 | Creación masiva de cuentas | Medio | RS-08 |
| R11 | Pérdida de la cuenta de administrador | Medio | RS-05 |
| R12 | Pérdida de cuenta al recuperar | Medio | RS-16 (fuera) |
| R13 | Superficie de rutas innecesaria | Bajo | RS-14 |

## 3. Cuentas de prueba (preparación)

Commit `2872cf8`. Prueba: `Backend/tests/Feature/CuentasPruebaSeederTest.php`.
- **Archivos:** `config/cuentas_prueba.php`, `database/seeders/CuentasPruebaSeeder.php`, `DatabaseSeeder.php`, `.env.example`.
- **Cambio:** seeder idempotente (`updateOrCreate` por correo) de administrador, empleado (sucursal Matriz), cliente A y cliente B, más un pedido a domicilio `pendiente` del cliente A en Matriz. Correos y contraseñas vienen de variables `SEED_TEST_*`; si falta alguna de las 8, no crea nada.
- **Decisiones:** seeder y no migración; una contraseña por cuenta; `DatabaseSeeder` lo invoca (corre en cada despliegue, por eso es condicional e idempotente).

## 4. Entradas por requisito

### RS-10 — Sin credenciales por defecto en el repositorio
Commit `8eaec1e`. Prueba: `AdminInicialSeederTest.php` (4 casos).
- **Archivos:** `config/admin_inicial.php` (nuevo), `database/seeders/DatabaseSeeder.php`, `.env.example`, `Docs/AUTH_CREDENTIALS.md`, `Docs/despliegue.md`.
- **Antes:** `Hash::make('<literal>')` en `DatabaseSeeder`, y el mismo literal publicado en la documentación. `despliegue.md` traía además valores que parecían reales de `APP_KEY` y de la conexión a la base de datos.
- **Cambio:** la contraseña del administrador viene de `SEED_ADMIN_PASSWORD` (leída vía `config()`, porque `config:cache` anula `env()` fuera de los archivos de configuración). Sin valor y sin administrador existente, no se crea y avisa. `firstOrCreate` no pisa un administrador existente, así que una rotación posterior persiste. La documentación nombra la variable, no el valor.
- **Decisiones:** solo la versión vigente; no se reescribe el historial. El historial de git conserva el literal anterior, que se declara comprometido y debe cambiarse en todo entorno desplegado (junto con la contraseña de la base de datos y `APP_KEY`).
- **Verificación:** búsqueda del literal anterior en el repositorio sin coincidencias; prueba que falla si un seeder contiene `Hash::make('…')`.

### RS-01 — Solo el administrador modifica datos de otros usuarios
Commit `33490a4`. Prueba: `UsuarioPropiedadTest.php` (8 casos).
- **Archivos:** `app/Policies/UsuarioPolicy.php` (nuevo), `UsuarioController::update`. La ruta no cambia.
- **Antes:** cualquier usuario autenticado, incluido un cliente, modificaba a cualquiera (correo, contraseña, estado, sucursal) con 200.
- **Cambio:** `Gate::authorize('update')`: solo el administrador o el propio usuario; si no, 403. El administrador edita todo y fija contraseñas ajenas. El resto solo `nombre`, `telefono` y `direccion` (esta, solo cliente). Si envía `email`, `password`, `sucursal_id`, `rol_id` o `activo`, recibe 403 explícito.
- **Decisiones:** 403 explícito en lugar de ignorar campos en silencio, para que la prueba sea inequívoca. La contraseña propia se cambia solo por `/auth/me/password`. El rol sigue por `PATCH /usuarios/{usuario}/rol` (ya exclusivo del administrador). El frontend solo llama a este endpoint desde la interfaz de administración: sin impacto.

### RS-02 — Consulta de datos de usuario restringida
Commit `afd4174`. Prueba: `UsuarioConsultaTest.php` (8 casos).
- **Archivos:** `UsuarioPolicy` (`view`, `verContactoEntrega`), `app/Http/Resources/ContactoEntregaResource.php` (nuevo), `UsuarioController::show`.
- **Antes:** `GET /api/usuarios/{id}` devolvía el registro completo a cualquier usuario autenticado.
- **Cambio:** administrador y propietario ven el registro completo. El empleado ve solo `{nombre, telefono, direccion}` y únicamente si existe un pedido del cliente con entrega a domicilio, estado `pendiente` o `en_camino` y de su sucursal. Cualquier otro caso, 403.
- **Decisiones:** solo pedidos activos (la consulta del historial es otra funcionalidad). El empleado solo accede a clientes. El recurso va sin envoltorio para mantener el formato plano de la API.

### RS-03 — Consulta de recetas restringida
Commit `5fd7879`. Prueba: `RecetaAccesoTest.php` (8 casos).
- **Archivos:** `app/Policies/RecetaPolicy.php` (nuevo), `RecetaController::show`. Sin migración.
- **Antes:** `GET /api/recetas/{id}` devolvía la receta a cualquier usuario autenticado.
- **Cambio:** la propiedad se deriva de la venta o el pedido que referencia la receta. Administrador siempre; cliente si es el cliente de alguna venta o pedido vinculado; empleado si alguno es de su sucursal; el resto, 403.
- **Casos borde:** (1) receta sin venta ni pedido: solo empleados y administrador, nunca un cliente; (2) venta de mostrador sin cliente: solo empleados de esa sucursal y administrador; (3) el cliente sigue siendo dueño si la venta se anula o el pedido se cancela.
- **Decisión de diseño:** se eligió derivar la propiedad (sin columna nueva) porque evita una migración y una segunda fuente de verdad.
- **Limitaciones:** una receta huérfana no la ve ni quien la subió. Si algún día se sirve la imagen por un endpoint, debe aplicar la misma política.

### RS-06 — Bloqueo por intentos fallidos
Commit `7255846`. Prueba: `LoginBloqueoTest.php` (6 casos).
- **Archivos:** `AuthController::login`, `bootstrap/app.php` (`TRUSTED_PROXIES`), `.env.example`.
- **Antes:** sin límite de intentos.
- **Cambio:** `RateLimiter` con clave `correo|IP`. Cinco fallos consecutivos y el sexto intento responde 429 con `Retry-After` (hasta 900 s). Un correo inexistente cuenta y responde igual. Un acceso correcto reinicia el contador. Los errores de validación (422) no cuentan.
- **Decisiones:** clave combinada cuenta más IP, para que un atacante no pueda bloquear a propósito la cuenta del administrador. El limitador va dentro del controlador y no como middleware `throttle`, porque este cuenta todas las peticiones y el requisito pide fallos consecutivos. Durante el bloqueo se rechaza incluso la clave correcta. La caché es `database`, compartida entre procesos.
- **Dependencia de despliegue:** detrás de un proxy, `$request->ip()` es la IP del proxy salvo que se confíe en él. Ver sección 8.

### RS-08 — Límite de registros por IP
Commit `d35941e`. Prueba: `RegistroLimiteTest.php` (2 casos).
- **Archivos:** `AppServiceProvider` (limitador `registro`), `routes/api.php`.
- **Antes:** registro sin límite.
- **Cambio:** `Limit::perHour(3)` por IP en `POST /api/auth/register/cliente`; el cuarto registro en una hora responde 429. Cuenta todas las peticiones a la ruta, incluidas las que fallan la validación.
- **Decisión:** middleware nativo `throttle`, porque aquí se limita el volumen total y no los fallos. Depende de `TRUSTED_PROXIES` en el despliegue.

### RS-11 — Expiración de tokens
Commit `fc849ba`. Prueba: `TokenExpiracionTest.php` (3 casos).
- **Archivos:** `config/sanctum.php` (`expiration` en 480), `routes/console.php` (poda diaria), `docker/start.sh` (poda en cada arranque).
- **Antes:** `'expiration' => null`; un token robado valía para siempre.
- **Cambio:** expiración de 480 minutos (valor literal, no variable de entorno, para que no derive). La prueba comprueba que un token funciona a los 479 minutos y responde 401 a los 481. Se programa `sanctum:prune-expired --hours=24`.
- **Decisión:** el contenedor del despliegue no ejecuta el planificador (solo `php-fpm` y `nginx`), así que se añade también la poda al arranque. Los tokens vencidos se rechazan igual; la poda solo evita que la tabla crezca.
- **Limitación:** la cookie del frontend dura 7 días y el token 8 horas; al vencer, la interfaz recibirá 401 (el frontend queda fuera de alcance).

### RS-04 — Usuario desactivado pierde el acceso
Commit `5efe2fe`. Prueba: `UsuarioDesactivadoTest.php` (4 casos).
- **Archivos:** `app/Http/Middleware/EnsureUserIsActive.php` (nuevo, alias `activo`), `bootstrap/app.php`, `routes/api.php`, `UsuarioController`.
- **Antes:** desactivar solo ponía `activo=false`; el token seguía válido y las rutas de solo token no comprobaban el estado.
- **Cambio:** (1) al desactivar, por `DELETE` o por `PUT activo=false`, se eliminan todos sus tokens; (2) el filtro `activo` va tras `auth:sanctum` en los tres grupos autenticados y responde 401 «Usuario inactivo». Se verificó por script que ninguna ruta `auth:sanctum` carece del filtro.
- **Decisiones:** 401 en lugar del 403 que daba el filtro de rol. La revocación también cubre el camino `PUT`. La autoactivación ya la bloquea RS-01. El inicio de sesión con contraseña correcta de un usuario inactivo sigue dando 403.

### RS-05 — Protección del último administrador
Commit `91ecc5e`. Prueba: `UltimoAdminTest.php` (5 casos).
- **Archivos:** `UsuarioController` (`destroy`, `update`, método privado `protegerUltimoAdmin`).
- **Antes:** `DELETE` y `PUT activo=false` desactivaban a cualquier administrador, incluido el último.
- **Cambio:** si el usuario a desactivar es un administrador activo y no queda otro administrador activo, responde 422. Mismo criterio que el cambio de rol, y se aplica a ambos caminos.
- **Decisiones:** el chequeo se hace sobre el objetivo, no sobre quien actúa. Con dos o más administradores activos se puede desactivar a uno, incluido uno mismo; los administradores inactivos no cuentan.

### RS-07 — Política de contraseñas
Commit `3483168`. Prueba: `PoliticaContrasenasTest.php` (12 casos).
- **Archivos:** `app/Rules/ContrasenaSegura.php` (nuevo), `resources/security/contrasenas-comunes.txt` (nuevo, 10 001 entradas), `AuthController`, `UsuarioController`.
- **Antes:** solo `min:8`; aceptaba `12345678` y similares.
- **Cambio:** regla propia de al menos 8 caracteres y que la contraseña no esté en la lista local de las 10 000 más comunes (sin distinguir mayúsculas). Aplica al registro de cliente, al cambio propio, a la alta de usuarios y a la contraseña fijada por el administrador.
- **Decisiones:** lista local en lugar de la regla `uncompromised()` de Laravel, que consulta una API externa y no funciona sin internet. Fuente de la lista: SecLists, `10k-most-common.txt` (licencia MIT).

### RS-15 — Registro de eventos de seguridad
Commit `9c465c3`. Prueba: `BitacoraSeguridadTest.php` (7 casos).
- **Archivos:** migración `create_eventos_seguridad_table`, `app/Models/EventoSeguridad.php`, `app/Support/BitacoraSeguridad.php` (punto único de registro), `AuthController`, `UsuarioController`, `RoleMiddleware`, `EnsureUserIsActive`, `bootstrap/app.php`.
- **Antes:** no existía registro de eventos de seguridad.
- **Cambio:** tabla `eventos_seguridad` (usuario y objetivo nulables, acción, resultado, IP, agente, detalle de hasta 255 caracteres, `created_at`). Acciones: `login` (exitoso, fallido, bloqueado; también Google), `logout`, `cambio_contrasena`, `cambio_rol`, `desactivacion` y `acceso_denegado` (rol insuficiente, usuario inactivo y todo 403 de políticas).
- **Decisiones:** registro manual, porque el login usa `Hash::check` y no emite los eventos de Laravel. No se guarda el correo tecleado en un login fallido (el usuario se enlaza solo si la cuenta existe), para no capturar contraseñas escritas por error en ese campo. El detalle solo lleva texto fijo o `MÉTODO plantilla-de-ruta`: nunca cuerpo, consulta, contraseñas ni tokens. Un fallo al escribir la bitácora no interrumpe la petición. Solo se inserta, sin actualizar.
- **Limitaciones:** sin retención ni rotación, y sin consulta por API o interfaz. La tabla crece con cada 403.

### RS-14 — Superficie de rutas acotada
Commit `a79e6d0`. Prueba: `SuperficieRutasTest.php` (4 casos).
- **Archivos:** `config/sanctum.php` (`'routes' => false`), `config/filesystems.php` (disco `local`, `'serve' => false`).
- **Antes:** Sanctum registraba `GET /sanctum/csrf-cookie` (sin uso: el sistema es Bearer y el frontend no la invoca) y Laravel registraba `GET|PUT /storage/{path}` para servir el disco privado donde se guardan las imágenes de recetas.
- **Cambio:** ambas rutas dejan de existir (404). Las demás rutas, el ingreso y `/up` siguen igual. El total de rutas pasa de 78 a 76.
- **Decisiones:** se cierra exactamente lo acordado. No se tocan `GET /api/user` (alias documentado de `auth/me`) ni las rutas públicas de catálogo. Proteger rutas abiertas queda como hallazgo aparte (sección 7).
- **Relación con RS-03:** ya no hay ninguna ruta que pueda servir la imagen de la receta.

## 5. Verificación reproducible

- **Pruebas automáticas:** `cd Backend && php artisan test` (89 pruebas en la rama).
- **Comparación antes/después:** cada requisito se prueba con la misma petición contra la API en la etiqueta `baseline-seguridad` y en la rama. Los resultados esperados por requisito están en la sección 4 (antes → después).

## 6. Requisitos fuera de alcance

Estos cinco requisitos se declaran fuera de alcance. Todos exigen cambios en el flujo de inicio de sesión con Google, en el cliente (frontend) o en la infraestructura de correo, que esta práctica no modifica.

| RS | Exige | Por qué queda fuera |
|---|---|---|
| RS-09 | Vincular una cuenta de Google solo si el correo está verificado | Hoy el callback enlaza la cuenta por correo cuando no encuentra el identificador de Google. Cambiarlo exige rehacer el flujo federado y añadir una confirmación en el cliente. |
| RS-17 | Rechazar respuestas OAuth que el mismo navegador no inició | El flujo usa Socialite sin estado (`stateless`). Validar el origen exige rediseñar el flujo federado, igual que RS-09; ambos se tratan juntos. |
| RS-12 | Sacar el token de la URL | El callback devuelve el token como parámetro de consulta al frontend. Cambiar el retorno exige modificar el cliente, cuya modificación no está permitida en esta práctica. |
| RS-13 | Hacer el token inaccesible a scripts | Exige guardarlo en una cookie `httpOnly` y reestructurar la sesión en el cliente. |
| RS-16 | Recuperar la contraseña por un enlace de un solo uso | Requiere un servidor de correo, que el sistema no tiene. Mientras tanto, el administrador restablece las contraseñas (vía `PUT /usuarios/{id}`, sujeta a RS-07). |

## 7. Decisiones vigentes y hallazgos fuera de los 17 requisitos

Decisiones tomadas durante la implementación:
- **RS-02:** el empleado ve contacto solo por pedidos activos a domicilio de su sucursal. Resuelve la diferencia entre la tabla del informe («pedidos activos») y la corrección del informe («pedidos con entrega»).
- **Contraseñas:** la contraseña propia se cambia solo por `/auth/me/password`; el administrador fija contraseñas ajenas por `PUT /usuarios/{id}` sin pedir la anterior, y RS-07 aplica también ahí.
- **RS-05:** el chequeo cubre todos los caminos que desactivan.
- **RS-14:** se cierra solo `/sanctum/csrf-cookie` y `storage/{path}`; proteger rutas abiertas es otra decisión.

Hallazgos abiertos, fuera de los 17 requisitos (no se modificaron):
- `GET /api/user` duplica `GET /api/auth/me`; se dejó abierta porque el vault la documenta como alias.
- `POST /api/recetas` permite a cualquier usuario autenticado crear recetas (archivo de hasta 5 MB) sin restricción por rol: posible abuso de almacenamiento.
- `GET /api/farmacia`, `GET /api/sucursales` y `GET /api/roles` son públicas; conviene revisar qué campos exponen.
- `GET /` devuelve la vista de bienvenida por defecto de Laravel (cosmético).

## 8. Dependencias de despliegue

Antes de desplegar la rama:
- **`TRUSTED_PROXIES`:** sin definirlo, `$request->ip()` es la IP del proxy y RS-08 limitaría a 3 registros por hora a todo el sistema. Con `*`, un cliente podría falsear `X-Forwarded-For` y evadir RS-06 y RS-08. Hay que confirmar cómo el proxy reescribe la cabecera y fijar `*` o los rangos de IP.
- **Variables de entorno:** definir `SEED_ADMIN_PASSWORD` y las 8 variables `SEED_TEST_*` en el entorno desplegado.
- **Rotación de credenciales:** el historial conserva el valor anterior de la contraseña del administrador. Rotar esa contraseña, la de la base de datos y `APP_KEY` (esta última invalida las sesiones y los datos cifrados).
- **Migración de RS-15:** corre sola con `docker/start.sh`.
