# Changelog

All notable changes to this project are documented here. The format is based on
[Keep a Changelog](https://keepachangelog.com/) and this project adheres to
[Semantic Versioning](https://semver.org/).

## [1.0.2] - 2026-12-05

### Fixed
- Session warning CSS now loads on all admin screens where enforcement runs.
- Multisite uninstall removes options, tables, caps, and cron per site.
- Class filenames follow WordPress Coding Standards naming.
- Admin JS strings are localized; username length check no longer needs mbstring.
- Debug mode shows remaining idle seconds in the admin footer.

## [1.0.1] - 2026-12-05

### Fixed
- Network-wide activation now initializes every site (audit table, capability, defaults, cron).
- Newly created sites are initialized when the plugin is network-active (`wp_initialize_site`).
- Author URI updated to a resolvable profile URL.

## [1.0.0] - 2026-10-15

### Added
- Server-enforced idle auto-logout keyed to the WordPress session token record.
- Lightweight browser activity detection with an accessible warning dialog and countdown.
- Nonce-checked "Stay logged in" server-verified activity confirmation endpoint.
- Read-only status endpoint and Heartbeat/REST idle enforcement.
- Multiple-tab coordination via `BroadcastChannel` (timestamps/flags only).
- Role scope controls (administrators only / admins + editors / selected roles).
- Authorized administrator username-management workflow with validation,
  uniqueness checks, optional reauthentication, a narrowly-scoped prepared update,
  post-write verification, safe session invalidation, and audit logging.
- Audit log table with search, filtering, pagination, and retention cleanup cron.
- Real environment/compatibility diagnostics.
- Six-screen admin dashboard (Overview, Session Security, Username Management,
  Activity Logs, Settings, Diagnostics).
- Framework-free clickable UI prototype under `prototype/`.
- Recovery kill switch via `SAALSG_DISABLE`.
- Translation-ready strings and `uninstall.php` cleanup (single-site and multisite).
