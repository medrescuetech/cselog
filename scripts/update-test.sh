#!/usr/bin/env bash
# Direct update helper for the HWRT test server on cPanel.
# Pulls the chosen branch, backs up the test database, then rebuilds the application.
# It is simpler than scripts/update-hwrt.sh on purpose: test data is disposable.
# Guide: docs/14-test-server-cpanel.md. Script index: scripts/README.md.
#
# Usage:
#   ./scripts/update-test.sh                  # update the branch currently checked out
#   ./scripts/update-test.sh --branch main    # switch to a branch and update it
#   ./scripts/update-test.sh --no-backup      # skip the database backup
set -Eeuo pipefail
umask 022

APP="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$APP"

usage() {
  cat >&2 <<'EOF'
Usage: scripts/update-test.sh [--branch NAME] [--no-backup]

  --branch NAME  Fetch and check out this remote branch, then update it.
                 Without it, the branch currently checked out is updated.
  --no-backup    Skip the test database backup. Use a new database only.

Set PHP_BIN and COMPOSER_BIN if php and composer are not on PATH.
EOF
}

BRANCH=""
BACKUP=1
while (($#)); do
  case "$1" in
    --branch)
      (($# >= 2)) || { usage; exit 2; }
      BRANCH="$2"
      shift 2
      ;;
    --no-backup)
      BACKUP=0
      shift
      ;;
    -h|--help)
      usage
      exit 0
      ;;
    *)
      usage
      exit 2
      ;;
  esac
done

resolve_binary() {
  local configured="$1" fallback="$2" resolved
  if [[ -n "$configured" ]]; then
    if [[ "$configured" == */* ]]; then
      [[ -x "$configured" ]] || { echo "Configured executable is not executable: $configured" >&2; return 1; }
      printf '%s\n' "$configured"
    else
      command -v "$configured" || { echo "Executable not found: $configured" >&2; return 1; }
    fi
    return
  fi
  resolved="$(command -v "$fallback")" || {
    echo "Required executable not found: $fallback (set ${fallback^^}_BIN to its path)." >&2
    return 1
  }
  printf '%s\n' "$resolved"
}

PHP="$(resolve_binary "${PHP_BIN:-}" php)"
COMPOSER="$(resolve_binary "${COMPOSER_BIN:-}" composer)"
"$PHP" -v >/dev/null
"$COMPOSER" --version >/dev/null

[[ -f artisan && -f composer.json && -f composer.lock ]] || {
  echo "Application files are incomplete; expected artisan, composer.json and composer.lock." >&2
  exit 2
}
[[ -f .env ]] || {
  echo "Required .env file is missing. Copy .env.example and set the test server values first." >&2
  exit 2
}
git rev-parse --is-inside-work-tree >/dev/null 2>&1 || {
  echo "Application directory is not a Git worktree." >&2
  exit 2
}
if [[ -n "$(git status --porcelain --untracked-files=all)" ]]; then
  echo "Refusing update: the Git worktree is not clean. Commit, stash or remove local changes first." >&2
  exit 2
fi

if [[ -z "$BRANCH" ]]; then
  BRANCH="$(git branch --show-current)"
  [[ -n "$BRANCH" ]] || {
    echo "Detached HEAD: pass --branch NAME." >&2
    exit 2
  }
fi
git ls-remote --exit-code --heads origin "refs/heads/$BRANCH" >/dev/null 2>&1 || {
  echo "No branch named '$BRANCH' exists on origin." >&2
  exit 2
}

RUNTIME_MAP="$APP/storage/app/hwrt-sitemap"
RUNTIME_CURRENT="$RUNTIME_MAP/current"
PUBLIC_MAP="$APP/public/sitemap"
EXPECTED_PUBLIC_TARGET="../storage/app/hwrt-sitemap/current"

if [[ ! -L "$PUBLIC_MAP" || "$(readlink "$PUBLIC_MAP")" != "$EXPECTED_PUBLIC_TARGET" ]]; then
  echo "public/sitemap must be a symlink to '$EXPECTED_PUBLIC_TARGET'. Repair the checkout first." >&2
  exit 2
fi

MAINTENANCE=0
finish() {
  local status=$?
  trap - EXIT
  if ((MAINTENANCE)); then
    "$PHP" artisan up >/dev/null 2>&1 || {
      echo "ERROR: could not leave maintenance mode. Run '$PHP artisan up' by hand." >&2
      ((status != 0)) || status=1
    }
  fi
  exit "$status"
}
trap finish EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

STAMP="$(date +%Y%m%d-%H%M%S)"
PREVIOUS_COMMIT="$(git rev-parse HEAD)"
echo "Test server update: branch '$BRANCH', current commit $PREVIOUS_COMMIT"

if ((BACKUP)); then
  mkdir -p "$APP/storage/app/test-backups"
  chmod 700 "$APP/storage/app/test-backups"
  "$PHP" artisan hwrt:backup-database --output="$APP/storage/app/test-backups" || {
    echo "Database backup failed. The application was not changed." >&2
    exit 1
  }
  # Keep the last ten test backups.
  ls -1t "$APP"/storage/app/test-backups/hwrt-* 2>/dev/null | tail -n +11 | while read -r old; do
    rm -f -- "$old"
  done
fi

git fetch --no-tags origin "refs/heads/$BRANCH"
TARGET_COMMIT="$(git rev-parse FETCH_HEAD)"
if [[ "$(git branch --show-current)" != "$BRANCH" ]]; then
  git checkout --track "origin/$BRANCH" 2>/dev/null || git checkout "$BRANCH"
fi
git merge --ff-only "$TARGET_COMMIT" >/dev/null || {
  echo "Cannot fast-forward '$BRANCH' to $TARGET_COMMIT. The server has local commits; resolve them by hand." >&2
  exit 2
}

if [[ ! -L "$RUNTIME_CURRENT" ]]; then
  if [[ -e "$RUNTIME_CURRENT" ]]; then
    echo "Runtime map path is not a symlink; refusing to continue." >&2
    exit 2
  fi
  SEED="$RUNTIME_MAP/versions/seed-$STAMP"
  mkdir -p "$SEED"
  cp -a "$APP/sitemap/." "$SEED/"
  ln -sfn "versions/seed-$STAMP" "$RUNTIME_CURRENT"
fi

# The deploy user's umask must not make checked-out files unreadable to the web server.
find "$APP/public" -type d -exec chmod 755 {} +
find "$APP/public" -type f -exec chmod 644 {} +
find "$RUNTIME_MAP" -type d -exec chmod 755 {} +
find "$RUNTIME_MAP" -type f -exec chmod 644 {} +

MAINTENANCE=1
"$PHP" artisan down --retry=30
"$COMPOSER" install --no-dev --optimize-autoloader --no-interaction
"$PHP" artisan migrate --force
"$PHP" artisan db:seed --force
"$PHP" artisan sitemap:import --path="$RUNTIME_CURRENT"
"$PHP" artisan optimize
chmod -R u+rwX,g+rwX storage bootstrap/cache
"$PHP" artisan up
MAINTENANCE=0
trap - EXIT INT TERM

echo "Updated '$BRANCH': $PREVIOUS_COMMIT -> $(git rev-parse --short HEAD)"
if ((BACKUP)); then
  echo "Database backup: $APP/storage/app/test-backups (last ten kept)"
fi
echo "Check /login, /board, /map, /reports and /settings on the test URL."
