# Security review: tamper-protection (2026-12-18)
## Threat model
- Attacker with file write access: can alter code. We detect (checksums) and alert; cannot prevent. With the GitHub comparison on, a forged bundled list is detected unless the verifier code itself is also replaced (documented limit of any in-plugin check).
- Attacker with database write only: cannot forge record signatures (key from wp-config); cannot reopen the unsigned-legacy path (completion marker is a file); cannot trigger cloud deletes through forged records; cannot make the site serve a foreign URL.
## Review of new code
- AJAX `cmo_integrity_check`: nonce + manage_options. `admin_post_cmo_trust_records`: nonce + manage_options + confirm.
- Remote checksum fetch: fixed HTTPS URL (filterable), CMO_Http (HTTPS-only incl. redirects, cert checks forced, SSRF guard), 1 MB limit, strict JSON validation (64-hex hashes, no `..` paths); used for comparison only.
- File names from disk are escaped when shown (esc_html in view, wp_strip_all_tags in log).
- Signature comparison with hash_equals; HKDF context `records/v1` separate from the encryption key.
- Marker file is a PHP file containing only a comment (no output if requested over the web). Its path comes from WP_CONTENT_DIR, not from the database-controlled uploads location (finding from the GitHub Advanced Security review on PR #6, fixed with a regression test). If it cannot be written, an error is logged and older unsigned records stay accepted until it can.
## Residual risks (accepted)
- Losing the marker file lets the next admin load re-sign records whose signature was stripped (requires file access too).
- Salt rotation invalidates signatures → "Trust current records" (admin, confirmed).
Verdict: approved for release.
