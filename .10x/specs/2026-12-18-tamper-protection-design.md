# Spec: tamper protection (2026-12-18)
Approved by the user in conversation on 2026-12-18.

## Scope (user-selected threats)
1. Modified plugin files. 2. Tampered media records in the database.
Out of scope (user did not select): settings-change audit, release-zip checksum publishing as a standalone feature (the checksums file is still attached to releases because the opt-in check needs it).

## 1. Plugin file integrity
- Build: `tools/build-release.php <version>` makes `loom-cloud-media-offload-<ver>.zip` and `checksums.json` (`{plugin, version, algorithm: sha256, files: {path: hash}}`); the JSON is inside the zip and is attached to the GitHub release `v<ver>` as `checksums.json`.
- Check: hash every file under the plugin folder (except `checksums.json`); report changed, missing, unexpected (extra) files; extra `.php` flagged as most serious.
- Opt-in setting "Compare with the checksums published on GitHub" (default off): GET `https://github.com/jeemplugins/Cloud-Media-offlload/releases/download/v<ver>/checksums.json` through CMO_Http (HTTPS only, redirects to GitHub's download host). Differences between remote and bundled lists mean the bundled list was altered; remote is then authoritative.
- When: daily cron, "Check plugin files now" button, after plugin upgrade.
- Output: option `cmo_integrity` (status, time, counts, up to 50 file paths, source); admin notice for `manage_options` on admin screens while status is `tampered`; activity log entry on each status change.
- No manifest (development copy): status `unavailable`, no alarm.
- Alert only. Never deactivates.

## 2. Signed media records
- `sig` = HMAC-SHA256 over canonical JSON of provider + sorted files (rel, id, url), key = HKDF(CMO_ENCRYPTION_KEY or wp_salt('auth'), 'loom-cloud-media-offload/records/v1').
- save_record signs. get_record verifies with hash_equals. Missing sig = legacy: accepted until the upgrade backfill signs it. Invalid sig = tampered: record not returned for serving/repair/delete; `_cmo_health` = `tampered`; logged once.
- "Trust current records": admin-only, nonce, confirm dialog; re-signs all records as they are now.

## Testing
Integration suite: modified/missing/extra file detection, remote mismatch, unavailable state, signed record round trip, DB-edited URL rejected and served locally, tampered record not deleted from cloud, legacy record backfilled, trust action. Plugin Check clean. WordPress 7.1.5.
