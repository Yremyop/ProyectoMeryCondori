# Bordados T&O — Sistema de Gestión de Ventas (Laravel 12)

Conversión del proyecto PHP **BORDADOSTEO** a Laravel. Mantiene el mismo diseño (CSS/JS originales),
los mismos módulos y las mismas reglas de negocio, con las correcciones que se listan abajo.

## Puesta en marcha

Requisitos: **PHP 8.2+** (con extensiones `mbstring`, `pdo_mysql`, `fileinfo`), **Composer 2** y MySQL/MariaDB (XAMPP sirve).
Comprueba la versión con `php -v`: si tu XAMPP trae PHP 8.1 o menor, actualízalo.

```bash
composer install
cp .env.example .env            # en Windows: copy .env.example .env
php artisan key:generate
# En .env: DB_DATABASE=bordados_teo  DB_USERNAME=root  DB_PASSWORD=   (crea la base vacía antes)
php artisan migrate --seed      # crea las tablas y datos de demostración
php artisan storage:link        # para ver las imágenes de productos
php artisan serve               # http://localhost:8000
```

### Con Docker

Solo necesitas Docker Desktop (no hace falta PHP ni MySQL instalados).

```bash
cp .env.example .env            # en Windows: copy .env.example .env
# En .env cambia DB_HOST=127.0.0.1 por DB_HOST=db
docker compose up -d --build    # la primera vez instala las dependencias (tarda unos minutos)
docker compose exec app php artisan key:generate
docker compose restart app      # vuelve a generar la caché de configuración con la clave nueva
docker compose exec app php artisan migrate --seed
docker compose exec app php artisan storage:link
# Abre http://localhost:8000
```

Al arrancar, el contenedor guarda en caché la configuración y las rutas (`config:cache` y `route:cache`): las páginas
responden en ~130 ms en vez de ~300 ms. Después de cambiar el `.env`, `config/` o `routes/`, ejecuta
`docker compose restart app` para regenerarla (igual que tras cambiar código). Las pruebas no usan esa caché: leen
`phpunit.xml` (SQLite en memoria) y se detienen solas si fueran a usar otra base, así tus datos de MySQL no se borran.

Pruebas: `docker compose exec app php artisan test`. Para detenerlo: `docker compose down`
(los datos quedan en el volumen `db-data`; `docker compose down -v` los borra).

Usuarios de acceso (**cambia estas contraseñas antes de publicar**):
`mery.admin` / `admin123` (Administrador) ·
`sandra.vendedor` / `vendedor123` (Vendedor).
El acceso es solo con **nombre de usuario y contraseña**; el sistema no usa correo electrónico para los usuarios.
El seeder `UsuariosAccesoSeeder` actualiza estas dos cuentas sin duplicarlas, deja inactivas las cuentas del rol Almacenero (retirado; se conservan por su historial) y guarda las contraseñas usando el cast hasheado del modelo. También limpia la cuenta antigua `merycondorim97`; si tiene ventas o ingresos de inventario asociados, la archiva e inactiva para conservar el historial.

**Contraseñas y correo.** El correo es **obligatorio para los Administradores y opcional para los Vendedores** (se registra al crear el usuario o con el botón *Correo* en *Usuarios*). En el login, "¿Olvidaste tu contraseña?" envía un enlace (válido 60 minutos, de un solo uso) al correo de la cuenta; quien no tenga correo pide al Administrador que se la restablezca desde *Usuarios → Restablecer contraseña*. El acceso sigue siendo solo con nombre de usuario.

- El correo y el celular de recuperación se guardan en la cuenta (no se publican en el login). En una base ya instalada: `php artisan usuarios:recuperacion mery.admin --correo=... --celular=...` (no cambia la contraseña). En una instalación nueva, el seeder los toma de `ADMIN_CORREO_RECUPERACION` y `ADMIN_CELULAR_RECUPERACION` del `.env`, que no se sube a git.
- Para que el correo llegue de verdad, configura el envío en el `.env` (con `MAIL_MAILER=log` el correo solo se escribe en `storage/logs/laravel.log`). Con Gmail: `MAIL_MAILER=smtp`, `MAIL_HOST=smtp.gmail.com`, `MAIL_PORT=587`, `MAIL_USERNAME` y `MAIL_FROM_ADDRESS` = la cuenta Gmail, `MAIL_PASSWORD` = una *contraseña de aplicación* de Google (requiere verificación en dos pasos).

En una base ya instalada, aplica las migraciones pendientes (la migración `usuarios_sin_correo` renombra en su mismo registro las cuentas que usaban un correo como usuario, conservando su historial) y actualiza las cuentas con:
`docker compose exec app php artisan migrate` y
`docker compose exec app php artisan db:seed --class=UsuariosAccesoSeeder`.
Para eliminar las cuentas inactivas de prueba `vendedor`, `vendedor2` y `admin` sin tocar los accesos reales:
`docker compose exec app php artisan db:seed --class=LimpiarUsuariosPruebaSeeder`.
Ese seeder solo elimina esos nombres con su rol esperado y estado `Inactivo`; reasigna sus ventas a `sandra.vendedor` y se detiene si encuentra ingresos de inventario asociados. También se ejecuta al cargar `UsuariosAccesoSeeder`.

Pruebas automáticas: `php artisan test` (login, bloqueo, permisos, ventas, pedidos, inventario, reportes).

### Catálogo real con imágenes

`php artisan migrate --seed` también carga el catálogo del almacén (`CatalogoProductosSeeder`): 517 productos
(especialidades de Conquistadores y Aventureros, emblemas y tiras) con precio, stock, color y foto, tomados del
Excel *ALMACEN 2024* y de los PDFs de productos. Los archivos están en `database/seeders/catalogo/`:

- `productos.json` (datos) e `imagenes/` (511 fotos `.webp`; el seeder las copia a `storage/app/public/productos`).
- `productos.sql`: lo mismo como `INSERT` para importar con phpMyAdmin en un hosting sin consola; en ese caso sube
  también `imagenes/` a `storage/app/public/productos/`.

Para cargarlo en una base que ya tiene datos: `php artisan db:seed --class=CatalogoProductosSeeder` (añade los que faltan, actualiza los nombres corregidos de los emblemas EMCOTR001, EMCBLA001-002, EMCOTR002-003 y EMAOTR001-010, y quita el prefijo de especialidad a los nombres antiguos de Aventureros y Conquistadores; no modifica los demás productos).

Para mostrar una simulación reciente en el dashboard, ejecuta (no se carga con `migrate --seed`, para que no llegue al hosting):
`php artisan db:seed --class=VentasDemoCuatroSemanasSeeder`
El seeder reemplaza únicamente sus propias ventas, asociadas a 12 clientes demo con CI de 7 u 8 dígitos como los reales (los antiguos `DEMO-001` a `DEMO-012` pasan a esos CI; si alguno de esos CI ya es de un cliente real, el seeder se detiene sin cambiar nada), genera 10 a 20 ventas por semana y descuenta el stock como una venta real (como máximo la mitad de lo disponible de cada producto, sin tocar lo reservado por pedidos). Puede ejecutarse varias veces: devuelve el stock de las ventas demo anteriores antes de crear las nuevas.
En un hosting gratuito sin disco persistente, vuelve a correr el seeder en cada despliegue para que las imágenes
existan (las fotos subidas desde la app en ese caso se pierden al reiniciar).

## Deploy en InfinityFree (gratis)

InfinityFree no tiene consola ni Composer: se sube todo ya armado. El script `deploy/infinityfree/empaquetar.sh`
lo prepara con Docker y deja el resultado en `deploy/infinityfree/salida/` (ignorada por git: contiene el `.env`
con `APP_KEY` y las contraseñas, **no la subas a GitHub**).

**1. Generar el paquete** (con los contenedores levantados: `docker compose up -d`)

```bash
bash deploy/infinityfree/empaquetar.sh
```

Genera `1-bordados-app.zip`, `2-fotos-productos.zip`, `bordados_teo.sql` (tablas + demo + catálogo) y
`contrasenas.txt`. En el `.sql` las contraseñas de demostración se reemplazan por las de `contrasenas.txt`.
La clave y las contraseñas se crean la primera vez y se reutilizan en los siguientes paquetes.

**2. Crear la cuenta y la base**

1. En [infinityfree.com](https://www.infinityfree.com) crea una cuenta y un sitio (subdominio gratis).
2. En el panel → *PHP Config*: verifica PHP **8.2 o mayor**.
3. En el panel → *MySQL Databases*: crea una base y anota host (`sqlXXX.infinityfree.com`), nombre
   (`if0_…_bordados`), usuario (`if0_…`) y la contraseña del panel (*Account → Show password*).
4. Abre *phpMyAdmin* de esa base → *Importar* → sube `bordados_teo.sql`.

**3. Subir los archivos** (panel → *Online File Manager*, carpeta `htdocs`)

1. Borra lo que trae por defecto (`index2.html`, etc.).
2. Sube `1-bordados-app.zip` y descomprímelo **en `htdocs`**.
3. Sube `2-fotos-productos.zip` y descomprímelo también **en `htdocs`** (ya trae la ruta
   `storage/app/public/productos/`).
4. Si el File Manager no descomprime: descomprime en tu PC y sube el contenido de la carpeta
   `salida/htdocs/` por FTP con FileZilla (datos FTP en el panel; son ~8.000 archivos, tarda).

**4. Configurar**

Edita `htdocs/.env` en el File Manager: `APP_URL` (tu dirección, con `https://` si activas SSL en el panel) y
`DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` con los datos del paso 2.

**5. Probar**

Abre tu sitio (la primera visita muestra una verificación de InfinityFree, es normal) y entra con
el usuario `mery.admin` y la contraseña de `contrasenas.txt`.
Si ves *Error 500*, revisa `htdocs/storage/logs/laravel.log`.

**Actualizar después de cambios**

- Solo código: vuelve a correr el script y sube solo `1-bordados-app.zip`. Al descomprimir se reemplaza el
  `.env`: vuelve a poner los datos del paso 4 (o no subas el `.env`).
- Con una migración nueva: además ejecuta su SQL en phpMyAdmin. **No** reimportes `bordados_teo.sql` si ya
  hay datos reales en el hosting: lo borra todo.

Cómo funciona: InfinityFree siempre sirve desde `htdocs`, así que `deploy/infinityfree/.htaccess` redirige todo a
`public/` (`.env`, `vendor` y `storage` nunca quedan accesibles) y `/storage/...` a `storage/app/public/`, porque no
permite el symlink de `storage:link`.

## Si ya tienes datos en tu base `bordados_teo1`

1. Crea una base nueva y ejecuta `php artisan migrate` (sin `--seed`).
2. Exporta solo los datos de la base vieja (`mysqldump --no-create-info --complete-insert bordados_teo1 > datos.sql`) e impórtalos en la nueva.
3. Si algún usuario tenía la contraseña en texto plano: `php artisan usuarios:hashear-legacy` (reemplaza a `setup_hash_passwords.php`).
4. Copia tus imágenes a `storage/app/public/productos/` (ya vienen las 20 del proyecto original).
5. La tabla `intentos_login` ya no existe: el bloqueo por fuerza bruta usa el caché de Laravel.

## Equivalencias

| PHP original | Laravel |
|---|---|
| `login.php`, `logout.php`, `includes/auth.php` | `Auth\LoginController` (sesión regenerada al entrar, logout por POST) |
| `index.php` | `DashboardController` + `resources/views/dashboard.blade.php` |
| `clientes.php`, `productos.php`, `inventario.php` | `ClienteController`, `ProductoController`, `InventarioController` |
| `ventas.php`, `factura.php` | `VentaController`, `FacturaController` (+ `app/Support/Pdfs.php`, `SimplePdf.php`) |
| `pedidos.php` | `PedidoController` |
| `reportes.php`, `usuarios.php`, `buscar.php` | `ReporteController`, `UsuarioController`, `BusquedaController` (el cotizador se retiró) |
| `includes/seguridad.php` | CSRF de Laravel, `SecurityHeaders` (CSP, X-Frame-Options…), `throttle` (límite de peticiones), `RateLimiter` (bloqueo de login), bitácora `log_seguridad`, middleware `admin` |
| `includes/ui.php` (`icono`, `dinero`, `fechaCorta`…) | `app/helpers.php` |
| consultas PDO | Eloquent / Query Builder (consultas parametrizadas) |
| `database/bordados_teo.sql` | `database/migrations/` + `database/seeders/` |

Ajustes de seguridad en `.env`: `LIMITE_PETICIONES_MINUTO`, `LIMITE_LOGIN_MINUTO`, `MAX_INTENTOS_LOGIN`, `BLOQUEO_LOGIN_SEGUNDOS`.

## Roles

Solo hay dos roles activos. La matriz completa está en `config/permisos.php` (un permiso por módulo y acción: `ver`, `registrar`, `editar`).

- **Administrador:** Dashboard; Catálogo (incluye el cambio de precio, que queda registrado con usuario, fecha y hora), Inventario (ingresos y ajustes) y Usuarios con alta y edición; Reportes. En Clientes y Ventas solo consulta, salvo aprobar o rechazar las anulaciones que pide el Vendedor. En Pedidos solo él maneja el estado (el Vendedor lo ve como etiqueta y puede cancelar; lo Listo lo vende desde Ventas → «Ventas por pedido»): con tres botones, «Aprobar», «No aprobar» (con justificativo, solo mientras esté Pendiente) y «Entregar»; el paso ya dado queda marcado y cada fila dice quién actuó y cuándo. Un definido pasa automáticamente a Listo cuando alcanza el stock; si falta, el Administrador puede ingresar solo el faltante y entregarlo tras una segunda confirmación. Flujo de un personalizado: **Pendiente** → «Aprobar» (el Administrador lo ve Aprobado y el Vendedor En proceso) → «Entregar» → **Listo**, y recién entonces se puede facturar. Con «No aprobar» queda **Rechazado**, guardado con su motivo, y el Vendedor puede «Volver a hacer el pedido» (una vez por rechazado) a partir de sus datos. Los personalizados se fabrican a pedido y no usan stock del inventario.
- **Vendedor:** Dashboard; Clientes, Pedidos (registrar, cambiar estado y cancelar) y Ventas (registrar, facturar pedidos y solicitar anulaciones) con alta y edición; Catálogo e Inventario en solo lectura. Sin acceso a Reportes ni Usuarios.

El descuento de stock al vender o facturar un pedido es automático en el backend y no depende de que el Vendedor tenga permiso sobre Inventario.

Para habilitar otro rol más adelante (p. ej. Almacenero): agrégalo a `Usuario::ROLES`, añádelo a los permisos que correspondan en `config/permisos.php` y crea sus cuentas.

## Correcciones respecto al original

- **Esquema completo.** El `.sql` no tenía columnas que el código usaba (`productos.codigo/color/imagen/activo`, `clientes.documento`, `pedidos.total_pedido`, tabla `pedido_items`, estado `Cancelado`). La migración las incluye.
- **Filtros de Catálogo e Inventario.** El `execute($params)` estaba comentado: los filtros no se aplicaban. Ahora funcionan.
- **Reportes.** `SUM(v.total)` sobre un JOIN con el detalle multiplicaba los importes de ventas con varias líneas; ahora se calculan sobre una fila por venta. El reporte conserva filtros, resumen breve y detalle, y evita desgloses redundantes.
- **Exportación de reportes.** La vista muestra el título y la marca del negocio; impresión y PDF incluyen el icono de hilo. PDF y Excel (.xlsx) reutilizan los mismos filtros y registros de la vista previa. El Excel trae el encabezado del negocio (título, periodo y fecha de generación), el resumen, una tabla con colores y filtros lista para imprimir en horizontal, y una hoja "Gráficos" con gráficos de torta (ventas: por categoría, forma de pago y productos más vendidos; pedidos: por estado, por tipo y cobrado vs. por cobrar). Se genera sin librerías externas ni la extensión zip.
- **Pedidos.** El catálogo del formulario no se cargaba (consulta comentada). Un pedido ya **Entregado o Cancelado ya no puede venderse otra vez** (antes se podía facturar y descontar stock dos veces).
- Los pedidos admiten productos definidos —aunque no tengan stock, con prioridad opcional— y productos personalizados. Al registrarlos, se indica si el adelanto se recibió en efectivo, QR, transferencia o pago mixto (QR + efectivo o transacción + efectivo); el desglose de ambos montos debe coincidir con el adelanto. Las ventas permiten las mismas formas y validan el desglose contra el importe cobrado. Si un pedido de producto definido tiene stock disponible, queda Listo al registrarse; si no, queda Pendiente hasta actualizar inventario o hasta que el Administrador registre el faltante y lo entregue tras una segunda confirmación. Los productos personalizados se fabrican a pedido y un mismo pedido puede llevar hasta 20 distintos, cada uno con cantidad, color de borde obligatorio y colores de fondo y principal opcionales, tamaño fijo (Pequeño 7 Bs, Mediano 10 Bs, Grande 15 Bs o Super Grande 25 Bs), descripción e imagen opcional (2 MB cada una, 7 MB entre todas): sus datos quedan guardados en el pedido y solo van al Catálogo si se marca «Guardar también en el Catálogo» (o si el Administrador los publica después desde «Nuevo producto» → «Producto personalizado», eligiendo el pedido), siempre **sin stock ni cantidades**: no aparecen en Inventario, en ventas directas, en pedidos de producto definido ni en las alertas de stock. Quedan Listo cuando el administrador los entrega.
- **Ventas y pedidos.** La barra superior ofrece «Producto definido» y «Producto personalizado» para abrir el formulario de pedido correspondiente. La sección Ventas muestra los pedidos abiertos y habilita vender solo los Listos; si se elige un cliente y se corrige un dato en el formulario, se actualiza ese cliente; todo alta o cambio queda en su historial (usuario, fecha y hora, valor anterior y nuevo) y el nombre no admite números; la venta directa muestra el NIT del cliente y permite facturar varios productos, y el pedido de producto definido usa las mismas líneas (buscar, elegir, cantidad y «Agregar otro producto»), con precio, stock, reserva, total y adelanto mínimo a la vista. Los pedidos personalizados no se editan; uno Listo se factura con sus cantidades originales. Ya no se pueden vender productos desactivados. La validación de stock suma líneas repetidas del mismo producto y bloquea las filas en la transacción.
- **Eliminar cliente** es ahora una petición `DELETE` con CSRF (antes era un enlace GET) y, si tiene ventas o pedidos, muestra un mensaje en vez de un error fatal. **Desactivar producto** igual.
- **Código de producto automático** y consecutivo por categoría + color (ej. `EAROJ001`); no cambia al editar. Las imágenes se guardan con nombre único (antes un nombre repetido mostraba la imagen equivocada).
- Pedidos: el resumen se recorta a 200 caracteres (la columna es `varchar(200)`; antes fallaba con muchos productos). "Saldo por cobrar" del dashboard ya no cuenta pedidos cancelados.
- **PDF** con tildes/ñ correctas (WinAnsi) y varias páginas (el original desbordaba la hoja).

## Cosas a tener en cuenta

- El `config.php` original tenía, comentada, una **contraseña de la base en InfinityFree**. No se copió aquí; como estaba en el ZIP, cámbiala en tu hosting.
- Se omitió el alta rápida de cliente desde Ventas (`guardar_cliente`): el código existía pero la pantalla nunca tuvo ese formulario. Los clientes se crean en *Clientes*.
- El límite de peticiones es ahora uno general por usuario (60/min) y otro para login (7/min); antes cada página tenía su propio tope.
- Producción: `APP_ENV=production`, `APP_DEBUG=false`, y apunta el servidor web a la carpeta `public/`.
