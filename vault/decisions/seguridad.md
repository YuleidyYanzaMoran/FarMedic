---
status: stable
code_path: Backend/app/Policies
---

# Seguridad del modulo de autenticacion y autorizacion

**Que**: controles de seguridad del backend sobre autenticacion y autorizacion, vigentes en la rama `seguridad/modulo-auth` (13 commits sobre la etiqueta `baseline-seguridad`).
**Por que**: el analisis de riesgos del proyecto encontro acceso indebido a datos de otros usuarios y a recetas, fuerza bruta, sesiones sin caducidad, credenciales por defecto y ausencia de registro de eventos. Se implementaron 12 de 17 requisitos (RS-nn); los otros 5 estan fuera de alcance.
**Detalle completo**: `Docs/seguridad/bitacora.md` (bitacora por requisito, decisiones, justificaciones y dependencias de despliegue).

## Controles vigentes

| RS | Control | Donde vive |
|---|---|---|
| RS-01 | Solo el administrador o el propio usuario modifica un usuario (403 si no) | `Backend/app/Policies/UsuarioPolicy.php`, `UsuarioController::update` |
| RS-02 | Consulta de usuario: dueno o administrador; empleado solo `{nombre, telefono, direccion}` con pedido activo a domicilio de su sucursal | `UsuarioPolicy`, `app/Http/Resources/ContactoEntregaResource.php` |
| RS-03 | Receta: propiedad derivada de la venta o el pedido que la referencia | `Backend/app/Policies/RecetaPolicy.php`, `RecetaController::show` |
| RS-04 | Usuario inactivo: 401 en toda ruta autenticada y tokens revocados al desactivar | `Backend/app/Http/Middleware/EnsureUserIsActive.php` (alias `activo`) |
| RS-05 | No se desactiva al ultimo administrador activo (422), en todos los caminos | `UsuarioController::protegerUltimoAdmin` |
| RS-06 | 5 fallos de login por correo e IP bloquean 15 minutos (429 con `Retry-After`) | `AuthController::login` (`RateLimiter`) |
| RS-07 | Contrasena: al menos 8 caracteres y fuera de una lista local de 10 000 comunes | `Backend/app/Rules/ContrasenaSegura.php`, `Backend/resources/security/contrasenas-comunes.txt` |
| RS-08 | Maximo 3 registros de cliente por IP por hora (429) | `AppServiceProvider` (limitador `registro`), `routes/api.php` |
| RS-10 | Sin credenciales por defecto: el administrador inicial sale de `SEED_ADMIN_PASSWORD` | `Backend/config/admin_inicial.php`, `DatabaseSeeder` |
| RS-11 | Token con expiracion de 480 minutos y poda de tokens vencidos | `Backend/config/sanctum.php`, `routes/console.php`, `docker/start.sh` |
| RS-14 | Se cierran `/sanctum/csrf-cookie` y `storage/{path}` (404) | `config/sanctum.php` (`routes`), `config/filesystems.php` (`serve`) |
| RS-15 | Registro de eventos de seguridad sin contrasenas ni tokens | `Backend/app/Support/BitacoraSeguridad.php`, tabla `eventos_seguridad` ([[data-model]]) |

## Fuera de alcance

RS-09 (vincular Google solo con correo verificado), RS-17 (rechazar respuestas OAuth no iniciadas), RS-12 (token fuera de la URL), RS-13 (token inaccesible a scripts) y RS-16 (recuperacion por enlace). Exigen cambios en el flujo de Google, en el frontend o en el correo. Justificacion en `Docs/seguridad/bitacora.md`.

## Relacionado

[[auth]] [[rbac]] [[api-contracts]] [[usuario]] [[receta]] [[data-model]]
