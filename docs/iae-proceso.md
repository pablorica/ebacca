# Ebacca – Eliminación de documentos IAE de clientes

**Proyecto:** ebacca.com (WooCommerce) · local `ebacca.localhost:8450` (Docker) · producción en Docker (DigitalOcean)
**Fecha de inicio:** 20/10/2026 · **Producción completada:** 21/10/2026
**Acordado con:** Sergio (Ebacca)

---

## 1. Contexto

- El formulario de registro (Gravity Forms, **formulario 1**) pide a los clientes un PDF de alta en el IAE (**campo 10, `fileupload`**).
- Sergio revisa ese documento cuando le llega el email de Gravity Forms y, si es correcto, **activa el usuario manualmente** (User Registration, activación manual).
- Antes, la web usó otros dos sistemas de registro que también pedían el IAE:
  - **Ultimate Member** (usuarios ~546–572), ya desinstalado, que guardaba los archivos en `uploads/ultimatemember/<user_id>/` y en las metas `iae` / `iae_metadata`.
  - **Custom User Registration Fields for WooCommerce** (Addify, carpeta `user-registration-plugin-for-woocommerce`, usuarios 605–707), que guardaba el IAE en `uploads/addify_registration_uploads/` y en la meta `afreg_additional_1293`.

### Hallazgos

| Hallazgo | Detalle |
|---|---|
| El feed de User Registration nunca copió el IAE al usuario | El feed mapea dirección, empresa, teléfono y NIF (campo 7 → `billing_nif`), pero no el campo 10. Es un fallo heredado, no de cambios recientes. |
| IAE de Gravity Forms | El PDF se quedaba en `uploads/gravity_forms/1-…/` y en la entrada del formulario, indefinidamente. En producción: 174 entradas con IAE y 174 archivos. |
| IAE de Addify | 84 usuarios (IDs 605–707) con `afreg_additional_1293` = `timestamp + nombre de archivo`. Algunos archivos no eran IAE (catálogos, facturas, certificados bancarios…) y había huérfanos. |
| IAE de Ultimate Member | 16 usuarios con meta `iae` (PDF e imágenes) + 1 archivo huérfano. Nada del tema usaba la carpeta. |
| Campos que define Addify | Solo dos: `1249` NIF/CIF/VAT (en borrador) y `1293` IAE (pdf). |

## 2. Decisión

Los IAE contienen información fiscal de clientes y **no es necesario conservarlos**: Sergio solo los consulta antes de activar al usuario. Por tanto:

1. **No se guarda el IAE en el perfil del usuario.**
2. **El archivo se borra automáticamente al activar al usuario.**
3. **Se eliminan todos los IAE antiguos** (Gravity Forms, Addify y Ultimate Member).
4. **Se desinstala Addify**, que ya no aporta nada.

## 3. Resultado

| Origen | Archivos borrados | Datos borrados en BD |
|---|---|---|
| Gravity Forms (formulario 1) | 174 | 174 entradas con el campo IAE vaciado |
| Addify | 96 (carpeta completa) | 171 metas `afreg_additional_1293` |
| Ultimate Member | 17 (carpeta completa) | 32 metas `iae` + `iae_metadata` |
| **Total** | **287** | |

- Plugin `ebacca-iae-cleanup` activo en producción: los IAE nuevos se borran al activar al usuario (prueba real verificada).
- Addify desinstalado; el CIF se lee de `billing_nif`.
- Solo quedan copias en backups (ver "Pendiente").

---

## 4. Incidencias resueltas por el camino

### 4.1 Error fatal al activar usuarios — salts a `false` (local)

- **Síntoma:** `TypeError: hash_hmac(): Argument #3 ($key) must be of type string, false given` en `woocommerce/.../FileV2/File.php`.
- **Causa:** las 8 constantes de keys/salts de `wp-config.php` valían `false` (se leían con `getenv()` de variables que no existían en el contenedor). WooCommerce usa `AUTH_SALT ?? 'wc-logs'`, y `??` no cubre `false`.
- **Solución:** valores fijos en `wp-config.php` local (generados en `https://api.wordpress.org/secret-key/1.1/salt/`).
- **Efecto secundario:** el usuario se creó en WordPress pero la activación quedó pendiente. Se borró el usuario y se reactivó.
- **Nota:** Gravity Forms calcula el nombre de la carpeta de subidas (`gravity_forms/1-<hash>/`) a partir de las salts, por eso hay carpetas con hashes distintos.

### 4.2 WP-CLI sin memoria (local)

- El servicio `wpcli` no cargaba `uploads.ini` (límite 128 MB) y Wordfence lo agotaba.
- **Solución aplicada:** `uploads.ini` montado también en el servicio `wpcli` (`./uploads.ini:/usr/local/etc/php/conf.d/uploads.ini`). Ya no hace falta `--entrypoint php -d memory_limit=512M`.
- `ini_get("memory_limit")` devuelve `-1` (sin límite), no `512M`: algo cargado después de `uploads.ini` lo sobrescribe. No es un problema.
- En los comandos que cargan plugins se usa `--skip-plugins=wordfence`.

### 4.3 Los registros nuevos no llegaban a "Pending Activations" (local)

- **Causa 1:** la notificación fallaba porque la dirección **Para** no era válida → corregida. Verificado también en producción.
- **Causa 2:** Gravity Forms procesa los feeds en segundo plano mediante una petición *loopback* a `https://ebacca.localhost:8450`, que no existe dentro del contenedor (Salud del sitio: `cURL error 7`). Los feeds se quedaban en cola (`wp_gf_feed_processor_batch_*` en `wpcq_options`).
- **Desatascar la cola manualmente:**
  ```bash
  docker compose run --rm wpcli cron event run wp_gf_feed_processor_cron --skip-plugins=wordfence
  ```
- **Solución:** en local, procesar los feeds de forma síncrona (filtro `gform_is_feed_asynchronous` en el plugin, solo si `WP_ENVIRONMENT_TYPE` es `local`).
- En producción el loopback funciona (Salud del sitio sin error).

### 4.4 La copia local no contenía los IAE antiguos

- En local, `uploads/gravity_forms/` se creó el 20/10/2026 con el primer registro de prueba: los archivos antiguos **nunca estuvieron** en esta copia. En local la limpieza solo vació las entradas en la base de datos.
- Por eso el borrado de archivos solo se pudo verificar en producción, contando antes y después.

### 4.5 WP-CLI no podía borrar archivos en producción — UID 82 frente a 33

- **Síntoma:** `iae_limpieza.php` vació las 174 entradas, pero los 174 archivos seguían en disco. `delete_file()` no avisa cuando falla.
- **Diagnóstico:** la URL base de uploads era correcta (`https://ebacca.com/wp-content/uploads/gravity_forms/`). El problema eran los permisos:
  - `wordpress:latest` (Debian): `www-data` = **UID 33** → dueño de los archivos subidos desde la web (`-rw-r--r-- 33 33`).
  - `wordpress:cli` (Alpine): `www-data` = **UID 82** → no puede borrarlos.
- **Solución:** ejecutar WP-CLI como UID 33. Permanente, en el servicio `wpcli` del `docker-compose.yml` de producción:
  ```yaml
  wpcli:
    image: wordpress:cli
    user: "33:33"
  ```
  Puntual: `docker compose run --rm --user 33:33 wpcli ...`
- **Comprobar:**
  ```bash
  docker compose run --rm --entrypoint id wpcli        # uid=33
  find ./wp_data -uid 82 | head -20                     # archivos que dejó WP-CLI con el UID antiguo
  ```
- El UID 33 **no es root** (root es 0): es el mismo usuario con el que Apache ejecuta WordPress. Con él, `--allow-root` deja de ser necesario.
- **En otros proyectos:** comprobar el UID con `docker compose exec wordpress id www-data`. Con imágenes Debian (`wordpress:latest`, `-apache`, `-fpm`) es 33; con `-fpm-alpine` es 82 y no hace falta cambiar nada.
- El borrado automático al activar **no** se ve afectado: lo ejecuta Apache (UID 33).

### 4.6 `gravityformsuserregistration_is_fulfilled` no significa "usuario activado"

- `iae_limpieza.php` filtraba por esa marca suponiendo que indicaba usuarios activados. En realidad indica que **el feed se ha procesado**, lo que con activación manual ocurre al crear la solicitud pendiente.
- **Consecuencia:** la limpieza también vació los IAE de las 4 solicitudes pendientes:
  - `test@test.es` y `pablo@tm-studio.co.uk` → pruebas de Pablo, sin impacto.
  - `aestrada.futsal@gmail.com` (pendiente desde 27/10/2025) y `nayarapersonal@hotmail.com` (desde 20/09/2026) → se informa a Sergio y se propone borrarlas.
- El plugin no tiene este problema: se engancha a `gform_user_registered`, que se dispara al crear el usuario, es decir, en la activación.

---

## 5. Plugin `ebacca-iae-cleanup`

Ruta: `wp-content/plugins/ebacca-iae-cleanup/ebacca-iae-cleanup.php`

- Depende de Gravity Forms y User Registration (`Requires Plugins`, WP ≥ 6.5).
- Al crearse el usuario (`gform_user_registered`, es decir, al activarlo) borra el archivo del campo 10 con `GFFormsModel::delete_file()` (verificado en `forms_model.php`, línea 2264), lo que vacía también el valor en la entrada, y añade una nota a la entrada.

```php
<?php
/**
 * Plugin Name:       Ebacca – Delete IAE after user activation
 * Description:       Deletes the IAE file (field 10 of Gravity Forms form 1) as soon as the user is activated, so no tax documents are kept on the server.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  gravityforms, gravityformsuserregistration
 * Author:            Pablo
 */

defined( 'ABSPATH' ) || exit;

const EBACCA_IAE_FORM_ID  = 1;
const EBACCA_IAE_FIELD_ID = 10;

/**
 * Deletes the IAE file(s) attached to an entry.
 *
 * @param int $entry_id Gravity Forms entry ID.
 * @return int Number of files deleted.
 */
function ebacca_borrar_iae_de_entrada( $entry_id ) {
	if ( ! class_exists( 'GFAPI' ) || ! class_exists( 'GFFormsModel' ) ) {
		return 0;
	}

	$entry = GFAPI::get_entry( $entry_id );
	if ( is_wp_error( $entry ) || (int) $entry['form_id'] !== EBACCA_IAE_FORM_ID ) {
		return 0;
	}

	$value = rgar( $entry, (string) EBACCA_IAE_FIELD_ID );
	if ( empty( $value ) ) {
		return 0;
	}

	// Single file = URL; multiple files = JSON array. Delete from last to first
	// so the remaining indexes stay valid.
	$files = json_decode( $value, true );
	$count = is_array( $files ) ? count( $files ) : 1;

	for ( $i = $count - 1; $i >= 0; $i-- ) {
		GFFormsModel::delete_file( $entry_id, EBACCA_IAE_FIELD_ID, $i );
	}

	GFAPI::add_note( $entry_id, 0, 'Sistema', 'Archivo IAE eliminado tras la activación del usuario.' );

	return $count;
}

// Runs when User Registration creates the user (i.e. on manual activation).
add_action( 'gform_user_registered', function ( $user_id, $feed, $entry ) {
	ebacca_borrar_iae_de_entrada( $entry['id'] );
}, 10, 3 );

// Local Docker only: loopback requests to ebacca.localhost:8450 fail inside the
// container, so Gravity Forms background feed processing never runs. Process feeds
// synchronously instead. Has no effect in production.
if ( 'local' === wp_get_environment_type() ) {
	add_filter( 'gform_is_feed_asynchronous', '__return_false' );
}
```

### Entorno (`wp-config.php`)

Valor por defecto **producción**; el entorno local se marca explícitamente:

```php
define( 'WP_ENVIRONMENT_TYPE', getenv( 'APP_ENV' ) ?: 'production' );
```

En el `docker-compose.yml` local, los servicios `wordpress` **y** `wpcli` reciben `APP_ENV: ${APP_ENV}`, con `APP_ENV=local` en `.env`. En producción `APP_ENV` no está definida → `production`.

```bash
docker compose run --rm wpcli eval 'echo wp_get_environment_type(), "\n";' --skip-plugins --skip-themes
```

---

## 6. Scripts de limpieza (ya ejecutados y eliminados del servidor)

Se colocaban en `wp_data/` (raíz pública de WordPress, montada en `/var/www/html`) y se borraban al terminar.

### 6.1 `iae_limpieza.php` — vaciar IAE de las entradas

Recorre las entradas con `gravityformsuserregistration_is_fulfilled = 1` y llama a `ebacca_borrar_iae_de_entrada()`.

> ⚠️ Esa marca incluye las solicitudes **pendientes** (ver 4.6). Si se reutiliza, filtrar por usuarios activados de verdad.
> ⚠️ Debe ejecutarse como UID 33 (ver 4.5); si no, vacía las entradas pero deja los archivos.

```php
<?php
// Usage: wp eval-file iae_limpieza.php          -> dry run (list only)
//        wp eval-file iae_limpieza.php borrar   -> delete files
$borrar = in_array( 'borrar', $args, true );

$entries = GFAPI::get_entries(
	EBACCA_IAE_FORM_ID,
	array( 'field_filters' => array( array( 'key' => 'gravityformsuserregistration_is_fulfilled', 'value' => '1' ) ) ),
	null,
	array( 'offset' => 0, 'page_size' => 2000 )
);

$total = 0;
foreach ( $entries as $entry ) {
	$value = rgar( $entry, (string) EBACCA_IAE_FIELD_ID );
	if ( empty( $value ) ) {
		continue;
	}
	WP_CLI::log( "#{$entry['id']}  {$value}" );
	$total += $borrar ? ebacca_borrar_iae_de_entrada( $entry['id'] ) : 1;
}

WP_CLI::success( ( $borrar ? 'Borrados: ' : 'Se borrarían: ' ) . $total );
```

### 6.2 `iae_huerfanos.php` — borrar archivos sin entrada

No depende de URLs: recorre `uploads/gravity_forms/1-*/` y borra todo lo que no esté referenciado por alguna entrada del formulario 1, campo 10. Fue el que borró realmente los 174 archivos en producción.

```php
<?php
// Usage: wp eval-file iae_huerfanos.php          -> dry run (list only)
//        wp eval-file iae_huerfanos.php borrar   -> delete files
// Deletes every file under uploads/gravity_forms/1-*/ that is no longer
// referenced by any entry of form 1, field 10 (keeps pending registrations).

global $wpdb;

$borrar = in_array( 'borrar', $args, true );
$base   = wp_upload_dir()['basedir'] . '/gravity_forms/';

// Files still referenced by an entry (pending activations).
$keep   = array();
$values = $wpdb->get_col( $wpdb->prepare(
	"SELECT meta_value FROM {$wpdb->prefix}gf_entry_meta WHERE form_id = %d AND meta_key = %s AND meta_value <> ''",
	1,
	'10'
) );

foreach ( $values as $value ) {
	$urls = json_decode( $value, true );
	foreach ( is_array( $urls ) ? $urls : array( $value ) as $url ) {
		$pos = strpos( $url, '/gravity_forms/' );
		if ( false !== $pos ) {
			$keep[] = rawurldecode( substr( $url, $pos + strlen( '/gravity_forms/' ) ) );
		}
	}
}

WP_CLI::log( 'Se conservan (entradas pendientes): ' . count( $keep ) );
foreach ( $keep as $k ) {
	WP_CLI::log( "  KEEP  {$k}" );
}

$total = $deleted = $failed = 0;

foreach ( glob( $base . '1-*', GLOB_ONLYDIR ) as $dir ) {
	$files = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS )
	);

	foreach ( $files as $file ) {
		if ( ! $file->isFile() || in_array( $file->getFilename(), array( 'index.html', '.htaccess' ), true ) ) {
			continue;
		}

		$rel = substr( $file->getPathname(), strlen( $base ) );
		if ( in_array( $rel, $keep, true ) ) {
			continue;
		}

		$total++;

		if ( ! $borrar ) {
			WP_CLI::log( "  DEL   {$rel}" );
			continue;
		}

		if ( @unlink( $file->getPathname() ) ) {
			$deleted++;
		} else {
			$failed++;
			WP_CLI::warning( "No se pudo borrar: {$rel}" );
		}
	}
}

if ( $borrar ) {
	WP_CLI::success( "Borrados: {$deleted} · Fallidos: {$failed}" );
} else {
	WP_CLI::success( "Se borrarían: {$total}" );
}
```

```bash
docker compose run --rm --user 33:33 wpcli eval-file iae_huerfanos.php --skip-plugins=wordfence --skip-themes
docker compose run --rm --user 33:33 wpcli eval-file iae_huerfanos.php borrar --skip-plugins=wordfence --skip-themes
```

Resultado en producción: `Se conservan: 0 · Borrados: 174 · Fallidos: 0`.

### 6.3 Addify y Ultimate Member

Carpetas completas borradas desde el servidor (no les afecta el problema de UID) y metas eliminadas:

```bash
rm -rf ./wp_data/wp-content/uploads/addify_registration_uploads   # 96 archivos
rm -rf ./wp_data/wp-content/uploads/ultimatemember                # 17 archivos
```

```sql
DELETE FROM wpcq_usermeta WHERE meta_key = 'afreg_additional_1293';       -- 171 filas
DELETE FROM wpcq_usermeta WHERE meta_key IN ('iae', 'iae_metadata');      -- 32 filas
```

### 6.4 Verificaciones

```bash
# Archivos del formulario 1 que quedan en disco (debe salir vacío o solo pendientes)
find ./wp_data/wp-content/uploads/gravity_forms -path '*/1-*' -type f ! -name 'index.html' ! -name '.htaccess'

# Entradas que siguen teniendo IAE en la base de datos
docker compose run --rm wpcli db query "SELECT entry_id, meta_value FROM wpcq_gf_entry_meta WHERE form_id=1 AND meta_key='10' AND meta_value<>'';" --skip-plugins --skip-themes

# Solicitudes pendientes de activación
docker compose run --rm wpcli db query "SELECT signup_id, user_email, registered FROM wpcq_signups WHERE active=0 ORDER BY registered DESC;" --skip-plugins --skip-themes
```

---

## 7. Checklist

### Local — hecho

- [x] Diagnóstico: el IAE nunca se copiaba al usuario; Addify solo tiene IAE de usuarios 605–707.
- [x] Salts corregidas.
- [x] `uploads.ini` montado en el servicio `wpcli`.
- [x] Notificación de registro corregida (dirección Para).
- [x] Cola de feeds desatascada.
- [x] `WP_ENVIRONMENT_TYPE` con valor por defecto `production` y `APP_ENV=local` en `.env`.
- [x] Plugin `ebacca-iae-cleanup` creado, activado y probado (registro → PDF accesible → activación → PDF borrado y nota en la entrada).
- [x] Limpieza de entradas y metas de Addify; revisión de Ultimate Member.
- [x] Entradas y usuarios de prueba borrados.
- [x] Panel de cuenta con CIF desde `billing_nif`; Addify desactivado y probado.

### Producción — hecho (21/10/2026)

- [x] Confirmación por escrito de Sergio.
- [x] Copia de seguridad (base de datos + `uploads`).
- [x] Dirección **Para** de la notificación del formulario 1 correcta.
- [x] Salts válidas y `wp_get_environment_type()` = `production`.
- [x] Sin feeds en cola.
- [x] `ebacca-iae-cleanup` subido y activado.
- [x] Gravity Forms: 174 archivos antes → `iae_limpieza.php` (vacía entradas) → `iae_huerfanos.php` como UID 33 (borra archivos) → 0 archivos.
- [x] Addify: 96 archivos y 171 metas borrados.
- [x] Ultimate Member: 17 archivos y 32 metas borrados.
- [x] Scripts `iae_limpieza.php` e `iae_huerfanos.php` eliminados del servidor.
- [x] `user: "33:33"` en el servicio `wpcli` de producción.
- [x] Cambios del tema desplegados (CIF desde `billing_nif`).
- [x] Addify desactivado, probado y desinstalado.
- [x] Prueba real: registro → activación → el PDF desaparece.

### Pendiente

- [ ] Enviar el email a Sergio (resumen, nuevo funcionamiento: **revisar el IAE antes de activar**, solicitudes pendientes).
- [ ] Según su respuesta, borrar las solicitudes pendientes de `aestrada.futsal@gmail.com` y `nayarapersonal@hotmail.com` (Pending Activations + sus entradas en Formularios → Entradas).
- [ ] Borrar las solicitudes de prueba `test@test.es` y `pablo@tm-studio.co.uk` y sus entradas, si no se ha hecho ya.
- [ ] Copias que siguen conteniendo IAE: la copia de seguridad de hoy (servidor y equipo local, una vez comprobado que todo está bien), backups automáticos del hosting (caducan según su retención) y cualquier `.sql`/`.zip` descargado del sitio.
- [ ] Revisar si quedan archivos con UID 82 en producción (`find ./wp_data -uid 82`) y corregirlos con `chown 33:33`.
- [ ] Eliminar las metas antiguas `afreg_additional_1249` tras el periodo de observación de la migración del NIF.
- [ ] Aplicar `user: "<UID de www-data>"` al servicio `wpcli` del resto de proyectos Docker, comprobando el UID en cada uno.

### Seguridad (detectado durante el proceso)

- [ ] phpMyAdmin de producción: la contraseña de `root` es trivial. Cambiarla en MySQL (`ALTER USER`) y en `.env`, y restringir el acceso (autenticación en Nginx, IP o desactivarlo cuando no se use).
- [ ] Cambiar la contraseña de `wpuser` (compartida en el chat y casi igual que la de local): MySQL + `.env` + `wp-config.php` si aplica, y recrear el contenedor `wordpress`.
