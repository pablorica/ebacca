
# Change Log
All notable changes to this project will be documented in this file.
 
The format is based on [Keep a Changelog](http://keepachangelog.com/)
and this project adheres to [Semantic Versioning](http://semver.org/).


---

## [1.0.12] – 2026-10-30

### Fixed
- Customer country and province from the Gravity Forms registration are now saved as WooCommerce codes (`ES`, `SG`) instead of names ("España", "Segovia"). Previously the country showed empty in the customer profile and the checkout replaced the province with a different one, so first orders could have a wrong billing address.

### Added: new plugin `Ebacca – Address codes`
- `ebacca-address-codes` plugin: on user activation (`gform_user_registered`), converts `billing_country` and `billing_state` to WooCommerce codes. Matches by code, name (case-, accent- and punctuation-insensitive) and aliases for old or bilingual Spanish province names; for Spain, falls back to the postcode prefix.
- `README.md` for the plugin: background, how it works, test commands and deployment steps.
- One-off WP-CLI script `direcciones_migrar.php` to normalize country/state for existing customers (billing and shipping). Dry run by default; `apply` writes the changes.

### Changed
- Existing customers' `billing_*` / `shipping_*` country and state values converted to WooCommerce codes (826 users scanned; 9 unresolved cases fixed manually, see plugin README).

## [1.0.11] – 2026-10-21

### Update

 - **PHP Vulnerabilities - October 2026** CVE-2026-109618 and CVE-2026-109619
     - Pin WordPress PHP 8.3 and document CVE patch deployment
  

## [1.0.10] – 2026-10-21

### Removed
- `inc/sadoje-setup.php`: desactivada `ebacca_sync_cif_meta()`. Tras desinstalar Custom User Registration (Addify), `billing_nif` es el único campo de CIF/NIF y ya no hace falta sincronizarlo con `afreg_additional_1249` ni con `_wc_billing/apg/nif`.

## [1.0.9] – 2026-10-21

### Added
- `ebacca-iae-cleanup` plugin (v1.0.0): deletes the IAE file uploaded in the Gravity Forms registration form (form 1, field 10) as soon as the user is activated, and adds a note to the entry. Requires Gravity Forms and the User Registration add-on.
- Local-only filter in `ebacca-iae-cleanup` that processes Gravity Forms feeds synchronously when `WP_ENVIRONMENT_TYPE` is `local` (Docker loopback requests fail inside the container).
- One-off WP-CLI maintenance scripts used to purge stored IAE documents:
  - `iae_limpieza.php`: clears the IAE field from Gravity Forms entries.
  - `iae_huerfanos.php`: deletes files under `uploads/gravity_forms/1-*/` no longer referenced by any entry.

### Changed
- Customer CIF/NIF is now read from `billing_nif` across the theme (account panel and Muestrario form).
- `WP_ENVIRONMENT_TYPE` now defaults to `production`; local is set explicitly via `APP_ENV=local`.
- Docker: `wpcli` service runs as UID 33 (`www-data` in the Debian WordPress image) and mounts `uploads.ini`.

### Removed
- Custom User Registration Fields for WooCommerce (Addify, `user-registration-plugin-for-woocommerce`).
- All stored IAE documents from Gravity Forms (174), Addify (96) and Ultimate Member (17), plus their user meta (`afreg_additional_1293`, `iae`, `iae_metadata`).

### Security
- Customer tax documents (IAE) are no longer kept on the server after user activation.

## [1.0.8] - 2026-10-20

## Unificación del CIF/NIF: Cambios en la plantilla

### Changed
- `inc/sadoje-setup.php`: el formulario CF7 "Muestrario" (ID 1869) rellena el campo `your-company-cif` con `billing_nif` en lugar de `afreg_additional_1249` (Custom User Registration, en proceso de eliminación).

### Removed
- `inc/sadoje-setup.php`: eliminado el shortcode `[wc_reg_form_ped]` (`ped_separate_registration_form()`). Era una copia del formulario de registro de WooCommerce y ya no se usaba: el registro se hace solo por Gravity Forms (`/registro/`) y el registro nativo de WooCommerce está desactivado.

### Notes
- Requiere haber aplicado antes `wp_data/migrar_nif.sql`. Si no, los clientes que solo tenían `afreg_additional_1249` verían el CIF vacío en el formulario de Muestrario.
- `ebacca_sync_cif_meta()` se mantiene mientras Custom User Registration esté activo. Hay que eliminarla en el mismo despliegue en que se desactive el plugin.


## [1.0.7] - 2026-10-20

## Unificación del CIF/NIF: Base de datos

### Changed
- Unificado el CIF/NIF de los clientes en el meta `billing_nif` (APG), que pasa a ser el único campo de referencia.
  - Copiado `afreg_additional_1249` (Custom User Registration) a `billing_nif` en los usuarios que lo tenían vacío o no lo tenían.
  - Copiado `nifcifvat` (Ultimate Member, plugin ya desinstalado) a `billing_nif` en los usuarios antiguos que solo tenían ese meta.
  - Prioridad en caso de duplicado: `billing_nif` existente > `afreg_additional_1249` > `nifcifvat`.

### Fixed
- Corregida una errata en el NIF-IVA del usuario 609 (dígito cambiado en el checkout; validado con el dígito de control holandés). No había pedidos afectados.

### Removed
- Página borrador 1378 "Registro old" enviada a la papelera (usaba el shortcode `[wc_reg_form_ped]`, eliminado del tema).

### Notes
- Script: `wp_data/migrar_nif.sql`. Es idempotente y termina con dos consultas de verificación, que deben devolver 0 filas.
- No se han borrado los metas antiguos (`afreg_additional_1249`, `nifcifvat`, `_wc_billing/apg/nif`, `_wc_shipping/apg/nif`). Se mantienen como respaldo y se eliminarán tras un periodo de prueba.
- Los pedidos no se modifican: conservan el `_billing_nif` que tenían en el momento de la compra.


## [1.0.6] - 2026-10-16

### Fixed
- **[WooCommerce floating cart – Incorrect price display](https://app.asana.com/1/355454733208534/project/1208748862540169/task/1219576873156574)** 
Fixed an issue where products with quantity-based discounts displayed two prices in the Cartify floating cart: the minimum available price and the actual price for the selected quantity.
  - Added a custom `woocommerce_cart_item_price` filter to display only the actual unit price applied to the cart item.
  - Restricted the override to the floating cart using `doing_action( 'agni_ajax_sidecart_contents' )`, leaving other WooCommerce price displays unaffected.
  - Preserved WooCommerce's price formatting and tax display settings.
  - Implemented the fix in the Sadoje child theme without modifying Cartify's parent theme.

## [1.0.5] - 2026-10-16

### Added
- Added `deploy.py` to automate deployment of the Sadoje child theme to the production server via SSH/SCP.
- Added automatic SCSS compilation before deployment using `npm run build`.
- Added automatic backup of the existing production theme before uploading changes.
- Added automatic file ownership and permission updates after deployment.
- Added Git validation to prevent deployment when there are uncommitted changes, including a second check after compiling SCSS.
- Added support for `--dry-run`, `--skip-build` and `--theme-path` options.
- Added `DEPLOYMENT.md` with deployment instructions, requirements, available commands and recovery procedures.

### Notes
- Deployments only affect the Sadoje child theme, leaving the rest of the WordPress installation untouched.
- Production does not require a Git repository; all Git checks are performed locally.

## [1.0.4] - 2026-10-15

### Updated

- [Visibilidad del formulario de registro](https://app.asana.com/1/355454733208534/project/1208748862540169/task/1217150155946123)

## [1.0.3] - 2026-10-15

### Added
- Added new translatable strings to the WooCommerce login form:
  - "Don't have an account yet?"
  - "Register here."

### Updated
- Updated the `sadoje.pot` translation template to include the latest strings.
- Updated the Spanish translation (`sadoje-es_ES.po`).

### Documentation
- Added `TRANSLATIONS.md` documenting how to manage translations using Loco Translate, including template synchronisation, translation updates and the correct process for adding new strings.



## [1.0.2] - 2026-10-09

### Updated

 - [Formulario de Muestrario](https://app.asana.com/1/355454733208534/project/1208748862540169/task/1215527966693105)
  - Muestrario form (Contact Form 7, ID 1869): fields are now prefilled with the
    logged-in customer's WooCommerce data (name, email, phone, company, CIF,
    billing and shipping address). Logged-out visitors see the empty form as before.
  - CIF sync (`ebacca_sync_cif_meta`): when any of the user metas
    `afreg_additional_1249`, `billing_nif` or `_wc_billing/apg/nif` changes, the
    new value is copied to the other two. Empty values are not propagated.

### Notes
- The CIF in the Muestrario form is read from `afreg_additional_1249` (the value
  customers see and edit in their account).
- The CIF is stored by two plugins (Custom User Registration Fields for
  WooCommerce and WC - APG NIF/CIF/NIE Field) in separate metas. The sync is a
  temporary workaround until the fields are unified; see `ebacca-cif-cleanup.md`.
- The sync only applies to future changes. Existing customers with mismatched
  CIF values are not corrected by this update.
- Shipping CIF metas (`shipping_nif`, `_wc_shipping/apg/nif`) are not synced.
- Existing orders are not modified.




## [1.0.1] - 2026-10-08

### Updated

 - Caddyfile to get remote uploads

## [1.0.0] - 2026-10-08

### Go Live

## [0.1.9] - 2026-05-18

### Fixed

- `Error establishing a database connection` on production server. This was caused by a MySQL issue that was resolved by the hosting provider. For more details, see the incident report: [WordPress / MySQL Incident Report](https://github.com/pablorica/ebacca/blob/main/mysql_issue.md)

## [0.1.8] - 2026-05-18

### Added

- Example Files


## [0.1.7] - 2026-05-05

### Fix

[Cartify Product Page Loop Bug](https://github.com/pablorica/ebacca/blob/main/Cartify_YWDPDGallery.md)



## [0.1.6] - 2026-05-05

### Update

- [Cantidad mínima por variación (tamaño)](https://app.asana.com/1/355454733208534/project/1208748862540169/task/1214507643178912)

## [0.1.5] - 2026-05-04

### Fix

[Cartify + YWDPD Gallery Loop Bug](https://github.com/pablorica/ebacca/blob/main/Cartify_YWDPDGallery.md)



## [0.1.4] - 2026-05-04

### Updated

 - Remove Plugins: Code Snippets
 - Added video to product page via Plugin: Really Simple Featured Video
 - Removed plugin: WooCommerce Min and Max Quantities


## [0.1.3] - 2026-05-04

### Updated

 - Remove Plugins: Code Snippets

## [0.1.2] - 2026-04-28

### Added

 - Compiled files


### Updated

 - Mostrar Stock al seleccionar producto

## [0.1.1] - 2026-04-13

### Updated

 - Nuevo azul: #6ac6da 

 - [Imagenes y video en las fichas de producto](https://app.asana.com/1/355454733208534/project/1208748862540169/task/1213551796612956)


## [0.1.0] - 2026-04-01

### Added

 - [Imagenes y video en las fichas de producto](https://app.asana.com/1/355454733208534/project/1208748862540169/task/1213551796612956)
    - Product Documents plugin

## [0.0.9] - 2026-03-18

### Fix

 - Fatal error on related products: New hook 'sdjthm_child_fix_related_products_args' to override the related products args to ensure that the number of products and columns are at least 1, preventing potential issues with zero or negative values. This is being used in parent template: themes/cartify/inc/product-layout/blocks/related.php l.36

### Updated

 - [Megamenus](https://app.asana.com/1/355454733208534/project/1208748862540169/task/1213442183474771) - Replaced 'woocommerce_thumbnail' by 'woocommerce_single' image sizes in category thumbnail. This is used on block  "Agni Product Cateogries", which is used in megamenus.



## [0.0.8] - 2026-03-17 

### Updated

 - [Megamenus](https://app.asana.com/1/355454733208534/project/1208748862540169/task/1213442183474771)



## [0.0.7] - 2026-03-16 

### Updated

 - [Nuevas secciones de la home](https://app.asana.com/1/355454733208534/project/1208748862540169/task/1213414369319672)


## [0.0.6] - 2026-02-26 

### Updated

 - [Carrusel de vídeos](https://app.asana.com/1/355454733208534/project/1208748862540169/task/1213442183474768)

## [0.0.5] - 2026-02-25

### Updated

 - [Traducción del ingles](https://app.asana.com/1/355454733208534/project/1208748862540169/task/1213442183474762) Se usa el plugin [Loco Translate](https://es.wordpress.org/plugins/loco-translate/) para traducir el tema al español. 
    - Se ha traducido el 2% del tema al español.

## [0.0.4] - 2023-10-21

### Added

- Footer


## [0.0.3] - 2023-10-21

### Updated

- PATHS AND URLS in .md files

## [0.0.2] - 2023-10-20

### Added

- wp-config.php to Wordpress root and WP-CLI

## [0.0.1] - 2023-10-19

### Added

- Adding DOCKER
