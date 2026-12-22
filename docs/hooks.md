# Hooks para addons — HUP - Optimiza y Carga Imágenes Ecommerce

Un addon (por ejemplo, el Pro) es **otro plugin**: no edita este código, se
engancha aquí. Regla de oro: **el addon suma, nunca reemplaza**. Los filtros
reponen las claves del plugin después de cada llamada, así que un addon roto
falla solo él.

Ejemplo completo y probado: [`examples/hupci-addon-ejemplo.php`](examples/hupci-addon-ejemplo.php)
y [`examples/hupci-addon-ejemplo.js`](examples/hupci-addon-ejemplo.js).

| Hook | Tipo | Para qué |
|---|---|---|
| `hupci_register_addon` | acción PHP | El plugin terminó de cargar |
| `hupci_pro_estado` | filtro PHP | Header «… Pro» con insignias |
| `hupci_admin_secciones` | filtro PHP | Sumar secciones al menú del panel |
| `hupci_seccion_{clave}` | acción PHP | Imprimir el contenido de una sección (propia o del plugin) |
| `hupci_admin_enqueue` | acción PHP | Encolar los assets del addon en el panel (`$tab`, `$sub`) |
| `hupci_admin_config` | filtro PHP | Sumar datos a `window.hupciConfig` |
| `hupci_optimizacion_pestanas` | filtro PHP | Sumar pestañas internas a «Optimización» (hasta 2) |
| `hupci_optimizacion_pestana_{clave}` | acción PHP | Imprimir el contenido de una pestaña interna de «Optimización» |
| `hupci_historial_acciones` | filtro PHP | Etiquetas para acciones del addon en el historial compartido |
| `hupci_archivos_en_uso` | filtro PHP | Marcar archivos extra como en uso antes de borrar miniaturas |
| `hupci_biblioteca_limpiada` | acción PHP | Aviso tras borrar huérfanas, un tamaño desactivado o copias |
| `hupci_producto_item` | filtro PHP | Sumar datos a cada producto de la cuadrícula |
| `hupci_tray_sources` | filtro PHP | Botones extra en la bandeja |
| `hupci_imagen_por_defecto` | filtro PHP | Elegir la imagen por defecto de cada producto (reglas) |
| `hupci.cuadricula.tarjeta` | acción JS (`wp.hooks`) | Agregar acciones a cada tarjeta de producto |
| `hupci.bandeja.lista` | acción JS (`wp.hooks`) | Recibir la API de la bandeja |
| `hupci_webp_convertida`, `hupci_webp_omitida`, `hupci_webp_fallida`, `hupci_webp_revertida` | acciones PHP | Eventos de la optimización WebP |
| `hupci_webp_reescribir_referencias` | filtro PHP | Omitir la actualización de URLs de una conversión |
| `hupci_webp_omitir_subida` | filtro PHP | Dejar una subida sin convertir (conversión al subir) |
| `hupci()->asignar_imagen()` / `deshacer()` | API PHP | Asignar y deshacer desde las rutas REST del addon |
| `hupci()->vista_previa_por_defecto()` | API PHP | Qué imagen ve el cliente para un producto (propia, por defecto o marcador) |
| `hupci()->optimizacion()` | API PHP | Convertir, revertir y leer respaldos y ajustes WebP |

---

## Arranque

### `hupci_register_addon` (acción)

```php
add_action( 'hupci_register_addon', function ( string $version ) {
    if ( version_compare( $version, '1.0.0', '<' ) ) {
        return; // Versión del gratuito demasiado antigua.
    }
    // Registrar aquí los hooks del addon.
} );
```

Se dispara en `plugins_loaded` (prioridad 10), solo si WooCommerce está activo.
Si el gratuito no está activo nunca se dispara: el addon no carga nada y no
provoca errores. `HUPCI_VERSION` también está disponible como constante.

## Panel

### `hupci_pro_estado` (filtro)

```php
add_filter( 'hupci_pro_estado', fn () => array( 'activo' => true, 'licencia' => $licencia_ok ) );
```

- `activo` (bool): oculta la tarjeta «Con la versión Pro» de las secciones y el header pasa a «HUP - Optimiza y Carga Imágenes Ecommerce Pro» con la insignia PRO,
  y la tarjeta Free vs Pro de «Más de HUP» muestra «Incluido».
- `licencia`: `true` → «Licencia activa»; `false` → «Sin licencia»; `null` → sin insignia
  (addon todavía sin sistema de licencias).

El gratuito no valida nada: muestra lo que dice el addon.

### `hupci_admin_secciones` (filtro)

```php
add_filter( 'hupci_admin_secciones', function ( array $secciones ) {
    $secciones['licencia'] = array(
        'label' => 'Licencia',
        'icon'  => 'dashicons-lock',
        'desc'  => 'Activa tu licencia para recibir actualizaciones.',
        'pro'   => true, // muestra <span class="hup-nav__pro">PRO</span>
    );
    return $secciones;
} );
```

Las secciones del addon van después de las del plugin, sobre el separador que
precede a «Guía» y «Más de HUP». Las claves del
plugin (`carga`, `por-defecto`, `optimizacion`, `guia`, `mas-de-hup`) no se pueden quitar ni
cambiar. Máximo 7 secciones en total: el addon tiene 2 lugares.
La URL de una sección es `HUP\CargaImagenes\Plugin::admin_url( 'clave' )`.

### `hupci_seccion_{clave}` (acción)

Imprime el contenido de la sección abierta, dentro de `<main class="hup-main">`
y después de su `.hup-page-head`. Usa solo componentes de hup-ui. También se
dispara para las secciones del plugin, después de su contenido, por si el addon
quiere sumar una tarjeta (por ejemplo `hupci_seccion_carga`).

### `hupci_admin_enqueue` (acción)

```php
add_action( 'hupci_admin_enqueue', function ( string $tab, string $sub = '' ) {
    if ( 'carga' === $tab ) {
        wp_enqueue_script( 'mi-addon', $url, array( 'hupci-workspace', 'wp-hooks' ), $ver, true );
    }
    if ( 'optimizacion' === $tab && 'sin-usar' === $sub ) {
        wp_enqueue_script( 'mi-addon-uso', $url_uso, array(), $ver, true );
    }
}, 10, 2 );
```

Se dispara solo en la pantalla del panel (hook
`HUP\CargaImagenes\Admin\Page::HOOK`), después de encolar hup-ui y los assets
del plugin. `$sub` es la pestaña interna abierta en «Optimización» (`''` para
«Convertir», `'biblioteca'`, `'historial'` o una clave del addon) y `''` en el
resto de las secciones. Handles útiles: `hupci-tray` y `hupci-workspace`
(sección `carga`), `hupci-placeholders` (sección `por-defecto`) y `hupci-panel`
(CSS). En las pestañas propias del addon dentro de «Optimización» no se
encola `hupciConfig` ni la biblioteca de medios.

### `hupci_admin_config` (filtro)

Suma claves a `window.hupciConfig`. Las del plugin se reponen, así que usa
claves propias (`miAddon…`). Para datos grandes, mejor tu propio
`wp_add_inline_script`.

Claves de la carga que puede leer un addon: `modoCarga` (`'confirmar'` o
`'directo'`, user meta `hupci_modo_carga`), `porPagina` (12, 24 o 48; user meta
`hupci_por_pagina`; `/pending` lo recibe como `per_page`) y `editUrl`
(`post.php?post=__ID__&action=edit`). Las dos preferencias se guardan con
`POST hupci/v1/preferencias` y `{ modo_carga }`, `{ por_pagina }` o ambas. En modo `'confirmar'` la foto
soltada en una tarjeta no se guarda hasta «Confirmar»; mientras espera, la
tarjeta lleva la clase `is-pending` y la foto de la bandeja queda tomada.

## Cuadrícula de productos

### `hupci_producto_item` (filtro PHP)

```php
add_filter( 'hupci_producto_item', function ( array $item, WC_Product $product ) {
    $item['busqueda'] = trim( $product->get_name() . ' ' . $product->get_sku() );
    return $item;
}, 10, 2 );
```

Se aplica a cada producto que devuelven `/pending`, `/sku-matches`, la
vista previa y Deshacer. `id`, `title` y `sku` se reponen después del filtro.
Mantén los datos chicos: la cuadrícula carga 24 productos por página.

### `hupci.cuadricula.tarjeta` (acción JS)

```js
wp.hooks.addAction( 'hupci.cuadricula.tarjeta', 'mi-addon', ( card, item, { foot, readOnly } ) => {
    if ( readOnly ) {
        return; // Grupo «Con foto propia»: tarjetas de solo lectura.
    }
    const boton = document.createElement( 'a' );
    boton.className = 'hup-btn hup-btn--secondary';
    boton.textContent = 'Buscar en Google';
    foot.append( boton );
} );
```

Se dispara cada vez que se dibuja una tarjeta, también al volver a dibujarla
tras Deshacer. `card` es el `<article>`, `item` los datos del filtro PHP y
`foot` el pie de la tarjeta, donde van los botones. Usa clases de hup-ui.

## Bandeja

### `hupci_tray_sources` (filtro PHP)

```php
add_filter( 'hupci_tray_sources', function ( array $sources ) {
    $sources['url'] = array( 'label' => 'Pegar dirección', 'icon' => 'dashicons-admin-links' );
    return $sources;
} );
```

Cada fuente se imprime como botón `[data-hupci-tray-source="clave"]` bajo
«Elegir de la biblioteca». El plugin no trae ninguna: solo dibuja el botón y
el addon le da comportamiento con `hupci.bandeja.lista`.

### `hupci.bandeja.lista` (acción JS)

```js
wp.hooks.addAction( 'hupci.bandeja.lista', 'mi-addon', ( bandeja ) => {
    bandeja.root.querySelector( '[data-hupci-tray-source="url"]' )
        ?.addEventListener( 'click', async () => {
            const { id, title, url } = await miAddonTraerImagen(); // REST del addon
            bandeja.addImages( [ { imageId: id, title, url } ] );
        } );
} );
```

Se dispara una vez, en `DOMContentLoaded`, solo si el usuario puede subir
medios (`upload_files`). La API (objeto congelado):

| Miembro | Qué hace |
|---|---|
| `root` | El `<aside>` de la bandeja (`[data-hupci-tray]`); el área de soltar es `[data-hupci-tray-drop]` |
| `addImages( [ { imageId, title, url } ] )` | Suma adjuntos **que ya están en la biblioteca**. `url` es la miniatura (http/https). Devuelve las entradas |
| `queueFiles( files )` | Encola objetos `File` (o un `FileList`): se suben a la biblioteca con la ruta nativa `wp/v2/media` |
| `selected()` / `ready()` | Foto activa y fotos listas para asignar |

**Imágenes desde internet:** el gratuito no hace llamadas externas. El addon
descarga la imagen en su propia ruta REST (por ejemplo con
`media_sideload_image()`) y entrega el adjunto con `addImages()`. Para aceptar
imágenes arrastradas desde otra pestaña, el addon escucha `dragover`/`drop` en
`[data-hupci-tray-drop]` (el gratuito solo reacciona a archivos, `Files`).

## Imagen por defecto

### `hupci_imagen_por_defecto` (filtro)

El gratuito trae **una** imagen por defecto global. Este filtro deja que el
addon elija otra imagen para cada producto sin foto propia (por ejemplo, reglas
por categoría, marca o etiqueta). El addon guarda sus reglas en su propia
opción (`hupcip_…`) y las pinta en su propia sección (`hupci_admin_secciones`).

```php
add_filter( 'hupci_imagen_por_defecto', function ( ?array $resultado, WC_Product $product ) {
	if ( $resultado ) {
		return $resultado; // otro addon ya respondió
	}
	// … buscar la regla que gana para $product …
	return array(
		'key'      => 'product_cat:12',   // identifica la regla en la cobertura
		'image_id' => 345,                 // adjunto de la biblioteca
		'label'    => 'Categoría · Poleras',
	);
}, 10, 2 );
```

- Se consulta en la tienda (vistas clásicas y bloques), en la cobertura, en el
  filtro de grupos de la cuadrícula y en la vista previa del panel, **solo** para
  productos sin foto propia y solo si «Usar imágenes por defecto en la tienda»
  está activado.
- Devuelve `null` para dejar que decida la imagen global.
- El gratuito valida la respuesta: `image_id` entero de un adjunto público,
  `label` texto no vacío (se le quitan las etiquetas HTML) y `key` con el formato
  `[a-z0-9_-]+` y hasta tres `:…` más (máximo 58 caracteres). La clave `global`
  está reservada. Si algo no calza, se usa la imagen global.
- La cobertura agrupa por `key` y muestra el `label`; el grupo se filtra con
  `coverage=rule:{key}` en `hupci/v1/pending`.
- Se llama una vez por producto en cada tramo de la cuadrícula o la cobertura:
  el addon debe guardar en memoria lo que reutilice (términos, ancestros).
- La vista previa de la sección «Imagen por defecto» usa las reglas
  **guardadas** del addon. Una vista previa de reglas sin guardar va en la
  sección y la ruta REST del addon, con `hupci()->vista_previa_por_defecto()`
  (abajo).

### `hupci()->vista_previa_por_defecto()` (API PHP)

Devuelve lo mismo que `GET hupci/v1/placeholders/preview` sin borrador, para
que la ruta REST del addon muestre la vista previa de sus reglas sin guardar:

```php
$vista = hupci()->vista_previa_por_defecto( $product_id );
// array(
//   'id'        => …,
//   'title'     => …,
//   'mode'      => 'own' | 'default' | 'native',
//   'image_url' => miniatura ('' si la foto propia no es legible para el usuario),
//   'label'     => 'Imagen propia' | etiqueta de la regla o 'Imagen global' | 'Marcador de WooCommerce',
// ) o WP_Error
```

- Usa los ajustes **guardados** del gratuito (interruptor e imagen global) y
  pasa por `hupci_imagen_por_defecto` en **cada** llamada, sin guardar el
  resultado: el addon puede cambiar sus reglas en memoria (un borrador) justo
  antes de llamarla y volver a dejarlas después.
- Con el interruptor apagado no consulta el filtro y devuelve `native`.
- Mismos permisos y errores que la ruta: `hupci_forbidden` (403) sin
  `manage_woocommerce`, `hupci_placeholder_invalid_product` (404) si el producto
  no existe o el usuario no puede editarlo.

## API PHP: asignar y deshacer

Para rutas REST del addon bajo **su propio namespace** que reutilicen la
asignación y el Deshacer del gratuito, en productos y en variaciones:

```php
$resultado = hupci()->asignar_imagen( $product_id, $attachment_id );
// array( 'id' => …, 'image_id' => …, 'image_url' => miniatura, 'undo_token' => '32 hex' ) o WP_Error

$producto = hupci()->deshacer( $product_id, $undo_token );
// array( 'id' => …, 'title' => …, 'sku' => … ) o WP_Error
```

- Exigen `manage_woocommerce`, `edit_post` sobre el producto y `read_post`
  sobre el adjunto; usan el mismo bloqueo por producto que la cuadrícula.
- **Variaciones:** `$product_id` también puede ser una variación
  (`product_variation`) publicada o privada cuyo producto padre sea editable.
  Se asigna la imagen de la variación, no la del padre, y `deshacer()` devuelve
  la variación. La cuadrícula del gratuito no lista variaciones: el addon arma
  su propia lista (sección propia o acción en la tarjeta) con su ruta REST y
  llama a esta API.
- `asignar_imagen()` no pisa una foto real (409 `hupci_image_exists`).
  Repetir la misma asignación devuelve el mismo comprobante.
- El comprobante dura 30 minutos, es del usuario que asignó y se invalida si
  la imagen del producto cambia después (409 `hupci_undo_conflict`).
- Los `WP_Error` traen `status` en sus datos: se pueden devolver tal cual
  desde un callback REST.
- `hupci()` devuelve `null` si WooCommerce no está activo.

Códigos de error: `hupci_forbidden` (403), `hupci_target_unavailable` (404),
`hupci_invalid_image` (400), `hupci_image_exists`, `hupci_assignment_busy` y
`hupci_undo_conflict` (409), `hupci_save_failed` (500).

## Optimización WebP

El gratuito convierte JPG y PNG a WebP en el servidor (sin servicios externos).
Los servicios están en `hupci()->optimizacion()`:

```php
$m = hupci()->optimizacion();
$m->convertidor->convertir( $attachment_id ); // array (pesos en KB, `omitida`) o WP_Error
$m->convertidor->pendientes( $limite );       // IDs en JPG/PNG sin omitir ni excluir
$m->respaldos->revertir( $attachment_id );    // vuelve al original, si hay copia
$m->respaldos->ids();                         // IDs con copia del original
$m->exclusiones->excluida( $attachment_id );
$m->ajustes->todos();
$m->cola->iniciar();                          // conversión de la biblioteca en segundo plano
$m->cola->estado();                           // estado, hechas, total, errores, ahorro_kb, registro
```

- `convertir()` no exige capacidades: quien la llama revisa `current_user_can()`.
  Usa un bloqueo por imagen (409 `hupci_webp_ocupada` si ya se está convirtiendo).
- Si el respaldo está activado y no se puede guardar, no convierte
  (500 `hupci_webp_respaldo`): nunca borra un original sin copia.
- Con el plugin WebP Image Converter activo no convierte (409 `hupci_webp_conflicto`).
- Un WebP nunca pisa otro archivo: si `foto.webp` ya existe, se usa `foto-1.webp`.
- En las subidas «-scaled» también se convierte el original completo, con su propia copia.
- La cola usa WP-Cron. Con `DISABLE_WP_CRON` (o si el cron no llega) avanza con las
  consultas del panel a `/webp/cola`, así que conviene consultarla en serie, no en paralelo.

### Acciones

- `hupci_webp_convertida( int $id, array $resultado )`: `original`, `webp` y
  `ahorro` en KB (el ahorro cuenta miniaturas), `avif`, `reescritas`. Con
  `subida` true si se convirtió al subir (ahí el ahorro es solo el archivo principal).
- `hupci_webp_omitida( int $id, string $mensaje )`: el WebP pesaba más y se
  conservó el original (queda marcado y sale de pendientes).
- `hupci_webp_fallida( int $id, WP_Error $error )`.
- `hupci_webp_revertida( int $id, string $archivo )`.

### `hupci_webp_reescribir_referencias` (filtro)

`( bool $reescribir, array $mapa )`: devuelve `false` para no actualizar las URL
viejas en el contenido, los meta y las opciones en esa conversión.

### `hupci_webp_omitir_subida` (filtro)

`( bool $omitir, string $archivo )`: con la conversión al subir activada, devuelve
`true` para dejar ese archivo en JPG o PNG. El adjunto todavía no existe: solo
se puede decidir por la ruta.

### REST (`hupci/v1`)

Todas piden `manage_woocommerce` + `upload_files`; las que tocan una imagen,
`edit_post` sobre ella; la cola, además `edit_others_posts`.

| Ruta | Método | Qué hace |
|---|---|---|
| `/webp/estado` | GET | Pendientes, ahorro, copias, soporte WebP/AVIF, conflicto y cola |
| `/webp/ajustes` | GET, POST | Leer o guardar ajustes (solo las claves enviadas) |
| `/webp/imagen` | GET `id` | Formato, peso, copia y exclusión de una imagen (`read_post`) |
| `/webp/convertir` | POST `id` | Convertir una imagen |
| `/webp/revertir` | POST `id` | Volver al original |
| `/webp/excluir` | POST `id`, `excluir` | Marcar o desmarcar «No convertir» |
| `/webp/vista-previa` | POST `calidad`, `id` (opcional) | WebP de prueba sin tocar la imagen |
| `/webp/cola` | GET, POST `accion` | Estado o `iniciar` · `pausar` · `reanudar` · `cancelar` |

Biblioteca (pestaña «Biblioteca» de «Optimización»). Leer el historial pide lo mismo que
arriba; el resto pide además `edit_others_posts`, y los tamaños, también `manage_options`. Lo que recorre la biblioteca va por lotes con `despues_de` (cursor)
y responde `fin`: el panel repite hasta terminar y lo puede detener.

| Ruta | Método | Qué hace |
|---|---|---|
| `/biblioteca/inventario` | GET `nuevo` | Peso por formato y por tamaño, copias y espacio liberado (caché de 15 min) |
| `/biblioteca/tamanos` | POST `desactivados`, `propios`, `maximo` | Tamaños que no se generan, propios y lado mayor al subir |
| `/biblioteca/tamanos/vaciar` | POST `tamano`, `despues_de` | Borra los archivos de un tamaño desactivado (salta los que aparecen en el sitio) |
| `/biblioteca/regenerar` | POST `despues_de` | Rehace miniaturas por lotes; no borra nada |
| `/biblioteca/carpetas` | GET | Carpetas año/mes de la biblioteca |
| `/biblioteca/huerfanas` | GET `carpeta` | Miniaturas que no son de ninguna imagen (`en_uso` si aparecen en el sitio) |
| `/biblioteca/huerfanas/borrar` | POST `rutas` | Las vuelve a validar una por una y borra solo las sueltas y sin uso |
| `/biblioteca/integridad` | GET `etapa`, `despues_de` | Problemas por etapa: `adjuntos` · `contenido` · `meta` · `otros` |
| `/biblioteca/reparar` | POST `tipo`, `id`, `de`, `a` | Repara un problema de la revisión |
| `/biblioteca/copias/borrar` | POST | Borra las copias de los originales |
| `/biblioteca/historial` | GET `antes_de`, DELETE | Últimos movimientos (50 por página) o vaciarlo |

El historial vive en la tabla `{prefijo}hupci_historial` (máximo 5.000 filas) y se llena
con las acciones `hupci_webp_*`; el Pro puede sumar filas con
`hupci()->optimizacion()->historial->anotar( $adjunto, $accion, $estado, $mensaje, $kb )`.

### Hooks para el Pro: limpieza, uso y papelera

Permiten sumar detección de imágenes sin usar, papelera temporal (cuarentena) y
herramientas extra de limpieza dentro de «Optimización», sin gastar los 2 cupos
del menú lateral ni tocar el código del gratuito.

#### `hupci_optimizacion_pestanas` y `hupci_optimizacion_pestana_{clave}`

```php
add_filter( 'hupci_optimizacion_pestanas', function ( array $pestanas ) {
    $pestanas['sin-usar'] = 'Sin usar';
    $pestanas['papelera'] = 'Papelera';
    return $pestanas;
} );

add_action( 'hupci_optimizacion_pestana_sin-usar', function () {
    // Imprime la interfaz usando hup-ui.
} );
```

- Hasta 2 pestañas extra (además de `''` Convertir, `'biblioteca'` e `'historial'`).
  Las claves del plugin se reponen después del filtro.
- Para `'biblioteca'` e `'historial'`, `hupci_optimizacion_pestana_{clave}` se
  dispara después del contenido propio (sirve para sumar una tarjeta). Para
  `'Convertir'`, usa `hupci_seccion_optimizacion`.
- La URL es `add_query_arg( 'sub', 'sin-usar', HUP\CargaImagenes\Plugin::admin_url( 'optimizacion' ) )`.
- En `hupci_admin_enqueue( $tab, $sub )`, las pestañas propias no cargan los JS
  ni el `hupciConfig` del gratuito.

#### `hupci_archivos_en_uso` (filtro)

```php
add_filter( 'hupci_archivos_en_uso', function ( array $hallados, array $nombres ) {
    // Marcar nombres extra (solo el archivo, sin carpeta) detectados por el Pro.
    $hallados['banner-home-800x400.webp'] = true;
    return $hallados;
}, 10, 2 );
```

Se dispara al final de `Referencias::mencionados()`, que protege el borrado de
miniaturas huérfanas y de tamaños desactivados. **Solo suma protección:** los
nombres se normalizan a minúsculas sin carpeta y un addon no puede quitar un
archivo ya detectado por el gratuito.

#### `hupci_biblioteca_limpiada` (acción)

```php
add_action( 'hupci_biblioteca_limpiada', function ( string $tipo, int $cantidad, int $kb ) {
    // $tipo: 'tamano', 'huerfanas' o 'copias'.
}, 10, 3 );
```

Se dispara cuando el gratuito borra archivos desde la pestaña «Biblioteca»,
para que el Pro pueda invalidar su caché de escaneo.

#### `hupci_historial_acciones` (filtro)

```php
add_filter( 'hupci_historial_acciones', function ( array $acciones ) {
    $acciones['papelera']  = 'A papelera';
    $acciones['restaurar'] = 'Restaurar';
    $acciones['borrar']    = 'Borrado definitivo';
    return $acciones;
} );
```

Define las etiquetas que muestra la pestaña «Historial» para las acciones que
el addon guarda con `historial->anotar()`. Las claves del plugin (`convertir`,
`revertir`, `regenerar`, `reparar`, `limpiar`) no se pueden cambiar ni quitar.

#### Servicios reutilizables desde el Pro

| Servicio | Para qué |
|---|---|
| `HUP\CargaImagenes\Optimizacion\Convertidor::con_candado( $id, $tarea )` | Bloqueo MySQL por imagen (evita chocar con la cola, una regeneración o una reparación) |
| `HUP\CargaImagenes\Optimizacion\Referencias::mencionados( $nombres )` | Comprueba si una lista de nombres aparece en contenido, meta u opciones (incluye `hupci_archivos_en_uso`) |
| `HUP\CargaImagenes\Optimizacion\Miniaturas::carpetas()` | Carpetas de la biblioteca (`''` y `YYYY/MM`); deja fuera respaldos, papelera del Pro y otros plugins |
| `HUP\CargaImagenes\Optimizacion\Respaldos::dir()` | Carpeta de copias de originales (`uploads/hupci-originales`) para excluirla de escaneos |
| `HUP\CargaImagenes\Optimizacion\Inventario::olvidar()` | Invalida la caché de 15 min tras mover, restaurar o borrar imágenes |
| `hupci()->optimizacion()->ajustes->sumar_limpieza( $kb )` | Suma espacio liberado por limpiezas del Pro al total del panel |
| `hupci()->optimizacion()->historial->anotar( $id, $accion, $estado, $mensaje, $kb )` | Registra movimientos de escaneo, papelera, restauración o borrado en `hupci_historial` |

### WP-CLI

```bash
wp hupci webp estado
wp hupci webp convertir [<id>...] [--limite=<n>] [--calidad=<10-100>] [--simular]
wp hupci webp revertir <id>... | --todas [--yes]
```

## Prefijos reservados

El gratuito usa `hupci_` (opciones, transients, hooks), `hupci/v1` (REST),
`hupci-` (CSS) y `data-hupci-*`. El Pro debe usar los suyos (`hupcip_`,
`hupcip/v1`, `hupcip-`): el `uninstall.php` del gratuito borra solo `hupci_…`
con el `_` escapado, así que no toca `hupcip_…`.
