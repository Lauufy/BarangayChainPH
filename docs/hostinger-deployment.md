# Hostinger beta alongside Render

Render remains the live-test site. Hostinger is a separate beta installation.
Use a new hostname, Supabase project, private bucket, application key, issuer
wallet and server-side credentials. Never point the Hostinger worker at Render's
jobs table. Keep the Render domain, current DNS, application key, storage and
existing permit links intact.

## Prepare the beta environment

1. Use a Linux VPS with Docker Engine, the Compose v2 or later plugin and a
   host HTTPS reverse proxy. Use a clean checkout of the reviewed revision.
   Do not copy a developer working directory or Render's environment file.
2. Outside the checkout, create a restricted directory at
   `/etc/barangaychain`. Store the server environment in `beta.env` with mode
   0600. Keep the Supabase database CA certificate at `postgres-ca.crt`.
   The CA is public and must be readable by www-data inside all three containers.
   Restrict access to the VPS and Docker daemon. Docker administrators can read
   container environment variables. Do not share unredacted Compose output.
3. Record the expected **beta** project reference independently in the
   deployment shell. Compare against Render's project reference before use.
   The preflight checks internal consistency. It cannot determine whether an
   operator supplied Render's reference for all settings.
4. Use a separately authorized and funded Sepolia issuer. Reusing the Render
   signing account across independent queues can cause nonce conflicts.
   A shared registry also shares its pause state and owner controls. Coordinate
   those operations and use a separate registry if independent controls are
   required. Do not put owner or Mainnet keys on the VPS. Authorizing a new
   issuer is a separate on-chain operation requiring approval.
5. Verify that the beta database schema, RLS policies, private storage policies,
   and initial staff access have been reviewed. Test backups and restoration of
   PostgreSQL, private objects, the app-storage volume and keys independently.
   Automatic migrations and configurable retention/purge jobs are disabled in
   this Compose profile. The existing staged-file cleanup schedule still runs.

## Settings

Use `.env.example` as a list of names. Supply actual values only in the
restricted runtime file. Use single quotes around values containing literal
dollar signs or hashes as appropriate for Compose env files.

- Set APP_URL to the final lowercase HTTPS origin, without a path or port.
  Set a unique Laravel APP_KEY and leave SESSION_DOMAIN unset for host-only cookies.
  Set TRUSTED_PROXIES to the specific address used by the host proxy as seen
  inside the container. Have the proxy replace incoming forwarding headers.
- Set DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD separately.
  Use the beta project's direct host or Supabase session pooler on port 5432.
  Pooler usernames must end in a dot followed by the beta project reference.
  Compose clears DB_URL and pins verify-full with the mounted CA. Verify the
  certificate chain and hostname against the actual endpoint before launch.
- Supply the beta project's SUPABASE_S3_KEY, SUPABASE_S3_SECRET,
  SUPABASE_S3_REGION, SUPABASE_S3_BUCKET and HTTPS SUPABASE_S3_ENDPOINT
  ending in /storage/v1/s3. Use the existing private storage integration.
- Supply BLOCKCHAIN_SEPOLIA_RPC_URL, BLOCKCHAIN_SEPOLIA_CONTRACT and
  BLOCKCHAIN_SEPOLIA_ISSUER_KEY, or the existing unprefixed network fallback
  settings. Omit unused named overrides. Set BLOCKCHAIN_DEPLOY_TX,
  BLOCKCHAIN_DEPLOY_OWNER and BLOCKCHAIN_DEPLOY_VERSION for the intended
  registry. Independently check the current owner and reviewed bytecode against
  [the deployment evidence](blockchain-deployment.md). The web container
  validates and synchronizes the registry on every startup. This writes beta
  deployment and audit rows. The scheduler receives no issuer key.
- Configure beta-only mail, CAPTCHA and SMS settings, with test recipients
  during smoke testing. Omit Windows executable paths. Compose sets the Node
  path, production mode, secure encrypted sessions, beta permits, database
  queue and cache, and disables Mainnet writes.

## Build and check without launching Laravel

Run from the checkout on the VPS. Replace the reference placeholder first.
Use an empty interpolation file so Compose does not automatically read a local
Laravel .env file. The services still receive /etc/barangaychain/beta.env.

```sh
export BETA_PROJECT_REF='replace-with-beta-project-ref'
beta_compose() {
    docker compose --env-file /dev/null -f compose.hostinger.yml "$@"
}
beta_compose config --quiet
beta_compose build app
beta_compose run --rm --no-deps --user www-data app /usr/local/bin/start-app.sh check
beta_compose run --rm --no-deps worker php -d extension=pcntl -r 'exit(extension_loaded("pcntl") ? 0 : 1);'
```

The offline check validates settings and CA file readability. It does not
authenticate credentials, verify DNS, test the TLS handshake or check issuer
funding. Use a clean host configuration without HOSTINGER_ENV_FILE or
HOSTINGER_DB_CA overrides unless explicitly selecting alternate protected paths.

## Approved launch only

Have the database operator review migration status and approve any required
schema changes separately. Do not run a fresh migration or reset an existing
database. Confirm the project identity and an empty or reconciled beta queue
before starting the services. A worker can sign transactions as soon as it starts.

```sh
beta_compose run --rm --no-deps --user www-data app php artisan migrate:status
beta_compose up -d --no-build app
beta_compose ps
curl -fsS http://127.0.0.1:10000/up
beta_compose up -d --no-build worker scheduler
beta_compose ps
beta_compose exec scheduler php artisan schedule:list
beta_compose exec worker php artisan queue:failed
```

Route only the beta hostname through the host proxy to 127.0.0.1:10000.
Terminate HTTPS at the proxy and forward the correct host, scheme and client IP.
Keep the app port private. The app health check covers HTTP only. Compose starts
the CLI services after web health succeeds on initial startup. Docker restarts
exited services independently, including normal hourly worker recycling.
A running process alone does not prove progress. Check worker completion,
failed jobs and schedule execution separately, including after a VPS reboot.

Before inviting residents, confirm the beta banner, private file access,
staff authorization, OTP delivery, approval, OCR, PDF watermark, real phone
QR destination, modified-file rejection, ledger receipts and simulated release.
Use synthetic data. Obtain approval before any hosted writes or transactions.

## Stop and rollback

Pause intake and allow current transactions to finish. Stop the scheduler and
worker first with `beta_compose stop scheduler worker`, then stop the web service
with `beta_compose stop app`. The grace period is 180 seconds for a 120-second
job timeout and 150-second queue retry interval. Check pending transaction
hashes and receipts before any retry. Keep the named volume and database.
Rebuild the prior reviewed revision with the same beta configuration after
checking schema compatibility. Never redirect beta users or queued jobs to
Render. Restore only through an approved recovery procedure.

Render continues to use the default Dockerfile command, its own PORT,
RUN_MIGRATIONS policy and existing in-container worker and scheduler. Do not
apply Hostinger Compose settings or the HOSTINGER_BETA build argument to Render.
If Render auto-deploys the repository, review the Docker build in staging before
merging or pushing to its deployment branch.
