# Security deployment notes

## Application changes

- Passwords created or changed in the application use PHP's `password_hash()` API. Existing SHA-256 demo hashes are accepted only for migration at successful login, then replaced with a modern password hash.
- Sessions use strict ID handling, cookie-only transport, `HttpOnly`, `SameSite=Lax`, and a `Secure` cookie when the configured application URL is HTTPS. Login regenerates the session ID; logout is a CSRF-protected POST and clears the cookie.
- All application POST forms require a session CSRF token. Student, user, course, semester-result, and course-grade deletes now use POST instead of state-changing GET links.
- PHP responses include basic browser security headers. HTTPS enforcement is enabled by setting `APP_BASE_URL` to the site's HTTPS origin (for example, `https://example.com`, without an `/Ahmad` suffix). The install path is detected from the project location under the document root; set `APP_BASE_PATH` only when the site intentionally runs in a subdirectory.
- Database credentials can be supplied with `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASS`. Set `DB_SSL_CA` to a trusted CA bundle to enable certificate-verified TLS for a remote MariaDB connection.
- Uncaught errors are logged and shown as a generic message by default. Set `APP_DEBUG=true` only on the local development machine when debugging.

## Steps before using real student data

1. Apply `database/migrations/20261114_security_hardening.sql` to an existing database. Fresh installations already get the wider password-hash column from `database/schema.sql`.
2. Keep this XAMPP instance restricted to the local development machine. For a hosted deployment, configure Apache TLS, set `APP_BASE_URL=https://your-domain`, restart PHP/Apache if environment settings changed, and verify that HTTP requests redirect to HTTPS. Keep the project files directly in `public_html` for a root-domain install. Apache's `mod_ssl` must be configured with a valid certificate and private key.
3. Replace the local `root`/blank-password database connection with a dedicated MariaDB account restricted to this database. Use `DB_SSL_CA` and a server certificate when the database is on another host.
4. Encrypt the Windows volume that contains `C:\xampp\mysql\data` and encrypt database backups, storing recovery keys separately. For server-side MariaDB tablespace encryption, configure and verify MariaDB's key-management plugin first; keep keys outside the database and test restore before relying on it.
5. Upgrade the installed MariaDB 10.4.32 before any internet-facing deployment. MariaDB 10.4 maintenance ended in June 2024, so it no longer receives security fixes.
6. Replace seeded demo accounts and passwords before deployment. The schema retains SHA-256 hashes for those demo accounts solely so existing sample logins can be upgraded on their first successful login.

## Remaining verification

After Apache and MariaDB are configured, verify HTTPS redirect and certificate validation, cookie flags, database TLS, encrypted volume and backup restore, login migration for a legacy account, CSRF rejection without a token, and role-based access on every mutating route. These checks depend on the actual local XAMPP and deployment configuration and are not asserted by the application code alone.
