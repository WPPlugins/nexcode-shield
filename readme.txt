=== Nexcode Shield ===
Contributors: mostafijemon
Tags: security, admin, session, auto-logout, inactivity
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Server-enforced idle auto-logout for admin sessions, plus a safe, authorized administrator username-management workflow with audit logging.

== Description ==

Nexcode Shield reduces the risk of unattended
administrative sessions. It has two independent modules.

**Idle Auto-Logout**

* Configurable idle timeout (5–120 minutes, default 15).
* The idle deadline is enforced on the **server** for every protected request —
  a browser timer alone cannot bypass it.
* Lightweight activity detection and an accessible warning dialog with countdown.
* "Stay logged in" sends a nonce-checked, server-verified activity confirmation.
* Multiple-tab coordination; background requests do not keep a session alive.
* Role scope: administrators only (default), admins + editors, or selected roles.

**Administrator Username Management**

* Authorized, confirmed, audited workflow to change a user's login name.
* Validation, uniqueness check, optional reauthentication.
* Preserves user ID, roles, capabilities, metadata and content ownership.
* Invalidates affected sessions safely and re-issues the acting admin's session.

**Security honesty.** This plugin adds an administrative access restriction on top
of normal WordPress authentication. It does not replace strong passwords, MFA, or
correct capabilities, and does not prevent stolen-cookie or compromised-account
attacks. Changing a username is not a brute-force defense.

The plugin never stores raw session tokens, passwords, or cookies, and never
exposes session data in HTML, JavaScript, logs, or REST responses.

== Installation ==

1. Upload the plugin to `/wp-content/plugins/nexcode-shield/`.
2. Activate it through the Plugins screen.
3. Visit Nexcode Shield → Session Security to configure the idle policy.

If you ever lock yourself out through a misconfiguration, add
`define( 'SAALSG_DISABLE', true );` to wp-config.php, fix the policy, then remove it.

== Frequently Asked Questions ==

= Does a browser timer control logout? =
No. The browser timer only drives the warning dialog. The server computes and
enforces the idle deadline using the WordPress session token record.

= Will background AJAX or Heartbeat keep me logged in forever? =
No. Only genuine navigation and explicit activity confirmations refresh the
deadline. Background requests are checked but never extend the session.

= Does changing a username keep my posts? =
Yes. The user ID and all content ownership are preserved; only `user_login` changes.

== Changelog ==

= 1.0.2 =
* Fix network activation so every site gets the audit table, capability, and defaults.
* Initialize new sites when the plugin is network-active.
* Update Author URI to a working profile URL.

= 1.0.0 =
* Initial release: idle auto-logout, username management, audit log, diagnostics.

== Upgrade Notice ==

= 1.0.2 =
Fixes multisite network activation so all sites receive the audit table and management capability.

= 1.0.0 =
Initial release.
