# Security audit: Loom Cloud Media Offload 1.2.0

Method: Claude Code `security-review` (two passes: a finding pass, then an
independent false-positive check of each finding against the plugin and
WordPress 6.9 core). Only findings with confidence 8/10 or higher are listed.

The requested "Cloudflare security-audit skill" does not exist in the plugin
catalogue; the Cloudflare plugin covers building on Cloudflare only.

## Vuln 1: Cloud object overwrite and deletion across attachments: `includes/class-media-offload.php:346`

* Severity: Medium (High on sites with "Delete the local copy" enabled)
* Category: authorization / insecure direct object reference
* Confidence: 8/10
* Status: **Fixed in 1.2.0**. See "Fix" below.
* Description: Cloud object keys were derived only from the file's path in
  the uploads folder (S3 key, Dropbox path; OneDrive replaced the same item).
  WordPress makes upload names unique by checking the local disk only, so
  once a file's local copy was deleted, a later upload with the same name in
  the same year/month folder received the same path and was written over the
  first attachment's cloud object. `on_attachment_deleted()` then deleted the
  shared object.
* Exploit scenario: a user with the Author role (`upload_files`) uploads
  `logo.png` into the month of the admin's offloaded `logo.png` (by attaching
  it to an own post with a back-dated publish date). The admin's logo URL now
  serves the Author's file. The Author deletes their attachment, which deletes
  the shared cloud object; the admin's only copy is gone. The same overwrite
  also happened by accident between two trusted users uploading the same file
  name in one month.
* Fix:
  1. `wp_unique_filename` filter: a new upload whose name is already used by
     an offloaded file in that folder gets a numbered name (`logo-1.png`).
  2. `offload_attachment()` refuses to upload to a path that belongs to a
     different attachment instead of overwriting it.
  3. `on_attachment_deleted()` never deletes a cloud object that another
     attachment still references.
  Covered by the integration test "Files with the same name never overwrite
  each other".

## Checked and found sound

* Capability and nonce checks on every admin-post, AJAX, OAuth and bulk
  action (`manage_options`; bulk actions use core's nonce plus per-item
  `edit_post`).
* OAuth: random per-user single-use state compared with `hash_equals`, PKCE,
  fixed authorization URLs, `wp_safe_redirect` back to the settings page.
* Output escaping in all admin views, notices, the activity log and the Media
  Library column; the admin script writes text only through `textContent`.
* Path handling: `..` and `.` segments removed; size names pass `wp_basename`.
* SSRF: HTTPS only, certificate checks forced, private/loopback addresses
  refused on every redirect hop, credentials dropped on cross-host redirects;
  endpoints are admin-only settings.
* SQL: every query uses `$wpdb->prepare()`; uninstall SQL is static.
* Crypto: AES-256-GCM with random nonces and an HKDF-derived key; secrets are
  never sent back to the browser.
