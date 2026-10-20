# WordPress / MySQL Incident Report

## Summary

On May 18th 2026, the staging WordPress environment began returning:

```text
Error establishing a database connection
```

Although the error initially appeared to be caused by incorrect database credentials or Docker networking issues, investigation confirmed that:

* MySQL connectivity was functional
* Docker networking was healthy
* WordPress environment variables were correct
* The actual issue was corruption of the `wpcq_options` MySQL table

The corrupted table caused WordPress bootstrap queries to fail, which surfaced as a generic database connection error.

---

# Environment

## Stack

* Docker Compose
* WordPress (`wordpress:latest`)
* MySQL (`mysql:8.0`)
* phpMyAdmin
* WooCommerce
* Jetpack

## Relevant Containers

| Service    | Container        |
| ---------- | ---------------- |
| WordPress  | `wp_app2`        |
| MySQL      | `wp_db2`         |
| phpMyAdmin | `wp_phpmyadmin2` |

---

# Initial Symptoms

Users accessing the staging site received:

```text
Error establishing a database connection
```

Additional observations:

* phpMyAdmin remained accessible
* Docker containers appeared healthy
* No immediate MySQL restart loops were visible

---

# Investigation Process

## 1. Verified WordPress Environment Variables

Confirmed that the WordPress container received correct DB credentials:

```bash
docker compose exec wordpress env | grep WORDPRESS_DB
```

Result:

```text
WORDPRESS_DB_HOST=db:3306
WORDPRESS_DB_USER=wpuser
WORDPRESS_DB_PASSWORD=********
WORDPRESS_DB_NAME=wordpress
```

---

## 2. Verified Direct MySQL Connectivity

Executed a direct mysqli connection test inside the WordPress container:

```bash
docker compose exec wordpress bash -lc 'php -r "
$mysqli = new mysqli(
    getenv(\"WORDPRESS_DB_HOST\"),
    getenv(\"WORDPRESS_DB_USER\"),
    getenv(\"WORDPRESS_DB_PASSWORD\"),
    getenv(\"WORDPRESS_DB_NAME\")
);
if ($mysqli->connect_error) {
    echo $mysqli->connect_error . PHP_EOL;
    exit(1);
}
echo \"DB connection OK\n\";
"'
```

Result:

```text
DB connection OK
```

This confirmed:

* MySQL was reachable
* Credentials were valid
* Docker networking was functioning correctly

---

## 3. Verified WordPress Table Prefix

Checked database tables:

```bash
docker compose exec db mysql -u root -p -e \
"SHOW TABLES FROM wordpress LIKE '%options';"
```

Result:

```text
wpcq_options
```

This matched the configured WordPress table prefix:

```php
$table_prefix = 'wpcq_';
```

---

## 4. Reviewed WordPress Error Logs

Inspection of WordPress logs revealed repeated errors:

```text
MySQL server has gone away
```

and:

```text
mysqli_get_server_info(): Argument #1 ($mysql) must be of type mysqli, null given
```

Errors originated primarily during:

* WooCommerce Action Scheduler operations
* Jetpack shutdown hooks

---

## 5. Reviewed MySQL Container Logs

MySQL logs ultimately identified the root cause:

```text
Table './wordpress/wpcq_options' is marked as crashed and should be repaired
```

Repeated occurrences confirmed corruption of the critical `wpcq_options` table.

---

# Root Cause

The `wpcq_options` table became corrupted.

Because this table is heavily used during WordPress bootstrap and plugin initialization, WordPress interpreted the resulting query failures as a database connection issue.

The database server itself remained operational.

---

# Resolution

The corrupted table was repaired using:

```bash
docker compose exec db mysql -u root -p -e \
"REPAIR TABLE wordpress.wpcq_options;"
```

After repair:

```bash
docker compose restart wordpress
```

The site resumed normal operation immediately.

---

# Follow-Up Actions / Recommendations

## 1. Validate and Repair Entire Database

Recommended command:

```bash
docker compose exec db mysqlcheck -u root -p \
--auto-repair --optimize wordpress
```

Purpose:

* Detect additional corrupted tables
* Repair minor inconsistencies
* Optimize table storage

---

## 2. Monitor Memory Usage

Potential contributing factors include:

* low-memory conditions
* interrupted writes
* container instability

Recommended checks:

```bash
free -h
docker stats
```

---

## 3. Improve MySQL Stability Settings

Recommended Docker Compose configuration:

```yaml
db:
  image: mysql:8.0
  command: >
    --max_allowed_packet=64M
    --wait_timeout=28800
```

Purpose:

* reduce connection timeouts
* improve handling of larger queries
* improve plugin compatibility

---

## 4. Ensure Regular Database Backups

Immediate backup recommendation:

```bash
docker compose exec db mysqldump -u root -p wordpress > backup.sql
```

Future recommendation:

* automate nightly database backups
* retain multiple restore points

---

# Lessons Learned

* Generic WordPress “database connection” errors can mask table corruption
* Successful phpMyAdmin access does not guarantee healthy WordPress tables
* Direct mysqli tests are useful for isolating networking vs table-level issues
* MySQL container logs were critical for identifying the root cause

---

# Final Status

✅ WordPress operational
✅ MySQL operational
✅ Corrupted table repaired
✅ Docker services healthy
⚠ Follow-up monitoring and backups recommended
