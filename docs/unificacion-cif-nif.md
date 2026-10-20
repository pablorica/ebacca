# Ebacca: unificación del campo CIF/NIF

**Sitio:** ebacca.com (local: ebacca.localhost)
**Fechas de trabajo:** 19–20 de octubre de 2026
**Estado:** análisis cerrado, código del tema actualizado y migración probada en local. Pendiente: aplicarla en producción y quitar Custom User Registration.

> Este documento no incluye NIFs ni emails de clientes. Los archivos de trabajo (`db_nif.txt`, `nif_comparativa*.tsv`) sí los contienen: no deben subirse a ningún repositorio ni compartirse.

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
- **`ebacca_sync_cif_meta()`**: una función de sincronización. Cada vez que se guarda uno de `afreg_additional_1249`, `billing_nif` o `_wc_billing/apg/nif`, copia el mismo valor a los otros dos. **Es esta función, y no los plugins, la que hace que los registros nuevos tengan el NIF en tres metas.**

En `mu-plugins` y `wp-config.php` no hay nada.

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
| `wpcq_usermeta` | `afreg_additional_1293` | Mismo plugin. El campo es el post 1293, **"IAE (pdf)"**: una subida de archivo, no un NIF. Se gestiona aparte |
| `wpcq_usermeta` | `billing_nif` / `shipping_nif` | APG, la clave actual |
| `wpcq_usermeta` | `_wc_billing/apg/nif` / `_wc_shipping/apg/nif` | APG, claves antiguas (legacy) |
| `wpcq_usermeta` | `nifcifvat` | **Ultimate Member**, que ya no está instalado. Son datos huérfanos de unos 12 usuarios antiguos (IDs 550–571) |
| `wpcq_postmeta` | `_billing_nif` (16) / `_shipping_nif` (13) | El NIF que se copia en los pedidos |
| `wpcq_wc_orders_meta` | sin resultados | La tienda no usa HPOS: los pedidos están en `postmeta` |
| `wpcq_options` | `apg_nif_meta_pedido_migrado` | La migración de pedidos de APG ya se ejecutó |
| `wpcq_gf_addon_feed` | feed del formulario 1, campo 7, "DNI / NIF / CIF / VAT" → `billing_nif` | Gravity Forms User Registration escribe en `billing_nif` |
| `pmxi_imports` | mapeo a `nifcifvat` | Importaciones antiguas de WP All Import (época de Ultimate Member) |
| Plantilla de WebToffee Import/Export | columna "NIF / CIF / VAT" → `user_nicename` / `nickname` | Posible exposición del NIF en las URLs de autor. **Pendiente de revisar (privacidad)** |
| Opciones 142109 y 882970 | listas de columnas | Caché de un exportador de usuarios. No es una dependencia |

El resto de resultados era ruido: el changelog de APG en transients, el escaneo de Wordfence, palabras como "uniformes" o "magnific", etc.

### 2.3 Plugins y vías de registro

- `user-registration-plugin-for-woocommerce` 2.2.0: campos `afreg_additional_*` (NIF e IAE). **Se va a eliminar.**
- `wc-apg-nifcifnie-field` 4.17.0: `billing_nif`. **Se mantiene.**
- `gravityforms` 2.8.17 + `gravityformsuserregistration` 5.3.0: **única vía de registro** (página `/registro/`). Escribe en `billing_nif`.
- `capability-manager-enhanced` (PublishPress Capabilities): no tiene relación.
- `woocommerce_enable_myaccount_registration` = `no`: el registro nativo de WooCommerce está desactivado.
- El shortcode `[wc_reg_form_ped]` del tema (una copia del registro de WooCommerce) solo se usaba en la página borrador "Registro old" (ID 1378). **Shortcode eliminado del tema.**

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
- ID 941: es un usuario de prueba con `987654321` en todos los campos.
- Hay 5 NIFs repetidos en varias cuentas (la misma empresa con varios emails). Es normal.
- Hay 33 NIFs con espacios, guiones o minúsculas. Es estético y opcional.

### ID 609 (Promo Bears): conflicto resuelto

- Custom User Registration tenía `NL 852327808B01`; APG tenía `NL858327808B01`.
- Los 9 dígitos centrales de un NIF-IVA holandés tienen que cumplir la comprobación de módulo 11 ("elfproef"). `852327808` la cumple; `858327808` no. Era una errata en el checkout.
- Valor correcto: **`NL852327808B01`**. No había pedidos con el valor erróneo.

---

## 4. Decisión

**Campo único: `billing_nif`.** Los motivos:
- Es la clave estándar de WooCommerce y de APG.
- Gravity Forms ya escribe en ella.
- Es la que se copia a los pedidos (`_billing_nif`) y a las facturas.
- Ya era la mayoritaria.

Resultado de la migración en local (20/10): los 305 usuarios tienen `billing_nif` relleno y no queda ningún conflicto.

---

## 5. Cambios en el tema (`sadoje-setup.php`): hechos

- [x] El relleno del formulario CF7 "Muestrario" ahora lee `billing_nif`:
  ```php
  'your-company-cif'  => get_user_meta( $user_id, 'billing_nif', true ),
  ```
- [x] Eliminado el shortcode `[wc_reg_form_ped]` (`ped_separate_registration_form()`).
- [ ] **`ebacca_sync_cif_meta()` se mantiene mientras Custom User Registration esté activo**: así, si un cliente edita el CIF de afreg en su panel, el cambio llega a `billing_nif`. **Hay que borrarla, con sus dos `add_action`, en el mismo despliegue en que se desactive el plugin.**

> **Orden de despliegue:** la base de datos tiene que migrarse **antes** de subir el tema nuevo, o al menos a la vez. Si no, los clientes que solo tenían `afreg_additional_1249` verían el CIF vacío en el formulario de Muestrario.

---

## 6. Cambios en la base de datos: procedimiento para producción

Todo está en **`migrar_nif.sql`**. Es idempotente: se puede ejecutar varias veces y sobre una base de datos con clientes nuevos sin duplicar ni pisar datos.

Qué hace:

| # | Acción | Afecta a |
|---|---|---|
| 1 | Rellenar `billing_nif` vacío con `afreg_additional_1249` | Usuarios con fila `billing_nif` vacía |
| 2 | Crear `billing_nif` desde `afreg_additional_1249` donde no existe | Usuarios registrados por Custom User Registration |
| 3 | Rellenar o crear `billing_nif` desde `nifcifvat` (después de afreg, para darle prioridad) | Usuarios antiguos de Ultimate Member |
| 4 | Corregir el ID 609 a `NL852327808B01` (solo si sigue con el valor erróneo) | 1 usuario |
| 5 | Mandar a la papelera la página borrador 1378 "Registro old" | 1 página |
| A | Verificación: usuarios con NIF en metas antiguos pero sin `billing_nif` | **Debe devolver 0 filas** |
| B | Verificación: conflictos entre `billing_nif` y los otros metas | **Debe devolver 0 filas** |

No hace (a propósito): borrar metas antiguos ni borrar el usuario 941. Ver la sección 7.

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

**7. Pasar a producción: Ejecutar `migrar_nif.sql` directamente en producción** 


```bash
# Subir el archivo a remoto
cd ~/Dockers/ebacca/wp_data
scp migrar_nif.sql DigitalOcean10DesignRoot:/srv/docker/wordpress2/wp_data/
scp nif_comparativa.sql DigitalOcean10DesignRoot:/srv/docker/wordpress2/wp_data/
```


```bash
# Ejecutar la migracion
➜  ~ ssh DigitalOcean10DesignRoot
cd  /srv/docker/wordpress2/wp_data/
docker compose run --rm -T wpcli db query --skip-plugins --skip-themes --allow-root < nif_comparativa.sql > nif_comparativa_antes.tsv
docker compose run --rm -T wpcli db query --skip-plugins --skip-themes --allow-root < migrar_nif.sql
```

Las dos consultas de verificación del final (A y B) deben devolver vacío. **Si la B devuelve filas**, son clientes nuevos con valores distintos en cada campo: hay que revisarlos a mano, como el 609, antes de seguir.


```bash
docker compose run --rm -T wpcli db query --skip-plugins --skip-themes --allow-root < nif_comparativa.sql > nif_comparativa_despues.tsv
```

Compara los archivos generados:

 - **1. Cuántas filas han cambiado** (en local fueron 95):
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

**Al terminar, borra los TSV y los `.sql` del servidor.** Contienen NIFs y emails de clientes, y si están dentro de la carpeta pública de la web, cualquiera podría descargarlos con la URL:

```bash
rm nif_comparativa_*.tsv nif_comparativa.sql migrar_nif.sql
```


**8. Subir el tema** (`sadoje-setup.php`) después de la migración.

---

## 7. Pendiente

**Antes o junto con la subida a producción:**
- [*] Aplicar `migrar_nif.sql` en producción (sección 6).
- [ ] Subir `sadoje-setup.php` actualizado.

**Para cerrar el tema:**
- [ ] **ID 941**: confirmar que es un usuario de prueba y borrarlo:
  ```bash
  docker compose run --rm wpcli user get 941 --fields=ID,user_login,user_email,user_registered,roles --skip-plugins --skip-themes --allow-root
  docker compose run --rm wpcli user delete 941 --yes --skip-plugins --skip-themes --allow-root
  ```
- [ ] **Privacidad**: comprobar si el mapeo de WebToffee dejó NIFs en `user_nicename` / `nickname`, que aparecen en las URLs de autor:
  ```sql
  SELECT u.ID, u.user_nicename, n.meta_value AS nickname
  FROM wpcq_users u
  JOIN wpcq_usermeta b ON b.user_id=u.ID AND b.meta_key='billing_nif'
  LEFT JOIN wpcq_usermeta n ON n.user_id=u.ID AND n.meta_key='nickname'
  WHERE LOWER(u.user_nicename) = LOWER(REPLACE(REPLACE(b.meta_value,' ',''),'-',''))
     OR LOWER(n.meta_value) = LOWER(b.meta_value);
  ```

**Cuando esté listo el plugin de borrado de archivos IAE:**
- [ ] Desactivar y eliminar Custom User Registration Fields.
- [ ] En el mismo despliegue, borrar `ebacca_sync_cif_meta()` y sus dos `add_action` del tema.
- [ ] Probar un registro por Gravity Forms, la edición del NIF en *Mi cuenta → Direcciones* y una compra, para comprobar que el NIF llega al pedido (`_billing_nif`).

**Más adelante:**
- [ ] Opcional: normalizar el formato (mayúsculas, sin espacios ni guiones).
- [ ] Limpieza final, tras unas semanas sin incidencias y con copia de seguridad previa:
  ```sql
  DELETE FROM wpcq_usermeta
  WHERE meta_key IN ('afreg_additional_1249', 'nifcifvat', '_wc_billing/apg/nif', '_wc_shipping/apg/nif');
  ```

---

## 8. Notas útiles para Docker y WP-CLI

- El comando de búsqueda es `wp db search`; con Docker: `docker compose run --rm wpcli db search ...`.
- Consultas cortas: `docker compose run --rm wpcli db query "SQL;" --skip-plugins --skip-themes --allow-root`.
- Consultas desde archivo: añadir `-T` para poder redirigir la entrada: `docker compose run --rm -T wpcli db query ... < archivo.sql > salida.tsv`.
- La salida de `db query` sale separada por tabuladores y con cabecera; se abre directamente en Excel o LibreOffice.
- Prefijo de tablas de este sitio: `wpcq_`, no `wp_`.
