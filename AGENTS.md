# Project Run Notes

When the user asks to run this project, keep it isolated from the other Laravel project that may already be running on:

- Laravel backend: `0.0.0.0:8000`
- Laravel Reverb: `0.0.0.0:8080`

Always use these ports for this project unless the user explicitly asks otherwise:

- Backend Laravel server: `0.0.0.0:8001`
- Frontend Vite server: `0.0.0.0:5175`
- Reverb server: `0.0.0.0:8081`

Run commands from these directories:

- Backend: `/Applications/XAMPP/xamppfiles/htdocs/dastgheib/backend`
- Frontend: `/Applications/XAMPP/xamppfiles/htdocs/dastgheib/Frontend`

Backend command:

```sh
# Homebrew PHP defaults to upload_max_filesize=2M; load backend/php.d so HEIC gallery uploads can reach PatientImageOptimizer.
PHP_INI_SCAN_DIR="/Applications/XAMPP/xamppfiles/htdocs/dastgheib/backend/php.d:" APP_URL=http://127.0.0.1:8001 FRONTEND_URL=http://127.0.0.1:5175 FRONTEND_URLS=http://127.0.0.1:5175,http://localhost:5175,http://demo.localhost:5175,http://clinic1.localhost:5175 SANCTUM_STATEFUL_DOMAINS=127.0.0.1:5175,localhost:5175,demo.localhost:5175,clinic1.localhost:5175,*.localhost:5175 REVERB_HOST=127.0.0.1 REVERB_PORT=8081 REVERB_SERVER_HOST=0.0.0.0 REVERB_SERVER_PORT=8081 VITE_REVERB_HOST=127.0.0.1 VITE_REVERB_PORT=8081 /opt/homebrew/bin/php artisan serve --host=0.0.0.0 --port=8001
```

Reverb command:

```sh
APP_URL=http://127.0.0.1:8001 FRONTEND_URL=http://127.0.0.1:5175 FRONTEND_URLS=http://127.0.0.1:5175,http://localhost:5175,http://demo.localhost:5175,http://clinic1.localhost:5175 SANCTUM_STATEFUL_DOMAINS=127.0.0.1:5175,localhost:5175,demo.localhost:5175,clinic1.localhost:5175,*.localhost:5175 REVERB_HOST=127.0.0.1 REVERB_PORT=8081 REVERB_SERVER_HOST=0.0.0.0 REVERB_SERVER_PORT=8081 /opt/homebrew/bin/php artisan reverb:start --host=0.0.0.0 --port=8081
```

Frontend command:

```sh
VITE_API_TARGET=http://127.0.0.1:8001 VITE_REVERB_APP_KEY=i4gbd4eco2euscrabetm VITE_REVERB_HOST=127.0.0.1 VITE_REVERB_PORT=8081 VITE_REVERB_SCHEME=http npm run dev -- --host 0.0.0.0 --port 5175
```

Open the project at:

```text
http://demo.localhost:5175/
```

(`clinic1.localhost:5175` for the clinic1 tenant; bare `localhost:5175` falls back to clinic1 via the Vite proxy.)

Before running, check whether the chosen ports are already in use:

```sh
lsof -nP -iTCP:8001 -iTCP:5175 -iTCP:8081 -sTCP:LISTEN
```

The frontend Vite proxy supports `VITE_API_TARGET`; use it so `/api`, `/sanctum`, `/login`, `/logout`, and `/broadcasting/auth` point to this project's backend on port `8001` instead of the other Laravel project on port `8000`.

# Versioning

The app version lives in `Frontend/package.json` and is shown in the user menu (نسخهٔ نرم‌افزار).
Every commit bumps the patch version automatically through the tracked `.githooks/pre-commit` hook
(same as `npm run release` in `Frontend`), and the bumped `package.json` / `package-lock.json` go into that commit.

- Install the hook once per clone: `bash scripts/install-git-hooks.sh` (works with Cursor's `core.hooksPath` dispatcher too).
- Skip a bump: `SKIP_VERSION_BUMP=1 git commit ...`. Merges, rebases, cherry-picks and empty commits are skipped automatically.
- Bigger release: run `npm run release:minor` (or `release:major`) in `Frontend` and stage it; the hook then does not bump again.

The build writes `version.json`, adds `?v=<version>` to local js/css in static `public` HTML pages, and open browsers check `/version.json` hourly and offer a reload when a newer build is deployed.

Forced updates: central admin → «نسخهٔ نرم‌افزار» sets a minimum version. When enforced, browsers below it get a non-dismissable update prompt and `EnsureClientAppVersion` rejects their writes with HTTP 426 (reads stay allowed; webhooks without `X-XSRF-TOKEN`/`X-App-Version` are not affected). The minimum is never applied above the deployed `public/version.json`, and nothing is enforced while that file is missing. The same page lists each clinic user's last seen version and failed reloads.
