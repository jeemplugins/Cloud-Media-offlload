# ADR-003: Download a backup (media, theme, settings)
**Status:** Accepted  **Date:** 2026-12-18  **Feature:** media-backup  **Author:** 10x-Team (Architect + Staff Engineer)
## Context
Site owners asked to download their media (and optionally the active theme) to their own computer. Media may exist only in the cloud; libraries can be many GB; PHP requests are time-limited.
## Decision
Build zips server-side in batches (AJAX loop), fetching cloud-only files temporarily; split into parts of at most 500 MB; store in a protected uploads subfolder under random names; download via nonce + manage_options admin-post streaming; auto-delete after 24 h. Settings exported without secrets.
## Alternatives Considered
| Alternative | Pros | Cons | Why Not |
|---|---|---|---|
| One growing zip | One download | ZipArchive rewrites the whole archive on every close (measured ~1.2 s/GB): large backups time out and corrupt | Measured during debugging |
| Stream a zip on the fly in one request | No disk use | Hits max_execution_time on large libraries; cloud fetches are slow | Unreliable on shared hosting |
| Custom append-only zip writer | Single file, linear cost | Needs ZIP64, CRC streaming, more code to maintain | Parts give the same safety with core PHP |
## Consequences
+ Works on large libraries within request limits; nothing public. − Large backups arrive as several zips; needs free disk space (warned below 500 MB).
