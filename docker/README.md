# Application image

One image runs every role. It contains nginx 1.30.9 and PHP-FPM 8.3.38 on Debian Trixie; both come from official images pinned by digest. Only the nginx program and its two standard files are copied from the nginx image, because Debian's own package receives security fixes later. The build stops if OpenSSL is older than 3.5.7-1~deb13u3, or if nginx or PHP-FPM refuses its configuration. This does not replace a fresh scan of the finished image.

| File | What it does |
| --- | --- |
| `entrypoint.sh` | Checks the settings, builds the caches and starts a role |
| `run-role.sh` | Runs the two processes of `web` or `worker` and stops the container when one of them stops |
| `nginx.conf` | Web server and access log |
| `php-fpm.conf`, `php.ini` | PHP processes, limits and error log |
| `database-probe.php` | The database question behind `/ready` |

Build from the repository root using Docker Desktop's Linux engine:

```powershell
docker build --target runtime -t aether:packaging .
pwsh -NoProfile -File scripts/test-container.ps1 -SkipBuild
```

The script needs PowerShell 7.4 or later. CI runs it too, in the `container` job.

The test runner first exports BuildKit's actual context and checks that required sources are included while host assets, bootstrap caches, environment files and private paths are excluded. It creates uniquely named fixture resources and writes their inventory under ignored `storage/app/aether-container-*`. It generates throwaway credentials/signing keys, starts fresh PostgreSQL 18, Mailpit and Adobe S3Mock, and runs ordinary migrations only inside that fresh database. Dependency services have an internal network; web additionally has a bridge with an ephemeral port bound only to 127.0.0.1. It never mounts the real environment, keys or private storage. Resources and data remain for review; cleanup needs approval.

S3Mock's test-only filesystem overlay accepts its self-signed TLS certificate. The runtime image keeps the existing HTTPS/private-storage checks. Mock storage does not establish real bucket policy, encryption, isolation or presigned-URL enforcement. The test-only front controller and encrypted bounded job exercise in-flight shutdown; neither is included in the runtime image. Use a separate staging suite to validate actual TLS, SMTP, private-bucket policy and protected downloads.

The final image's explicit source copies and allowlisted context exclude local environment files, Git, instructions/guides, host dependencies, cached configuration, keys, storage, logs and reports. The nonsecret `.env.example` is available only to the test stage, not runtime. Never upload Render secret files under allowlisted source paths. Immutable PHP, Node and Composer base digests are recorded in Dockerfile; rebuild/review image OS advisories as part of release maintenance. No dependency update occurs during build. The `context-audit` target lets reviewers export the exact permitted build context separately.

## Shared Render configuration

Before an approved Blueprint setup, create an environment group named `aether-runtime` in the Render dashboard and populate it with the reviewed values below. The template references this existing group from both services; it does not create or manage the group. Scope it to the intended environment and do not reuse production secrets in staging.

Render ignores `sync: false` variables inside environment groups, so secret placeholders there do not prompt for or populate values. Keeping one manually populated group ensures web and worker receive identical keys and shared-service configuration. See [Render's environment-group restrictions](https://render.com/docs/blueprint-spec#environment-groups) and [group setup instructions](https://render.com/docs/configure-environment-variables#creating-an-environment-group).

| Group setting | Required value |
| --- | --- |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `LOG_CHANNEL` | `stderr` |
| `DB_CONNECTION` | `pgsql` |
| `DB_SSLMODE` | `require` |
| `SESSION_DRIVER` | `database` |
| `SESSION_SECURE_COOKIE` | `true` |
| `CACHE_STORE` | `database` |
| `QUEUE_CONNECTION` | `database` |
| `DB_QUEUE` | `default` |
| `DB_QUEUE_RETRY_AFTER` | `90` |
| `MAIL_MAILER` | `brevo`, or `smtp` for any other mail server |
| `AETHER_PRIVATE_DISK` | `private_s3` |
| `TRUSTED_PROXIES` | `*`, if visitors can reach the container only through the host's proxy |

Supply the environment-specific `APP_URL`, existing approved `APP_KEY`, `PASSPORT_PRIVATE_KEY`, `PASSPORT_PUBLIC_KEY`, `BREVO_API_KEY` (for `smtp` instead `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME` and `MAIL_PASSWORD`), `MAIL_FROM_ADDRESS`, `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET` and `AETHER_STORAGE_PREFIX` in that same group. Use the canonical HTTPS issuer for `APP_URL`. Keep actual values out of source control; do not generate or rotate real keys during setup without separate approval. Any optional trusted-key ring, Passport payload-encryption key, SMTP scheme or S3-compatible endpoint settings also belong to the same reviewed group when applicable.

The template supplies `DB_URL` separately to each service from the same managed database. Do not override it with a different database in the group or a service. Group creation, actual values, resources and activation remain separately approved deployment work; this documentation does not perform that setup.

## Runtime roles

| Role | Runs |
| --- | --- |
| `web` (default) | nginx and PHP-FPM |
| `worker` | `queue:work` and `schedule:work`. Start exactly one |
| `release` | `php artisan migrate --force`, then exits. Only when someone starts it by hand, for an approved database with a backup |

Before `web` and `worker` start, the entrypoint runs `deployment:check` and builds the package, config, route and view caches inside that container. If a step fails, the log says which one, and for a wrong setting its name but never its value. It never migrates, seeds, clears the shared cache or creates keys. Do not mount a shared `bootstrap/cache`: it holds secrets.

Every role needs the same runtime APP_KEY, Passport active pair/trusted key configuration, HTTPS APP_URL/canonical issuer, PostgreSQL DB_URL (not DATABASE_URL), database sessions/cache/queues, SMTP configuration and private_s3 bucket/prefix/credentials. Supply keys using the application's existing PEM environment settings or reviewed runtime secret files. Never use Docker build arguments for secrets or generate replacement production keys on startup. Configure SESSION_SECURE_COOKIE=true, LOG_CHANNEL=stderr, DB_QUEUE=default and DB_QUEUE_RETRY_AFTER=90. Preflight validates local configuration/key material without contacting SMTP/S3 or writing records. Supply and validate real provider configuration separately.

nginx listens on `PORT` (default 10000, from 1024 to 65535). The base image also declares port 9000, which nothing uses: do not publish it. nginx serves the files in `public` and passes everything else to `index.php` through a private socket. It refuses dotfiles, except `.well-known`, and every address that ends in `.php`. Everything runs as `www-data`, which cannot change the application's files.

PHP-FPM runs at most 10 processes, and each may use up to 256 MB. Change `pm.max_children` only after a load test on the chosen plan.

## Logs

Everything goes to the container's output:

- **Access log**, one JSON line per request: time, method, path, status, seconds and the `X-Request-Id` of the response. Query strings are never logged, and neither are the secret parts of password reset and email verification links. The visitor's address is left out. Successful `/up` and `/ready` checks are not logged.
- **Aether's own errors**, with the same request ID, but without the original message.
- **PHP fatal errors**, with file and line.
- **nginx**: only trouble with nginx itself. Its messages about single requests quote the full address, so they stay off; the access log shows the status.

A new route with a `{token}` or `{hash}` in its address needs a line in the `map` of `nginx.conf`. `ContainerConfigurationTest` fails without it.

## Health, worker and shutdown

`/up` is liveness. `/ready` returns fixed Ready/200 or Unavailable/503 without sessions or diagnostic details. Its SELECT 1 runs in a separate CLI process with a three-second total deadline, two-second connection timeout and one-second statement timeout. Credentials travel on stdin, never arguments. The answer is kept for ten seconds in a file inside the container and only one check runs at a time, so an outage shows after at most ten seconds and nobody can start many checks. Readiness is not a full dependency check or token-issuance permission.

The worker uses the `default` queue in the database with timeout 60, tries 3, backoff 30 and sleep 3; job-specific limits still apply. The scheduler runs one task, the weekly `cleanup:run` (Sunday 03:20 UTC), which also erases accounts due for deletion. A cleanup missed during a restart waits a week, or can be run by hand.

The host must restart a container that stops: `web` and `worker` stop on purpose when one of their two processes ends, for example after a lost database connection.

All roles stop on SIGTERM. nginx finishes its requests before PHP stops; the worker finishes its current job and a running cleanup. After 110 seconds the rest is cut off, so give both services a shutdown time of 120 seconds. A deployment is not atomic: update both services to the same version, and migrate first. Jobs can run more than once.

The Render example has manual deployment and region/compute placeholders. Do not activate it before approving resources, costs, domain/proxy trust, TLS, shared secrets/bucket configuration, backup/restore and migration ownership. Git publication, hosted CI changes, deployment and production readiness are separate boundaries.
