#!/usr/bin/env python3
"""Build and deploy the Sadoje WordPress theme via SSH/SCP."""
import argparse
import datetime as dt
import os
from pathlib import Path
import subprocess
import sys
import tarfile
import tempfile

HOST = "DigitalOcean10DesignRoot"
REMOTE = "/srv/docker/wordpress2/wp_data/wp-content/themes/sadoje"
EXCLUDED_DIRS = {"node_modules", ".git", ".idea", ".vscode", "__pycache__", ".sass-cache"}
EXCLUDED_FILES = {".DS_Store", ".env", "deploy.py", "package-lock.json", "package.json", ".gitignore"}
EXCLUDED_SUFFIXES = {".pyc", ".log", ".pot~"}


def run(args, **kwargs):
    print("+", " ".join(map(str, args)), flush=True)
    subprocess.run(args, check=True, **kwargs)


def include(path: Path, root: Path) -> bool:
    parts = path.relative_to(root).parts
    return not (any(p in EXCLUDED_DIRS for p in parts[:-1])
                or path.name in EXCLUDED_FILES
                or path.suffix in EXCLUDED_SUFFIXES)


def check_git_clean(project_root: Path, stage: str) -> None:
    """Refuse deployment if the local Git working tree has pending changes."""
    try:
        repository = subprocess.run(
            ["git", "rev-parse", "--show-toplevel"],
            cwd=project_root, capture_output=True, text=True, check=True,
        ).stdout.strip()
        status = subprocess.run(
            ["git", "status", "--porcelain=v1", "--untracked-files=all"],
            cwd=project_root, capture_output=True, text=True, check=True,
        ).stdout
    except (FileNotFoundError, subprocess.CalledProcessError):
        sys.exit("Deployment cancelled: Git is unavailable or the project is not in a Git repository.")
    if status.strip():
        sys.exit(
            f"Deployment cancelled ({stage}): uncommitted changes in {repository}:\n"
            f"{status}\nCommit or otherwise resolve these changes before deploying."
        )
    print(f"Git working tree clean ({stage}).", flush=True)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--dry-run", action="store_true", help="Build and list files without uploading")
    parser.add_argument("--skip-build", action="store_true", help="Skip npm build")
    parser.add_argument("--theme-path", default="wp_data/wp-content/themes/sadoje",
                        help="Theme directory relative to deploy.py (default: wp_data/wp-content/themes/sadoje)")
    args = parser.parse_args()
    project_root = Path(__file__).resolve().parent
    root = (project_root / args.theme_path).resolve()
    if not root.is_relative_to(project_root):
        sys.exit("Theme path must be inside the Docker project directory.")
    if not (root / "style.css").is_file() or not (root / "package.json").is_file():
        sys.exit(f"Theme not found at {root}. Use --theme-path to specify its location.")
    check_git_clean(project_root, "before build")
    if not args.skip_build:
        run(["npm", "run", "build"], cwd=root)
        check_git_clean(project_root, "after build")
    stamp = dt.datetime.now(dt.timezone.utc).strftime("%Y%m%dT%H%M%SZ")
    with tempfile.TemporaryDirectory() as temp:
        archive = Path(temp) / f"sadoje-{stamp}.tar.gz"
        files = sorted(p for p in root.rglob("*") if p.is_file() and include(p, root))
        with tarfile.open(archive, "w:gz") as tar:
            for path in files:
                tar.add(path, arcname=str(path.relative_to(root)), recursive=False)
        print(f"Prepared {len(files)} files ({archive.stat().st_size:,} bytes)")
        if args.dry_run:
            for path in files:
                print(path.relative_to(root))
            return
        remote_archive = f"/tmp/sadoje-{stamp}.tar.gz"
        run(["scp", str(archive), f"{HOST}:{remote_archive}"])
        # Remote command is constant except for a UTC timestamp we generated locally.
        script = f'''set -eu
THEME='{REMOTE}'
ARCHIVE='{remote_archive}'
BACKUP="/tmp/sadoje-backup-{stamp}.tar.gz"
trap 'rm -f "$ARCHIVE"' EXIT
[ -d "$THEME" ] || {{ echo "Theme directory missing" >&2; exit 1; }}
tar -czf "$BACKUP" -C "$(dirname "$THEME")" "$(basename "$THEME")"
echo "Backup: $BACKUP"
tar -xzf "$ARCHIVE" -C "$THEME" --no-same-owner --no-same-permissions
chown -R www-data:www-data "$THEME"
find "$THEME" -type d -exec chmod 755 {{}} +
find "$THEME" -type f -exec chmod 644 {{}} +
echo "Deployment complete. Backup: $BACKUP"
'''
        run(["ssh", HOST, "sh", "-s"], input=script, text=True)


if __name__ == "__main__":
    try:
        main()
    except subprocess.CalledProcessError as exc:
        sys.exit(f"Deployment failed (exit code {exc.returncode}).")
