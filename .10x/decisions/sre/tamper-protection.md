# sre: tamper-protection
Signals: red admin notice + activity-log "error" entries; Health & Repair > Security counts. Daily cron `cmo_integrity_check` (WP-Cron: low-traffic sites need a real cron). Runbook: files modified → reinstall official zip → Check plugin files now; records tampered → investigate DB access, restore records or Trust current records after salt changes.
