# Yoked

A personal training coach. You answer a few questions, Claude writes you a program, you follow it
in the gym, and it adjusts from what you actually lifted.

This is a rebuild from scratch. The first version is kept on the
[`classic`](../../tree/classic) branch.

## Status

| Step | | |
|---|---|---|
| Foundation | Accounts, deploys, tests | Done |
| 1. Your program | Short training quiz, a 4-week program, read-only views | [Spec in review](docs/specs/01-your-program.md) |
| 2. Gym mode | Set-by-set logging, rest timer, offline safety | |
| 3. It adapts | Progression from your logs, weekly check-in and review | |
| 4. Coach | Chat and swaps that make small edits with reasons | |

How and why it is built this way: [docs/PRINCIPLES.md](docs/PRINCIPLES.md).

## Running it locally

Needs PHP 8.4, Composer, MySQL 8 and Node 22 or later.

```bash
composer install
cd app && npm ci && npm run build && cd ..
cp config.example.php config.php   # then edit: local database, session.secure => false
php bin/migrate.php
php bin/user.php create --email=you@example.com --name="You"
php -S 127.0.0.1:8080 bin/dev-router.php
```

Open http://127.0.0.1:8080. Tests: `composer check`. More in [docs/DEPLOY.md](docs/DEPLOY.md).

## Deploying

Pushes to `main` deploy to the dev site after the tests pass. Production is deployed by hand from
the Actions tab. Setup and recovery steps: [docs/DEPLOY.md](docs/DEPLOY.md).

## License

GPL-3.0. See [LICENSE](LICENSE).
