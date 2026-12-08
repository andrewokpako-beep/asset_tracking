# GitHub, Railway, and Supabase deployment

The app can use Supabase PostgreSQL when `DATABASE_URL` is set. Without it, local development continues to use the existing MySQL settings in `config.php`.

## Supabase

1. Create a Supabase project and copy its PostgreSQL connection URL. Use the direct database connection URL or a supported session pooler URL, with SSL enabled.
2. Run `schema.postgres.sql` once in the Supabase SQL Editor. It creates the current app tables, indexes, built-in roles, and privileges. This schema is for a fresh database.
3. To import a phpMyAdmin/MariaDB dump without a local PostgreSQL driver, generate `supabase_seed.sql` with `python tools/build_supabase_seed.py "C:\path\to\asset_tracking.sql"`, then open that file and run it in the Supabase SQL Editor. The script truncates the AssetTrack tables before importing the dump, so take a Supabase backup first. It omits the local Google OAuth client ID/secret/configuration and localhost redirect URI; configure Google sign-in for the deployed domain separately. The generated seed file contains company and user data and is excluded from Git.
4. Alternatively, to copy directly from the local MySQL database, configure the source MySQL values in `config.php` (or the `ASSET_DB_*` environment variables) and set `DATABASE_URL` in your local shell. First run `php tools/migrate_mysql_to_postgres.php --dry-run` and check the row counts. Then run `php tools/migrate_mysql_to_postgres.php --replace-target` to replace the Supabase table data with the MySQL records. Back up Supabase first.
5. Verify that the administrator and assets exist in Supabase before deploying.

The migration script imports only tables present in the source and copies columns shared by source and target, so newer target fields retain their defaults. It does not change the local MySQL database.

## GitHub and Railway

1. Commit and push this project to the GitHub repository you want Railway to deploy.
2. In Railway, create a project from that GitHub repository. Railway will build the included `Dockerfile` and use `railway.toml` for the health check.
3. Add these Railway variables:
   - `DATABASE_URL`: Supabase PostgreSQL URL (use `sslmode=require`).
   - `ASSET_QUERY_ENCRYPTION_KEY`: a new random secret, at least 32 bytes.
   - `ASSET_APP_URL`: the public Railway HTTPS URL after assigning a domain.
4. If Google sign-in is enabled, update the OAuth authorized redirect URI to the deployed domain and verify that the Google client credentials are configured in the app settings.
5. Open `/health.php`; it should return `ok`. Then sign in and verify a few assets, people, approvals, and reports.

Never commit `.env` or database credentials. `.env.example` contains placeholders only.

## Current limitation

This workspace does not have a PostgreSQL PDO driver or Docker available, so the Supabase SQL has been generated and PHP syntax checked but cannot be executed against PostgreSQL here. Apply it to a fresh Supabase project and review the resulting tables before moving production traffic.
