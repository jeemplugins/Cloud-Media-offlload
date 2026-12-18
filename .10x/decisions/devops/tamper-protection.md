# devops: tamper-protection
Release: `php tools/build-release.php` on a clean, committed checkout → attach BOTH `dist/loom-cloud-media-offload-<v>.zip` and `dist/checksums.json` to GitHub release `v<v>` (the opt-in check downloads checksums.json from there). Rollback: reinstall the previous release zip; signatures stay valid (same key), the marker file stays.
