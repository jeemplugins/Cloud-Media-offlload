# Content plan: Loom Cloud Media Offload documentation

## 1. Knowledge map (research intake)

Sources read: plugin code (settings, providers, media offload, repair, OAuth,
admin views), `docs/security-audit.md`, `docs/seo/keyword-clusters.md`,
`docs/seo/technical-seo-audit.md`, the existing `readme.txt`.

| Topic | Depth in sources | Key facts |
|---|---|---|
| What it does | Deep | Moves media (all sizes, `-scaled` originals, PDF previews) to S3/R2/Spaces/B2/MinIO, Google Drive, Dropbox, OneDrive; rewrites URLs; old post content rewritten at render time |
| Safety model | Deep | HTTPS only; every file verified from its public link before use; local copy deleted only after verification; broken links fall back to the local copy |
| Self-repair | Deep | Hourly check; re-share, re-upload, or copy back; retries failed uploads; activity log; Health & Repair tab; bulk actions |
| Moving providers | Deep | Copy, verify, switch, then delete old copy; undone if new links fail |
| Setup per provider | Medium | Steps exist in the admin UI for S3, Drive, Dropbox, OneDrive; redirect URI is HTTPS |
| Security | Deep | AES-256-GCM secrets, PKCE OAuth, nonce + capability checks, filename-collision fix |
| SEO / performance | Medium | S3 + custom domain best for image SEO; consumer drives rarely indexed, no `srcset`, extra redirect; preconnect hint |
| Requirements | Deep | PHP 7.4+, WordPress 5.5+, OpenSSL AES-256-GCM, HTTPS admin for OAuth |
| Uninstall / leaving | Deep | Copy files back before deactivating if local copies were deleted |
| Support | Given | loomcloud.media@jeemplugins.com, jassim.mohammad@jeemplugins.com, jeemplugins.com/loom-cloud-media-offload |

### Gaps found
1. No real screenshots from live provider accounts (the plugin was tested with simulated S3 and Dropbox).
2. No pricing or licence terms for the jeemplugins.com page (the plugin is GPL; commercial terms unknown).
3. Provider consoles (AWS, Google Cloud, Dropbox, Azure) change their menus often; the steps describe them in general terms only.
4. No translations yet (text domain is ready).

## 2. Domain map (whirlybird)

```mermaid
mindmap
  root((Loom Cloud Media Offload))
    Why
      Free server space
      Faster media via CDN
      Never a broken image
    Storage
      Amazon S3
        Cloudflare R2
        DigitalOcean Spaces
        Backblaze B2
        MinIO
      Google Drive
      Dropbox
      OneDrive
    Getting started
      Install and requirements
      Connect a provider
      Test Connection
      Choose active provider
      Offload existing media
    Everyday use
      New uploads
      Delete local copy
      Media Library badges
      Bulk actions
    Health and repair
      Automatic checks
      Check and repair now
      Activity log
      Copy files back
    Moving providers
      Copy verify switch delete
      Undo on failure
    Security
      HTTPS only
      Encrypted secrets
      Safe file names
    SEO and speed
      Custom domain
      srcset
      Preconnect
    Leaving safely
      Copy back
      Deactivate
      Uninstall
    Help
      FAQ
      Troubleshooting
      Support contacts
```

## 3. Proposed content plan (pillar + cluster)

| # | Piece | Type | Primary keyword | Purpose |
|---|---|---|---|---|
| 1 | `docs/user-guide.md` - "Loom Cloud Media Offload: the complete user guide" | Pillar | wordpress media offload plugin | Step-by-step for site owners: install, connect each provider, offload, repair, move, leave safely, troubleshooting |
| 2 | `readme.txt` | Cluster (WordPress.org listing) | wordpress media offload plugin | Store listing: short description, features, installation, FAQ, screenshots list, changelog, support |
| 3 | `README.md` | Cluster (GitHub) | - | Short developer-facing overview linking to the guide; tests and filters |

Production order: 1 (pillar) -> 2 -> 3. Plain, short sentences; one idea per
sentence; no jargon without a one-line explanation.

## 4. Production status

| Piece | Status |
|---|---|
| docs/user-guide.md (pillar) | Done: full six-phase cycle, quality 4.3/5 PASS |
| readme.txt | Done: condensed from the approved guide and keyword clusters |
| README.md | Done: short developer overview linking to the guide |
