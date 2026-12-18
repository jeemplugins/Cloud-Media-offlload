# sde: tamper-protection
Built (as planned, ADR-001/002):
- includes/class-integrity.php: build_manifest/hash_tree/parse_manifest, opt-in remote_manifest (GitHub release asset via CMO_Http, redirects followed over HTTPS), run() → option cmo_integrity, daily cron, red admin notice, log on status change.
- includes/class-media-offload.php: sign() HMAC over provider + (rel,id,url); get_record verifies, get_record_raw for trust; flag_tampered (health=tampered + log once); signed marker file at WP_CONTENT_DIR/.loom-cloud-media-offload-records-signed.php (first draft used the uploads folder; moved after review because `upload_path` is a database option); trust_all_records().
- includes/class-encryption.php: mac() with HKDF key from CMO_ENCRYPTION_KEY or AUTH salts.
- includes/class-plugin.php: integrity schedule/run on upgrade; signing pass via existing backfill, marker written when done; fresh installs marked at activation.
- Admin: General tab opt-in checkbox; Health & Repair Security section (file status + affected files, Check now, record status + Trust current records with confirm); Media Library "Tampered - served locally" badge; stats count tampered.
- tools/build-release.php: builds zip + checksums.json from committed files only; refuses on uncommitted changes.
Deviations: design said unsigned records accepted "until backfill"; implemented with a filesystem marker (not DB) so a DB-only attacker cannot reopen the legacy path — recorded in ADR-002 consequences.
Tech debt: none new. Residual risk: if wp-content loses the marker file, the next admin load re-signs records whose signature was stripped (needs file access too).
