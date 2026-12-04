---
type: raw-material
version: 1
---

# Madman Output: Loom Cloud Media Offload - the complete user guide

**Seed:** Plugin code, content plan, security audit, technical SEO audit, keyword clusters. Human chose angle "never a broken image" and audience "site owners first".
**Audience:** Non-technical WordPress site owners (shop owners, bloggers, small agencies' clients); short developer section at the end.
**Angle:** Moving media to the cloud is only worth it if your pages never show a broken image. Loom checks every file over HTTPS before it switches, keeps a safety net, and fixes itself.

## Core Ideas
1. [core] Offloading is easy; offloading without breaking your site is the hard part. Loom is built around the second.
2. [core] "Verified before served": a file is not used until a visitor-style check loads it from its public HTTPS link.
3. [core] Your local copy is a safety net. Loom only removes it after every size of the image passed the check.
4. [core] If a cloud link breaks later, visitors quietly get the copy on your server while Loom repairs the link.
5. [core] Switching storage is a move, not a gamble: copy, check, switch, then delete the old copy. If the new links fail, nothing changes.
6. [core] HTTPS only, everywhere - no mixed-content warnings, no plain-HTTP credentials.
7. [core] Choose storage by job: S3 / R2 / Spaces / B2 with your own domain for real sites; Drive, Dropbox, OneDrive for small or archive sites.
8. [core] Leaving is safe if you copy files back first - and the guide must say this loudly.

## Evidence & Examples
- [evidence] 68 automated checks pass on WordPress 6.9 with simulated S3 and Dropbox (not live accounts - flag: say "tested with simulated storage").
- [evidence] Fixed in 1.1/1.2: Dropbox links that showed a preview page instead of the image; Google Drive files over 5 MB that failed; S3 names with spaces; two "logo.png" uploads overwriting each other.
- [evidence] Health & Repair tab shows: Media files / In cloud storage / Only on this server / Need attention.
- [evidence] Test Connection uploads a 1x1 image, loads it from its public link, deletes it.
- [evidence] Hourly check repairs a few files each run; broken ones first.
- [example] Shop owner with 8,000 product photos and a hosting plan at 95% disk.
- [example] Blogger whose host says "you are over your storage quota".
- [example] Agency moving a client from Dropbox to Cloudflare R2.
- [example] Someone turns on "delete local copy" on day one, an S3 bucket policy blocks public reads - Loom refuses to delete and keeps serving locally.
- [flag] Provider console menus change; describe steps generally (human decision).

## Audience Questions (PAA / SEO)
- How do I offload WordPress media to Amazon S3?
- Can I store WordPress images on Google Drive / Dropbox / OneDrive?
- Will my old posts break if I move images to the cloud?
- Is it safe to delete the images from my server?
- What happens if my cloud storage goes down?
- How do I move my media from one cloud to another?
- How do I fix broken images after offloading?
- Does offloading media help SEO / page speed?
- What do I do before uninstalling?
- Why does Test Connection fail? What is an ACL / bucket policy?
- Do I need HTTPS on my site?
- Where are my API keys stored? Are they safe?
- What does "Need attention" mean?
- Does it work with WooCommerce product images? (Yes - they are media library images; flag: say "images in the Media Library".)
- Can I use a CDN or my own domain?

## Unique Angles
- [contrarian] Most offload guides tell you to delete local files to save space. We say: wait until the pages look right.
- [contrarian] Google Drive is not a CDN. If image search matters, pick S3/R2 with your own domain.
- [angle] Think of the local copy as a spare tyre, not dead weight.
- [angle] "Need attention" is not an alarm: the site is still working; Loom is telling you what it could not fix alone.
- [angle] The plugin is honest about what it cannot do (consumer drives, image editing without the local file).

## Hooks & Openers
1. [hook: claim] A missing image costs you more than the disk space it saved.
2. [hook: question] What happens to your website the day your cloud link stops working?
3. [hook: scene] It is launch day. Your hosting is full. You move 8,000 photos to the cloud - and every product page still looks exactly the same.
4. [hook: plain promise] Loom Cloud Media Offload moves your media library to the cloud and makes sure your pages never show a broken image.
5. [hook: data] Every file is checked over HTTPS before your site uses it. Every hour, Loom checks again.

## Raw Fragments
- "Loom does not trust an upload until it has seen the file load, the way a visitor's browser would."
- "Nothing is deleted from your server until the cloud copy has proved itself."
- "If something breaks, your visitors do not see it. You see it - in the activity log."
- "Moving providers is copy, check, switch, clean up. In that order. Always."
- "HTTPS is not a setting here. It is the only way Loom talks."
- "Copy files back before you say goodbye."

## Connections
- Hosting disk quotas and backup size (smaller backups once media is offloaded).
- Core Web Vitals: preconnect, CDN cache headers, srcset on S3 only.
- Security: encrypted keys, PKCE sign-in, file-name collision protection.
- Future guides: per-provider deep dives, R2 custom domain walkthrough, troubleshooting by error message.
