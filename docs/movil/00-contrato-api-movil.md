# Contrato de réplica móvil — EzyVentas web → app Flutter

Documento de trabajo de la **Fase 0**. Define dos cosas: (1) el estándar visual
que replica la app móvil y (2) el contrato por vista entre `resources/js/Pages`
del proyecto web y la API `/api/v1` que consume la app Flutter
(`ezyventas_app`).

Regla de trabajo: **una vista a la vez**. Para cada vista se lee la página Vue
(escritorio + parciales móviles), su controlador web, su ruta y sus FormRequest;
se amplía la API en `Api/V1` si falta algo (FormRequest + Resource + permisos
Spatie + prueba); después se implementa la pantalla Flutter y se valida con
`flutter analyze` y `flutter test` antes de pasar a la siguiente.

## 1. Estándar visual (fuente de verdad: proyecto web)

La app móvil toma **exactamente** los estilos de las vistas móviles del
proyecto web. Se retira el design system anterior ("Tesla UI") y se portan los
tokens reales:

| Elemento | Web (fuente) | Flutter (`lib/core/theme`) |
|---|---|---|
| Tipografía | `Inter` (`resources/views/app.blade.php`) | `EzyTextStyles.fontFamily = 'Inter'`, asset `assets/fonts/Inter-Variable.ttf` |
| Escala | `tailwind.config.js`: 3xs 10.5 · 2xs 11.5 · xs 13 · sm 14 · base 15 · lg 16.5 · xl 18 · 2xl 22 · 3xl 26 · 4xl 32 · 5xl 40 | `EzyTextStyles.size*` y estilos nombrados |
| Neutros | `--ez-gray-0…950` (`resources/css/app.css`) | `EzyColors.gray0…gray950` |
| Acentos | `--ez-accent-{orange,blue,green,purple}[-soft,-strong]` | `EzyColors.accent*`, `accent*Soft*`, `accent*Strong*` |
| Peligro | `--ez-red-500 = #EC003F` | `EzyColors.danger` |
| Lienzo / paneles | `page-background` #FAFAF9 (oscuro #1A1A1A), `surface-background` #FFFFFF (oscuro #232323), `surface-inner` #EDF0F5 (oscuro #1A1A1A) | `EzySurfaces.background / panel / panelInner` |
| Bordes | `border-gray-200` (#D1D9E3) y `dark:border-[#3A3A3A]` | `EzySurfaces.border` |
| Radios | `rounded-2xl` cards/inputs (16), `rounded-3xl` contenedores/diálogos (24), `rounded-full` botones | `EzyTheme` |
| Navegación móvil | `Layouts/Partials/Navigation/MobileBottomNav.vue` | `features/shell/presentation/widgets/mobile_bottom_nav.dart` |

Reglas de texto y contraste tomadas de las vistas web:

- Títulos `text-gray-900` (`dark:text-white`), cuerpo `text-gray-700/600`,
  apoyo `text-gray-500`; `text-gray-400` es el piso y solo para iconos o
  estados deshabilitados.
- Etiquetas de campo: `text-2xs uppercase tracking-widest font-bold
  text-gray-500`.
- Montos: grandes y delgados (`text-3xl font-light tracking-tight`).
- Todos los textos visibles en español y en *sentence case*.

### Barra inferior (paridad exacta con `MobileBottomNav.vue`)

- Fondo `bg-panel`, borde superior de 1 px (`gray-200` / `#3A3A3A`), 56 px de
  alto más `safe-area` inferior.
- Accesos: **Inicio**, **Productos**, **Vender** (destacado), **Ventas** y
  **Menú** (abre el menú lateral).
- Visibilidad por permiso: `products.access`, `pos.access`,
  `transactions.access` (Inicio y Menú siempre).
- `Vender` ocupa el mismo ancho que los demás pero pinta fondo
  `accent-orange` (#FE6A12), icono/texto blancos y radio 16 px; el resto usa
  `gray-500` (oscuro `gray-400`) y el activo `accent-orange-strong`.

## 2. Endpoints `/api/v1` existentes (base de la Fase 0)

Archivos en `routes/api/v1/`: `auth.php`, `dashboard.php`, `catalog.php`,
`products.php`, `customers.php`, `pos.php`, `transactions.php`,
`cash-registers.php`, `bank-accounts.php`, `service-orders.php`,
`printing.php`, `account.php`.

Controladores en `app/Http/Controllers/Api/V1`: `Auth`, `Dashboard`, `Catalog`
(products, categories, services), `Products` (inventario), `Customers`, `Pos`,
`Transactions`, `CashRegisters`, `BankAccounts`, `ServiceOrders`, `Printing`,
`Account`.

## 3. Contrato por vista (orden de trabajo)

Estado: ✅ endpoint listo · 🟡 parcial (lectura sí, escritura no) · ⬜ falta.

| # | Vista web (`resources/js/Pages/...`) | Pantalla Flutter | Endpoints necesarios | Estado |
|---|---|---|---|---|
| 0 | `Layouts/AppLayout`, `MobileBottomNav`, `AppMenu` | `AppShell` + `MobileBottomNav` + `EzyAppDrawer` | `/auth/me` | ✅ |
| 1 | `Auth/Login.vue` | `LoginScreen` | `POST /auth/login`, `GET /auth/me`, `POST /auth/logout` | ✅ |
| 2 | `Dashboard.vue` | `HomeScreen` | `GET /dashboard`, `/dashboard/expiring-layaways`, `/dashboard/upcoming-deliveries` | ✅ |
| 3 | `POS/Index.vue` + `POS/Partials/IndexMobile.vue` | `PointOfSaleScreen` | `POST /pos/checkout`, `/pos/layaway`, `/pos/store-order`; catálogo POS | ✅ |
| 4 | `Transaction/Index.vue` + detalle | `SalesScreen` | `GET /transactions`, `GET /transactions/{id}`, pagos, cancelar, reembolsar | ✅ |
| 5 | `Product/Index.vue` + vista rápida | `ProductsScreen` + hoja de detalle | `GET /products` (filtros, contadores, paginación y límite del plan) y `GET /products/{id}` (variantes/componentes) | ✅ listado y detalle |
| 5b | `Product/Create.vue`, `Edit.vue`, `InventoryCount.vue`, `BaseCatalog.vue` | `ProductFormScreen` / `InventoryCountScreen` / `BaseCatalogScreen` | CRUD de producto (variantes/kits), visibilidad, stock, apartados, conteo, catálogo base e import/export | 🟡 API lista, falta app |
| 6 | `Customer/Index.vue` + ficha | (pendiente) | `GET /customers` existe; falta alta/edición, saldo, historial | 🟡 |
| 7 | `ServiceOrder/Index.vue` + formulario | `ServiceOrdersScreen` / `ServiceOrderFormScreen` | `/service-orders*`, `/service-orders/custom-fields` | ✅ |
| 8 | `Service/Index.vue` | (pendiente) | `GET /catalog/services` existe; falta CRUD y categorías de servicio | 🟡 |
| 9 | `CashRegister` (cajas y cortes) | `CashRegisterScreen` | `/cash-register-sessions*`, `/bank-accounts` | ✅ |
| 10 | `Expense/Index.vue` | (pendiente) | CRUD de gastos + categorías + resumen | ⬜ |
| 11 | `Quote/Index.vue` | (pendiente) | CRUD de cotizaciones + conversión a venta | ⬜ |
| 12 | `FinancialControl/Index.vue` | (pendiente) | Reportes financieros y exportes | ⬜ |
| 13 | `Billing/*` | (pendiente) | Facturación CFDI (resumen, facturas, configuración fiscal) | ⬜ |
| 14 | `Promotion/Index.vue` | (pendiente) | CRUD de promociones | ⬜ |
| 15 | `OnlineStore/*` | (pendiente) | Configuración y pedidos de tienda en línea | ⬜ |
| 16 | `Setting/*`, `Role/*`, `User/*`, `Template/*` | (pendiente) | Configuración general, usuarios, roles/permisos, plantillas | ⬜ |
| 17 | `Profile/*`, `Subscription/*`, `HelpCenter/*` | `AccountScreen` y subpantallas | `/profile*`, `/subscription*`, `/support`, `/notifications`, `/branch/switch/{id}` | ✅ |
| 18 | `Auth` + `AppTopbar` | Perfil, sucursal y apariencia en el menú lateral | `/auth/me`, `/notifications`, `PUT /branch/switch/{id}` | ✅ |
| 19 | `base-catalog/*`, `products-reports/*`, `products-stock/*`, `import-export/*`, `Product/InventoryCount.vue` | (pendiente) | Catálogo base, reportes/stock de productos, import/export y conteo de inventario (catálogo base, import/export y conteo ya en API) | 🟡 |
| 20 | `Provider/*`, `Brand/*`, `Category/*` | (pendiente) | CRUD de proveedores, marcas y categorías (`GET/POST/PUT/DELETE` en `/catalog/brands`, `/catalog/providers` y `/catalog/categories`) | 🟡 API lista, falta app |
| 21 | `CustomFieldDefinition/*` | (parcial en órdenes) | CRUD de definiciones de campos personalizados (hoy solo lectura en órdenes) | 🟡 |
| 22 | `SmartCheckout/*`, `suggestions/*` | (pendiente) | Checkout inteligente, sugerencias y asistente | ⬜ |
| 23 | `Referral/*`, `demo-mode/*`, `release-notes/*` | (pendiente) | Referidos, modo demo y notas de versión | ⬜ |
| 24 | `SuperAdmin/*`, `permissions/*`, `roles/*`, `users/*` | (pendiente en móvil) | Súper admin, usuarios, roles y permisos | ⬜ |
| 25 | `GoogleAuth/*`, `email-verification/*`, `quick-create/*`, `payments/*`, `reports/*` | (pendiente/parcial) | OAuth Google, verificación de correo, quick create, pagos y reportes | 🟡 |

### Convenciones para los endpoints nuevos

- Rutas en `routes/api/v1/{modulo}.php`, kebab-case, dentro de
  `prefix('v1')->middleware(['auth:sanctum'])` como los archivos actuales.
- Controladores delgados en `app/Http/Controllers/Api/V1/{Modulo}/`; toda la
  validación en FormRequest y las respuestas con `JsonResource`.
- Permisos Spatie en `authorize()` (`products.access`, `products.create`,
  `products.edit`, `products.delete`, etc.) — nunca comprobar roles.
- Respuestas con `message` en español para el usuario final y `errors` por
  campo en los `422`, siguiendo el catálogo existente.
- Cada endpoint nuevo entra con prueba automatizada (`php artisan test`) y se
  documenta en este archivo en el mismo commit.

## 4. Criterios de cierre de cada vista

1. Contrato de la vista documentado aquí (request, response, permisos, errores).
2. Endpoint(s) en `Api/V1` con FormRequest + Resource + prueba en verde.
3. Pantalla Flutter replicando la vista móvil web (tokens, textos en español,
   componentes equivalentes).
4. `flutter analyze` sin errores y `flutter test` en verde (pruebas de la
   pantalla y de los parsers nuevos).
5. Confirmación del usuario antes de pasar a la siguiente vista.

## 5. Registro de avances

### Fase 0 — Shell y estándar visual (completada)

- Tokens, tipografía Inter y escala web portados a `lib/core/theme`.
- `MobileBottomNav` replicado en Flutter y montado en `AppShell`.
- Nueva pestaña **Productos** en `AppTab` + rama en el router
  (`/products`, permiso `products.access`, módulo `module_products`) con
  pantalla base `ProductsScreen` (el listado completo llega en la vista 5).
- Barra inferior: Inicio · Productos · Vender · Ventas · Menú; el resto de
  módulos siguen en el menú lateral.
- Contrato por vista creado (este documento).

### Fase 1 — Productos (en curso)

**Vista 5 — listado de inventario y detalle (completada).**

- API: `routes/api/v1/products.php` +
  `App\Http\Controllers\Api\V1\Products\ProductController` +
  `App\Services\Products\ProductInventoryService` +
  `App\Http\Requests\Api\V1\Products\{IndexProductRequest,ShowProductRequest}`.
- `GET /products` replica los filtros de `ProductController::index`: búsqueda
  por nombre/SKU, categoría, `stock=all|low|out`, `reserved=all|with_reserved|without_reserved`,
  orden por `created_at|name|selling_price|current_stock`, paginación y
  contadores `counts.{all,low,out}` calculados antes de aplicar la pestaña de
  stock. Incluye productos ocultos del POS, stock agregado de variantes,
  `variants_count`, `negative_variants_count`, y metadatos del plan
  `product_limit`, `product_usage`, `limit_reached`.
- `GET /products/{id}` devuelve el detalle con descripción, marca/proveedor,
  variantes (stock y modificador de precio) y componentes del kit. Permisos:
  `products.access` (listado) y `products.see_details` (detalle); 404 para
  productos de otra sucursal.
- App: `lib/features/products` con modelos (`InventoryProduct`,
  `InventoryProductsPage`), `ProductsRepository`, `products_providers.dart`
  (filtros, orden, paginación y detalle) y pantalla real `ProductsScreen` con
  buscador, pestañas de stock, panel de filtros, estado vacío/error, paginación
  y hoja de detalle.
- Pruebas: `ProductInventoryApiTest` (5 pruebas, 71 aserciones) y
  `test/features/products` (11 pruebas). `flutter analyze` sin issues.

**Vista 5b — escritura de productos (núcleo completado).**

- API: `POST /products`, `PUT /products/{id}`, `DELETE /products/{id}`,
  `POST /products/batch-destroy`, `GET /products/form-options`;
  `PUT /products/{id}/toggle-pos|toggle-online|toggle-featured`;
  `POST /products/{id}/stock`, `POST /products/stock/batch`,
  `PUT /products/{id}/layaway-stock`;
  `GET /products/inventory-count/search`, `POST /products/inventory-count`.
  Archivos en `app/Http/Controllers/Api/V1/Products/`,
  `app/Http/Requests/Api/V1/Products/`,
  `app/Services/Products/ProductWriteService.php` y `ProductInventoryService`
  (detalle ampliado con media y campos del formulario).
- Reglas: validación por suscripción (categorías, marcas, proveedores,
  sucursales y componentes de kit), SKU único por sucursal, límite del plan al
  crear/agregar variantes, propiedad de variantes por producto y 404
  cross-branch. Permisos: `products.create`, `products.edit`,
  `products.delete`, `products.manage_stock` y `products.see_details`.
- Guardado: acepta JSON o `multipart/form-data` con `general_images[]`,
  `variant_images[key]` y `deleted_media_ids[]`; variantes (`variants_matrix`)
  conservan ids existentes y eliminan las combinaciones ausentes; kits
  sincronizan `composite_items`.
- App: `ProductFormScreen` (identidad, fotos, precios y niveles por volumen,
  inventario, granel/kit, sucursales, variantes con combinaciones y foto por
  combinación, selector de componentes), `ProductStockSheet`,
  `ProductLayawayStockSheet`, `InventoryCountScreen` y acciones de detalle
  (editar, eliminar, visibilidad POS/tienda/destacado).
- Pruebas backend: `ProductInventoryApiTest` (5) + `ProductWriteApiTest` (9),
  186 aserciones. App: `test/features/products` (21 pruebas) y
  `flutter analyze` sin issues.

**Vista 5b — catálogo base, import/export y catálogos auxiliares (API lista, app pendiente).**

- Catálogo base (`BaseCatalog.vue`), permiso `products.manage_global_products`:
  - `GET /products/base-catalog?search=&category_ids[]=&per_page=&page=` →
    `{ products: { data[], current_page, last_page, per_page, total },
    categories: [{id, name}], total_imported_count }`. Cada producto:
    `{ id, name, sku, image_url, category, suggested_price, is_imported }`.
  - `POST /products/base-catalog/import` con `{ products: [globalProductId, ...] }`
    (mínimo 1, todos existentes en `global_products`) → `{ message,
    imported_count, total_imported_count }`; los ya importados se omiten y el
    alta crea el producto de sucursal con su pivote `branch_product` y copia la
    imagen.
  - `POST /products/base-catalog/unlink` con `{ products: [globalProductId, ...] }`
    → `{ message, unlinked_count, total_imported_count }`; borra solo los
    productos locales importados (nunca los creados a mano) y conserva el
    producto global. 422 con `errors["products.0"]` si algún id no existe.
- Import/export, permiso `products.import_export`:
  - `GET /products/export-info` → `{ own_products, catalog_products }`.
  - `GET /products/export` → descarga `productos.xlsx` (`ProductsExport`).
  - `POST /products/import` (`multipart/form-data`, campo `file`, `.xlsx/.xls`
    hasta 10 MB) → `{ message, imported_count }`. Columnas del libro:
    `nombre`, `sku`, `descripcion`, `precio_de_venta`, `precio_de_compra`,
    `categoria`, `marca`, `stock_actual`, `stock_minimo`, `stock_maximo`; las
    filas sin `nombre` se ignoran y categoría/marca desconocidas quedan vacías.
- Catálogos auxiliares (`routes/api/v1/catalog.php`), lectura con
  `products.access` y escritura con `products.create` o `products.edit`:
  - `/catalog/brands`: `GET` lista plana `[{id, name}]`; `POST { name }` → 201
    `{ message, brand }`; `PUT /{brandId} { name }`; `DELETE /{brandId}`. Nombre
    único por suscripción y 422
    `No se puede eliminar la marca "{name}" porque ya está asignada a uno o más productos.`
  - `/catalog/providers`: `GET` lista `[{id, name, contact_name,
    contact_email, contact_phone, address}]`; `POST`/`PUT` con `name` (único
    por suscripción), `contact_name`, `contact_email`, `contact_phone`,
    `address` (objeto libre); `DELETE` bloqueado con 422
    `Este proveedor está siendo utilizado por uno o más productos y no puede ser eliminado.`
  - `/catalog/categories`: `GET` (con `type=product|service`) devuelve
    suscripción + globales; `POST`/`PUT`/`DELETE` solo sobre categorías de la
    suscripción (`type` obligatorio `product|service`, nombre único por
    suscripción y tipo); las globales y ajenas responden 404. `DELETE` en uso →
    422 `No se puede eliminar la categoría porque está en uso.`
  - Todos los `POST/PUT` responden `{ message, brand|provider|category }`; los
    recursos de otra suscripción responden 404.
- Pruebas backend: `BaseCatalogApiTest` (5), `ProductTransferApiTest` (4) y
  `CatalogWriteApiTest` (4), 160 aserciones.

**Pendiente de Productos (vista 5b restante):** pantallas Flutter de import/
export de productos, catálogo base (`BaseCatalog.vue`) y gestión de categorías/
marcas/proveedores desde la app; después seguir con Clientes (vista 6) y el
resto de la tabla en el orden acordado.

