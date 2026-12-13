# HWRT test server on cPanel

This sets up a separate test site, for example `test.akgmed.org`, next to the live site. The test
site has its own code folder, database and `.env` file. A test update never touches the live site.

The live deployment process stays in [deployment on cPanel](08-deployment-cpanel.md).

## What you need

- A cPanel account with SSH access or the cPanel **Terminal**.
- PHP 8.3 (`ea-php83`) and Composer on the host.
- One MySQL or MariaDB database for the test site.
- The GitHub repository URL.

Replace `USER` with your cPanel username, `test.akgmed.org` with your test address, and
`hwrt-test` with your chosen folder name.

## 1. Create the subdomain

1. In cPanel, open **Domains** and click **Create A New Domain**.
2. Enter `test.akgmed.org`. Clear **Share document root**.
3. Set the document root to `public_html/test`.

Then point the document root at the application's `public` folder. The `public` folder must be
the only part of the application that the web can read.

```bash
cd ~/public_html
rmdir test                      # remove the empty folder cPanel made
ln -s /home/USER/hwrt-test/public test
```

If your cPanel shows a **Manage** button for the domain, you can set the document root to
`/home/USER/hwrt-test/public` there instead of using the symlink. Do not put `.env`, `storage`
or `vendor` under `public_html`.

## 2. Create the database

1. In cPanel, open **MySQL Databases**.
2. Create a database, for example `USER_hwrt_test`.
3. Create a user with a strong password and add it to the database with **All Privileges**.
4. Write down the full database name, user name and password. They go into `.env` only.

## 3. Install the code

```bash
mkdir -p ~/hwrt-test
cd ~/hwrt-test
git clone https://github.com/medrescuetech/cselog.git .
cp .env.example .env
```

Edit `.env` on the server. Keep it out of Git. A test server needs these values:

```dotenv
APP_NAME="HWRT Test"
APP_ENV=staging
APP_DEBUG=true                 # set false if the test site is open to the internet
APP_URL=https://test.akgmed.org

DB_CONNECTION=mysql
DB_DATABASE=USER_hwrt_test
DB_USERNAME=USER_hwrt_test
DB_PASSWORD=set-a-strong-password

HWRT_ADMIN_NAME="Test Admin"
HWRT_ADMIN_USERNAME=admin
HWRT_ADMIN_PASSWORD=at-least-16-characters

HWRT_SITEMAP_PATH=/home/USER/hwrt-test/storage/app/hwrt-sitemap/current
```

`HWRT_SITEMAP_PATH` must be set on a test server. Without it the application reads the map from
the code folder, but the browser reads it from `storage/`, and the two do not match.

Install the PHP packages. Use the PHP 8.3 binary to run Composer, because `composer` on `PATH` may
use another PHP version:

```bash
cd ~/hwrt-test
/usr/local/bin/ea-php83 ~/bin/composer install --no-dev --optimize-autoloader
```

If `/usr/local/bin/ea-php83` is missing, find the real PHP 8.3 binary and Composer on the host:

```bash
ls /opt/cpanel/ea-php*/root/usr/bin/php
command -v php composer
```

Use the path that prints in place of `/usr/local/bin/ea-php83` in the commands below. Without
`vendor/`, every page returns a 500 error with an empty body.

Then make the application key and build the database:

```bash
cd ~/hwrt-test
/usr/local/bin/ea-php83 artisan key:generate
/usr/local/bin/ea-php83 artisan migrate --seed --force
/usr/local/bin/ea-php83 artisan sitemap:import
```

Create the runtime map folder and link that the update script expects:

```bash
cd ~/hwrt-test
mkdir -p storage/app/hwrt-sitemap/versions/seed-initial
cp -a sitemap/. storage/app/hwrt-sitemap/versions/seed-initial/
ln -sfn versions/seed-initial storage/app/hwrt-sitemap/current
```

Check the links. Both must point at the paths shown:

```bash
readlink public/sitemap
# ../storage/app/hwrt-sitemap/current
readlink storage/app/hwrt-sitemap/current
# versions/seed-initial
```

Set the folder permissions:

```bash
chmod -R u+rwX,g+rwX storage bootstrap/cache
find public -type d -exec chmod 755 {} +
find public -type f -exec chmod 644 {} +
```

## 4. First check

Open `https://test.akgmed.org/login` and sign in with the bootstrap Admin. The site asks you to
change the password. Then check:

- `/board`, `/map`, `/reports` and `/settings`;
- the map shows the site imagery and the pins sit on the right place;
- `Settings → Users` shows the three roles: User, Supervisor, Admin;
- `/error` opens as an Admin and as a Supervisor, and a plain User is refused.

If the page shows a 500 error, read `storage/logs/laravel.log`.

## 5. Update the test server

The direct update script pulls one branch and rebuilds the site. It is
[`scripts/update-test.sh`](../scripts/update-test.sh).

```bash
cd ~/hwrt-test
PHP_BIN=/usr/local/bin/ea-php83 COMPOSER_BIN=/home/USER/bin/composer ./scripts/update-test.sh
```

Use the real PHP 8.3 path from **MultiPHP Manager**. `composer` may be at `~/bin/composer` or
`/usr/local/bin/composer`.

Use `--branch` to move the test site to another branch, for example the review branch:

```bash
./scripts/update-test.sh --branch freebuff/e445512244a3016247c66445
```

What the script does, in order:

1. Stops if the Git folder has local changes, if `.env` is missing, or if a link is wrong.
2. Saves the test database to `storage/app/test-backups/` and keeps the last ten copies.
3. Fetches the branch and fast-forwards it. It stops instead of forcing a merge.
4. Creates the runtime map folder on the first run.
5. Puts the site in maintenance mode.
6. Runs `composer install`, `migrate --force`, `db:seed --force`, `sitemap:import` and
   `optimize`.
7. Leaves maintenance mode, also when a step fails.
8. Prints the old and the new commit.

Reload the browser with a hard refresh after an update so the new JavaScript loads.

If `php` or `composer` is not on `PATH`, pass `PHP_BIN` and `COMPOSER_BIN`. Use the real PHP 8.3
path from **MultiPHP Manager**.

### Update without SSH

If SSH is blocked, open **Terminal** in cPanel and run the same commands. If neither is
available, use **Git Version Control → Update from Remote** and then run the Artisan steps from
the script by hand in **Terminal**.

### Scheduled map refresh (optional)

Add one cron job only if the test site must refresh its map by itself. Use the real PHP 8.3 path:

```cron
* * * * * /usr/local/bin/ea-php83 /home/USER/hwrt-test/artisan schedule:run >/dev/null 2>&1
```

## 6. Reset the test data

Test data is disposable. To start again from an empty database:

```bash
cd ~/hwrt-test
/usr/local/bin/ea-php83 artisan migrate:fresh --seed --force
/usr/local/bin/ea-php83 artisan sitemap:import
```

This deletes all test work entries, locations and users. Run it on the test site only.

## 7. Go back to an earlier version

The last ten database copies are in `storage/app/test-backups/`. To go back:

```bash
cd ~/hwrt-test
git log --oneline -5
git checkout <old-commit>
/usr/local/bin/ea-php83 artisan config:clear
```

Then restore the matching database copy from `storage/app/test-backups/`. Restoring a database
throws away every write made after that copy. See
[database backup and restore](12-database-backup-and-restore.md).

## If something goes wrong

| Symptom | Check |
|---|---|
| 500 on every page | `storage/app` and `bootstrap/cache` permissions; `storage/logs/laravel.log` |
| Blank page, no map | `public/sitemap` link; `HWRT_SITEMAP_PATH`; browser console |
| Map pins in the wrong place | the runtime map package under `storage/app/hwrt-sitemap/current` |
| Cannot sign in | `HWRT_ADMIN_USERNAME`, the `users` table, and `must_change_password` |
| Update stops on a dirty worktree | run `git status`, commit or remove the changes, then run it again |
| Update stops on fast-forward | the server has local commits; remove them by hand before you update |
