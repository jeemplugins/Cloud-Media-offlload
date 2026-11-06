=== Cloud Media Offload ===
Contributors: yourname
Tags: media, offload, s3, google drive, dropbox, onedrive, cloud storage
Requires at least: 5.0
Tested up to: 6.6
Requires PHP: 5.6
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Offload WordPress media library uploads to Amazon S3 (or S3-compatible storage), Google Drive, Dropbox, or Microsoft OneDrive.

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

* Every registered image size (thumbnail, medium, large, custom sizes from
  themes/plugins) is uploaded and served from the cloud, not just the
  original file.
* Responsive `srcset` is rewritten per size using the real cloud URL for
  each size - not string-guessing based on the original file's URL - so it
  works correctly even for providers whose URLs aren't predictable from a
  file path (Google Drive, Dropbox, OneDrive).
* Optional bulk action on the Media Library screen ("Offload to cloud
  storage") to migrate files that were uploaded before the plugin was
  configured.
* Optional "delete local copy after upload" setting, off by default so you
  can verify everything works before removing the safety net of the local
  file.
* Deleting an attachment in WordPress also deletes it from the connected
  cloud storage.
* Secrets (API keys, OAuth tokens) are encrypted at rest in the database
  and never rendered back into the settings page HTML.

= Requirements =

* WordPress 5.0+
* PHP 5.6 through 8.1 (see "A note on PHP 5.6" below)
* The PHP `openssl` extension (bundled with virtually every PHP build;
  used only to encrypt secrets stored in the database)
* Outbound HTTPS access from your server to the storage provider's API
  (most shared hosts allow this by default)

== Installation ==

1. Upload the `cloud-media-offload` folder to `/wp-content/plugins/`, or
   install the zip via Plugins > Add New > Upload Plugin.
2. Activate the plugin.
3. Go to **Cloud Storage** in the WordPress admin menu.
4. Open the tab for the provider you want to use and follow its "Setup
   steps" section to create the app credentials that provider requires.
5. Save the credentials, click **Connect** (Google Drive / Dropbox /
   OneDrive) or **Test Connection** (Amazon S3).
6. On the **General** tab, select that provider as the active provider.
7. Upload a test image to the Media Library and confirm it appears
   correctly on the front end before turning on "Delete local copy after
   upload".

== Frequently Asked Questions ==

= Will this move my existing media library to the cloud automatically? =

No, not automatically. New uploads are offloaded going forward once you
activate a provider. To migrate files that already exist in your library,
select them on the Media Library screen (grid or list view) and choose
"Offload to cloud storage" from the Bulk actions menu.

= Which provider should I use? =

Amazon S3 (or an S3-compatible service) if this is a real, public-facing
site with meaningful traffic - it serves files at stable, predictable
URLs designed for exactly this purpose. Google Drive, Dropbox, and
OneDrive are consumer file-storage products with sharing-link mechanisms
that work well for smaller sites, staging environments, or backup/archive
use, but are not designed as a CDN.

= Why do sized images on OneDrive/Dropbox/Google Drive sometimes not act like a normal image URL? =

Those three services generate sharing links, not permanent
path-based URLs the way S3 does. The plugin resolves the correct sharing
link for every image size internally (it does not rely on guessing a URL
from the original file's URL), so `<img>` tags and `srcset` work
correctly. The main caveat is OneDrive specifically: its anonymous
sharing links point at a preview page more often than at raw file bytes,
so OneDrive is better suited to document/backup offloading than to
heavily hotlinked images on a high-traffic page.

= What happens if I disconnect a provider or deactivate the plugin? =

Disconnecting a provider only stops new uploads from going there; files
already uploaded keep their cloud URLs and keep working until you delete
them in WordPress. Deactivating the plugin changes nothing. Only
**deleting** the plugin (Plugins > Installed Plugins > Delete) removes
the plugin's own settings and per-attachment records from your database;
it does not delete the files you already uploaded to your cloud storage
account.

= A note on PHP 5.6 =

The plugin's code is written to run on PHP 5.6 through 8.1. That said,
PHP 5.6 itself reached end-of-life in **2018** and has received no
security patches since; PHP.net and most hosts strongly recommend PHP
7.4+ (ideally 8.1+) for any site handling real traffic or credentials.
If your host still runs PHP 5.6, treat this plugin's compatibility with
it as a stopgap, not a reason to stay there.

== Security ==

* All settings changes and OAuth connect/disconnect actions require the
  `manage_options` capability and a WordPress nonce.
* OAuth access and refresh tokens, and API secret keys, are encrypted at
  rest (AES-256-CBC, keyed from your site's own `AUTH_KEY`/salts) before
  being stored in the `wp_options` table. They are never decrypted for
  display - the settings page always shows a blank secret field with a
  "saved" placeholder, never the actual value.
* The OAuth callback validates a per-request, single-use state token
  (stored server-side in a short-lived transient) before accepting an
  authorization code, to prevent cross-site request forgery.
* The plugin does not add any public-facing (non-admin) HTTP endpoints;
  every action requires an authenticated administrator.

== Known Limitations ==

* A custom pixel-dimension image size (e.g. calling
  `wp_get_attachment_image_src( $id, array( 100, 100 ) )` with a raw
  `[width, height]` array instead of a registered size name) is not
  remapped to its cloud URL; only named/registered image sizes and the
  full-size original are. This affects a minority of themes/plugins that
  request one-off custom dimensions.
* Content already written into post bodies before a file was offloaded
  (hard-coded local image URLs in old posts) is not rewritten
  retroactively. Use the bulk "Offload to cloud storage" action to
  offload the files themselves; the URL filters then take over for how
  WordPress *generates* new markup referencing those attachments, but
  literal URLs already saved in post content are untouched.
* Only one provider can be active for new uploads at a time.
* Files are read into memory for the upload request for S3, Google Drive,
  and Dropbox (OneDrive streams in 10 MB chunks from disk). Very
  large media files on memory-constrained hosts may need a higher PHP
  `memory_limit`.

== Changelog ==

= 1.0.0 =
* Initial release: Amazon S3 (and S3-compatible), Google Drive, Dropbox,
  and OneDrive support.
