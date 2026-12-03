# Guía de estudio para la defensa — Bordados T&O, Sistema de Gestión de Ventas

> Todo lo que aparece aquí sale del código del repositorio (rama `mery`). Lo marcado **[COMPLETAR]** depende
> de tu documento escrito (perfil, metodología, institución): llénalo tú para que coincida con lo que entregaste.
> Regla de oro en la defensa: **si algo no está implementado, dilo y explica cómo lo harías.** El tribunal castiga
> más inventar que reconocer un límite.

---

## Índice

1. [El proyecto en 1 minuto (tu discurso de apertura)](#1-el-proyecto-en-1-minuto)
2. [Problema, objetivos y alcance](#2-problema-objetivos-y-alcance)
3. [Stack tecnológico y por qué](#3-stack-tecnológico-y-por-qué)
4. [Arquitectura: MVC en Laravel](#4-arquitectura-mvc-en-laravel)
5. [Base de datos](#5-base-de-datos)
6. [Módulos y reglas de negocio](#6-módulos-y-reglas-de-negocio)
7. [Seguridad](#7-seguridad)
8. [Concurrencia y transacciones](#8-concurrencia-y-transacciones)
9. [Pruebas](#9-pruebas)
10. [Despliegue (Docker e InfinityFree)](#10-despliegue)
11. [Teoría que te pueden preguntar](#11-teoría-que-te-pueden-preguntar)
12. [Limitaciones conocidas (prepárate para estas)](#12-limitaciones-conocidas)
13. [Banco de preguntas del tribunal con respuesta](#13-banco-de-preguntas-del-tribunal)
14. [Demostración en vivo: guion](#14-demostración-en-vivo-guion)
15. [Checklist del día anterior](#15-checklist-del-día-anterior)

---

## 1. El proyecto en 1 minuto

> "Bordados T&O es una microempresa que vende especialidades, emblemas y parches bordados para los clubes de
> Conquistadores y Aventureros. Llevaban ventas, pedidos e inventario de forma manual / con un sistema PHP sin
> estructura. Desarrollé un **sistema web de gestión de ventas** en **Laravel 12 (PHP 8.2) con MySQL**, con dos
> roles (Administrador y Vendedor) y los módulos de **clientes, catálogo, inventario, ventas con comprobante
> PDF, pedidos con adelanto, reportes, usuarios y búsqueda global**. El sistema controla el stock dentro de
> transacciones para que nunca quede negativo, protege contra los ataques más comunes (fuerza bruta, CSRF,
> XSS, inyección SQL) y está respaldado por **53 pruebas automáticas**. Ya tiene cargado el catálogo real del
> almacén: **517 productos con foto**."

Datos clave para memorizar:

| Dato | Valor |
|---|---|
| Framework | Laravel 12, PHP ≥ 8.2 |
| Base de datos | MySQL 8 / MariaDB (pruebas en SQLite en memoria) |
| Patrón | MVC (Modelo–Vista–Controlador) |
| Vistas | Blade + CSS y JS propios (sin frameworks de frontend) |
| Roles | Administrador, Vendedor |
| Tablas propias | 10: `usuarios`, `clientes`, `productos`, `ventas`, `venta_detalle`, `pedidos`, `pedido_items`, `precios_historial`, `inventario_ingresos`, `log_seguridad` |
| Controladores | 11 (Login, Dashboard, Búsqueda, Clientes, Productos, Inventario, Ventas, Factura, Pedidos, Reportes, Usuarios) |
| Middleware propios | 4 (`EsAdministrador`, `RolPermitido`, `UsuarioActivo`, `SecurityHeaders`) |
| Pruebas | 53 (52 de funcionalidad + 1 unitaria del PDF) |
| Catálogo real | 517 productos, 511 fotos `.webp`, del Excel *ALMACEN 2024* |
| Moneda / zona | Bolivianos (Bs), `America/La_Paz` |
| Hosting | InfinityFree (gratuito) + Docker para desarrollo |

---

## 2. Problema, objetivos y alcance

**[COMPLETAR con tu perfil]** — usa esta estructura:

- **Problema:** registro manual de ventas y pedidos → errores en el stock, pedidos olvidados o entregados tarde,
  no se sabe cuánto falta cobrar, no hay reportes de qué se vende más.
- **Objetivo general:** desarrollar un sistema web de gestión de ventas, pedidos e inventario para Bordados T&O.
- **Objetivos específicos** (cada uno se corresponde con un módulo, así es fácil defenderlos):
  1. Gestionar clientes (alta, edición, búsqueda, CI/NIT único).
  2. Gestionar el catálogo e inventario con alertas de stock bajo e historial de precios.
  3. Registrar ventas que descuenten stock automáticamente y generen comprobante PDF.
  4. Registrar pedidos con adelanto mínimo del 50 % y seguimiento por estado y fecha de entrega.
  5. Generar reportes por fecha, cliente, producto, categoría, color y periodo.
  6. Controlar el acceso por roles y proteger el sistema contra ataques comunes.
- **Alcance (lo que NO hace):** facturación fiscal electrónica del SIN, anulación de ventas, pagos en línea,
  compras a proveedores, contabilidad, app móvil nativa. Tenlo claro: es lo primero que preguntan.

**Origen del proyecto:** existía un sistema en PHP puro (*BORDADOSTEO*). Se reescribió en Laravel conservando el
diseño y las reglas, y corrigiendo errores que tenía (ver §6.10). Esto es un punto fuerte: puedes contar
**qué fallaba y cómo lo resolviste**.

---

## 3. Stack tecnológico y por qué

| Tecnología | Para qué | Por qué (respuesta corta) |
|---|---|---|
| **PHP 8.2** | Lenguaje del servidor | Hosting barato/gratis en todas partes, el sistema anterior ya era PHP. |
| **Laravel 12** | Framework MVC | Trae resuelto lo que en PHP puro se hace a mano: rutas, validación, ORM, CSRF, sesiones, hash de contraseñas, límite de peticiones, migraciones y pruebas. Menos código propio = menos errores de seguridad. |
| **Eloquent (ORM)** | Acceso a la base | Consultas parametrizadas (evita inyección SQL), relaciones (`hasMany`, `belongsTo`), *scopes* reutilizables. |
| **Blade** | Plantillas | Escapa el HTML automáticamente con `{{ }}` (evita XSS), herencia de layouts. |
| **MySQL** | Base de datos relacional | Datos estructurados con relaciones fuertes (venta–detalle–producto), transacciones ACID, bloqueo de filas. |
| **Composer** | Dependencias | Gestor estándar de PHP. Solo 2 dependencias de producción: `laravel/framework` y `laravel/tinker`. |
| **PHPUnit 11** | Pruebas | Integrado en Laravel (`php artisan test`). |
| **Docker / Docker Compose** | Entorno de desarrollo | Levanta PHP 8.3 + MySQL 8 iguales en cualquier PC sin instalar nada. |
| **PDF propio (`SimplePdf`)** | Comprobantes y reportes | Sin librerías externas: escribe el formato PDF directamente (Helvetica, WinAnsi para tildes y ñ, varias páginas). Funciona en hosting gratuito sin extensiones extra. |
| **JS vanilla (`public/js/app.js`)** | Menú, confirmaciones, impresión | Archivo externo porque la política CSP prohíbe scripts en línea. |

**¿Por qué no Node/React/Django?** Respuesta: el negocio necesita un sistema de gestión con formularios, no una
SPA; Laravel corre en hosting PHP gratuito; renderizar en el servidor es más simple de mantener y más seguro
para un equipo de una persona.

---

## 4. Arquitectura: MVC en Laravel

```
Navegador ──HTTP──> public/index.php ──> Middleware ──> Ruta (routes/web.php) ──> Controlador
                                                                                     │
                                          Vista Blade  <── datos ── Modelo Eloquent ─┘── MySQL
```

### Ciclo de una petición (explícalo con un ejemplo: "registrar una venta")

1. El navegador envía `POST /ventas` con el token CSRF.
2. **Middleware** del grupo `web`: sesión, verificación CSRF, `SecurityHeaders`.
3. **Middleware de la ruta**: `auth` (¿hay sesión?), `activo` (¿el usuario sigue activo?), `throttle:app` (≤ 60 peticiones/min).
4. La ruta llama a `VentaController@store`.
5. El controlador **valida** (`$request->validate`), abre una **transacción**, bloquea los productos, verifica stock, crea `Venta` y `VentaDetalle`, descuenta stock.
6. Redirige a la vista de la factura (`facturas/show.blade.php`).

### Estructura de carpetas que debes saber señalar

| Carpeta / archivo | Contenido |
|---|---|
| `routes/web.php` | Todas las rutas, agrupadas por middleware (invitado, autenticado, solo admin). |
| `app/Http/Controllers/` | Lógica de cada módulo. |
| `app/Http/Middleware/` | `EsAdministrador`, `RolPermitido`, `UsuarioActivo`, `SecurityHeaders`. |
| `app/Models/` | 10 modelos Eloquent con relaciones, *casts*, *scopes* y reglas (p. ej. `Pedido::adelantoMinimo`). |
| `app/Support/SimplePdf.php`, `Pdfs.php` | Generador de PDF y plantillas de factura/historial. |
| `app/Exceptions/VentaRechazada.php` | Excepción de negocio: su mensaje se muestra al usuario y revierte la transacción. |
| `app/Providers/AppServiceProvider.php` | Límites de peticiones (`RateLimiter`) y contadores de alertas de la barra superior (*View Composer*). |
| `app/helpers.php` | `dinero()`, `fechaCorta()`, `iniciales()`, `icono()`. |
| `bootstrap/app.php` | Registro de middleware y registro de errores CSRF (419) en la bitácora. |
| `config/seguridad.php` | Parámetros de seguridad configurables por `.env`. |
| `database/migrations/` | 7 migraciones (esquema versionado). |
| `database/seeders/` | Datos de demostración + catálogo real. |
| `resources/views/` | Vistas Blade por módulo. |
| `tests/` | Pruebas automáticas. |

### Conceptos de Laravel que usaste (y te pueden pedir que expliques)

- **Route Model Binding:** `/ventas/{venta}/factura` → Laravel busca la `Venta` por id y devuelve 404 si no existe.
- **Route::resource:** genera rutas CRUD estándar (`index`, `store`, `edit`, `update`, `destroy`).
- **Middleware:** filtros que se ejecutan antes/después del controlador.
- **Validación:** `$request->validate([...])` con reglas (`required`, `integer`, `exists:clientes,id`, `Rule::in`, regex del celular `^[67]\d{7}$`).
- **Eloquent:** relaciones, `casts` (`'password' => 'hashed'`), *scopes* (`Producto::activos()->stockBajo()`), *accessors* (`$pedido->saldo`, `$pedido->atrasado`).
- **Eager loading:** `Venta::with(['cliente','detalles.producto'])` → evita el problema **N+1** de consultas.
- **Migraciones y seeders:** el esquema está en código y versionado en Git.
- **Sesión:** el carrito de venta y de pedido se guarda en la sesión del usuario.
- **Paginación:** listados de 25 en 25 (`paginate(25)`).

---

## 5. Base de datos

### Modelo entidad–relación (dibújalo en la pizarra)

```
usuarios 1──N ventas N──1 clientes 1──N pedidos
              │                          │
              1                          1
              │                          │
              N                          N
        venta_detalle N──1 productos 1──N pedido_items
                              │
                              1──N precios_historial N──1 usuarios

pedidos N──1 ventas   (venta con la que se facturó el pedido, opcional)
log_seguridad          (bitácora, sin relaciones)
```

### Tablas

| Tabla | Campos clave | Notas |
|---|---|---|
| `usuarios` | `usuario` (único), `password` (bcrypt), `rol` VARCHAR, `estado` ENUM | Login solo por nombre de usuario (letras, números, punto, guion y guion bajo; sin correo). La migración `usuarios_sin_correo` renombró las cuentas que usaban un correo (p. ej. `mery.admin`, `sandra.vendedor`). Los roles se validan en la aplicación. |
| `clientes` | `nombre`, `documento` (CI/NIT), `telefono`, `email` | El documento se valida único ignorando espacios y mayúsculas. |
| `productos` | `codigo` (único), `categoria`, `color`, `precio` DECIMAL(10,2), `stock`, `stock_minimo`, `imagen`, `activo` | Borrado **lógico** (`activo = false`). |
| `ventas` | `cliente_id`, `usuario_id`, `fecha`, `total`, `descuento` | Cabecera. |
| `venta_detalle` | `venta_id`, `producto_id`, `cantidad`, `precio_unitario`, `subtotal` | Guarda el precio **del momento**. |
| `pedidos` | `cliente_id`, `fecha_entrega`, `adelanto`, `total_pedido`, `estado` ENUM, `tipo_pedido`, `priorizado`, `entregado_at`, `venta_id` | 5 estados; distingue producto definido/personalizado y prioridad. |
| `pedido_items` | `pedido_id`, `producto_id` (nullable), `producto_codigo`, `producto_nombre`, `cantidad`, `precio_unitario` | Copia nombre/código del producto. |
| `precios_historial` | `producto_id`, `usuario_id`, `precio_anterior`, `precio_nuevo` | Auditoría de cambios de precio. |
| `inventario_ingresos` | `producto_id`, `usuario_id`, `cantidad`, `created_at` | Auditoría de entradas de stock. |
| `log_seguridad` | `tipo_evento`, `detalle`, `ip`, `creado_en` | Bitácora de seguridad. |

### Decisiones de diseño que debes saber justificar

- **Relación muchos-a-muchos venta–producto** resuelta con la tabla intermedia `venta_detalle` (con atributos propios: cantidad, precio). Igual `pedido_items`.
- **Precio guardado en el detalle** (`precio_unitario`): si mañana cambia el precio del producto, las ventas pasadas no cambian. *No* es redundancia mala: es un **dato histórico**.
- **`pedido_items` copia código y nombre del producto** (desnormalización intencional): conserva el registro aunque el producto se modifique.
- **Integridad referencial (`ON DELETE`)**:
  - `RESTRICT` en `ventas → clientes/usuarios` y `venta_detalle → productos`: no se puede borrar un cliente con ventas (por eso el sistema muestra un mensaje en vez de error).
  - `CASCADE` en `venta_detalle → ventas`, `pedido_items → pedidos`: el detalle no existe sin su cabecera.
  - `SET NULL` en `pedido_items.producto_id`, `pedidos.venta_id`, `precios_historial.usuario_id`.
- **Borrado lógico de productos** (`activo`): un producto vendido no puede borrarse físicamente sin romper el historial.
- **ENUM** para `estado` de usuario y `estado` de pedido; los roles son VARCHAR y la aplicación valida sus valores.
- **DECIMAL(10,2)** para dinero: exacto en la base (no FLOAT).
- **Índices** (migración 2): `ventas.fecha`, `pedidos.estado`, `pedidos.fecha_entrega`, `productos.activo` → aceleran el dashboard, reportes y alertas. Además los índices únicos (`productos.codigo`, `usuarios.usuario`) y los de las claves foráneas.
- **Normalización:** las tablas están en **3FN** salvo las copias históricas indicadas arriba (decisión consciente) y `ventas.total` / `pedidos.total_pedido`, que son totales calculados guardados para no recalcular en cada reporte.

### Las migraciones

1. `create_bordados_teo_tables` — esquema completo (incluye columnas que el PHP original usaba pero no estaban en su `.sql`).
2. `add_indices_de_filtros` — índices.
3. `add_es_generico_to_productos` — distingue productos genéricos.
4. `add_entrega_a_pedidos` — `entregado_at` (medir retrasos) y `venta_id`.
5. `historial_precios_descuento_y_usuario` — historial de precios, descuento en ventas y login con usuario.
6. `add_almacenero_role_and_inventory_entries` — amplía el rol y crea la auditoría de entradas de inventario.
7. `add_tipo_y_prioridad_a_pedidos` — distingue pedidos definidos/personalizados y permite priorizar.

---

## 6. Módulos y reglas de negocio

### 6.1 Roles y permisos

| Módulo | Administrador | Vendedor |
|---|:-:|:-:|
| Dashboard | ver | ver |
| Búsqueda global | ver | ver |
| Catálogo | ver, registrar, editar (incluye desactivar) | solo ver |
| Clientes | solo ver | ver, registrar, editar (incluye eliminar) |
| Inventario | ver, registrar ingresos, ajustar stock y precio | solo ver |
| Pedidos | ver; aprobar u observar los personalizados | ver, registrar, editar (cambiar estado, cancelar, reenviar lo observado) |
| Ventas | ver; aprobar o rechazar anulaciones | ver, registrar, editar (incluye solicitar anulación con motivo) |
| Reportes | ver | sin acceso |
| Usuarios | ver, registrar, editar | sin acceso |

La matriz vive en `config/permisos.php`: cada permiso (`clientes.editar`, `ventas.registrar`…) se convierte en un Gate (`AppServiceProvider`), las rutas lo exigen con el middleware `permiso:<permiso>` (`PermisoRequerido`) y las vistas lo consultan con `@can`. Los accesos denegados responden **403** y quedan registrados en `log_seguridad`.

El descuento de stock al vender y el alta del producto de un pedido personalizado son efectos del backend: no requieren que el Vendedor tenga permiso sobre Inventario o Catálogo. El rol Almacenero está retirado; reactivarlo es agregarlo a `Usuario::ROLES` y a la matriz.

### 6.2 Login (`LoginController`)

- Nombre de usuario + contraseña (sin correo); solo entra si `estado = Activo` y su rol está habilitado.
- "¿Olvidaste tu contraseña?" envía un enlace de un solo uso (60 min) al correo de la cuenta. El correo es obligatorio para Administradores y opcional para Vendedores; sin correo, el Administrador restablece la clave desde *Usuarios*.
- **5 intentos fallidos** seguidos para el par *usuario|IP* → bloqueo de **10 minutos** (`RateLimiter`).
- Además, máximo **7 peticiones de login por minuto por IP** (`throttle:login`).
- Mensaje **genérico** ("Usuario o contraseña incorrectos"): no revela si el usuario existe.
- Al entrar: `session()->regenerate()` (contra fijación de sesión). Al salir: logout por **POST**, invalida la sesión y regenera el token CSRF.
- Si un admin **desactiva** a un usuario conectado, el middleware `UsuarioActivo` lo saca en su siguiente clic.
- Una falla de la base de datos **no** cuenta como intento fallido (no bloquea a usuarios legítimos por un problema del servidor).

### 6.3 Clientes

- CI/NIT obligatorio y **único** (comparado sin espacios y en mayúsculas: `"123 45"` = `"12345"`).
- Celular opcional: 8 dígitos empezando en 6 o 7 (formato boliviano).
- Eliminar solo si no tiene ventas ni pedidos (la FK `RESTRICT` lo impide y se muestra un mensaje amable).

### 6.4 Productos e inventario

- 5 categorías: Esp. Aventureros, Esp. Conquistadores, Emblema Aventureros, Emblema Conquistadores, Parches Personalizados.
- **Código automático** = sigla de categoría + 3 letras del color + correlativo: *Esp. Aventureros + Rojo* → `EAROJ001`, `EAROJ002`… No cambia al editar.
- Imagen: jpg/png/webp, máx. 2 MB, guardada con **nombre único (hash)**; al reemplazarla se borra la anterior.
- Si el producto **ya tiene ventas o pedidos**, no se puede cambiar nombre, categoría ni color (protege el historial).
- Desactivar = borrado lógico.
- **Stock bajo**: `stock < stock_minimo` → alerta en la barra superior y en el dashboard.
- **Ajuste de inventario** (solo admin): stock y precio; si el precio cambia se registra en `precios_historial` con quién lo cambió (en una transacción).

### 6.5 Ventas (`VentaController`)

Flujo: agregar productos al **carrito** (en la sesión) → elegir cliente → descuento opcional en Bs → confirmar.

Reglas:
- No se agregan productos inactivos ni cantidades < 1.
- Al agregar se verifica el stock sumando lo que ya está en el carrito.
- **Al confirmar**, dentro de una **transacción**:
  1. Agrupa líneas repetidas del mismo producto y suma cantidades.
  2. **Bloquea** cada producto (`SELECT … FOR UPDATE`) y verifica stock y que siga activo.
  3. Cobra el **precio vigente al confirmar**, no el de cuando se agregó al carrito.
  4. Descuento ≤ subtotal.
  5. Crea `ventas` + `venta_detalle` y descuenta stock.
  6. Si algo falla → `VentaRechazada` → **rollback**: no queda nada a medias.
- Genera el comprobante (vista imprimible + PDF) y el historial de ventas en PDF.

### 6.6 Pedidos (`PedidoController`)

Estados: **Pendiente → En proceso → Listo → Entregado**, y **Cancelado**.

- La pantalla inicial muestra botones separados para abrir el registro de productos definidos o el formulario personalizado; los formularios no aparecen hasta elegir una opción.
- El listado se ordena por fecha de registro descendente (más recientes primero); en igualdad de fecha, los prioritarios aparecen antes.
- El pedido de producto definido permite pedir cualquier producto activo del catálogo, incluso sin stock o con stock insuficiente; puede marcarse prioritario.
- El pedido personalizado parte de un producto genérico del catálogo, vinculado al pedido como referencia adaptable. El producto específico creado usa precio fijo por tamaño (5/7/10 Bs) o manual solo para “Otro”, imagen opcional y stock inicial 0. Se registra su ingreso de inventario antes de marcarlo como Listo.
- **Adelanto mínimo del 50 %** del total (redondeado hacia arriba al centavo) y nunca mayor al total.
- Fecha de entrega ≥ fecha del pedido.
- Un pedido **no reserva stock**; el stock se descuenta al venderlo.
- Para pasar a **Listo** se exige que el stock alcance, **descontando lo comprometido por otros pedidos Listo**.
- **Entregado** no se elige a mano: solo se alcanza **vendiendo** el pedido (así el stock siempre se descuenta).
- **Entregado** y **Cancelado** son estados **finales**: no se reabren (evita vender dos veces y descontar stock dos veces).
- Solo el admin cambia estados.
- Al venderlo se conservan las cantidades aprobadas al registrar el pedido; no se pueden editar ni agregar líneas cuando está Listo. Se guarda `entregado_at` y la venta asociada.
- **Atrasado**: pedido Pendiente/En proceso con fecha de entrega vencida. **Días de retraso**: diferencia entre `entregado_at` y `fecha_entrega`.
- Alerta "por vencer": pedidos activos que vencen en los próximos 7 días.

### 6.7 Dashboard

Ventas del mes y variación % respecto al mes anterior, ventas de hoy, ticket promedio de 30 días, pedidos por estado, últimas ventas, productos con stock bajo, pedidos por vencer, **saldo por cobrar** (total − adelanto de pedidos no cerrados).

### 6.8 Reportes (solo admin)

- **Ventas:** filtros por fecha, cliente, producto, categoría, color; resumen por producto, categoría, color, top 10 clientes y por periodo (diario, semanal ISO, mensual). Exportable a PDF.
- **Pedidos:** total, adelantos, saldo pendiente y conteo por estado.
- Corrección importante: el sistema original hacía `SUM(v.total)` sobre un JOIN con el detalle → una venta con 3 líneas se sumaba 3 veces. Ahora los totales salen de la lista de ventas (una fila por venta). **Hay una prueba que lo verifica.**

### 6.9 Usuarios y búsqueda

- Usuarios: alta (contraseña ≥ 8 caracteres, cifrada con bcrypt), activar/desactivar, cambiar rol. Un admin **no puede desactivarse ni quitarse el rol a sí mismo** (evita quedarse sin administrador).
- Búsqueda global: clientes, productos, pedidos y ventas (por texto o por número).

### 6.10 Errores del sistema original que corregiste (gran argumento)

1. El `.sql` original no tenía columnas que el código usaba → esquema completo en migraciones.
2. Filtros de catálogo e inventario no funcionaban (`execute($params)` comentado).
3. Reportes duplicaban importes (SUM sobre JOIN).
4. Se podía **vender dos veces** un pedido entregado (y descontar stock dos veces).
5. Se podía vender productos desactivados y dejar **stock negativo** con líneas repetidas.
6. Eliminar cliente era un enlace **GET** sin CSRF → ahora `DELETE` con CSRF.
7. Imágenes con nombre repetido mostraban la foto equivocada → nombre único.
8. PDF sin tildes/ñ y que desbordaba la hoja → WinAnsi y varias páginas.
9. Contraseñas en texto plano → comando `php artisan usuarios:hashear-legacy`.

---

## 7. Seguridad

Relaciónalo con el **OWASP Top 10** (te lo van a preguntar):

| Amenaza | Cómo se mitiga en el sistema | Dónde |
|---|---|---|
| **Inyección SQL** (A03) | Eloquent/Query Builder usan consultas **parametrizadas** (PDO prepared statements). El único SQL crudo con datos del usuario usa *bindings* (`?`). | Modelos, `ClienteController::validar` |
| **XSS** (A03) | Blade escapa todo con `{{ }}`; **no se usa `{!! !!}`** en ninguna vista. CSP `script-src 'self'` bloquea scripts inyectados. Hay una prueba (`test_html_se_escapa_en_las_vistas`). | Vistas, `SecurityHeaders` |
| **CSRF** | Token `@csrf` en cada formulario; Laravel rechaza con **419** y se registra en la bitácora. Logout y eliminar son POST/DELETE, nunca GET. | `bootstrap/app.php` |
| **Control de acceso roto** (A01) | Middleware `auth`, `activo`, `rol` y `admin`; 403 + bitácora. | `routes/web.php`, `RolPermitido`, `EsAdministrador` |
| **Fallas criptográficas** (A02) | Contraseñas con **bcrypt** (12 rondas, cast `hashed`); nunca se guardan ni muestran en claro (`$hidden`). | `Usuario` |
| **Fallas de autenticación** (A07) | Bloqueo tras 5 intentos, límite por IP, mensaje genérico, regeneración de sesión. | `LoginController` |
| **Fijación de sesión** | `session()->regenerate()` al entrar; `invalidate()` al salir. | `LoginController` |
| **Clickjacking** | `X-Frame-Options: DENY`. | `SecurityHeaders` |
| **MIME sniffing** | `X-Content-Type-Options: nosniff`. | `SecurityHeaders` |
| **DoS a nivel app** | `throttle`: 60 peticiones/min por usuario, 7/min en login → 429. | `AppServiceProvider` |
| **Asignación masiva** | `$fillable` en todos los modelos. | Modelos |
| **Subida de archivos** | Solo imágenes jpg/png/webp ≤ 2 MB, nombre aleatorio (no se usa el nombre del usuario). | `ProductoController` |
| **Configuración insegura** (A05) | Producción con `APP_DEBUG=false`; el `.htaccess` del hosting redirige todo a `public/` (`.env`, `vendor`, `storage` inaccesibles). | `deploy/infinityfree` |
| **Registro y monitoreo** (A09) | Tabla `log_seguridad`: login fallido, bloqueo por fuerza bruta, acceso no autorizado, CSRF inválido, límite de peticiones. | `LogSeguridad::registrar` |

Parámetros configurables en `.env`: `LIMITE_PETICIONES_MINUTO`, `LIMITE_LOGIN_MINUTO`, `MAX_INTENTOS_LOGIN`, `BLOQUEO_LOGIN_SEGUNDOS`.

---

## 8. Concurrencia y transacciones

**Pregunta casi segura:** *"¿Qué pasa si dos vendedores venden el último producto al mismo tiempo?"*

Respuesta:
1. La venta corre en `DB::transaction(...)`: todo o nada (**atomicidad**).
2. Dentro, cada producto se lee con `lockForUpdate()` → `SELECT … FOR UPDATE`: el segundo vendedor **espera** a que el primero termine.
3. Cuando el segundo puede leer, ve el stock ya descontado; si no alcanza lanza `VentaRechazada` y se hace **rollback**.
4. Resultado: el stock nunca queda negativo.

Lo mismo al vender un pedido: se bloquea el pedido para que no se pueda vender dos veces en paralelo.

**ACID** (defínelo): Atomicidad (todo o nada), Consistencia (reglas e integridad se cumplen), Aislamiento (transacciones concurrentes no se pisan), Durabilidad (lo confirmado persiste). InnoDB de MySQL es transaccional.

**Bloqueo pesimista vs optimista:** pesimista = bloqueas la fila antes de modificar (lo que usas); optimista = verificas una versión al guardar y reintentas si cambió. Elegiste pesimista porque los conflictos sobre el mismo producto son posibles y una venta es corta.

---

## 9. Pruebas

- **53 pruebas** en `tests/`: `AccesoTest` (15), `ModulosTest` (34), `PaginasTest` (3), `SimplePdfTest` (1, unitaria).
- Se ejecutan con `php artisan test` (o `docker compose exec app php artisan test`).
- Usan **SQLite en memoria** y `RefreshDatabase`: cada prueba empieza con una base limpia y no tocan datos reales.
- Tipo: mayormente **pruebas de funcionalidad / integración** (simulan peticiones HTTP completas: ruta → middleware → controlador → base → respuesta).

Qué cubren (di 4 o 5 de memoria):
- Login correcto, incorrecto con mensaje genérico, bloqueo tras 5 intentos, usuario inactivo, logout por POST, CSRF rechazado.
- Matriz de permisos: cada ruta responde 403 al rol sin permiso y nunca error 500; menús y botones cambian según el rol.
- El Vendedor vende y el stock baja aunque no pueda editar inventario; una cuenta con rol retirado no puede entrar.
- Venta descuenta stock, cobra precio vigente, valida descuento, rechaza carrito vacío y productos inactivos.
- Pedido: adelanto ≥ 50 %, no se vende dos veces, solo se venden pedidos Listo, Listo exige stock contando otros pedidos.
- Reportes no duplican importes.
- HTML se escapa (XSS).

**Pruebas que podrías mencionar como trabajo futuro:** pruebas de carga, pruebas de usabilidad con usuarios reales, pruebas de concurrencia contra MySQL real (en SQLite el `FOR UPDATE` no aplica).

> ⚠️ Antes de la defensa ejecuta las pruebas y anota el resultado exacto (deben salir todas en verde).
> Tu PHP local es 8.1 y el proyecto necesita 8.2+: hazlo con Docker.

**Caja negra vs caja blanca:** las pruebas de funcionalidad son de caja negra respecto a la interfaz HTTP (entrada → respuesta esperada); las diseñaste conociendo el código (reglas de negocio), así que también aplicaste criterios de caja blanca (cubrir cada rama: stock insuficiente, pedido cerrado, descuento mayor al total…).

---

## 10. Despliegue

### Desarrollo con Docker
- `docker-compose.yml`: servicio `app` (PHP 8.3 + Composer, `php artisan serve` en el puerto 8000) y `db` (MySQL 8 con *healthcheck*; datos en el volumen `db-data`).
- Comandos: `docker compose up -d --build` → `migrate --seed` → `storage:link`.

### Producción en InfinityFree (gratuito)
- No tiene consola ni Composer → el script `deploy/infinityfree/empaquetar.sh` arma todo con Docker: zip de la app con `vendor`, zip de fotos, `.sql` completo y contraseñas generadas.
- Se importa el `.sql` en phpMyAdmin, se suben los zips a `htdocs`, se configura `.env`.
- Un `.htaccess` redirige todo a `public/` y sirve `/storage` (el hosting no permite el *symlink* de `storage:link`).
- Producción: `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` propia, contraseñas de demo reemplazadas.

**Si preguntan por qué InfinityFree:** costo cero para una microempresa. **Límites que debes reconocer:** sin SLA, recursos limitados, sin backups automáticos garantizados, sin consola. Para crecer: VPS o hosting PHP pagado con backups diarios y HTTPS.

---

## 11. Teoría que te pueden preguntar

**Ingeniería de software**
- **Metodología:** **[COMPLETAR: la que pusiste en tu documento — Scrum, XP, cascada, RUP, incremental]**. El historial de Git muestra entregas incrementales por módulo (agosto–noviembre 2026: base → migraciones → login/roles → clientes → productos/inventario → ventas/pedidos → reportes → mejoras), úsalo como evidencia.
- **Requisitos funcionales vs no funcionales:** funcionales = lo que hace (registrar venta); no funcionales = cómo (seguridad, rendimiento, usabilidad, disponibilidad, mantenibilidad).
- **Casos de uso / actores:** Administrador (catálogo, inventario, reportes, usuarios; consulta clientes, pedidos y ventas) y Vendedor (clientes, pedidos y ventas; consulta catálogo e inventario).
- **Diagramas que deberías tener a mano:** casos de uso, ER, clases (modelos), secuencia de "registrar venta", estados del pedido.
- **Calidad (ISO/IEC 25010):** funcionalidad, fiabilidad, usabilidad, eficiencia, mantenibilidad, portabilidad, seguridad, compatibilidad.

**Web**
- **HTTP:** sin estado; la sesión (cookie + archivo en el servidor) mantiene quién eres. Verbos: GET (leer), POST (crear), PATCH (modificar parcial), DELETE (eliminar). Códigos usados: 200, 302 (redirección), 403, 404, 419 (CSRF), 422 (validación), 429 (demasiadas peticiones), 500.
- **Cliente-servidor**, **renderizado en el servidor** vs SPA.
- **Cookies vs sesión:** la cookie guarda solo el id de sesión; los datos (usuario, carrito) están en el servidor.
- **HTTPS/TLS:** cifra el tráfico; se activa en el panel del hosting.

**Bases de datos**
- Modelo relacional, clave primaria, clave foránea, integridad referencial, normalización (1FN, 2FN, 3FN), índices (B-tree: aceleran lectura, ralentizan un poco la escritura), transacciones ACID, ENUM, DECIMAL vs FLOAT.

**Seguridad**
- Hash vs cifrado: el hash (bcrypt) **no se puede revertir**; para verificar se hashea lo ingresado y se compara. bcrypt incluye **sal** y es **lento a propósito** (factor de costo 12) para frenar fuerza bruta.
- OWASP Top 10, CSRF, XSS, inyección SQL, CSP, fuerza bruta, principio de **mínimo privilegio** (vendedor con menos permisos).

**POO / patrones**
- MVC, ORM / **Active Record** (Eloquent: cada objeto representa una fila y sabe guardarse), Middleware (cadena de responsabilidad), Inyección de dependencias (Laravel inyecta `Request` en los controladores), *Front Controller* (`public/index.php`).

---

## 12. Limitaciones conocidas

Conócelas **antes** de que te las digan; reconocerlas con una propuesta suma puntos.

| Limitación | Por qué es así | Cómo se mejoraría |
|---|---|---|
| **El comprobante dice "Factura" pero no es factura fiscal del SIN** (no tiene NIT del emisor, CUF, código de control ni QR). | El alcance era la gestión interna. | Integrar el Sistema de Facturación en Línea del SIN (SIAT) o renombrar el documento a "Nota de venta". **Prepara bien esta respuesta.** |
| El **carrito vive en la sesión**: si la sesión expira (120 min) se pierde. | Simple y suficiente para una venta en mostrador. | Guardar borradores en la base. |
| **Código de producto**: dos altas simultáneas con el mismo prefijo podrían chocar con el índice único (está anotado en el código). | Solo el admin crea productos; es muy improbable. | Reintentar o usar una secuencia por prefijo. |
| En PHP el dinero se maneja como `float` y se redondea a 2 decimales (en la base es DECIMAL exacto). | Cantidades pequeñas; `round(…, 2)` en cada cálculo. | Trabajar en centavos (enteros) o con BCMath. |
| Catálogo y clientes se listan sin paginar (517 productos). | Filtros por categoría/color lo hacen manejable. | Paginación como en inventario. |
| Hosting gratuito sin backups ni SLA. | Costo cero. | Hosting pagado + `mysqldump` programado. |
| El envío de correos de recuperación necesita configurar `MAIL_*` en el `.env`. | Depende de una cuenta de correo con contraseña de aplicación; no se guarda en el repositorio. | Servicio de correo transaccional en producción. |
| Las pruebas usan SQLite: el bloqueo `FOR UPDATE` no se prueba de verdad. | Rapidez de las pruebas. | Correr la suite también contra MySQL. |
| La CSP permite `'unsafe-inline'` en estilos. | Las vistas tienen estilos en línea (`style="..."`). | Mover estilos a `style.css` y quitar `unsafe-inline`. |

---

## 13. Banco de preguntas del tribunal

### A. Generales / de negocio

1. **¿Qué problema resuelve tu sistema?** → Control de ventas, pedidos y stock que se hacía a mano; evita vender sin stock, olvidar pedidos y no saber cuánto falta cobrar.
2. **¿Quién es el usuario final?** → La dueña (Administrador) y los vendedores del local.
3. **¿Cómo levantaste los requisitos?** → **[COMPLETAR: entrevistas, observación, el Excel ALMACEN 2024, el sistema anterior]**.
4. **¿Qué beneficio medible aporta?** → Stock exacto en tiempo real, alertas de stock bajo y de pedidos por vencer, saldo por cobrar visible, reportes por periodo, menos errores de cálculo. **[COMPLETAR con datos si los tienes: tiempo por venta antes/después.]**
5. **¿El sistema ya está en uso?** → **[COMPLETAR]**. Está desplegado en InfinityFree con el catálogo real de 517 productos.
6. **¿Por qué el adelanto mínimo es 50 %?** → Regla del negocio para asegurar el costo de materiales del bordado. **[Confirma que es la regla real del negocio.]**
7. **¿Qué diferencia hay entre una venta y un pedido?** → La venta descuenta stock al instante; el pedido es un encargo con fecha de entrega y adelanto que se convierte en venta al entregarse.

### B. Tecnología y arquitectura

8. **¿Por qué Laravel y no PHP puro?** → Seguridad incluida (CSRF, hash, validación, ORM), estructura MVC, migraciones, pruebas; el sistema en PHP puro tenía errores justamente por hacerlo todo a mano.
9. **Explica MVC con un ejemplo de tu sistema.** → Modelo `Venta`/`Producto`, Controlador `VentaController@store`, Vista `ventas/index.blade.php` y `facturas/show.blade.php`.
10. **¿Qué es un middleware? ¿Cuáles hiciste?** → Filtro antes del controlador. `EsAdministrador` (403 si no es admin), `UsuarioActivo` (cierra sesión si lo desactivaron), `SecurityHeaders` (cabeceras de seguridad).
11. **¿Qué es un ORM? Ventajas y desventajas.** → Mapea tablas a objetos. Ventajas: menos SQL, consultas parametrizadas, relaciones. Desventajas: puede generar consultas ineficientes (N+1) si no se usa `with()`, algo menos de control.
12. **¿Qué es el problema N+1 y cómo lo evitaste?** → Listar 25 ventas y hacer una consulta por cliente = 26 consultas. Con `Venta::with('cliente')` son 2.
13. **¿Qué es una migración?** → Versión del esquema de la base en código; se aplica con `migrate` y se revierte con `rollback`.
14. **¿Qué es un seeder?** → Carga datos iniciales (usuarios demo, catálogo real).
15. **¿Por qué generaste los PDF sin librería?** → Sin dependencias, funciona en hosting gratuito; documentos simples (texto y líneas). Desventaja: no hay imágenes ni diseño complejo; con más necesidades usaría DomPDF.
16. **¿Por qué el carrito está en la sesión y no en la base?** → Es temporal, por usuario; no ensucia la base con ventas a medias. Limitación: expira con la sesión.
17. **¿Por qué no hiciste una API REST / app móvil?** → Fuera de alcance; el uso es en mostrador. Laravel permitiría agregar rutas `api` y Sanctum después.
18. **¿El sistema es responsive?** → Sí, el menú lateral se convierte en menú hamburguesa en pantallas chicas (`initRail` en `app.js`). **[Demuéstralo achicando la ventana.]**

### C. Base de datos

19. **Dibuja el modelo ER.** → Ver §5.
20. **¿Por qué guardas el precio en `venta_detalle` si ya está en `productos`?** → Es el precio histórico de esa venta; si el precio cambia, la venta pasada no debe cambiar.
21. **¿Tu base está normalizada?** → 3FN, con desnormalizaciones intencionales (precio histórico, nombre del producto en `pedido_items`, totales guardados) justificadas por historial y rendimiento.
22. **¿Qué pasa si borro un cliente con ventas?** → La FK `RESTRICT` lo impide; el sistema muestra "No se puede eliminar… tiene ventas o pedidos".
23. **¿Por qué no borras productos?** → Borrado lógico (`activo=false`) para no romper ventas y pedidos históricos.
24. **¿Qué índices tienes y por qué?** → `ventas.fecha`, `pedidos.estado`, `pedidos.fecha_entrega`, `productos.activo`: son las columnas por las que filtran el dashboard, reportes y alertas.
25. **¿DECIMAL o FLOAT para dinero?** → DECIMAL(10,2) en la base porque FLOAT tiene error de redondeo (0.1 + 0.2 ≠ 0.3). En PHP se redondea a 2 decimales en cada cálculo.
26. **¿Cómo haces respaldos?** → Hoy: exportar desde phpMyAdmin / `mysqldump`. **Mejora:** respaldo automático diario.

### D. Seguridad

27. **¿Cómo guardas las contraseñas?** → Hash bcrypt con costo 12 y sal; nunca en texto plano. Las heredadas en texto plano se migran con `usuarios:hashear-legacy`.
28. **¿Qué es bcrypt y por qué no MD5/SHA1?** → MD5/SHA1 son rápidos (se prueban miles de millones por segundo) y sin sal; bcrypt es lento a propósito y con sal única por contraseña.
29. **¿Cómo evitas la inyección SQL?** → Eloquent con consultas preparadas; en el único `whereRaw` con datos del usuario uso `?` (binding).
30. **¿Cómo evitas XSS?** → Blade escapa con `{{ }}`; no se usa `{!! !!}`; CSP bloquea scripts inline; hay prueba automática.
31. **¿Qué es CSRF y cómo lo evitas?** → Que otro sitio haga que tu navegador envíe un formulario a mi sistema con tu sesión. Cada formulario lleva un token secreto de la sesión; sin él → 419.
32. **¿Qué pasa si alguien prueba contraseñas sin parar?** → 5 fallos → bloqueo de 10 min del par usuario/IP, máx. 7 intentos/min por IP, todo queda en `log_seguridad`.
33. **¿Y si un atacante cambia de IP?** → El bloqueo es por usuario+IP, así que puede seguir desde otra IP. **Mejora:** bloqueo adicional por usuario, CAPTCHA o 2FA. (Respuesta honesta.)
34. **¿Un vendedor puede entrar a Reportes escribiendo la URL?** → No: middleware `admin` → 403 y registro en la bitácora. Hay prueba.
35. **¿Qué pasa si desactivo a un usuario que está conectado?** → En su siguiente acción el middleware `UsuarioActivo` cierra su sesión.
36. **¿Por qué el mensaje de login es genérico?** → Para no revelar qué usuarios existen (enumeración de usuarios).
37. **¿Usas HTTPS?** → Se activa en el panel de InfinityFree (certificado gratuito); `APP_URL` con `https://`. **[Confirma si lo activaste.]**
38. **¿Dónde están las credenciales de la base?** → En `.env`, fuera de Git (`.gitignore`) y fuera de `public/`; el `.htaccess` impide accederlo por web.
39. **¿Qué es la CSP?** → Cabecera que dice al navegador de dónde puede cargar scripts, estilos, imágenes. La tuya solo permite scripts propios.

### E. Lógica de negocio y casos límite

40. **¿Qué pasa si dos vendedores venden el último producto a la vez?** → §8: transacción + `lockForUpdate`, el segundo es rechazado.
41. **¿Qué pasa si el precio cambia mientras el producto está en el carrito?** → Se cobra el precio vigente al confirmar (hay prueba).
42. **¿Y si agrego el mismo producto dos veces al carrito?** → Se suman las cantidades al verificar stock.
43. **¿Puedo vender un pedido dos veces?** → No: Entregado es estado final, el pedido se bloquea al venderlo, hay prueba.
44. **¿Por qué no se puede marcar un pedido como Entregado a mano?** → Porque entonces no se descontaría el stock; Entregado solo se alcanza vendiendo.
45. **¿Qué pasa si el stock no alcanza al vender un pedido?** → Se rechaza y **no se modifica nada** (rollback), incluidas las cantidades editadas.
46. **¿Cómo se calcula el saldo por cobrar?** → Total del pedido − adelanto, solo pedidos no Entregados ni Cancelados.
47. **¿Cómo anulo una venta mal hecha?** → No implementado (limitación). Propuesta: anulación con devolución de stock en transacción, solo admin.
48. **¿Cómo devuelve un cliente un producto?** → No implementado; hoy el admin ajusta el stock en Inventario. Propuesta: módulo de devoluciones.
49. **¿Por qué no puedo cambiar el nombre de un producto que ya se vendió?** → Para que los comprobantes e informes antiguos sigan diciendo lo mismo.
50. **¿Cómo se genera el código del producto?** → Sigla de categoría + 3 letras del color + correlativo de 3 dígitos (`EAROJ001`).

### F. Facturación (Bolivia) — prepárala bien

51. **¿Tu sistema emite facturas válidas ante Impuestos Nacionales?** → **No.** Es un comprobante interno de venta (aunque la pantalla lo llama "Factura"). La facturación fiscal requiere el Sistema de Facturación en Línea del SIN (SIAT): NIT del emisor, CUF, firma digital, QR, envío en línea. Es trabajo futuro. *(Si puedes, renombra el título a "Nota de venta" antes de la defensa.)*
52. **¿Calculas IVA/IT?** → No; los precios son finales. Se agregaría junto con la facturación en línea.

### G. Pruebas y calidad

53. **¿Cómo sabes que funciona?** → 53 pruebas automáticas + pruebas manuales con el catálogo real. **[Agrega pruebas con la usuaria si las hiciste.]**
54. **¿Qué tipo de pruebas hiciste?** → Funcionales/integración (HTTP completo) y una unitaria (PDF). Base SQLite en memoria.
55. **¿Cuál es la cobertura?** → No medí cobertura en porcentaje; las pruebas cubren todas las reglas de negocio críticas (stock, pedidos, permisos, login). Se puede medir con `php artisan test --coverage` (requiere Xdebug/PCOV).
56. **¿Hiciste pruebas de rendimiento o carga?** → No formales. **Mejora:** JMeter/k6.
57. **¿Cuántos usuarios simultáneos soporta?** → Depende del hosting; el límite de la app es 60 peticiones/min por usuario. Para una tienda con pocos vendedores es más que suficiente.

### H. Despliegue y mantenimiento

58. **¿Cómo instalo el sistema en otra PC?** → Con Docker: `docker compose up -d --build`, `migrate --seed`, `storage:link`. O XAMPP con PHP 8.2+.
59. **¿Cómo actualizas el sistema en producción?** → Regenerar el paquete con el script, subir el zip de la app y ejecutar el SQL de migraciones nuevas en phpMyAdmin (sin reimportar todo).
60. **¿Qué es Docker y por qué lo usaste?** → Contenedores con el entorno exacto (PHP 8.3, MySQL 8) → "funciona en mi máquina" deja de ser un problema.
61. **¿Qué pasa si el hosting gratuito se cae?** → No hay SLA; los datos están en MySQL del hosting y se deben respaldar. Recomendación: hosting pagado con backups.
62. **¿Cómo controlaste versiones?** → Git, rama `mery`, commits por módulo (15 commits).

### I. Preguntas "trampa" o de reflexión

63. **¿Qué fue lo más difícil?** → Sugerencia: la consistencia del stock entre ventas y pedidos (transacciones, bloqueos, estados finales) o corregir los reportes que duplicaban montos.
64. **¿Qué harías diferente?** → Definir antes la facturación fiscal y la anulación de ventas; manejar dinero en centavos; más pruebas contra MySQL real.
65. **¿Qué parte hiciste tú y qué parte es del framework?** → Laravel da la infraestructura (rutas, ORM, sesión, CSRF, hash). Las reglas de negocio, el modelo de datos, los middleware, los controladores, las vistas, el generador de PDF, la seguridad configurada, las pruebas y el despliegue son del proyecto. **[Ojo: si usaste IA u otras herramientas, ten clara tu respuesta y sé honesta.]**
66. **Abre el código y explícame esta función.** → Practica explicar en voz alta: `VentaController::store`, `verificarStock`, `PedidoController::faltanteParaListo`, `LoginController::store`, `Producto::siguienteCodigo`, `Pedido::adelantoMinimo`.
67. **¿Por qué `ceil(round($total * 50, 4)) / 100` en el adelanto mínimo?** → 50 % redondeado hacia arriba al centavo; el `round(…, 4)` elimina errores de punto flotante antes del `ceil` (ej.: 0.7 + 0.1 = 0.7999…).
68. **¿Es escalable?** → Para el tamaño del negocio sí (índices, paginación, eager loading). Para más sucursales: multi-sucursal en el modelo de datos, caché Redis, hosting dedicado.

---

## 14. Demostración en vivo: guion

Practícalo cronometrado (≈ 8–10 min). Ten la base recién sembrada y prueba **todo** la noche anterior.

1. **Login fallido** con contraseña errónea → mensaje genérico.
2. **Login como `vendedor`** → menú reducido; escribe `/reportes` en la URL → **403**.
3. **Login como `admin`** → **Dashboard**: ventas del mes, alertas de stock bajo y pedidos por vencer.
4. **Clientes:** crea uno; intenta repetir el mismo CI → error de documento duplicado.
5. **Catálogo:** filtra por categoría y color (muestra las fotos reales).
6. **Venta directa:** agrega 2 productos, intenta pasar el stock → error; aplica descuento → confirma → **comprobante** → **descarga el PDF** (muestra tildes).
7. Ve a **Inventario**: el stock bajó. Cambia un precio → aparece en el **historial de precios**.
8. **Pedido:** crea uno con adelanto menor al 50 % → error; corrige → registra. Si el producto definido tiene stock disponible, el pedido queda *Listo* y aparece para vender; si no, ingresa stock y márcalo *Listo*. Véndelo desde **Ventas → modo pedido** → queda **Entregado**; los personalizados requieren registrar su ingreso y no permiten editar sus líneas.
9. **Reportes:** filtra por fechas y cliente/producto; revisa el resumen breve y el detalle, e imprime o exporta PDF con la marca del negocio.
10. **Usuarios:** desactiva al vendedor (si tienes otra ventana con él conectado, muestra que lo expulsa).
11. **Búsqueda global** por nombre de cliente.
12. (Opcional) Terminal: `php artisan test` → todas en verde.

**Plan B:** video grabado de la demo + capturas de pantalla, por si falla internet o el hosting.

---

## 15. Checklist del día anterior

- [ ] Ejecutar `docker compose exec app php artisan test` y anotar el resultado.
- [ ] Probar el sitio en InfinityFree y en local; tener ambos abiertos.
- [ ] Cambiar las contraseñas de demo en producción (`admin123`, `vendedor123`).
- [ ] Decidir qué responder sobre "Factura" vs "Nota de venta" (§12, §13-F).
- [ ] Tener impresos/a mano: diagrama ER, casos de uso, diagrama de estados del pedido, secuencia de venta.
- [ ] Repasar de memoria: 10 tablas, 3 roles, 5 estados del pedido, 53 pruebas, 517 productos, OWASP del §7.
- [ ] Practicar explicar `VentaController::store` línea por línea.
- [ ] Llenar los **[COMPLETAR]** con lo que dice tu documento.
- [ ] Video de respaldo de la demo.
