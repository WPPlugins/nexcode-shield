# Security Policy

## Supported versions

| Version | Supported |
| ------- | --------- |
| 1.0.x   | Yes       |

## Reporting a vulnerability

Please report security issues **privately**. Do not open a public issue for
suspected vulnerabilities.

- Email the maintainer (see the plugin header `Author URI`) with:
  - A clear description and impact.
  - Steps to reproduce.
  - Affected plugin, WordPress, and PHP versions.

You will receive an acknowledgement, and a fix or mitigation plan will be
coordinated before any public disclosure.

## Scope and honest limitations

This plugin provides an **administrative access restriction** layered on top of
WordPress authentication. It does **not**:

- Replace strong passwords, MFA, or correct capability assignment.
- Prevent stolen-cookie, session-hijacking, or compromised-account attacks.
- Guarantee behavior with custom authentication providers, alternative session
  managers, or multi-server deployments without a shared, persistent session store.

Idle enforcement depends on `WP_Session_Tokens`. In environments where that API
is unavailable or where sessions do not persist consistently across requests,
enforcement may be degraded; the Diagnostics screen reports such conditions.
