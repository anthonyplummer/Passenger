# Passenger

PHP launch pad. It shows the IP address the server accepted for the request, and it boards passenger accounts (the old FOSUserBundle todo).

## Run

Requires PHP 8.1+ with `pdo_sqlite`.

```bash
php -S 127.0.0.1:8088 -t public public/router.php
```

Open http://127.0.0.1:8088/. The database is created at `data/passenger.sqlite`. The first account to register is `ROLE_ADMIN`. Later accounts are passengers. Admins see emails on the roster; everyone else sees names, level, class, and race.

```bash
php tests/smoke.php
```

## GitHub Pages

Pushes to `master` export a static guest-facing preview to GitHub Pages. The PHP
app requires a PHP server for registration, login, profiles, and SQLite storage,
so those server-side features are not available in the static Pages deployment.

Live preview (after first successful workflow): https://anthonyplummer.github.io/Passenger/

## What this finishes

The 2016–2019 tree was a Symfony 2.7 app that did not boot:

- `Passenger` was configured as the FOSUser class but never extended `FOS\UserBundle\Model\User`, and it called `parent::__construct()` anyway.
- `/` was routed twice.
- `getName()` wrote the guest fallback into the wrong variable.
- FOSUser routing only loaded the security XML.
- `parameters.yml` was never generated.
- Symfony 2.7 and FOSUserBundle 1.3 do not run on current PHP.

That tree is unchanged under [`legacy/`](legacy/). This front controller is the runnable app: `/`, `/hello/{name}`, `/register`, `/login`, `/logout`, `/profile`, `/passengers`.

Request IP is `REMOTE_ADDR` only. `X-Forwarded-For` is not trusted, because any client can set it.
