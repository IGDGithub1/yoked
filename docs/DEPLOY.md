# Deploying

Two sites on SiteGround, deployed by GitHub Actions over SSH:

| | Dev | Production |
|---|---|---|
| Deploys | Every push to `main`, automatically. Any branch by hand | By hand only, from `main` |
| Workflow | *Deploy to dev* | *Deploy to production* |
| GitHub environment | `dev` | `production` |
| Example site folder | `/home/customer/www/dev.yoked.lil-boxes.com` | `/home/customer/www/yoked.lil-boxes.com` |

Every deploy runs the full test suite first. Nothing deploys from a pull request, so a pull
request from a fork can never reach a server.

## What a deploy does

1. Tests: PHPStan, PHPUnit against a throwaway MySQL, and the app build.
2. Builds a release: PHP packages without dev tools, the built app, and a `build.json` naming the
   commit.
3. Copies it to `<site>/.deploy/` over SSH and runs `bin/deploy-remote.sh` there, which:
   - runs database migrations using the **new** code, before switching to it, then makes the
     exercise tables match `database/seed/exercises.json`;
   - swaps `src/`, `vendor/`, `bin/`, `database/` for the new ones, keeping the old ones in
     `<site>/.deploy/previous`;
   - copies the new files into `public_html`, removing files an earlier release put there and
     this one does not. Old hashed files in `public_html/assets` are kept for two weeks, so a page
     loaded just before the deploy keeps working.
4. Calls `https://<site>/api/health` until it reports the new commit and no pending migrations.
   If it never does, the deploy **rolls back** automatically and the workflow fails.

A deploy never touches `config.php`, `storage/`, or files in `public_html` that no release put
there (for example `.well-known`).

**Migrations must not break the code that is still running.** Add tables and columns freely.
Drop or rename one only in a later release, once no code reads it. A rollback does not undo
migrations or the exercise seed.

## Site folder layout

```
<site>/                      the folder above public_html
  config.php                 written by hand, never deployed, never committed
  build.json                 which commit is live
  src/ vendor/ bin/ database/
  storage/                   created on first deploy; for files the app writes
  public_html/
    .htaccess  index.html  assets/  api/index.php
  .deploy/                   deploy work area and the previous release
```

## One-time setup: dev

### On SiteGround (Site Tools for the subdomain)

1. **PHP 8.4.** *Devs → PHP Manager*: set the site's version to 8.4.
2. **HTTPS.** *Security → SSL Manager*: make sure the subdomain has a certificate. Then
   *Security → HTTPS Enforce*: on.

   If the domain's DNS is on Cloudflare with the proxy on (orange cloud), Cloudflare's free
   certificate covers the domain and one level of subdomain only: `yoked.lil-boxes.com` works,
   `dev.yoked.lil-boxes.com` fails with a TLS "handshake failure". For a two-level name, set its
   DNS record to *DNS only* (grey cloud) so visitors reach SiteGround directly, then issue the
   Let's Encrypt certificate above.
3. **Database user.** *Site → MySQL → Users*: create a user, give it all privileges on the dev
   database, and keep the password for `config.php`.
4. **Deploy key.** On your own computer, in Terminal (Mac, Linux) or PowerShell (Windows):

   ```bash
   ssh-keygen -t ed25519 -C "yoked deploy" -f yoked-deploy
   ```

   When it asks for a passphrase, press **Enter** twice to leave it empty: GitHub cannot type a
   passphrase. Do not use `-N ""` to skip the question: Windows PowerShell drops the empty
   argument and the command fails.

   That makes two files in the current folder: `yoked-deploy` (private) and `yoked-deploy.pub`
   (public). In *Devs → SSH Keys Manager → Import*, paste the contents of `yoked-deploy.pub`
   (open it in a text editor; it is one line starting `ssh-ed25519`).

   Keep the private file somewhere safe, such as a password manager, until it is in GitHub
   secrets (below). Then delete the local copy. Never paste it into a chat or an email.

   On Windows, if PowerShell says `ssh-keygen` is not recognised: *Settings → System → Optional
   features → Add a feature → OpenSSH Client*, then open a new PowerShell window. Git Bash, which
   comes with Git for Windows, also has it.
5. **SSH details.** *Devs → SSH Keys Manager → (the key) → SSH Credentials* shows the host,
   username and port (usually 18765).
6. **First connection.** From the folder that holds `yoked-deploy`, connect once and check PHP's
   version:

   ```bash
   ssh -i yoked-deploy -p 18765 <user>@<ssh host> php -v
   ```

   The first time, ssh shows the server's fingerprint and asks whether to continue: type `yes`.
   It saves the server's public host key in `known_hosts`. If PHP is not 8.4, find the 8.4
   binary (`ls /usr/local/php*/bin/php`) and set `PHP_BIN` below.
7. **Host key.** Copy the saved line for `SG_KNOWN_HOSTS`. It starts `[<ssh host>]:18765`:

   ```bash
   # Windows PowerShell
   Select-String -Path $HOME\.ssh\known_hosts -Pattern ':18765' | ForEach-Object Line
   # Mac, Linux
   ssh-keygen -F '[<ssh host>]:18765'
   ```

   Do not use `ssh-keyscan` from Windows PowerShell: the copy of OpenSSH that comes with Windows
   fails against SiteGround with `choose_kex: unsupported KEX method sntrup761x25519…` and prints
   no keys. (`ssh-keyscan -p 18765 <ssh host>` works on Mac, Linux and in Git Bash.)
8. **config.php.** Start from `config.example.php` in this repo. Fill in the database name, user
   and password. Keep `'env' => 'dev'`. The Anthropic API key can stay empty until the app
   needs it (writing programs, searching foods). `food.user_agent` is what the server calls
   itself when it looks up a barcode in Open Food Facts, which asks for an app name and a way to
   reach you; left out, a plain one is sent. Then put the file in the site folder: the one that
   *contains* `public_html`, never inside it. Either:
   - *Site → File Manager*: open the site folder, upload `config.php`, then right-click it →
     *Change Permissions* → `600`; or
   - over SSH:

     ```bash
     cd ~/www/dev.yoked.lil-boxes.com
     nano config.php
     chmod 600 config.php
     ```
9. **Caching.** If SiteGround's Dynamic Cache is on for the subdomain (*Speed → Caching*), exclude
   `/api` from it. The app already marks every API response as not cacheable.

### On GitHub (repository Settings → Environments)

Create an environment named **`dev`** and add:

| Kind | Name | Value |
|---|---|---|
| Secret | `SG_SSH_KEY` | The whole contents of the private key file `yoked-deploy` |
| Secret | `SG_KNOWN_HOSTS` | The host key line from step 7 |
| Secret | `SG_HOST` | SSH host |
| Secret | `SG_PORT` | SSH port, usually `18765` |
| Secret | `SG_USER` | SSH username |
| Variable | `SITE_DIR` | `/home/customer/www/dev.yoked.lil-boxes.com` |
| Variable | `SITE_URL` | `https://dev.yoked.lil-boxes.com` |
| Variable | `PHP_BIN` | Only if step 6 found that plain `php` is not 8.4 |

The repository is public: anything in a secret stays private, but values in workflow logs and
variables are visible to collaborators. Keep credentials in secrets only.

### First deploy and accounts

1. Push to `main`. That runs *Deploy to dev*. GitHub only offers *Run workflow* for a workflow
   that is already on `main`, so the very first deploy has to come from a push there. After
   that, *Actions → Deploy to dev → Run workflow* can deploy any branch to dev.
2. Create the accounts over SSH. There is no sign-up screen. The command asks for the password
   twice and never shows it:

   ```bash
   cd ~/www/dev.yoked.lil-boxes.com && php bin/user.php create --email=you@example.com --name="Your Name"
   ```

   Other commands: `php bin/user.php list`, `password --email=...` (also signs out remembered
   devices), `signout-everywhere --email=...`.

## One-time setup: production

Same steps as dev, with these differences:

1. **Retire the old app first.** In the production site's folder:
   - Back up the old database (*Site → MySQL → phpMyAdmin → Export*) and download a copy of the
     old files.
   - Remove the old app's cron job (*Devs → Cron Jobs*).
   - Clear the old files out of the site folder and `public_html`. Keep `public_html/.well-known`.
     A deploy only removes files a release put there, so it would leave the old app's files
     behind.
   - Use a **fresh database** (recommended) or drop every old table. Nothing from the old app
     carries over.
2. Write `config.php` with `'env' => 'production'` and the production database.
3. Create a GitHub environment named **`production`** with the same secrets and variables
   (production values). Under *Deployment protection rules*, add yourself as a **required
   reviewer**, so each production deploy waits for your approval. Under *Deployment branches*,
   allow `main` only.
4. Deploy: *Actions → Deploy to production → Run workflow* (on `main`), then approve it.

## When something goes wrong

- **A deploy fails before "Migrate and switch"**: nothing on the server changed.
- **A migration fails**: the old code is still running. The workflow log shows which file and
  statement failed. Fix it in a new commit.
- **The exercise seed fails**: the old code is still running and the library is unchanged. The
  log lists every row to fix in `database/seed/exercises.json`.
- **The health check fails**: the deploy rolled itself back. Look at the health output in the log
  and at the PHP error log (*Site Tools → Statistics → Error Log*).
- **The health check log shows `sgcaptcha`**: SiteGround's bot protection answered with a captcha
  page instead of the site. The check then asks again from the server itself, over SSH. If that
  is challenged too, the release was never checked and was rolled back, though it may be fine.
  Re-run the job (*Actions → the run → Re-run failed jobs*). If it keeps happening, ask SiteGround
  support to stop challenging requests to `/api/health`.
- **Roll back by hand** (one step back, from a checkout of this repo):

  ```bash
  ssh -p 18765 <user>@<ssh host> 'bash -s -- rollback /home/customer/www/<site> php' < bin/deploy-remote.sh
  ```

  Or deploy an older commit: revert on `main` and deploy again.
- **"The '…' environment is missing: …"**: a secret or variable from the tables above is not set
  on that GitHub environment.

## Local development

```bash
composer install
cd app && npm ci && npm run build && cd ..
cp config.example.php config.php     # point it at a local database; set session.secure to false for http
php bin/migrate.php
php bin/seed-exercises.php
php bin/user.php create --email=you@example.com --name="You"
php -S 127.0.0.1:8080 bin/dev-router.php
```

For live reloading while working on the app, run `npm run dev` in `app/` as well and open
`http://127.0.0.1:5173`; it forwards `/api` to the PHP server.

Tests need a local MySQL user that can create and drop a `yoked_test` database (see the defaults
in `phpunit.xml.dist`; override with `YOKED_TEST_DB_*` environment variables):

```bash
composer check     # PHPStan, then PHPUnit
```
