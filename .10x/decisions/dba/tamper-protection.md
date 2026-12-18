# dba: tamper-protection
No schema change. New post-meta value `_cmo_health = tampered`. New option `cmo_integrity` (autoload=no). Record meta gains `sig` and `version: 3`. Signing pass re-uses the 200-per-request backfill (no long locks). Uninstall deletes the option, cron event and marker file (in wp-content).
