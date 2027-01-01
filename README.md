# Aether

Aether is a sign-in provider: apps offer "Sign in with Aether", and people type their password only on Aether's own page. It speaks OAuth 2.0 and OpenID Connect, and serves first-party apps and third-party developers alike.

Built with Laravel 13, Passport, Fortify, Inertia 3 with Vue 3, and PostgreSQL 18.

## How it works

1. A developer registers an app and gets a client ID, plus a secret for apps that run on a server.
2. The app sends a person to `/oauth/authorize` with a PKCE challenge.
3. The person signs in on Aether and, for a third-party app, chooses Allow or Deny.
4. Aether sends them back to a registered return address with a one-time code.
5. The app exchanges the code at `/oauth/token` for an access token, a refresh token and, with `openid`, an ID token.

Only the authorization code grant with PKCE (S256) and client credentials are on. The password and implicit grants are off.

### Endpoints

| Path | Purpose |
| --- | --- |
| `/.well-known/openid-configuration` | Discovery |
| `/.well-known/jwks.json` | Public signing keys |
| `/oauth/authorize` | Sign-in and consent |
| `/oauth/token` | Codes and refresh tokens to tokens |
| `/oauth/userinfo` | Claims about the signed-in person |
| `/oauth/revoke` | End a token pair |
| `/oauth/introspect` | An API asks whether a token is valid |
| `/oauth/logout` | An app signs the person out |

### Scopes

| Scope | Gives the app |
| --- | --- |
| `openid` | Sign-in and an ID token |
| `profile` | The person's name |
| `email` | The email address and whether it is verified |
| `stats:read` | Totals, for machine apps that an administrator approved |

A person is known to apps by a random ID that never changes, never by a database number.

### Kinds of app

| Kind | Secret | Notes |
| --- | --- | --- |
| Web | Yes | Runs on a server |
| Browser (single-page) | No | May call Aether from the origins of its return addresses |
| Mobile or desktop | No | HTTPS app links, or `127.0.0.1` / `[::1]` on any port |
| Machine | Yes | No people involved; an administrator approves what it may do |

A new app is in **Testing**, where only its owner can sign in. **Live** opens it to everybody. **Suspended** stops it.

### What it protects against

- Return addresses must match exactly. No wildcards.
- Codes last one minute, access tokens one hour, refresh tokens 30 days. Refresh tokens rotate, and using an old one ends the whole chain.
- The consent screen names an unverified app by its web address, not by the name it chose.
- Every sign-in endpoint is rate-limited. Passwords are checked against known breaches.
- A change to how an account or app is protected emails its owner, and is written to the audit log.
- A strict Content-Security-Policy, and no secrets in logs.

## What is in it

- **People:** registration with email verification, password reset, two-factor authentication with recovery codes, sessions, connected apps, data export, and account deletion with 30 days to change your mind.
- **Developers:** register and edit apps, upload a logo, rotate secrets (the old one works for 24 more hours), delete and restore, and guides for connecting each kind of app.
- **Administrators:** create accounts, manage users and apps, verify apps, mark first-party apps, turn on API access, approve machine apps, close sign-ups, and read the audit log. An administrator account only administers: it needs two-factor authentication, has no apps and cannot sign in to any.

## Requirements

- PHP 8.3 or later with Composer 2
- Node 24 (22.12 or later works)
- PostgreSQL 18

## Set up

```powershell
composer install
```

```powershell
npm ci
```

```powershell
Copy-Item .env.example .env
```

Fill in the database settings in `.env`, and `ADMIN_NAME`, `ADMIN_EMAIL` and `ADMIN_PASSWORD` for the first administrator. They are temporary: the address may be made up, and the password is only for the first sign-in. It needs at least 12 characters with upper and lower case letters, numbers and symbols. On Windows, `scripts/setup-postgres.ps1` can create the databases and write the database settings of a new installation.

```powershell
php artisan key:generate
```

```powershell
php artisan passport:keys
```

```powershell
php artisan migrate --seed
```

```powershell
npm run build
```

Then run these two, each in its own terminal. Emails are sent by the queue.

```powershell
php artisan serve
```

```powershell
php artisan queue:work
```

Sign in as the administrator at `http://127.0.0.1:8000`. Aether then asks for your real email address and a new password, sends you a link to verify the address, and sets up two-factor authentication. Nothing else opens before that is done. Empty the three `ADMIN_*` values in `.env` afterwards. Make more administrators under Administration → Users.

Never commit `.env`, `.env.testing` or the keys in `storage/`.

### Email and files

Any SMTP server works, such as a local mail catcher. To send through Brevo, set `MAIL_MAILER=brevo` and `BREVO_API_KEY`.

Uploaded files and data exports stay in `storage/app/private`. Set `AETHER_PRIVATE_DISK=private_s3` and the `AWS_*` settings to keep them in a private S3-compatible bucket. Two environments must never share a bucket and prefix.

### Front-end hot reload

Run `php artisan serve` and `npm run dev`, then open `http://127.0.0.1:5173`. Do not expose the dev server to a network.

## Commands

| Command | What it does |
| --- | --- |
| `php artisan cleanup:run` | Deletes what is no longer needed, for real and without a preview. The scheduler runs it on Sundays at 03:20 UTC |
| `php artisan account:delete {email}` | Erases an account at once, for a justified request. An administrator has to be suspended by another one first |
| `php artisan account:turn-off-two-factor {email}` | For someone who lost their phone and recovery codes. Check who is asking first |
| `php artisan deployment:check` | Names what is missing for production |

How long things are kept is in `config/retention.php`. The privacy policy repeats those numbers, so change them together. Do not schedule `passport:purge`: Aether needs revoked tokens to notice a stolen one.

## Tests

The tests use their own PostgreSQL database, `aether_testing`, and refuse any other. Its password goes in `.env.testing`, and its user must be allowed to create databases. Browser tests need `npx playwright install chromium` once and a fresh `npm run build`.

| Command | What it does |
| --- | --- |
| `composer test` | Unit, feature and browser tests |
| `composer lint` / `composer format` | Check or apply the code style |
| `composer analyse` | Static analysis |
| `composer check` | Style, analysis and tests |
| `node --test tests/Examples/browser-example.test.mjs` | The example code shown to developers |

The race tests run two real processes against each other. They create their own database, which stays afterwards:

```powershell
php tests/Concurrency/PostgresTokenConcurrencyTest.php --provision-local "--run-id=$([Guid]::NewGuid().ToString('N').Substring(0, 12))"
```

CI runs all of this on pushes and pull requests to `main`.

## Production

One Docker image runs as `web` or as `worker`. See [docker/README.md](docker/README.md) for the build, the roles and the settings. Run `php artisan migrate --force` before new code takes traffic.

## Changing the signing keys

To replace the keys without signing everyone out, publish the new public key first in `OAUTH_VERIFICATION_PUBLIC_KEYS`, switch the active pair while still trusting the old one, and drop the old one after the longest token lifetime. Restart every process after each step. `APP_KEY` also protects two-factor secrets and OAuth codes. Before changing it, set `PASSPORT_TOKEN_ENCRYPTION_KEY` to its current value, then keep the old key in `APP_PREVIOUS_KEYS`.
