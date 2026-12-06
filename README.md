# Nexcode Shield

A lightweight, dependency-free WordPress plugin that reduces the risk of
unattended administrative sessions. It has two independent modules:

- **Idle Auto-Logout** — server-enforced idle logout for selected roles,
  with a lightweight browser activity detector and an accessible warning dialog.
- **Administrator Username Management** — a safe, authorized, audited workflow for
  changing a user's login name while preserving the account completely.

> **Security honesty.** This plugin adds an *administrative access restriction* on
> top of normal WordPress authentication. It does **not** replace strong
> passwords, MFA, correct capabilities, or protect against stolen cookies and
> compromised accounts. Changing a username is an account-management action, not a
> brute-force defense.

## Why server-side enforcement

A browser timer alone is not a security boundary — it can be paused, modified, or
blocked. This plugin stores a **last-activity timestamp inside the native
WordPress session token record** (`WP_Session_Tokens`) and computes the idle
deadline on the **server** for every protected request (admin pages, admin-ajax,
Heartbeat, and REST). The browser timer only drives the warning dialog and sends
*authorized* activity confirmations; it can never extend the deadline on its own.

The session token API already stores sessions keyed by a one-way hash of the raw
token. The plugin never stores raw tokens, passwords, or cookies, and never
exposes session data in HTML, JavaScript, logs, or REST responses.

## Features

- Configurable idle timeout (5–120 minutes, default 15) with presets.
- Server-authoritative deadline; client timer manipulation cannot bypass it.
- Optional, accessible "about to expire" warning with a real countdown.
- "Stay logged in" performs a nonce-checked, server-verified activity confirmation.
- Multiple-tab coordination via `BroadcastChannel` (timestamps/flags only — never tokens).
- Background requests (Heartbeat/autosave) do **not** keep a session alive.
- Role scope: administrators only (default), admins + editors, or selected roles.
- Authorized username change: validation, uniqueness, reauthentication,
  narrowly-scoped prepared update, verification, session invalidation, audit log.
- Audit log in a dedicated table with search, filter, pagination, retention.
- Real diagnostics for WP/PHP versions, session API, object cache, multisite, etc.
- Translation-ready, WordPress Coding Standards oriented, `uninstall.php` cleanup.

## Requirements

- WordPress 5.8+
- PHP 7.4+

## Installation

1. Copy this plugin folder into `wp-content/plugins/nexcode-shield/`.
2. Activate **Nexcode Shield** from **Plugins**.
3. Open **Nexcode Shield → Session Security**, enable idle logout, choose a
   timeout and role scope, and save.

## Recovery / anti-lockout

Safe defaults prevent most lockouts (minimum 5-minute timeout, administrators-only
default, baseline activity on first request). If a misconfiguration ever blocks
access, add this to `wp-config.php` to disable idle enforcement without
deactivating the plugin:

```php
define( 'SAALSG_DISABLE', true );
```

Reload any admin page, fix the policy in **Session Security**, then remove the line.

## The prototype

`prototype/index.html` is a fully clickable, framework-free UI prototype of all six
screens with a fresh/configured demo switch. **All operations in the prototype are
simulated** and never change real WordPress sessions or accounts.

## Documentation

See [`docs/`](docs/): architecture, security model, session management, username
management, UX/UI spec, design system, component library, wireframes, compatibility,
testing, and the release checklist.

## Security reporting

Please report vulnerabilities privately — see [`SECURITY.md`](SECURITY.md).

## License

GPL-2.0-or-later. See [`LICENSE`](LICENSE).
