# Security Policy

Loom Cloud Media Offload moves a site's media library to cloud storage and keeps the keys to that storage. We treat its security as seriously as the files it protects. This page explains how to report a vulnerability, what happens after you do, and how the plugin is built to keep your site and your storage safe.

## Reporting a vulnerability

**Please do not report security problems in public GitHub issues, pull requests, discussions, forums or social media.** A public report puts every site that runs the plugin at risk before a fix exists.

Send your report by email to **jassim.mohammad@jeemplugins.com**, with the subject line `SECURITY: Loom Cloud Media Offload`. If that address doesn't respond within the times below, write to **loomcloud.media@jeemplugins.com** as well.

A good report includes:

- the plugin version, WordPress version and PHP version;
- the storage provider involved, if any (Amazon S3 or an S3-compatible service, Google Drive, Dropbox, OneDrive);
- what an attacker can do, and what access they need first (for example: no login, a Subscriber account, an Administrator account, database access, file access);
- exact steps to reproduce, with a proof of concept if you have one;
- the affected file and line, if you know them;
- whether the problem is already public or known to anyone else.

Never include real access keys, tokens or other people's data in a report. Redact them.

## What happens next

| Step | Target time |
|---|---|
| We confirm we received your report | within 3 working days |
| We tell you whether we can reproduce it, and how serious we think it is | within 10 working days |
| We release a fix for a confirmed critical or high-severity issue | within 30 days |
| We release a fix for a medium or low-severity issue | in the next planned release, normally within 90 days |

We keep you updated while we work on it. When the fix is released, we credit you in the changelog and release notes by the name or handle you choose, unless you prefer to stay anonymous.

Please give us the time above to release a fix before you disclose the issue publicly. If we miss these times without explanation, you are free to disclose.

## Supported versions

Security fixes are released for the latest version only. Always update to it.

| Version | Supported |
|---|---|
| 1.4.x | Yes |
| 1.3.x and earlier | No: update to 1.4.x |

The plugin needs WordPress 5.5 or later and PHP 7.4 or later. Versions of PHP or WordPress that no longer receive security updates from their own projects are not supported, even if the plugin still runs on them.

## Safe harbour

We will not take legal action against, or ask anyone else to take action against, people who research and report in good faith. Good faith means you:

- test only on sites and storage accounts you own, or have written permission to test;
- do not access, change, delete or keep other people's data beyond the minimum needed to show the problem;
- do not degrade the service for anyone else (no denial-of-service testing, spam or social engineering);
- give us reasonable time to fix the issue before you disclose it.

## Scope

**In scope:** the code in this repository and in the official release zips from jeemplugins.com and https://github.com/jeemplugins/Cloud-Media-offlload/releases.

**Out of scope:**

- vulnerabilities in WordPress core, other plugins, themes, PHP, the web server or the storage providers themselves (please report those to their owners);
- attacks that need an account that can already do the same thing legitimately, such as an Administrator who can install plugins or edit PHP files;
- missing security headers, clickjacking on pages without sensitive actions, or other findings with no practical impact;
- results from automated scanners without a working proof of concept;
- issues that only affect modified copies of the plugin or copies not obtained from the official sources above.

If you're not sure whether something is in scope, report it anyway.

## How the plugin protects your site

This section describes the security design, so researchers know what is intended and site owners know what they get.

### Network: HTTPS only

- All network traffic goes through a single class, `CMO_Http`. No other part of the plugin makes requests.
- Only `https://` URLs are allowed, on every redirect hop. A plain `http://` request is refused, never downgraded.
- TLS certificate verification is always on. It stays on even if another plugin disables it for the whole site with the `https_ssl_verify` filter.
- URLs that resolve to private or loopback addresses are refused, so the plugin can't be used to reach your internal network (server-side request forgery).
- When a redirect leads to a different host, the `Authorization` header is dropped, so storage credentials never go to a third party.
- Provider error messages are shortened before they are logged, so keys and tokens don't end up in logs.

### Stored secrets

- Access keys, secret keys and OAuth tokens are encrypted in the database with AES-256-GCM, which detects any change to the encrypted value.
- The encryption key comes from the `CMO_ENCRYPTION_KEY` constant if you define it in `wp-config.php`. Otherwise it is derived from your site's WordPress authentication salt.
- Each use (settings, record signing) gets its own key, derived with HKDF-SHA256.
- Secrets are never sent back to the browser. Settings screens show only whether a value is saved.
- Settings exports and backups always remove secrets.

### Connecting cloud accounts (OAuth)

- Google Drive, Dropbox and OneDrive connect through the OAuth 2.0 authorization-code flow with PKCE.
- A random, single-use `state` value, stored server-side and deleted on first use, protects the callback against cross-site request forgery.

### Admin screens and actions

- Every screen, AJAX action and form handler requires the `manage_options` capability (Administrators).
- Every action that changes something is protected by a WordPress nonce.
- All input is sanitised and validated, and all output is escaped.

### Media records cannot be faked

- Each offloaded file's record (provider, path and public URL) is signed with HMAC-SHA256, using a key derived from `wp-config.php` and not stored in the database.
- If someone edits a record directly in the database, its signature no longer matches. The record is then ignored, the file is served from your own server, it is never used to delete cloud files, and it is flagged **Tampered** on the Health & Repair screen.
- Without access to `wp-config.php`, an attacker who can write to the database can't redirect your images to a server they control, or trick the plugin into deleting your files.

### Plugin files cannot be changed silently

- Every release includes `checksums.json`, a SHA-256 checksum for each plugin file. It is generated from committed code only.
- The plugin checks its own files daily, after every update, and when you click **Check plugin files now**.
- Changed, missing or unexpected files raise a red alert on the admin screens, listing each file.
- **Optional, off by default:** the plugin can also compare your files with the `checksums.json` attached to the official GitHub release. This catches an attacker who changed both the files and the bundled checksum list.

### Files stay available

- A file is only served from the cloud after the plugin has fetched it over its public HTTPS link and confirmed the content is correct.
- If a cloud copy breaks, the plugin falls back to the local copy and repairs the link.
- Local copies are never deleted until the cloud copy has been verified.

### Backups

- Backups are built in a folder that blocks web access (`index.php`, `.htaccess` and `web.config` are all in place), under a random 32-character file name.
- The file name never reaches the browser. Downloads go through an Administrator-only, nonce-protected handler.
- Backups are deleted automatically after 24 hours, when you click **Delete**, and when the plugin is uninstalled.

### Uninstall

Deleting the plugin (not just deactivating it) removes its settings, stored secrets, logs, scheduled tasks, backup files and per-file records from your site. Files already in your cloud storage are left there.

**Before you delete the plugin**, use Health & Repair → **Copy files back to this server** if the plugin removed any local copies. Otherwise those images will stop loading on your site.

## Hardening tips for site owners

1. **Set your own encryption key.** Add this line to `wp-config.php`, with a long random value of your own:

   ```php
   define( 'CMO_ENCRYPTION_KEY', 'replace-with-at-least-32-random-characters' );
   ```

   This keeps your stored secrets and record signatures safe even if your WordPress salts are ever exposed or changed. Set it once and keep it: changing it makes the plugin unable to read saved keys (you'll need to enter them again) and marks existing records as tampered until you click **Trust current records**.
2. **Give the plugin the least access it needs.** Create a storage user or app that can only reach the one bucket or folder the plugin uses, with no account-wide rights.
3. **Turn on the GitHub file comparison** (Loom Cloud → General → *Compare plugin files with the checksums published on GitHub*) if your server can reach github.com.
4. **Act on red alerts.** A plugin file alert or a "Tampered" record means something changed that the plugin didn't change. Reinstall the plugin from an official source, change your storage keys and check your site for other changes.
5. **Keep WordPress, PHP and all plugins up to date**, and limit who has Administrator accounts.
6. **Install only official copies** from jeemplugins.com or the GitHub releases page. Copies from other sites may have been modified.

## Security contacts

- Vulnerability reports: jassim.mohammad@jeemplugins.com
- General support: loomcloud.media@jeemplugins.com
- Plugin page: https://jeemplugins.com/cloud-media-offload
