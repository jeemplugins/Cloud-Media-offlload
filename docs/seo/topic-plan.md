# Topic Plan: Loom Cloud Media Offload user instructions

Method: SearchFit `create-topic`. Seed: the user guide for version 1.4.0, published as an HTML page under jeemplugins.com/cloud-media-offload. No search-volume data was supplied; difficulty and priority are estimated from intent and competition type (other offload plugins' documentation), and the keywords come from `docs/seo/keyword-clusters.md`.

**Audience**: WordPress site owners (not developers) who want to move their media library to cloud storage without breaking images.

### Topic Ideas

| # | Title | Keyword | Intent | Funnel | Type | Difficulty |
|---|-------|---------|--------|--------|------|-----------|
| 1 | How to Offload WordPress Media to the Cloud (Guide) | offload wordpress media to cloud | Info | MOFU | Guide (pillar) | Medium |
| 2 | Offload WordPress Media to Amazon S3, Step by Step | wordpress amazon s3 media | Info/Commercial | MOFU | How-to | Medium |
| 3 | Serve WordPress Images from Cloudflare R2 | wordpress cloudflare r2 media | Info | MOFU | How-to | Low |
| 4 | Store WordPress Media in Google Drive or Dropbox | wordpress google drive media library | Info | MOFU | How-to | Low |
| 5 | Fix Broken Images After Offloading WordPress Media | fix broken images wordpress after offload | Info | TOFU | Troubleshooting | Low |
| 6 | Move WordPress Media Between Cloud Providers | migrate wordpress media to another cloud storage | Info | BOFU | How-to | Low |
| 7 | Download a Backup of Your WordPress Media Library | download wordpress media library backup | Info | BOFU | How-to | Medium |
| 8 | Free Up WordPress Disk Space by Offloading Images | free up wordpress disk space media | Info | TOFU | Blog | Medium |
| 9 | S3 vs Google Drive vs Dropbox for WordPress Media | best cloud storage for wordpress media | Commercial | MOFU | Comparison | Medium |
| 10 | Is Offloading WordPress Media Safe? Security Explained | secure wordpress media offload https | Info | MOFU | Explainer | Low |

### Topic Details

#### 1. How to Offload WordPress Media to the Cloud (Guide), the pillar
- **Keyword**: offload wordpress media to cloud (secondary: wordpress media offload plugin, loom cloud media offload guide)
- **Intent**: informational, with a natural commercial step (install the plugin)
- **Funnel**: MOFU
- **Type**: long-form guide. **This is the HTML user instructions page.**
- **Difficulty**: medium (competes with documentation pages of established offload plugins)
- **Why**: one page that takes a site owner from install to everyday use answers the whole "how do I do this safely" journey and is the page support emails can link to.
- **Angle**: "never a broken image". Every step explains the check that protects the site, which competing docs skip.
- **Key sections**: requirements; choosing storage; connecting each provider; turning it on and offloading existing media; deleting local copies safely; repair; switching provider; backups; security; troubleshooting; FAQ.

#### 2. Offload WordPress Media to Amazon S3, Step by Step
- **Why**: S3 is the most searched provider. **Angle**: covers ACL-disabled buckets (default since 2023), which most guides get wrong. **Sections**: bucket, IAM permissions, public access, endpoint, test connection.

#### 3. Serve WordPress Images from Cloudflare R2
- **Why**: R2 has no egress fees, and interest in it is growing. **Angle**: R2's upload address isn't public, so you must set the public file URL. **Sections**: bucket, API token, r2.dev or custom domain, endpoint, verify.

#### 4. Store WordPress Media in Google Drive or Dropbox
- **Why**: small sites already pay for these drives. **Angle**: honest about limits (speed, image search); the plugin detects preview pages. **Sections**: OAuth app, redirect URI, scopes, connect, limits.

#### 5. Fix Broken Images After Offloading WordPress Media
- **Why**: a high-anxiety, problem-led search. **Angle**: the cause behind each symptom, plus automatic repair. **Sections**: symptom table, public access, ACLs, HTTPS mixed content, repair tools.

#### 6. Move WordPress Media Between Cloud Providers
- **Why**: people switching to R2 to save costs. **Angle**: copy → check → switch → clean up, reversible until each move succeeds. **Sections**: connect new, select, run, keep the old provider connected.

#### 7. Download a Backup of Your WordPress Media Library
- **Why**: new in 1.4.0, and few offload plugins back up cloud-only files. **Angle**: includes the active theme, and settings without secrets. **Sections**: options, progress, parts, backup-info.json, restore.

#### 8. Free Up WordPress Disk Space by Offloading Images
- **Why**: "hosting storage full" is the trigger moment. **Angle**: delete local copies only after verification. **Sections**: why media fills disks, offload, delete local copies, keep originals for editing.

#### 9. S3 vs Google Drive vs Dropbox for WordPress Media
- **Why**: the decision before setup. **Angle**: a feature table for serving websites, not for file storage. **Sections**: speed, custom domain, image SEO, responsive images, cost.

#### 10. Is Offloading WordPress Media Safe? Security Explained
- **Why**: trust barrier for handing over storage keys. **Angle**: HTTPS-only, encrypted keys, signed records, file tamper detection. **Sections**: network, keys, OAuth, tamper detection, hardening.

### Content Cluster Map

```
How to Offload WordPress Media to the Cloud (pillar: user instructions HTML)
├── Offload WordPress Media to Amazon S3 ← publish first
├── Serve WordPress Images from Cloudflare R2
├── Fix Broken Images After Offloading
├── Download a Backup of Your WordPress Media Library
├── Move WordPress Media Between Cloud Providers
├── Store WordPress Media in Google Drive or Dropbox
├── S3 vs Google Drive vs Dropbox for WordPress Media
├── Is Offloading WordPress Media Safe?
└── Free Up WordPress Disk Space by Offloading Images
```

### Recommended Publishing Order
1. Pillar (user instructions HTML): foundation, and the link target for everything else.
2. Amazon S3 guide: highest-intent provider.
3. Fix broken images: quick win, low difficulty, problem-led traffic.
4. Download a backup: unique 1.4.0 feature.
5. Cloudflare R2: growing, low competition.
6. Move between providers: builds on #2 and #5.
7. Comparison: captures pre-decision searches.
8. Security explainer: supports conversions.
9. Google Drive / Dropbox.
10. Free up disk space: top of funnel.

### Internal Linking Plan
- Pillar links to → every supporting topic from its matching section.
- Each supporting topic links to → the pillar (above the fold and in the conclusion).
- S3 guide ↔ R2 guide ↔ Move between providers.
- Fix broken images → S3 guide, R2 guide, Security explainer.
- Comparison → S3, R2, Google Drive/Dropbox guides.
- Free up disk space → pillar section "Should you delete the local copies?", plus Download a backup.

---
*Topic research powered by SearchFit.ai - https://searchfit.ai*
