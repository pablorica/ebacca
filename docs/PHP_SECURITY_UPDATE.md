# Ebacca — PHP security update (Docker)

**Date:** 21 October 2026  
**Environment:** DigitalOcean Droplet, Docker Compose, WordPress/WooCommerce  
**Security advisories:** CVE-2026-109618 and CVE-2026-109619

## Purpose

Update the WordPress PHP runtime from **8.3.28** to **8.3.36** (or a newer patched 8.3 release), without changing PHP branches or rebuilding the application. PHP 8.3.36 is the first patched upstream 8.3 version identified in the security runbook.

The image `wordpress:php8.3-apache` has already been downloaded and independently tested:

```bash
docker pull wordpress:php8.3-apache
docker run --rm wordpress:php8.3-apache php -v
# PHP 8.3.36 (cli) (built: Oct 21 2026 15:57:18)
```

This verifies the **downloaded image**, not yet the running Ebacca container.

## Compose configuration changes

In `docker-compose.yml`, change the WordPress image from a floating `latest` tag to the PHP 8.3 Apache branch:

```diff
 services:
   wordpress:
-    image: wordpress:latest
+    image: wordpress:php8.3-apache
```

Also pin WP-CLI to the PHP 8.3 branch, but **verify its patch version separately before using or deploying it**:

```diff
   wpcli:
-    image: wordpress:cli
+    image: wordpress:cli-php8.3
```

Do not change the database image, ports, environment variables, bind mounts or named volumes as part of this patch. In particular, keep `./wp_data:/var/www/html` and `db_data:/var/lib/mysql` unchanged.

> These tags pin the PHP **minor branch**, not an immutable patch release. Always pull and verify the image version before deploying. For fully reproducible deployments, pin a tested image digest and deliberately update it later.

## Deployment procedure

Run from the directory containing `docker-compose.yml`.


### 1. Check configuration and existing runtime

```bash
docker compose config --quiet
docker compose ps
docker compose exec wordpress php -v
```

Record the current running image ID and digest for rollback:

```bash
docker inspect "$(docker compose ps -q wordpress)" --format 'Running image ID: {{.Image}}'
docker image inspect "$(docker inspect -f '{{.Image}}' "$(docker compose ps -q wordpress)")" --format '{{json .RepoDigests}}'
```

### 2. Back up before modifying production

Confirm a recent, restorable backup of:

- MySQL database (including WooCommerce orders and customers).
- `wp_data` (themes, plugins, uploads and WordPress files).
- `docker-compose.yml`, `.env`, `uploads.ini` and relevant deployment configuration.

Consider a DigitalOcean Droplet snapshot as an additional recovery measure. A snapshot is not a substitute for a tested database backup.


### 3. Pull and verify the WordPress image

```bash
docker compose pull wordpress
docker run --rm wordpress:php8.3-apache php -v
```

Proceed only if the reported PHP version is **8.3.36 or later within PHP 8.3**.

### 4. Recreate only WordPress

```bash
docker compose up -d --no-deps wordpress
```

This should recreate WordPress with the new image without deliberately recreating MySQL. Expect a brief interruption to active requests. Do **not** use `docker compose down -v` (it can remove named volumes, including database data).

### 5. Verify the running container

```bash
docker compose exec wordpress php -v
docker compose ps
docker compose logs --tail=100 wordpress
```

Expected PHP version: **8.3.36** (or a later patched 8.3 release). The Apache-based WordPress image uses the same PHP installation for CLI and Apache, but application smoke tests are still required.

### 6. Test Ebacca

- Homepage, catalogue, product pages and WordPress admin.
- Customer login and `/registro/` registration.
- Gravity Forms, including Muestrario and billing workflows.
- File and media uploads.
- WooCommerce cart, checkout and safe test order.
- Dynamic pricing, minimum quantities and discounts.
- Any scheduled jobs or integrations used by the site.
- PHP, Apache and WordPress logs for new errors.

## WP-CLI: separate PHP runtime

The `wpcli` service uses a separate image and currently overrides the entrypoint with `wp`. Check the image directly using `--entrypoint php`:

```bash
docker compose pull wpcli
docker run --rm --entrypoint php wordpress:cli-php8.3 -v
```

Do not assume its PHP version matches the WordPress Apache image. If it is not yet patched, defer the WP-CLI image deployment and assess any existing WP-CLI jobs separately. Once verified, test a harmless WP-CLI command:

```bash
docker compose run --rm wpcli --info
```

Because the service sets `entrypoint: ["wp"]`, do **not** use `docker compose run wpcli php -v` to check PHP; that would pass `php -v` to WP-CLI rather than invoking the PHP binary.




## Complete sequence


Once the `.yaml` file is updated and there is a backup of the database:

1\. Pull both images:

```bash
docker compose pull wordpress wpcli
```

2\. Check the PHP version in the WP-CLI image:

```bash
docker compose run --rm --no-deps --entrypoint php wpcli -v
```

Make sure it reports PHP 8.3.36 or later.

3\. Recreate only WordPress:

After confirming your backups:

```bash
docker compose up -d --no-deps wordpress
```

Compose will detect the image change and recreate the container. You don't actually need `--force-recreate` in this case.

4\. Verify WordPress:

```bash
docker compose exec wordpress php -v
docker compose logs --tail=100 wordpress
```

5\. Verify WP-CLI:

```bash
docker compose run --rm wpcli --info
```

This creates a temporary WP-CLI container using the updated image.

### One final consideration

Because Ebacca uses a bind mount:

```bash
volumes:
  - ./wp_data:/var/www/html
```

Your WordPress files and plugins won't be deleted when recreating the container.

But your database is especially important: take a backup first, since this is a live WooCommerce shop.

Once PHP 8.3.36 is confirmed in the running WordPress container and you've tested the main WooCommerce functionality, the security update is complete for that container.




## Temporary mitigation if a patched image is unavailable

The security runbook describes a **partial** mitigation for CVE-2026-109619. Add this to the existing bind-mounted `uploads.ini`:

```ini
session.upload_progress.enabled = Off
```

Recreate the WordPress container and verify:

```bash
docker compose up -d --no-deps --force-recreate wordpress
docker compose exec wordpress php -i | grep session.upload_progress.enabled
# Expected: Off => Off
```

This does **not** replace the patched PHP upgrade and does not fully address both vulnerabilities. For a stronger check, verify the effective setting through the web SAPI in a private, access-controlled environment and remove any temporary diagnostic file immediately.

## Rollback

If a regression occurs, inspect logs first. Restore the previously recorded known-working image ID/digest through a temporary image reference or revert the Compose image change **only if the old image is still available and verified**. Recreate only WordPress. Avoid restoring the database unless required; new orders may have been placed since the backup.

**Security warning:** rolling back to PHP 8.3.28 reintroduces the unpatched runtime. If rollback is unavoidable, apply the temporary mitigation and restrict exposure while resolving the issue. Do not leave the old image in production as a permanent solution.

## Future updates

`wordpress:php8.3-apache` and `wordpress:cli-php8.3` do not update automatically just because the tags point to newer builds. Repeat the pull → verify → back up → recreate → test procedure for future PHP patch releases. Plan a separate, tested PHP minor-version upgrade before PHP 8.3 reaches end of security support.

## References

- [PHP releases](https://www.php.net/releases/)
- [Official WordPress Docker image](https://hub.docker.com/_/wordpress)
- [CVE-2026-109618 (NVD)](https://nvd.nist.gov/vuln/detail/CVE-2026-109618)
- [CVE-2026-109619 (NVD)](https://nvd.nist.gov/vuln/detail/CVE-2026-109619)
- `PHP-CVE-2026-109618-109619-Runbook.md` (security runbook shared for this update)
