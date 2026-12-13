# Helper scripts

This folder holds the scripts that install and update HWRT. Start here when you look for an
update command.

## Update the test server

`scripts/update-test.sh` pulls one branch of the test site on cPanel, backs up the test database
and rebuilds the site. Test data is disposable, so it does not need an off-host backup.

```bash
cd /home/akgmxkpo/hwrt-test
PHP_BIN=/usr/local/bin/ea-php83 COMPOSER_BIN=/home/akgmxkpo/bin/composer ./scripts/update-test.sh
```

Use the PHP path of your host. `ls /opt/cpanel/ea-php*/root/usr/bin/php` and
`command -v php composer` print the real paths.

Switch the test site to another branch:

```bash
./scripts/update-test.sh --branch freebuff/e445512244a3016247c66445
```

Skip the database backup on a brand new database:

```bash
./scripts/update-test.sh --no-backup
```

Full cPanel setup and the list of steps: [docs/14-test-server-cpanel.md](../docs/14-test-server-cpanel.md).
The script prints its own help with `./scripts/update-test.sh --help`.

## Update the live site

`scripts/update-hwrt.sh` updates production. It takes an off-host backup first and it refuses to
run without one. Use it on an approved `vN.N.N` tag, or with `--no-git` on a checked-out release.

```bash
HWRT_OFFSITE_BACKUP_DIR=/verified/off-host/path ./scripts/update-hwrt.sh --target v2.0.1
```

Read [docs/08-deployment-cpanel.md](../docs/08-deployment-cpanel.md) and
[docs/V2.md](../docs/V2.md) before you run it.

## Other scripts

| Script | What it does |
|---|---|
| `backup-hwrt-database.php` | Writes a database dump to the folder you give it. |
| `restore-hwrt-database.php` | Restores a dump. It needs `--confirm-database=NAME` so you name the target. |
| `copy-frontend-assets.mjs` | Copies Leaflet and Alpine from `node_modules` to `public/vendor` and `sitemap/vendor`. |
| `smoke.sh` | Quick login and page check against a running `artisan serve`. |
