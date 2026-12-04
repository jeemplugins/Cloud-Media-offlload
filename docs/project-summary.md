# Project summary: Loom Cloud Media Offload

WordPress plugin by Jassim Mohammad. Plugin page: https://jeemplugins.com/loom-cloud-media-offload.
Support: loomcloud.media@jeemplugins.com. Author: jassim.mohammad@jeemplugins.com.
Repository: github.com/jeemplugins/Cloud-Media-offlload (moved from github.com/bizzindexcom/cloud-media-offload).

## What the plugin does
Moves the WordPress Media Library to Amazon S3 (and S3-compatible: Cloudflare R2,
DigitalOcean Spaces, Backblaze B2, MinIO), Google Drive, Dropbox or OneDrive.
HTTPS only. Every file is loaded from its public link before the site uses it.
Local copies are deleted only after verification. Broken links fall back to the
local copy and are repaired hourly. Switching provider copies, checks, switches,
then deletes the old copy.

## Version history
| Version | Work |
|---|---|
| 1.0.0 | Original upload (commit deb43e8, unmodified) |
| 1.1.0 | Hardening: HTTPS-only HTTP layer, AES-256-GCM secrets, PKCE OAuth, verification, self-repair, Health & Repair tab, safe provider moves, content URL rewriting, chunked uploads, many provider bug fixes (commit c54d261) |
| 1.2.1 | WordPress.org Plugin Check clean (0 errors/warnings), tested up to WordPress 7.1, WP filesystem API for downloads |
| 1.2.0 | Renamed to Loom Cloud Media Offload; security fix for same-name files overwriting each other in the cloud; design-audit and consistency fixes; preconnect hint; new readme and user guide (commits 7a895a9, 9434a48) |

## Code map
- `loom-cloud-media-offload.php`: bootstrap, constants (CMO_VERSION, CMO_PLUGIN_PAGE, CMO_SUPPORT_EMAIL).
- `includes/class-http.php`: the only network layer (HTTPS only, cert checks forced, SSRF guard).
- `includes/class-media-offload.php`: offload/move, URL resolution with local fallback, content rewriting, unique file names, Media Library column and bulk actions.
- `includes/class-repair.php`: verify and repair, hourly cron, batches, stats, Test Connection self-test.
- `includes/class-verifier.php`: public HTTPS check of a file URL.
- `includes/class-settings.php`, `class-encryption.php`, `class-oauth-handler.php`, `class-admin-page.php`, `class-logger.php`, `class-s3-signer.php`.
- `includes/providers/`: S3, Google Drive, Dropbox, OneDrive adapters on a shared base.
- `admin/views/`, `admin/assets/`: settings screen (General, provider tabs, Health & Repair).
- Data keys (unchanged since 1.0 for compatibility): option `cmo_settings`, post meta `_cmo_offload`, `_cmo_file`, `_cmo_health`, `_cmo_pending`.

## Quality evidence
- 68 integration tests pass on WordPress 7.1.5 and 6.9.11 (`php tests/integration.php /path/to/wordpress`), with S3 and Dropbox simulated. Not yet tested against live provider accounts.
- Security review: one medium finding (same-name overwrite), fixed with regression tests. `docs/security-audit.md`.
- Design audit: approve with changes, all applied. `reviews/audit-as-design-eng.md`.
- UI consistency verification by a separate checker, calibrated with a planted difference; findings fixed.
- User guide quality score 4.3/5 (pass). `docs/research/05-quality-scorecard-2.md`.

## Documents
- `docs/user-guide.md`: complete user guide (plain English).
- `readme.txt`: WordPress.org listing. `README.md`: GitHub overview.
- `docs/seo/keyword-clusters.md`, `docs/seo/technical-seo-audit.md`.
- `docs/content-plan.md`, `docs/research/`: writing-workflow artifacts.

## Open items
- Replace `Contributors: jeemplugins` in readme.txt with the real WordPress.org username if different.
- Check the name "Loom" for trademark issues before submitting to WordPress.org (Loom is an Atlassian product).
- Test with live S3/R2, Google Drive, Dropbox and OneDrive accounts.
- Keyword priorities are estimates; confirm with search data.
- Add screenshots for the WordPress.org listing.
