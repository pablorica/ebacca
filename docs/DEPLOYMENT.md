# Sadoje theme deployment

This project uses `deploy.py` to deploy the **Sadoje WordPress child theme** to the production server. There is no Git-based deployment on the server: the script builds the theme locally, packages its files, uploads the package via SCP and installs it over SSH.

## Locations

- **Script:** `deploy.py` in the root of the local Docker project.
- **Default local theme:** `wp_data/wp-content/themes/sadoje/` (relative to the script).
- **SSH host alias:** `DigitalOcean10DesignRoot` (configured in the local SSH configuration).
- **Production theme:** `/srv/docker/wordpress2/wp_data/wp-content/themes/sadoje/`.

The local theme directory must contain both `style.css` and `package.json`; the script checks for these before continuing.

## Requirements

- Python 3.9 or later.
- Git installed locally, with a clean working tree (including no untracked files) before deployment.
- Working SSH and SCP access through the `DigitalOcean10DesignRoot` alias. Check with `ssh DigitalOcean10DesignRoot`.
- Node.js, npm and the theme's npm dependencies installed locally for the default build step. From the theme directory, run `npm install` if dependencies are missing.
- Remote SSH account permissions to create a backup, write to the theme directory and run `chown`/`chmod` (the current script does not use `sudo`).

## Usage

Run these commands from the local Docker project root (or use the full path to `deploy.py`).

### Preview a deployment

```bash
python3 deploy.py --dry-run
```

Checks Git status, compiles SCSS, checks Git again, prepares the deployment archive and prints the list of files that would be uploaded. **Nothing is uploaded or changed on the remote server.** The local compiled CSS and source map may still be updated.

### Deploy to production

```bash
python3 deploy.py
```

Builds the theme, uploads it and deploys it to the production theme directory.

### Deploy without rebuilding SCSS

```bash
python3 deploy.py --skip-build
```

Useful when only PHP templates, translations or other non-SCSS files have changed, or when CSS has already been compiled.

### Use a different local theme path

```bash
python3 deploy.py --theme-path wordpress/wp-content/themes/sadoje
```

`--theme-path` is relative to the directory containing `deploy.py` and must remain inside the Docker project. It changes **only the local source path**, not the production destination. Options can be combined, for example:

```bash
python3 deploy.py --theme-path wordpress/wp-content/themes/sadoje --dry-run
```

## What happens during deployment

1. **Validate the theme path.** Check that the local theme has `style.css` and `package.json`.
2. **Check local Git status.** Abort if there are staged, modified or untracked files anywhere in the repository. The production server does not need Git.
3. **Compile SCSS** unless `--skip-build` is used. The command is `npm run build`, which runs Sass from `assets/scss/style.scss` to `assets/css/style.css`, with compressed output and a source map.
4. **Check Git status again** after compiling SCSS (unless `--skip-build` was selected). If generated CSS or maps change, commit them before deploying.
5. **Create a temporary `.tar.gz` archive** of the eligible local theme files. The archive is created on the local machine and removed automatically after the command finishes.
6. **Upload the archive via SCP** to `/tmp/sadoje-<UTC timestamp>.tar.gz` on the server.
7. **Check the production theme directory** exists, then create a backup of the current production theme at `/tmp/sadoje-backup-<UTC timestamp>.tar.gz`.
8. **Extract the uploaded archive** into the existing production theme directory, overwriting files with matching paths.
9. **Apply theme permissions:**

   ```bash
   chown -R www-data:www-data /srv/docker/wordpress2/wp_data/wp-content/themes/sadoje
   find /srv/docker/wordpress2/wp_data/wp-content/themes/sadoje -type d -exec chmod 755 {} +
   find /srv/docker/wordpress2/wp_data/wp-content/themes/sadoje -type f -exec chmod 644 {} +
   ```

10. **Clean up the uploaded archive** from `/tmp` on the remote server. The remote backup is retained, and its path is printed in the output.

The script stops if a subprocess fails; it does **not** automatically restore a backup after a failed deployment.

## Files excluded from upload

| Directories | Files / extensions |
| --- | --- |
| `node_modules`, `.git`, `.idea`, `.vscode`, `__pycache__`, `.sass-cache` | `.DS_Store`, `.env`, `deploy.py`, `package.json`, `package-lock.json`, `.gitignore`, `*.pyc`, `*.log` |

All other regular files inside the theme directory are eligible for upload, including PHP templates, compiled CSS, images and translation files.

**Important:** This is an overlay deployment, **not a sync**. Files that exist on production but have been deleted locally will **not** be deleted from the server. Also, production-only edits to uploaded files, including translations, can be overwritten.

## Backups and recovery

Each successful remote backup step saves a timestamped copy of the existing production theme under `/tmp`, for example:

```text
/tmp/sadoje-backup-20261016T082500Z.tar.gz
```

To restore a specific backup, first confirm the correct backup filename and contents. Then, on the server, you can extract it into the themes parent directory and reapply theme permissions:

```bash
ssh DigitalOcean10DesignRoot
cd /srv/docker/wordpress2/wp_data/wp-content/themes
# Replace with the actual backup path printed by the deployment script:
tar -xzf /tmp/sadoje-backup-YYYYMMDDTHHMMSSZ.tar.gz -C .
chown -R www-data:www-data sadoje
find sadoje -type d -exec chmod 755 {} +
find sadoje -type f -exec chmod 644 {} +
```

This extraction also overlays files: it does not remove files introduced after the backup. `/tmp` backups are not durable storage and may be removed by system cleanup or a reboot. Copy important backups to persistent storage.

## Notes and precautions

- **Production deployment:** `python3 deploy.py` modifies the live theme immediately. Review changes and run `--dry-run` first.
- **Permissions scope:** Only the Sadoje theme directory is changed, not all of `/srv/docker/wordpress2`.
- **Translations:** `.po` and `.mo` files are included unless otherwise excluded. Check for changes made directly through Loco Translate on production before deploying local translations.
- **No automatic rollback or file deletion:** If a deployment fails, inspect the output and restore the appropriate backup manually if needed.
- **No service restart:** The script does not restart Docker containers or clear WordPress/server caches.

## Git pre-deployment safeguard

The script checks `git status --porcelain=v1 --untracked-files=all` from the local Docker project. It refuses to deploy if any file in the repository is modified, staged, or untracked. This check also applies to `--dry-run`. It does not check whether commits have been pushed to a remote branch.

If the SCSS build changes generated CSS or source maps, the second check stops deployment. Commit the generated files and rerun the script. If `deploy.py` itself is new, commit it first.
