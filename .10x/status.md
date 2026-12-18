# Status
- Feature: `tamper-protection` (approved by user 2026-12-18)
- Phase: Delivery Complete (awaiting merge + GitHub release v1.3.0 with checksums.json)
- Tasks:
  - [x] T1 Build script + checksums.json (tools/build-release.php)
  - [x] T2 CMO_Integrity: hash plugin files, compare with bundled list
  - [x] T3 Opt-in GitHub checksum comparison (setting, HTTPS via CMO_Http)
  - [x] T4 Schedule daily check, on-demand AJAX, run after upgrade; admin notice + log
  - [x] T5 Record signing (HMAC) in CMO_Media_Offload save/get; tampered handling
  - [x] T6 Upgrade backfill signs legacy records; "Trust current records" action
  - [x] T7 UI: Health & Repair card, General setting, Media Library badge
  - [x] T8 Tests (integration), Plugin Check, docs/readme/changelog, version 1.3.0

## Feature `media-backup` (2026-12-18)
- [x] Built, tested (117/117), debugged, documented. Version 1.4.0.
