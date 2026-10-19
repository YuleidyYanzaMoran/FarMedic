---
status: stable
code_path: Backend/app/Models/Receta.php
---

# Receta

**Qué**: Respaldo de receta médica para [[venta]]s o [[pedido]]s que contienen medicamentos con `requiere_receta=true`.
**Por qué**: RF-07 exige imagen o número de receta antes de confirmar la transacción cuando algún medicamento la requiere.

## Atributos

| Campo | Tipo | Descripción |
|-------|------|-------------|
| `id` | int (pk) | |
| `numero` | string nullable | Número de receta si se ingresó manualmente |
| `imagen_url` | string nullable | URL de la imagen subida (storage local) |
| `doctor` | string nullable | Nombre del médico que la emitió |
| `fecha_emision` | date nullable | |
| `observaciones` | text nullable | |
| `created_at` | timestamp | |

## Relaciones

| Tipo | Con | Detalle |
|------|-----|---------|
| 1 → 0..1 | [[venta]] | `venta.receta_id` |
| 1 → 0..1 | [[pedido]] | `pedido.receta_id` |

## Reglas e invariantes

- Al menos uno entre `numero` y `imagen_url` debe estar presente (CHECK constraint o validación a nivel app).
- Una receta se asocia a **UNA sola transacción** (venta o pedido), no a múltiples.
- Almacenamiento de imágenes: filesystem Laravel local (ver [[stack]]).
- `imagen_url` referencia path relativo bajo `storage/app/private/recetas/` (no público).

## Tabla SQL

`recetas`

## Relacionado

[[venta]] [[pedido]] [[medicamento]] [[data-model]]

## Propiedad y acceso (rama seguridad/modulo-auth)
La receta no tiene columna de propietario: la propiedad se **deriva** de la venta o el pedido que la referencia (`receta_id`), sin migracion.

- Administrador: siempre.
- Cliente: si es el `cliente_id` de alguna venta o pedido vinculado (sigue siendo dueno aunque la venta se anule o el pedido se cancele).
- Empleado: si alguna venta o pedido vinculado es de su sucursal.
- Receta sin venta ni pedido: solo empleados y administrador, nunca un cliente.
- Venta de mostrador sin cliente: solo empleados de esa sucursal y administrador.
- Cualquier otro caso: 403 (`RecetaPolicy::view`).

Limitacion: una receta huerfana no la ve ni quien la subio. Si se agrega un endpoint que sirva la imagen, debe aplicar la misma politica; hoy ninguna ruta la sirve (se cerro `storage/{path}`). Ver [[seguridad]].
