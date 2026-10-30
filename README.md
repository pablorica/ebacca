# Codigo Wordpress Site for eBacca
Infrastructure as code (Docker & Wordpress) project for eBacca

[![version](https://img.shields.io/badge/version-1.0.12-green.svg)](https://semver.org)




## Staging Server

https://staging.ebacca.com/


## Production Server

https://ebacca.com/

---

## Installation

### Docker Installation

[DOCKER.md](docs/DOCKER.md)


### Template compilation

```bash
cd ~/Dockers/ebacca/wp_data/wp-content/themes/sadoje
npm run build            
## OR 
npm run watch
```


---

## Cartify Theme Overrides

The website uses the **Sadoje child theme**, based on the Cartify parent theme.

Some Cartify functions have been overridden to accommodate project-specific requirements without modifying the parent theme directly.

### Custom Override File

**File:** `sadoje-override-cartify.php`

This file contains custom implementations of selected Cartify functions.

It must be loaded from the child theme's `functions.php` **before the parent theme initialises its functions**.

Cartify supports this approach for certain functions by checking `function_exists()` before defining them.

### Header Login Panel — Custom Registration URL

**Overridden function:** `cartify_header_myaccount_login_form()`

**Original location:**

`wp-content/themes/cartify/inc/header/header-builder-block-processor.php`

**Purpose:**

The website uses a custom registration form built with **Gravity Forms**, rather than WooCommerce's default registration form.

- **Registration page:** `/registro/`
- **Registration system:** Gravity Forms
- **Login and account management:** WooCommerce

The original Cartify login panel directs the Register button to the WooCommerce My Account page.

The Sadoje override changes this link to:

```php
home_url( '/registro/' )
```

All other functionality from the original Cartify login panel has been preserved, including the WooCommerce login form, social login options and existing HTML structure.

### Maintenance Notes

- Never modify the Cartify parent theme directly.
- The override file must be loaded before the parent theme defines the corresponding functions.
- Only override functions that Cartify allows to be redefined, typically through `function_exists()` checks.
- After updating Cartify, compare the overridden functions with their latest parent theme implementations to identify any changes that may need to be incorporated.
- If the registration page slug changes, update the URL in `sadoje-override-cartify.php`.
- Keep customisations as small as possible to reduce maintenance requirements.

---

## Forms

### Gravity Forms

#### User Registration

The website uses a **custom registration form built with Gravity Forms**, rather than the default WooCommerce registration form.

- **Registration page:** `/registro/`
- **Registration system:** Gravity Forms
- **Login and account management:** WooCommerce My Account

The registration link in the Cartify theme's header login panel has been customised to point to the Gravity Forms registration page:

```php
home_url( '/registro/' )
```

**Important:** When modifying the registration functionality or updating the theme, ensure that the Register button continues to link to `/registro/` rather than the default WooCommerce My Account page.

The Gravity Forms registration form should also be checked when making changes to user registration fields or account creation workflows.

---

## Translations

 - [TRANSLATIONS.md](docs/TRANSLATIONS.md)

---

## Deployment

 - [DEPLOYMENT.md](docs/DEPLOYMENT.md)


The guide covers:

- Requirements: Python, npm, SSH and server permissions.
- Deployment process: SCSS compilation, packaging, SCP upload, backups and permissions.
- Commands: Normal deployment, dry run, skip build and custom theme paths.
- Excluded files: Development dependencies and configuration files.
- Backups and recovery: Where backups are stored and how to restore one.
- Important precautions: Production translations, existing remote files and cache management.

### Quick reference

| Command                          | Purpose                         |
| -------------------------------- | ------------------------------- |
| `python3 deploy.py --dry-run`    | Preview files without uploading |
| `python3 deploy.py`              | Build and deploy                |
| `python3 deploy.py --skip-build` | Deploy without compiling SCSS   |


The script does not delete obsolete files on production. It only overwrites matching files. This is safer for a simple deployment workflow, but worth remembering when removing PHP templates or other theme files.

---

## Required Plugins

*List here the required plugins*

**Example**

* [Advanced Custom Fields](https://www.advancedcustomfields.com/pro/)
* [All-in-One WP Migration and Backup](https://wordpress.org/plugins/all-in-one-wp-migration/)


## Bugs & Fixes

* [PHP Vulnerabilities - October 2026](docs/PHP_SECURITY_UPDATE.md)

* [Unificación del CIF/NIF](docs/unificacion-cif-nif.md)

* [Eliminación de documentos IAE de clientes](docs/iae-proceso.md)

* [WordPress / MySQL Incident Report](docs/mysql_issue.md)

* [Cartify + YWDPD Gallery Loop Bug](docs/Cartify_YWDPDGallery.md)


## Acknowledgements

* [TM studio](http://tm-studio.co.uk/)


## Copyright and License

Copyright 2025 Mulroy Wordpress Theme released under the [MIT](https://github.com/pablorica/sparemytime/blob/main/LICENSE) license.

## Versioning

We use [SemVer](https://semver.org/) for versioning. For the versions available, [list of tags can be found in this page](https://github.com/pablorica/ebacca/tags).

### Changelog

[CHANGELOG.md](https://github.com/pablorica/ebacca/blob/main/CHANGELOG.md)
