---
status: stable
code_path: Backend/app/Http/Controllers/Api/AuthController.php, Frontend/hooks/use-auth.tsx, Frontend/app/auth/callback/page.tsx
---

# Autenticación — Google OAuth + Login tradicional

**Qué**: Sistema de auth con dos canales: login tradicional (email + password) y Google OAuth para todos los roles ([[usuario]] interno + [[cliente]] externo).
**Por qué**: Decisión de stack: todo el flujo de auth vive en backend (Laravel Socialite + Sanctum) para simplificar tokens, sesiones y políticas.

## Estrategia

| Aspecto | Valor |
|---------|-------|
| OAuth library | Laravel Socialite |
| Token strategy | Sanctum personal access tokens (Bearer) |
| Flow | **Server-side** — el navegador del usuario navega al backend, que redirige a Google y procesa el callback |
| Frontend recibe | Token Bearer via redirect con query param (`?token=XYZ`) |
| Persistencia Frontend | `localStorage` (`auth_token`, `auth_user`) vía `AuthContext` |
| Tabla persistencia tokens | `personal_access_tokens` (migración de Sanctum) |
| Modelo con `HasApiTokens` | [[usuario]] (`Backend/app/Models/Usuario.php`) |

## Variables de entorno (`Backend/.env`)

| Variable | Origen | Uso |
|----------|--------|-----|
| `GOOGLE_CLIENT_ID` | Google Cloud Console | Identifica la app |
| `GOOGLE_CLIENT_SECRET` | Google Cloud Console | Firma para intercambio |
| `GOOGLE_REDIRECT_URI` | `http://localhost:8000/auth/google/callback` | Callback Socialite |
| `FRONTEND_URL` | `http://localhost:3000` | Destino final tras OAuth |

### Fix Desarrollo (Windows/SSL)
En `config/services.php` se configuró `'guzzle' => ['verify' => false]` para evitar el error `cURL 60 (SSL certificate problem)` común en entornos locales sin `cacert.pem` configurado.

## Integración Frontend

Implementada mediante `AuthContext` en `Frontend/hooks/use-auth.tsx`:
- **AuthProvider**: Envuelve la app en `layout.tsx`, recupera sesión al cargar.
- **useAuth**: Hook para acceder a `user`, `token`, `login()` y `logout()`.
- **Protección**: `app/(private)/layout.tsx` redirige a `/login` si no hay token activo.
- **Redirección OAuth**: `app/auth/callback/page.tsx` procesa el token de la URL y solicita datos del usuario a `/api/auth/me`.

## Flujo OAuth (server-side)

```
1.  [Frontend]   GET → http://localhost:8000/auth/google/redirect
2.  [Backend]    Socialite redirect → Google
3.  [Google]     Consent → Callback (8000)
4.  [Backend]    Valida, findOrCreate Usuario, genera Sanctum Token
5.  [Backend]    302 → http://localhost:3000/auth/callback?token=...
6.  [Frontend]   Guarda token, navega a /dashboard
```

## Estado de implementación

| Pieza | Estado |
|-------|--------|
| Google Cloud OAuth client | ✅ Creado y activo |
| Sanctum + Socialite | ✅ Configurado y funcional |
| Formulario dinámico Login/Registro | ✅ `Frontend/app/(public)/login/page.tsx` |
| Protección de rutas privadas | ✅ `Frontend/app/(private)/layout.tsx` |
| Logout centralizado | ✅ Limpia localStorage y revoca en backend |

## Códigos de error del callback OAuth

El callback Google nunca lanza al frontend con HTTP 500; siempre redirige a `${FRONTEND_URL}/auth/callback?error=<code>` y `app/auth/callback/page.tsx` los traduce a toast:

| `error` query param | Mensaje en frontend | Caso |
|---------------------|---------------------|------|
| `oauth_failed` | "Error al autenticar con Google" | Socialite no pudo extraer el usuario (token expirado, scope rechazado) |
| `usuario_inactivo` | "Usuario inactivo" | Usuario existe pero `activo=false` |
| `internal_error` | "Error interno en el servidor" | Excepción en `findOrCreate` o `createToken` |
| (otro) | "Ocurrió un error inesperado" | Fallback genérico |

## Debouncing de notificaciones (`use-auth.tsx`)

`AuthProvider.login()` evita disparar el toast `"Bienvenido, {nombre}"` dos veces en menos de 2 segundos vía un timestamp en `window._last_auth_toast`. Justificación: en dev mode con React Strict Mode el flujo OAuth (callback → fetchUser → login) podía emitir el toast dos veces.

## Relacionado

[[stack]] [[arquitectura]] [[usuario]] [[cliente]] [[rol]] [[api-contracts]] [[design-system]]

## Endurecimiento del modulo (rama seguridad/modulo-auth)
Controles de seguridad vigentes en el backend desde la rama `seguridad/modulo-auth`. Detalle en [[seguridad]] y en `Docs/seguridad/bitacora.md`.

- **Login**: 5 fallos consecutivos por correo e IP bloquean 15 minutos (429 con `Retry-After`). Un correo inexistente cuenta y responde igual.
- **Registro de cliente**: maximo 3 por IP por hora (429).
- **Sesion**: los tokens Sanctum expiran a los 480 minutos (8 horas, `config/sanctum.php`) y se podan (`sanctum:prune-expired`, diario y en cada arranque del contenedor). Esto supera la afirmacion anterior de tokens sin expiracion.
- **Usuario inactivo**: el filtro `activo` responde 401 en todas las rutas autenticadas, y desactivar a un usuario revoca todos sus tokens. El login con la contrasena correcta de un inactivo sigue dando 403.
- **Contrasenas**: al menos 8 caracteres y fuera de una lista local de 10 000 comunes (`ContrasenaSegura`). Aplica al registro, al cambio propio, a la alta de usuarios y a la contrasena fijada por el administrador.
- **Administrador inicial**: la contrasena ya no esta en el codigo ni en la documentacion; viene de `SEED_ADMIN_PASSWORD`. Sin ella y sin administrador existente, el seeder no lo crea.
- **Eventos de seguridad**: la tabla `eventos_seguridad` registra login (exitoso, fallido, bloqueado), logout, cambio de contrasena, cambio de rol, desactivacion y acceso denegado, sin contrasenas ni tokens.
- **Rutas cerradas**: `/sanctum/csrf-cookie` y `storage/{path}` ya no existen (404).

### Variables de entorno agregadas

| Variable | Uso |
|---|---|
| `SEED_ADMIN_PASSWORD` | Contrasena del administrador inicial (`admin@farmedic.local`); sin valor por defecto |
| `SEED_TEST_*` (8 variables) | Correos y contrasenas de las 4 cuentas de prueba; si falta alguna, el seeder no crea ninguna |
| `TRUSTED_PROXIES` | IP real detras de un proxy (`*` o lista de IP o CIDR); vacio = no confiar. La usan los limites de login y registro |

### Fuera de alcance de esta rama (flujo con Google)

El callback sigue enlazando por correo cuando no encuentra el identificador de Google, usa Socialite sin estado y devuelve el token al frontend como parametro de consulta. Cambiarlo (vincular solo con correo verificado, validar el origen de la respuesta, sacar el token de la URL, cookie `httpOnly`) exige modificar el flujo federado y el cliente. Ver [[seguridad]].
