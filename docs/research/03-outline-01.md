---
type: outline
version: 1
parent: 02-whirlybirds.md (combined B + A)
derived-from:
  - 01-madman-raw-material.md
---

# Architect Blueprint: Loom Cloud Media Offload - the complete user guide

## Throughline options
- **Option A (proposed):** "Loom moves your media library to the cloud without ever showing a broken image, because it checks every file over HTTPS before switching and keeps a working copy until the cloud copy proves itself."
  Strongest support: Core Ideas 2-5, Raw Fragments 1-2, Test Connection evidence. Cuts: hosting-cost storytelling, CDN deep dive.
- **Option B:** "You can set up Loom in about ten minutes, and it then looks after your media on its own."
  Strongest support: setup steps, hourly checks. Cuts: provider-move safety detail, security explanations.
- **Option C:** "Pick the right storage first; Loom handles the rest safely."
  Strongest support: storage trade-offs, SEO audit. Cuts: much of day-to-day and repair detail.

## Audience and scope
Non-technical WordPress site owners first; developer section last.
Estimated 3,800-4,800 words, 12 H2 sections. Plain words, short sentences.

## Triage
STAR: verified-before-served (Core 2), local safety net (Core 3), fallback + repair (Core 4), safe moves (Core 5), HTTPS only (Core 6), storage choice (Core 7), copy back before leaving (Core 8), Test Connection, Health & Repair stats, file-name collision protection.
ARROW: tested-with-simulated-storage note, hourly cadence, WooCommerce note, contrarian "wait before deleting", spare-tyre analogy.
CROSS: launch-day scene hook, hosting-quota story, Core Web Vitals detail beyond one paragraph, future-guides list, agency example.

## Section map (H1 > H2 > H3)
H1: **Loom Cloud Media Offload: the complete guide to offloading WordPress media safely**

1. **H2: What Loom Cloud Media Offload does** (primary KW in first 100 words) - throughline in plain words; 4-line "how it keeps images working" list (snippet: list). Transition: "Before you connect anything, check three things."
2. **H2: Before you start: requirements** - table (PHP 7.4+, WP 5.5+, HTTPS, OpenSSL) (snippet: table).
3. **H2: Which cloud storage should you choose?** (KW: wordpress amazon s3 media / google drive) - comparison table S3-family vs Drive vs Dropbox vs OneDrive (speed, image SEO, srcset, cost model, best for). Starred: storage choice.
4. **H2: Install and open the settings** - numbered steps; tour of the screen (provider cards, tabs, HTTPS badge).
5. **H2: Connect your storage** - H3 per provider: Amazon S3 and S3-compatible (R2, Spaces, B2, MinIO); Google Drive; Dropbox; OneDrive. Each: what you need, generic console steps (human chose generic), fields to fill, Test Connection. Gap: no live screenshots.
6. **H2: Turn it on for new uploads** - General tab: pick provider, upload one test image, check the page. Starred: verified-before-served.
7. **H2: Move your existing media to the cloud** (KW: offload media library wordpress) - Health & Repair > Start offloading; progress, Stop; bulk action alternative.
8. **H2: Should you delete the local copies?** - contrarian advice, how the check protects you, what you lose (image editing needs local file). Starred: local safety net.
9. **H2: How Loom keeps your images working** (KW: fix broken images wordpress after offload) - verification, fallback, hourly checks, Need attention, activity log, Check and repair now, Media Library badges.
10. **H2: Switch to a different storage provider** (KW: migrate wordpress media to another cloud storage) - copy, check, switch, clean up; undo on failure; numbered steps.
11. **H2: Security: HTTPS only and encrypted keys** - plain-language bullets; same-name file protection; optional CMO_ENCRYPTION_KEY.
12. **H2: Before you deactivate or uninstall** - copy files back first; what uninstall removes and keeps.
13. **H2: Troubleshooting** - table: symptom / likely cause / fix (snippet: table).
14. **H2: Frequently asked questions** - PAA questions as H3.
15. **H2: For developers** - filters list, constants, tests command.
16. **H2: Get help** - support emails, plugin page.

## Gaps
- No live screenshots (human chose not to add placeholders).
- Provider console menus described generically (human decision).
- No SERP analysis: outbound web access is blocked here; heading choices are based on the keyword clusters only.

## SEO keyword map (seo-keyword-map, applies-to: 03-outline-01.md)
| Element | Keyword |
|---|---|
| H1 / title | wordpress media offload plugin -> "offloading WordPress media" |
| First 100 words | wordpress media offload plugin; Amazon S3, Cloudflare R2, Google Drive, Dropbox, OneDrive |
| H2 3 | wordpress amazon s3 media; wordpress google drive media library |
| H2 7 | offload media library wordpress |
| H2 9 | fix broken images wordpress after offload |
| H2 10 | migrate wordpress media to another cloud storage |
| H2 11 | secure wordpress media offload https |
| FAQ H3s | PAA questions from 01-madman-raw-material.md |
- Title tag: "Loom Cloud Media Offload: Complete WordPress Media Offload Guide" (59 chars)
- Meta description: "Move your WordPress media library to Amazon S3, Cloudflare R2, Google Drive, Dropbox or OneDrive without broken images. Step-by-step setup, repair and FAQ." (157 chars)
- URL slug: /loom-cloud-media-offload/guide/
