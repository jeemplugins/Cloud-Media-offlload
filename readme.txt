=== Cloud Media Offload ===
Contributors: yourname
Tags: media, offload, s3, google drive, dropbox, onedrive, cloud storage
Requires at least: 5.5
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Offload WordPress media library uploads to Amazon S3 (or S3-compatible storage), Google Drive, Dropbox, or Microsoft OneDrive - over HTTPS only, with every file verified before it is served and broken links repaired automatically.

== Description ==

Cloud Media Offload connects your WordPress Media Library to a cloud storage
account. Once connected and set as the active provider, new uploads (the
original file plus every generated thumbnail size) are pushed to that
account, and the plugin rewrites the URLs WordPress serves so images,
downloads, and responsive `srcset` markup all point at the cloud copy.

Supported storage providers:

* **Amazon S3** (and S3-compatible services: Cloudflare R2, DigitalOcean
  Spaces, Backblaze B2, MinIO, ...) - static access key/secret, no OAuth
  app registration needed. Recommended for production/high-traffic sites,
  since it serves files at predictable, permanent URLs.
* **Google Drive** - OAuth2, uploads into a Drive folder, shared as
  "anyone with the link".
* **Dropbox** - OAuth2, uploads into a Dropbox folder, shared with a
  direct link.
* **Microsoft OneDrive** - OAuth2, uploads into a OneDrive folder, shared
  with an anonymous view link.

You can only offload to one active provider at a time, but you can connect
all four and switch later - already-uploaded files keep working after a
switch because the plugin remembers, per attachment, which provider holds
its files.

= Key features =

* **HTTPS only.** Every connection to a storage provider, every redirect it
  answers with, and every public file URL the site serves is HTTPS. Plain
  `http://` endpoints are refused when you save them, `http://` links are
  upgraded, and TLS certificate checks cannot be switched off by other
  plugins for this plugin's requests.
* **Verified before it is served.** After each upload the plugin loads the
  file from its public link the way a visitor would. Only then does the
  site switch to it, and only then can the local copy be deleted.
* **Never a broken image.** If a cloud link stops working, the site serves
  the copy on this server instead; if there is no local copy, it is copied
  back from the cloud first.
* **Self-repair.** An hourly health check (and the Health & Repair tab, and
  Media Library bulk actions) re-checks files, re-creates sharing links,
  re-uploads files, retries uploads that failed, and logs what it did.
* **Safe moves between providers.** Switch the active provider and use
  "Offload or move media": each file is copied (downloaded from the old
  provider if the local copy was removed), verified, switched over, and only
  then removed from the old provider. If the new links do not work, the move
  is undone.
* **Old posts keep working.** Upload URLs saved in post content are rewritten
  to the current location when the page is rendered (stored content is never
  modified).
* Every registered image size, custom array sizes, the pre-scaling original
  (`-scaled` images) and PDF previews are uploaded and resolved to their own
  cloud file. Edited and regenerated images are synced automatically.
* Large files are streamed in chunks (S3 multipart, Google Drive resumable,
  Dropbox upload sessions, OneDrive upload sessions) instead of being read
  into memory.
* Destination folder per provider (S3 prefix, Dropbox/OneDrive folder, Drive
  folder ID) and an optional HTTPS CDN/custom domain for S3 (required for
  Cloudflare R2 public buckets).
* Deleting an attachment also deletes its cloud copies.
* Secrets (API keys, OAuth tokens) are encrypted at rest and never rendered
  back into the settings page.

= Requirements =

* WordPress 5.5+
* PHP 7.4+ with the `openssl` extension (AES-256-GCM)
* Outbound HTTPS access from your server to the storage provider's API
* An HTTPS admin URL to connect Google Drive, Dropbox or OneDrive (their
  OAuth redirect URI must be HTTPS)

== Installation ==

1. Upload the `cloud-media-offload` folder to `/wp-content/plugins/`, or
   install the zip via Plugins > Add New > Upload Plugin.
2. Activate the plugin.
3. Go to **Cloud Storage** in the WordPress admin menu.
4. Open the tab for the provider you want to use and follow its "Setup
   steps" section to create the app credentials that provider requires.
5. Save the credentials, click **Connect** (Google Drive / Dropbox /
   OneDrive), then **Test Connection**. The test uploads a tiny image, loads
   it from its public HTTPS link, and deletes it - if visitors could not see
   your files, it tells you why before anything goes live.
6. On the **General** tab, select that provider as the active provider.
7. Upload a test image to the Media Library and confirm it appears
   correctly on the front end before turning on "Delete the local copy
   after a verified upload".
8. To send existing media to the cloud, open **Health & Repair** and click
   **Start offloading**.

== Frequently Asked Questions ==

= Will this move my existing media library to the cloud automatically? =

No, not automatically. New uploads are offloaded going forward once you
activate a provider. To migrate existing files, use **Health & Repair >
Start offloading** (it runs in small batches with a progress bar), or select
files in the Media Library list view and choose "Offload to cloud storage"
from the Bulk actions menu.

= What happens if a cloud file stops loading? =

The plugin notices during its hourly check (or when you click "Check &
repair now"), serves the local copy meanwhile, and tries to fix the link:
re-sharing it, re-uploading it, or copying it back from the cloud. Anything
it cannot fix is listed in the activity log and counted under "Need
attention".

= Which provider should I use? =

Amazon S3 (or an S3-compatible service) if this is a real, public-facing
site with meaningful traffic - it serves files at stable, predictable
URLs designed for exactly this purpose. Google Drive, Dropbox, and
OneDrive are consumer file-storage products with sharing-link mechanisms
that work well for smaller sites, staging environments, or backup/archive
use, but are not designed as a CDN.

= Why do sized images on OneDrive/Dropbox/Google Drive sometimes not act like a normal image URL? =

Those three services generate sharing links, not path-based URLs the way
S3 does. The plugin resolves the correct sharing link for every image size
itself, so `<img>` tags work. WordPress only builds `srcset` when the file
name appears in the image URL, so responsive `srcset` is available with S3
but not with these three. Each link is verified after upload; if a provider
or account type serves a preview page instead of the file (this can happen
with some OneDrive and Google Drive accounts), the plugin detects it and
keeps serving that file from this server.

= What happens if I disconnect a provider or deactivate the plugin? =

Disconnecting a provider only stops new uploads from going there; files
already uploaded keep their cloud URLs, but they can no longer be repaired
or moved until you reconnect.

Deactivating or deleting the plugin stops the URL rewriting, so WordPress
links to the local files again. **If you turned on "Delete the local copy",
run Health & Repair > "Copy files back" first**, or those files will be
missing. Deleting the plugin removes its settings and records; it does not
delete files in your cloud storage account.

= Can I keep the encryption key out of the database server's reach? =

Yes. By default secrets are encrypted with a key derived from your
`wp-config.php` salts. Define `CMO_ENCRYPTION_KEY` in `wp-config.php` (a
long random string) before saving credentials to use a dedicated key.
Changing salts or that constant makes saved secrets unreadable; re-enter
them afterwards.

== Security ==

* Storage traffic is HTTPS-only: non-HTTPS endpoints are rejected on save,
  every request and redirect hop is checked, certificate verification is
  forced on, the bearer token is dropped on cross-host redirects, and
  requests to private/loopback addresses are refused (filter
  `cmo_reject_unsafe_urls` to allow a private S3-compatible server).
* All settings changes, OAuth connect/disconnect, AJAX actions and bulk
  actions require the right capability and a WordPress nonce.
* OAuth uses a per-user, single-use state value and PKCE (S256).
* Secrets are encrypted at rest with AES-256-GCM (authenticated, so a
  tampered value is rejected). Values saved by 1.0.x are re-encrypted on
  upgrade. They are never sent back to the browser.
* Bucket names, regions, tenants and folder paths are validated so they
  cannot alter request hosts or escape the destination folder.
* Provider error messages are shortened and stripped of markup before they
  are shown or logged; notices are stored server-side, so a crafted link
  cannot put text on the settings screen.
* The plugin adds no public (non-admin) endpoints.

== Known Limitations ==

* Only one provider can be active for new uploads at a time.
* Image editing and thumbnail regeneration need the local original. If
  local copies were deleted, copy the file back first (bulk action "Copy
  cloud files back to this server").
* Image-optimisation plugins that process files after upload may not find
  the local file when "Delete the local copy" is on.
* Google Drive, Dropbox and OneDrive are consumer file-sharing services with
  rate limits; use S3 (or an S3-compatible service with a CDN) for
  high-traffic sites.

== Changelog ==

= 1.1.0 =
* Security: HTTPS-only transport layer for all storage traffic (rejects
  http endpoints and http redirects, forces certificate checks, SSRF guard).
* Security: AES-256-GCM authenticated encryption for secrets, with
  automatic migration of 1.0.x values; optional `CMO_ENCRYPTION_KEY`.
* Security: PKCE and per-user state for OAuth; HTTPS-only redirect URI;
  error messages no longer passed through URLs; strict validation of bucket,
  region, tenant, folder and endpoint fields; secrets no longer altered by
  text sanitising; inline JavaScript removed from the settings screens.
* New: every upload is verified from its public HTTPS link before it is
  served; local copies are deleted only after verification.
* New: automatic fallback to the local copy for broken cloud files, hourly
  health check with self-repair, retry of failed uploads, activity log.
* New: Health & Repair tab with library status, batch offload/move, check &
  repair, copy back, and Media Library bulk actions for the same.
* New: safe moves between providers (copy, verify, switch, then delete).
* New: post content rewriting for old upload URLs; S3 destination folder and
  CDN/custom public URL; "Test Connection" does a full upload-and-load test.
* Fix: Dropbox links in the current `/scl/fi/...&dl=0` format served an
  HTML preview page instead of the image.
* Fix: Google Drive uploads over 5 MB failed (now resumable uploads); files
  were left private if sharing failed.
* Fix: S3 uploads failed with a signature error for file names containing
  spaces or non-ASCII characters; bucket names with dots failed TLS.
* Fix: re-offloading after a failed upload could delete files the site was
  still using (rollback now spares objects the old record references).
* Fix: edited images, regenerated thumbnails, `-scaled` originals, custom
  array sizes and PDF previews resolved to broken URLs for Drive, Dropbox
  and OneDrive.
* Fix: OneDrive account e-mail was never shown (missing User.Read scope);
  upload sessions are cancelled on failure; tenant is URL-encoded.
* Fix: large files no longer loaded fully into memory (chunked uploads for
  every provider).
* Fix: the bulk action notice referred to an error log that was never
  written; failures are now in the activity log.
* Requirements: PHP 7.4+ and WordPress 5.5+.

= 1.0.0 =
* Initial release: Amazon S3 (and S3-compatible), Google Drive, Dropbox,
  and OneDrive support.
