# Ebacca: unificación del campo CIF/NIF

**Sitio:** ebacca.com (local: ebacca.localhost)
**Fechas de trabajo:** 19–21 de octubre de 2026
**Estado:** ✅ **Cerrado** (21/10/2026). Solo quedan tareas de mantenimiento a medio plazo (sección 12).

> Este documento no incluye NIFs ni emails de clientes. Los archivos de trabajo (`db_nif.txt`, `nif_comparativa*.tsv`, copias `.sql`) sí los contienen: no deben subirse a ningún repositorio, compartirse ni dejarse en la carpeta pública del servidor.

## Resumen

- **Campo único de CIF/NIF: `billing_nif`** (plugin APG). Los 305 clientes con NIF lo tienen relleno, sin conflictos.
- **Custom User Registration (Addify) desinstalado**, con todos sus restos limpiados de la base de datos salvo `afreg_additional_1249`, que se conserva como respaldo.
- **Registro solo por Gravity Forms** (`/registro/`). Escribe en `billing_nif`.
- **Privacidad:** 15 clientes tenían el NIF como `user_nicename`/`nickname`. Corregido.
- **Restos eliminados:** WebToffee Import/Export, importaciones antiguas de WP All Import y página "Registro old".
- **Exposición de archivos detectada y corregida:** 40 exportaciones de pedidos y clientes de WP All Import se podían descargar públicamente porque nginx ignora los `.htaccess`. Archivos borrados y carpetas bloqueadas en nginx (sección 10).

---

## 1. El problema

Dos plugins añaden cada uno su propio campo de CIF/NIF, así que el mismo dato estaba repartido en varios metas según cómo se hubiera registrado el usuario:

- **Custom User Registration Fields for WooCommerce** (Addify, `user-registration-plugin-for-woocommerce`): guarda en `afreg_additional_1249`. Era el CIF que el cliente veía y editaba en su panel de cuenta.
- **WC APG NIF/CIF/NIE Field** (`wc-apg-nifcifnie-field`): guarda en `billing_nif` / `shipping_nif`, y en versiones antiguas también en `_wc_billing/apg/nif` / `_wc_shipping/apg/nif`.

Como consecuencia, había clientes con el CIF vacío en su panel, y pedidos y facturas sin NIF.

---

## 2. Auditoría

### 2.1 Código (tema y plugins)

```bash
grep -rnE "billing_nif|shipping_nif|apg/nif|afreg_additional_1249|apg_nif" \
  --exclude-dir=wc-apg-nifcifnie-field \
  wp-content/themes wp-content/plugins | tee resultados_nif.txt

grep -rnE "billing_nif|shipping_nif|apg/nif|afreg_additional|apg_nif" \
  wp-content/mu-plugins wp-config.php 2>/dev/null
```

**Resultado:** fuera del plugin APG, solo hay dos referencias, las dos en `wp-content/themes/sadoje/inc/sadoje-setup.php`:

- **Relleno del formulario CF7 "Muestrario"** (formulario 1869): el campo `your-company-cif` leía `afreg_additional_1249`.
- **`ebacca_sync_cif_meta()`**: una función de sincronización. Cada vez que se guardaba uno de `afreg_additional_1249`, `billing_nif` o `_wc_billing/apg/nif`, copiaba el mismo valor a los otros dos. **Era esta función, y no los plugins, la que hacía que los registros nuevos tuvieran el NIF en tres metas.**

En `mu-plugins` (la carpeta no existe) y `wp-config.php` no hay nada.

Custom User Registration genera la clave de forma dinámica (`'afreg_additional_' . $id`), así que el grep no la encuentra dentro de su propio plugin.

### 2.2 Base de datos

Prefijo de las tablas: **`wpcq_`**.

```bash
docker compose run --rm wpcli db search "nif" --all-tables --table_column_once --skip-plugins --skip-themes --allow-root | tee db_nif.txt
docker compose run --rm wpcli db search "afreg_additional" --all-tables --table_column_once --skip-plugins --skip-themes --allow-root | tee db_afreg_additional.txt
```

| Dónde | Qué | Notas |
|---|---|---|
| `wpcq_usermeta` | `afreg_additional_1249` | Custom User Registration. El campo es el post 1249 (`afreg_fields`), "NIF / CIF / VAT" |
| `wpcq_usermeta` | `afreg_additional_1293` | Mismo plugin. El campo es el post 1293, "IAE (pdf)": una subida de archivo. Eliminado con la limpieza de IAE |
| `wpcq_usermeta` | `billing_nif` / `shipping_nif` | APG, la clave actual |
| `wpcq_usermeta` | `_wc_billing/apg/nif` / `_wc_shipping/apg/nif` | APG, claves antiguas (legacy) |
| `wpcq_usermeta` | `nifcifvat` | Ultimate Member, que ya no está instalado. Datos huérfanos de 12 usuarios antiguos (IDs 550–571) |
| `wpcq_postmeta` | `_billing_nif` (16) / `_shipping_nif` (13) | El NIF que se copia en los pedidos |
| `wpcq_wc_orders_meta` | sin resultados | La tienda no usa HPOS: los pedidos están en `postmeta` |
| `wpcq_options` | `apg_nif_meta_pedido_migrado` | La migración de pedidos de APG ya se ejecutó |
| `wpcq_gf_addon_feed` | feed del formulario 1, campo 7, "DNI / NIF / CIF / VAT" → `billing_nif` | Gravity Forms User Registration escribe en `billing_nif` |
| `wpcq_pmxi_imports` | importaciones 1 y 2 (`Clientes_Copia_de_seguridad.csv`, 2023) con mapeo a `nifcifvat` | WP All Import, época de Ultimate Member. **Eliminadas** (sección 9) |
| `wpcq_wt_iew_mapping_template` / `wpcq_wt_iew_action_history` | columna "NIF / CIF / VAT" → `user_nicename` / `nickname` | Restos de WebToffee Import/Export (no instalado). Causa del problema de privacidad (sección 8). **Eliminadas** (sección 9) |
| Opciones 142109 y 882970 | listas de columnas | Caché de un exportador de usuarios. No es una dependencia |

El resto de resultados era ruido: el changelog de APG en transients, el escaneo de Wordfence, palabras como "uniformes" o "magnific", etc.

### 2.3 Plugins y vías de registro

- `user-registration-plugin-for-woocommerce` 2.2.0 (Addify): campos `afreg_additional_*` (NIF e IAE). **Desinstalado el 21/10.**
- `wc-apg-nifcifnie-field` 4.17.0: `billing_nif`. **Se mantiene.**
- `gravityforms` 2.8.17 + `gravityformsuserregistration` 5.3.0: **única vía de registro** (página `/registro/`). Escribe en `billing_nif`.
- `capability-manager-enhanced` (PublishPress Capabilities): no tiene relación.
- `woocommerce_enable_myaccount_registration` = `no`: el registro nativo de WooCommerce está desactivado.
- El shortcode `[wc_reg_form_ped]` del tema (una copia del registro de WooCommerce) solo se usaba en la página borrador "Registro old" (ID 1378). **Shortcode eliminado del tema y página enviada a la papelera.**
- Plugins de importación y exportación activos: WP All Import Pro, WP All Export Pro, Import Users from CSV with Meta y Agni Importer/Exporter.

---

## 3. Comparativa por usuario (antes de migrar, 19/10)

Consulta (`nif_comparativa.sql`):

```sql
SELECT u.ID, u.user_email,
  a.meta_value AS afreg_1249,
  b.meta_value AS billing_nif,
  l.meta_value AS apg_legacy,
  m.meta_value AS um_nifcifvat
FROM wpcq_users u
LEFT JOIN wpcq_usermeta a ON a.user_id=u.ID AND a.meta_key='afreg_additional_1249'
LEFT JOIN wpcq_usermeta b ON b.user_id=u.ID AND b.meta_key='billing_nif'
LEFT JOIN wpcq_usermeta l ON l.user_id=u.ID AND l.meta_key='_wc_billing/apg/nif'
LEFT JOIN wpcq_usermeta m ON m.user_id=u.ID AND m.meta_key='nifcifvat'
WHERE COALESCE(a.meta_value,b.meta_value,l.meta_value,m.meta_value) IS NOT NULL
  AND COALESCE(a.meta_value,b.meta_value,l.meta_value,m.meta_value) <> ''
ORDER BY u.ID;
```

```bash
docker compose run --rm -T wpcli db query --skip-plugins --skip-themes --allow-root < nif_comparativa.sql > nif_comparativa.tsv
```

> **Limitación conocida:** el `COALESCE` toma el primer valor no NULL. Si `afreg_additional_1249` existe pero está vacío (`''`), el usuario queda fuera aunque tenga `billing_nif`. Así se escaparon los IDs 220, 278, 342 y 399. No afectó a la migración: la verificación A de `migrar_nif.sql` usa `EXISTS` y sí los cubre, y los cuatro ya tenían `billing_nif`.

Resultado: **304 usuarios** con algún NIF.

| Situación | Usuarios |
|---|---|
| Solo `billing_nif` (sin CIF visible en el panel de cuenta) | 176 |
| Solo `afreg_additional_1249` (sin NIF en pedidos ni facturas) | 82 (73 sin fila + 9 con `billing_nif` vacío) |
| Ambos con el mismo valor (5 solo cambian mayúsculas/minúsculas) | 33 |
| Solo `nifcifvat` (Ultimate Member) | 12 |
| Conflicto real (valores distintos) | 1 (ID 609) |

La historia del sitio se ve en los IDs: 550–571 son de la época de Ultimate Member, 605–707 de Custom User Registration, y del 710 en adelante entran casi todos por Gravity Forms.

Otras observaciones:
- ID 941: usuario de prueba con `987654321` en todos los campos. Se mantiene de momento para pruebas.
- Hay 5 NIFs repetidos en varias cuentas (la misma empresa con varios emails). Es normal.
- Hay 33 NIFs con espacios, guiones o minúsculas. Es estético y opcional.

### NIFs corregidos a mano

| ID | Problema | Corrección |
|---|---|---|
| 609 (Promo Bears) | Addify tenía `NL 852327808B01` y APG `NL858327808B01`. Los 9 dígitos centrales de un NIF-IVA holandés deben cumplir el módulo 11 ("elfproef"): `852327808` lo cumple, `858327808` no. Era una errata en el checkout | `NL852327808B01`. No había pedidos con el valor erróneo |
| 169 | `billing_nif` sin la letra de control (`35115010`). El nickname tenía el valor completo, y la letra encaja con el cálculo del DNI (35115010 mod 23 = 13 → J) | `35115010J` (21/10) |

---

## 4. Decisión

**Campo único: `billing_nif`.** Los motivos:
- Es la clave estándar de WooCommerce y de APG.
- Gravity Forms ya escribe en ella.
- Es la que se copia a los pedidos (`_billing_nif`) y a las facturas.
- Ya era la mayoritaria.

---

## 5. Cambios en el tema (`sadoje-setup.php`)

- [x] **20/10:** el relleno del formulario CF7 "Muestrario" lee `billing_nif`:
  ```php
  'your-company-cif'  => get_user_meta( $user_id, 'billing_nif', true ),
  ```
- [x] **20/10:** eliminado el shortcode `[wc_reg_form_ped]` (`ped_separate_registration_form()`).
- [x] **21/10:** desactivada `ebacca_sync_cif_meta()` (comentada, junto con sus dos `add_action`), en el mismo despliegue que la desinstalación de Addify.

> **Orden de despliegue que se siguió:** primero la migración de la base de datos y después el tema. Si se hace al revés, los clientes que solo tenían `afreg_additional_1249` ven el CIF vacío en el formulario de Muestrario.

---

## 6. Migración de la base de datos (`migrar_nif.sql`)

Es idempotente: se puede ejecutar varias veces y sobre una base de datos con clientes nuevos sin duplicar ni pisar datos.

| # | Acción | Afecta a |
|---|---|---|
| 1 | Rellenar `billing_nif` vacío con `afreg_additional_1249` | Usuarios con fila `billing_nif` vacía |
| 2 | Crear `billing_nif` desde `afreg_additional_1249` donde no existe | Usuarios registrados por Custom User Registration |
| 3 | Rellenar o crear `billing_nif` desde `nifcifvat` (después de afreg, para darle prioridad) | Usuarios antiguos de Ultimate Member |
| 4 | Corregir el ID 609 a `NL852327808B01` (solo si sigue con el valor erróneo) | 1 usuario |
| 5 | Mandar a la papelera la página borrador 1378 "Registro old" | 1 página |
| A | Verificación: usuarios con NIF en metas antiguos pero sin `billing_nif` | **Debe devolver 0 filas** |
| B | Verificación: conflictos entre `billing_nif` y los otros metas | **Debe devolver 0 filas** |

**Resultado en producción (20/10):** 95 usuarios modificados (82 de afreg, 12 de Ultimate Member y el 609). Ningún `billing_nif` existente sobrescrito, salvo el 609. Las verificaciones A y B salieron vacías.

### 6.1 Pasos

**1. Copia de seguridad de producción** antes de tocar nada.

**2. Descargar la base de datos de producción e importarla en local:**

```bash
# Remote
➜  ~ ssh DigitalOcean10DesignRoot
cd  /srv/docker/wordpress2/wp_data/
sudo docker compose run --rm -u 33:33 wpcli db export $(date +"%Y%m%d").ebacca.PRODUCTION.sql  --skip-plugins --skip-themes --allow-root
exit;

# Local
cd ~/Dockers/ebacca/
scp DigitalOcean10DesignRoot:/srv/docker/wordpress2/wp_data/$(date +"%Y%m%d").ebacca.PRODUCTION.sql backups/
docker compose run --rm -u 33:33 wpcli db export backups/$(date +"%Y%m%d").ebacca.LOCAL.sql  --skip-plugins --skip-themes --allow-root

docker compose run --rm wpcli db reset --yes
docker-compose run --rm wpcli db import backups/$(date +"%Y%m%d").ebacca.PRODUCTION.sql  --skip-plugins --skip-themes --allow-root
docker-compose run --rm wpcli search-replace 'ebacca.com' 'ebacca.localhost:8450' --skip-columns=guid --all-tables --precise --skip-plugins --skip-themes --allow-root --dry-run
docker compose run --rm wpcli --skip-plugins --skip-themes cache flush
```

> ⚠️ **Después del `scp`, borra el `.sql` de producción**: `wp_data/` es la raíz pública de la web. Desde el 21/10, nginx bloquea los `.sql`, `.tsv` y `.bak` (sección 10), pero no conviene depender solo de eso:
> ```bash
> ssh DigitalOcean10DesignRoot "rm /srv/docker/wordpress2/wp_data/$(date +"%Y%m%d").ebacca.PRODUCTION.sql"
> ```
> El `search-replace` lleva `--dry-run`: sirve para revisar. Quítalo para aplicar los cambios.

**3. Ver la situación antes de migrar** (sirve para comparar después):

```bash
cd ~/Dockers/ebacca/wp_data
docker compose run --rm -T wpcli db query --skip-plugins --skip-themes --allow-root < nif_comparativa.sql > nif_comparativa_antes.tsv
```

**4. Ejecutar la migración:**

```bash
docker compose run --rm -T wpcli db query --skip-plugins --skip-themes --allow-root < migrar_nif.sql
```

Las dos consultas de verificación del final (A y B) deben devolver vacío. **Si la B devuelve filas**, son clientes nuevos con valores distintos en cada campo: hay que revisarlos a mano, como el 609, antes de seguir.

**5. Comprobar el resultado:**

```bash
docker compose run --rm -T wpcli db query --skip-plugins --skip-themes --allow-root < nif_comparativa.sql > nif_comparativa_despues.tsv
```

En la columna `billing_nif` no debe haber ningún NULL ni ningún vacío.

**6. Probar en local** con el tema nuevo: el formulario de Muestrario tiene que rellenarse con el CIF, y el NIF tiene que aparecer en *Mi cuenta → Direcciones → Facturación*.

**7. Pasar a producción: ejecutar `migrar_nif.sql` directamente en producción**

```bash
# Subir el archivo a remoto
cd ~/Dockers/ebacca/wp_data
scp migrar_nif.sql DigitalOcean10DesignRoot:/srv/docker/wordpress2/wp_data/
scp nif_comparativa.sql DigitalOcean10DesignRoot:/srv/docker/wordpress2/wp_data/
```

```bash
# Ejecutar la migración
➜  ~ ssh DigitalOcean10DesignRoot
cd  /srv/docker/wordpress2/wp_data/
docker compose run --rm -T wpcli db query --skip-plugins --skip-themes --allow-root < nif_comparativa.sql > nif_comparativa_antes.tsv
docker compose run --rm -T wpcli db query --skip-plugins --skip-themes --allow-root < migrar_nif.sql
```

Las dos consultas de verificación del final (A y B) deben devolver vacío.

```bash
docker compose run --rm -T wpcli db query --skip-plugins --skip-themes --allow-root < nif_comparativa.sql > nif_comparativa_despues.tsv
```

Compara los archivos generados:

- **1. Cuántas filas han cambiado** (fueron 95):
```bash
diff nif_comparativa_antes.tsv nif_comparativa_despues.tsv | grep -c '^>'
95
```
- **2. Ver los cambios lado a lado:**
```bash
diff -y --suppress-common-lines -W 200 nif_comparativa_antes.tsv nif_comparativa_despues.tsv
```
- **3. Comprobar que nadie se ha quedado sin `billing_nif`** (columna 4). No debe mostrar nada:
```bash
awk -F'\t' 'NR>1 && ($4=="NULL" || $4=="")' nif_comparativa_despues.tsv
<empty>
```

**Al terminar, borra los TSV y los `.sql` del servidor.** Contienen NIFs y emails de clientes:

```bash
rm nif_comparativa_*.tsv nif_comparativa.sql migrar_nif.sql
```

**8. Subir el tema** (`sadoje-setup.php`) después de la migración.

---

## 7. Desinstalación de Addify y pruebas finales (21/10)

1. Plugin de limpieza de IAE (`ebacca-iae-cleanup`) activo. IAE antiguos de Gravity Forms, Addify y Ultimate Member eliminados (ver su documentación).
2. Custom User Registration (Addify) desactivado y desinstalado.
3. Tema desplegado con `ebacca_sync_cif_meta()` desactivada.
4. Pruebas en producción, todas correctas:
   - [x] Registro por Gravity Forms con NIF e IAE: el NIF se guarda **solo** en `billing_nif`.
   - [x] *Mi cuenta → Direcciones → Facturación*: el NIF se ve y se puede editar.
   - [x] Formulario de Muestrario: el CIF se rellena solo.
   - [x] Compra de prueba: el pedido lleva `_billing_nif`.
   - [x] El IAE se ve desde *Formularios → Entradas* y da `403` desde fuera.
   - [x] Al activar el usuario, el plugin borra el IAE.

Comprobación del NIF de un usuario:
```bash
docker compose run --rm wpcli user meta list <ID> --keys=billing_nif,afreg_additional_1249,_wc_billing/apg/nif --allow-root
```

---

## 8. Privacidad: NIF en `user_nicename` y `nickname` (21/10)

Una plantilla de WebToffee Import/Export mapeaba la columna "NIF / CIF / VAT" a `user_nicename` (el "slug" del usuario, que aparece en URLs como `/author/…`) y a `nickname`.

**Afectados:** 15 usuarios (IDs 26, 54, 55, 108, 169, 220, 277, 278, 313, 315, 318, 342, 368, 399 y 429). En el 318, el nicename era otro NIF distinto de su `billing_nif`. Los `user_login` (emails) y los `display_name` (nombres reales) no estaban afectados.

**Corrección** (`privacidad_nif_fix.sql`):
- `user_nicename` → `cliente-<ID>`
- `nickname` → `display_name` (el 169 se corrigió a mano, porque su `billing_nif` estaba incompleto y la condición de seguridad lo dejó fuera)

```sql
UPDATE wpcq_users
SET user_nicename = CONCAT('cliente-', ID)
WHERE ID IN (26,54,55,108,169,220,277,278,313,315,318,342,368,399,429)
  AND user_nicename NOT LIKE 'cliente-%'
  AND user_nicename NOT LIKE '%@%';

UPDATE wpcq_usermeta n
JOIN wpcq_users u ON u.ID = n.user_id
JOIN wpcq_usermeta b ON b.user_id = n.user_id AND b.meta_key = 'billing_nif'
SET n.meta_value = u.display_name
WHERE n.meta_key = 'nickname'
  AND n.user_id IN (26,54,55,108,169,220,277,278,313,315,318,342,368,399,429)
  AND UPPER(REPLACE(REPLACE(n.meta_value,' ',''),'-',''))
    = UPPER(REPLACE(REPLACE(b.meta_value,' ',''),'-',''));
```

```bash
docker compose run --rm wpcli user meta update 169 nickname "David Antoja" --skip-plugins --skip-themes --allow-root
docker compose run --rm wpcli cache flush --allow-root
```

**Verificación** (`privacidad_nif.sql`): busca el NIF *contenido* en el nicename o el nickname, ignorando espacios y guiones. Si al final solo sale `fin`, no queda ningún caso:

```sql
SELECT u.ID, u.user_nicename, n.meta_value AS nickname
FROM wpcq_users u
JOIN wpcq_usermeta b ON b.user_id=u.ID AND b.meta_key='billing_nif' AND LENGTH(TRIM(b.meta_value)) >= 8
LEFT JOIN wpcq_usermeta n ON n.user_id=u.ID AND n.meta_key='nickname'
WHERE LOWER(u.user_nicename) LIKE CONCAT('%', LOWER(REPLACE(REPLACE(b.meta_value,' ',''),'-','')), '%')
   OR LOWER(REPLACE(REPLACE(n.meta_value,' ',''),'-','')) LIKE CONCAT('%', LOWER(REPLACE(REPLACE(b.meta_value,' ',''),'-','')), '%');
SELECT 'fin' AS control;
```

Los clientes no notan nada: siguen entrando con su email y ven el mismo nombre en su cuenta.

---

## 9. Limpieza de restos de plugins (21/10)

### Addify (Custom User Registration)

Comprobación previa: `grep -rn "afreg" wp-content/themes wp-content/plugins` solo encontró código comentado y una palabra danesa ("afregning") en una traducción de otro plugin.

`limpiar_addify.sql` (con `backup_antes_addify.sql` previo):

| Resto | Cantidad | Acción |
|---|---|---|
| Posts `afreg_fields` (1249 y 1293) y su postmeta | 2 | Borrados |
| Opciones `afreg%` | 17 | Borradas |
| Opciones `woocommerce_afreg_*_settings` (plantillas de email de Addify, con `autoload`) | 6 | Borradas |
| Usermeta `afreg_new_user_status` (estado de aprobación) | 779 | Borrado |
| Usermeta `afreg_additional_1293` (IAE) | — | Ya borrado por la limpieza de IAE |
| Usermeta `afreg_additional_1249` (NIF) | 251 | **Se conserva** como respaldo hasta la limpieza final |

```sql
DELETE pm FROM wpcq_postmeta pm JOIN wpcq_posts p ON p.ID = pm.post_id WHERE p.post_type = 'afreg_fields';
DELETE FROM wpcq_posts WHERE post_type = 'afreg_fields';
DELETE FROM wpcq_options WHERE option_name LIKE 'afreg%' OR option_name LIKE '\_transient\_afreg%' OR option_name LIKE '\_transient\_timeout\_afreg%';
DELETE FROM wpcq_options WHERE option_name LIKE 'woocommerce\_afreg\_%';
DELETE FROM wpcq_usermeta WHERE meta_key = 'afreg_new_user_status';
```

### WebToffee Import/Export (no instalado)

- Copia: `20261021.backup_wt_iew.sql`
- `DROP TABLE wpcq_wt_iew_mapping_template, wpcq_wt_iew_action_history;` (1 plantilla y 5 entradas de historial)
- Borrada la opción `wt_iew_admin_modules` (con `autoload`)
- No dejó archivos en `uploads`

### WP All Import

- Borradas desde *All Import → Manage Imports* las importaciones 1 y 2 (`Clientes_Copia_de_seguridad.csv`, 2023), que mapeaban el NIF a `nifcifvat`. Se borraron **sin** marcar "borrar también los registros importados", para no eliminar a los clientes.

---

## 10. Exposición pública de archivos (detectada y corregida el 21/10)

### Causa

El servidor es **nginx** (proxy delante del contenedor de WordPress). WP All Import, Gravity Forms y WooCommerce protegen sus carpetas de subidas con `.htaccess`, que **no tenía efecto**. Cualquiera con la URL podía descargar los archivos.

### Qué estaba expuesto

| Carpeta | Contenido | Acción |
|---|---|---|
| `uploads/wpallimport/uploads/<hash>/` y `uploads/wpallimport/files/` | **40 archivos** CSV/XML de importaciones de mayo de 2026: pedidos por estado, pedidos de un cliente y `Clientes_Copia_de_seguridad.csv`. Los de `files/` no tenían hash en la ruta, así que la URL era fácil de adivinar | Borrados |
| `uploads/wpallexport/` | Sin archivos de datos | — |
| `uploads/gravity_forms/` | 2 imágenes de prueba en `tmp/`. Los IAE reales se borran al activar al usuario, pero eran accesibles entre el registro y la activación | Bloqueada |
| `uploads/woocommerce_uploads/` | Vacía | Bloqueada por prevención |
| Raíz `wp_data/` | Copias `.sql` hechas con `wp db export` durante este trabajo (base de datos completa) | Borradas |

### Revisión de accesos

- **Exposición estimada** de los archivos de WP All Import: de finales de mayo al 21 de octubre de 2026 (unos 5 meses).
- **Logs disponibles:** del 7 al 21 de octubre (rotación de nginx, unos 14 días).
- **Resultado:** en ese periodo, **ninguna IP externa** pidió rutas de `/wp-content/uploads/wpall*`, con ninguna respuesta. Solo aparecen las pruebas propias (161.35.164.126, el propio servidor).
- **Periodo no comprobable:** de finales de mayo al 6 de octubre.

```bash
sudo zgrep -h "/wp-content/uploads/wpall" /var/log/nginx/access.log* | grep -v "161.35.164.126" | awk '{print $1, $4, $7, $9}' | sort | uniq
```

> Hay que informar al cliente de la exposición, del periodo comprobado y de la corrección. Valorar si se trata de una brecha que haya que notificar a la AEPD (72 h desde que se tiene constancia) es decisión suya, con su asesor.

### Corrección en nginx

`/etc/nginx/sites-available/wordpress2.conf`, en el bloque `server` de ebacca.com, antes de `location /`:

```nginx
location ^~ /wp-content/uploads/wpallimport/ { deny all; }
location ^~ /wp-content/uploads/wpallexport/ { deny all; }
location ^~ /wp-content/uploads/gravity_forms/ { deny all; }
location ^~ /wp-content/uploads/woocommerce_uploads/ { deny all; }
location ~* \.(sql|tsv|bak)$ { deny all; }
```

```bash
sudo nginx -t && sudo systemctl reload nginx
```

Estas reglas no afectan al funcionamiento: los plugins leen y sirven esos archivos por PHP (por ejemplo, los enlaces `?gf-download=` de Gravity Forms). Comprobado: los IAE se abren desde el admin.

Verificación (debe devolver `403`):
```bash
curl -s -o /dev/null -w "%{http_code}\n" https://ebacca.com/wp-content/uploads/gravity_forms/1-13e3a2070ed29f6d8c0840d29828f080/tmp/index.html
```

---

## 11. Changelogs

**Base de datos:**

```markdown
## [2026-10-20] Unificación del CIF/NIF en `billing_nif`
### Changed
- Unificado el CIF/NIF de los clientes en `billing_nif` (APG) desde `afreg_additional_1249` (Addify) y `nifcifvat` (Ultimate Member). Prioridad: `billing_nif` existente > afreg > nifcifvat.
### Fixed
- Errata en el NIF-IVA del usuario 609.
### Removed
- Página borrador 1378 "Registro old" a la papelera.

## [2026-10-21] Privacidad y limpieza
### Fixed
- 15 usuarios tenían el NIF como `user_nicename`/`nickname` → `cliente-<ID>` y `display_name`.
- NIF incompleto del usuario 169.
### Removed
- Restos de Addify: `afreg_fields`, opciones `afreg%` y `woocommerce_afreg_*`, usermeta `afreg_new_user_status`.
- Restos de WebToffee: tablas `wt_iew_*` y opción `wt_iew_admin_modules`.
- Importaciones 1 y 2 de WP All Import (mapeo a `nifcifvat`).
```

**Tema:**

```markdown
## [2026-10-20]
### Changed
- `inc/sadoje-setup.php`: el formulario CF7 "Muestrario" (ID 1869) rellena `your-company-cif` con `billing_nif`.
### Removed
- `inc/sadoje-setup.php`: shortcode `[wc_reg_form_ped]`.

## [2026-10-21]
### Removed
- `inc/sadoje-setup.php`: desactivada `ebacca_sync_cif_meta()` tras desinstalar Addify.
```

**Servidor:**

```markdown
## [2026-10-21]
### Security
- nginx: bloqueado el acceso público a `uploads/wpallimport`, `uploads/wpallexport`, `uploads/gravity_forms`, `uploads/woocommerce_uploads` y a los archivos `.sql`, `.tsv` y `.bak`.
- Borrados 40 archivos de importación de WP All Import con datos de pedidos y clientes, y copias `.sql` de la raíz pública.
```

---

## 12. Pendiente

- [ ] **Informar al cliente** de la exposición de archivos (sección 10).
- [ ] **ID 941** (usuario de prueba): borrarlo cuando no haga falta para pruebas:
  ```bash
  docker compose run --rm wpcli user delete 941 --yes --skip-plugins --skip-themes --allow-root
  ```
- [ ] Opcional: normalizar el formato de los NIF (mayúsculas, sin espacios ni guiones).
- [ ] **Limpieza final**, tras unas semanas sin incidencias y con copia de seguridad previa:
  ```sql
  DELETE FROM wpcq_usermeta
  WHERE meta_key IN ('afreg_additional_1249', 'nifcifvat', '_wc_billing/apg/nif', '_wc_shipping/apg/nif');
  ```
- [ ] Revisar que WP-Cron funciona: Gravity Forms debe borrar solo los temporales de `gravity_forms/*/tmp` de más de 48 horas.

---

## 13. Notas útiles para Docker, WP-CLI y el servidor

- El comando de búsqueda es `wp db search`; con Docker: `docker compose run --rm wpcli db search ...`.
- Consultas cortas: `docker compose run --rm wpcli db query "SQL;" --skip-plugins --skip-themes --allow-root`.
- Consultas desde archivo: añadir `-T` para poder redirigir la entrada: `docker compose run --rm -T wpcli db query ... < archivo.sql > salida.tsv`.
- ⚠️ **Si la consulta contiene `REPLACE(`, `UPDATE`, `INSERT` o `DELETE`, WP-CLI la trata como escritura** y, si se pasa como argumento, solo muestra "Rows affected: -1" sin resultados, aunque sea un `SELECT`. Hay que pasarla siempre desde archivo (`< archivo.sql`). Truco: terminar con `SELECT 'fin' AS control;` para confirmar que la salida se está mostrando.
- La salida de `db query` sale separada por tabuladores y con cabecera; se abre directamente en Excel o LibreOffice.
- Prefijo de tablas de este sitio: `wpcq_`, no `wp_`.
- ⚠️ **`wp_data/` es la raíz pública de la web.** Todo lo que se deje ahí (`.sql`, `.tsv`, scripts) queda expuesto si nginx no lo bloquea. Hay que borrar los archivos de trabajo al terminar.
- Producción también corre en Docker, detrás de nginx (que **ignora `.htaccess`**). Cualquier carpeta que un plugin "proteja" con `.htaccess` necesita su regla `deny` en nginx.
- Los logs de nginx guardan unos 14 días (`/var/log/nginx/access.log*`).
