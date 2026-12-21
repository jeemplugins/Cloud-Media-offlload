=== Loom Cloud Media Offload ===
Contributors: jeemplugins
Tags: offload media, amazon s3, cloud storage, cloudflare r2, google drive
Requires at least: 5.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.4.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Offload WordPress media to Amazon S3, Cloudflare R2, Google Drive, Dropbox or OneDrive. HTTPS only, every file checked, broken images repaired.

== Description ==

Loom Cloud Media Offload is a WordPress media offload plugin. It moves the files in your Media Library to cloud storage and serves them from there, without ever showing your visitors a broken image.

Before your site uses a cloud copy, Loom loads it from its public HTTPS link, exactly as a visitor's browser would. Your own copy stays on the server until the cloud copy has proved that it works.

= Where your media can go =

* **Amazon S3** and S3-compatible storage: **Cloudflare R2**, **DigitalOcean Spaces**, **Backblaze B2**, **MinIO**. Best for real sites: fast, works with your own domain or CDN, keeps responsive image sizes.
* **Google Drive**, **Dropbox** and **Microsoft OneDrive**. Good for small sites, staging sites and archives.

= Four rules that keep your pages working =

1. **Checked before it is used.** Every uploaded file is downloaded from its public HTTPS link and compared to the local file before your site switches to it. Verification needs temporary disk space and additional bandwidth.
2. **A safety net stays in place.** If you choose to delete local copies, Loom deletes a file only after every size of it has passed the check.
3. **Problems fix themselves.** Every hour Loom checks a few files. If a link stops working, visitors get the copy on your server while Loom re-shares the link, uploads the file again, or copies it back.
4. **Moves are reversible until they succeed.** Switching provider copies, checks, switches and only then deletes the old copy. If the new links fail, nothing changes.

= Features =

* Offloads every image size, the large original WordPress keeps for big photos, PDF previews, videos and documents.
* Old posts keep working: links to your media inside post content are updated as each page is shown. Stored content is never changed.
* **Health & Repair** screen: see what is in the cloud, what is only on your server and what needs attention; offload or move your whole library with a progress bar; check and repair everything; copy files back.
* Media Library **Storage** column and bulk actions: offload, check and repair, copy back.
* **Test Connection** uploads a tiny image, loads it from its public HTTPS link and deletes it, so you know visitors can see your files before anything goes live.
* Destination folder for every provider, plus a custom domain or CDN address for S3-compatible storage (required for Cloudflare R2 public buckets).
* Large files upload in chunks (S3 multipart, Google Drive resumable, Dropbox and OneDrive upload sessions), so big videos do not exhaust memory.
* Edited and regenerated images are synced automatically.
* Activity log in plain language, with links to each file.
* **Download a backup** to your computer: the media library (files that live only in the cloud are fetched for it), optionally the active theme (with its parent theme) and the plugin settings without secret keys. Built in small batches, split into 500 MB parts for large libraries, downloadable only by administrators, and deleted automatically after 24 hours.
* Faster pages: browsers are told to connect to your media host early.

= Security =

* HTTPS only, everywhere. Plain `http://` storage addresses are refused, every redirect is checked, and certificate checks stay on even if another plugin turns them off.
* Secret keys and sign-in tokens are encrypted with AES-256-GCM and never shown again.
* Google, Dropbox and Microsoft sign-in uses a one-time security code and PKCE.
* Two files with the same name never overwrite each other in the cloud.
* Only administrators can change settings. Authors can offload only their own media.
* **Tamper detection for plugin files.** Every plugin file is compared once a day with the SHA-256 checksum list shipped with the release. Changed, missing or unexpected files (such as injected PHP) raise a red admin alert. Optionally, the list can also be compared with the copy published on GitHub.
* **Signed media records.** Each stored cloud address is signed with a key from wp-config.php. A record edited in the database is ignored: the file is served from your server and nothing is deleted from the cloud.

= Full guide and support =

* Step-by-step guide: [jeemplugins.com/cloud-media-offload](https://jeemplugins.com/cloud-media-offload)
* Support: loomcloud.media@jeemplugins.com
* Author: jeemplugins.com
* Contact: jassim.mohammad@jeemplugins.com

== External services ==

This plugin connects to the cloud storage service you choose, so that it can store your media files there and serve them to visitors. Nothing is sent anywhere until you enter your own credentials and select a provider. All connections use HTTPS.

**GitHub (optional, off by default)** (github.com and GitHub's release download host). Only if you tick "Compare plugin files with the checksums published on GitHub" on the General tab, the plugin downloads the checksum list attached to its official release (https://github.com/jeemplugins/Cloud-Media-offlload/releases) once a day and when you click "Check plugin files now". No site data is sent; GitHub sees an ordinary download request from your server's IP address. GitHub: [terms](https://docs.github.com/site-policy/github-terms/github-terms-of-service), [privacy](https://docs.github.com/site-policy/privacy-policies/github-general-privacy-statement).

**Amazon S3 or another S3-compatible service** (Cloudflare R2, DigitalOcean Spaces, Backblaze B2, MinIO or the endpoint you enter). The plugin sends your media files, their file names and folder paths, and requests signed with your access key, when you upload, check, repair, move, copy back or delete media. Visitors' browsers load the files from the address you configure. Amazon Web Services: [terms](https://aws.amazon.com/service-terms/), [privacy](https://aws.amazon.com/privacy/). For other S3-compatible services, that provider's terms and privacy policy apply.

**Google Drive** (accounts.google.com, oauth2.googleapis.com, openidconnect.googleapis.com, www.googleapis.com, drive.google.com). The plugin sends your OAuth credentials when you connect, then your media files and file names when you upload, check, repair, move, copy back or delete media, and reads your account e-mail to show which account is connected. Google: [terms](https://policies.google.com/terms), [privacy](https://policies.google.com/privacy).

**Dropbox** (www.dropbox.com, api.dropboxapi.com, content.dropboxapi.com). Same data and occasions as above. Dropbox: [terms](https://www.dropbox.com/terms), [privacy](https://www.dropbox.com/privacy).

**Microsoft OneDrive** (login.microsoftonline.com, graph.microsoft.com, api.onedrive.com). Same data and occasions as above. Microsoft: [services agreement](https://www.microsoft.com/servicesagreement), [privacy](https://privacy.microsoft.com/privacystatement).

== Installation ==

1. Go to **Plugins > Add New**, search for "Loom Cloud Media Offload" or upload the zip, and click **Activate**.
2. Open **Loom Cloud** in the admin menu.
3. Open the tab for your storage provider and follow the setup steps shown there.
4. Click **Save Changes**, then **Connect** (Google Drive, Dropbox, OneDrive), then **Test Connection**.
5. On the **General** tab, select the provider and save. New uploads now go to the cloud.
6. Upload one test image and check it on a page.
7. To move existing media, open **Health & Repair** and click **Start offloading**.
8. Turn on **Delete the local copy after a verified upload** only once your pages look right.

Requirements: WordPress 5.5+, PHP 7.4+ with OpenSSL, and HTTPS on your site (needed to connect Google Drive, Dropbox and OneDrive).

== Frequently Asked Questions ==

= How do I offload WordPress media to Amazon S3? =

Create a bucket and an access key, enter them on the **Amazon S3** tab, click **Test Connection**, then select Amazon S3 on the **General** tab. Use **Health & Repair > Start offloading** for existing files.

= Can I use Cloudflare R2, DigitalOcean Spaces or Backblaze B2? =

Yes. Enter the service's HTTPS endpoint under **Advanced**. For Cloudflare R2, also enter your `r2.dev` address or custom domain as the **Public file URL**, because R2's upload address is not public.

= Will my old posts break when I move images to the cloud? =

No. Links to your media inside posts are updated as each page is shown.

= Is it safe to delete the images from my server? =

Yes, once your pages look right. Loom deletes a local file only after every size of it has loaded from the cloud over HTTPS. Image editing and thumbnail regeneration need the local file, so copy it back first if you plan to do either.

= What happens if my cloud storage goes down or a link breaks? =

Files that fail the check are served from your server. Loom then tries to repair them each hour. If a file is only in the cloud, it is copied back to your server during the next check so the site can serve it.

= How do I fix broken images after offloading? =

Open **Health & Repair** and click **Check and repair now**. Read the **Activity log** for anything Loom could not fix alone; it explains the cause in plain words.

= How do I move my media from one cloud to another? =

Connect the new provider, select it on the **General** tab, then click **Start offloading** on **Health & Repair**. Each file is copied, checked, switched and only then removed from the old provider.

= Can I store WordPress images on Google Drive, Dropbox or OneDrive? =

Yes. These work well for small sites and archives. They are slower than S3, do not support responsive image sizes, and their images rarely appear in Google Images.

= Does offloading media help SEO and page speed? =

With S3-compatible storage and a CDN on your own domain, yes: images load quickly, keep responsive sizes and can be indexed. Loom also tells browsers to connect to your media host early.

= Does it work with WooCommerce product images? =

Yes. Product images are ordinary Media Library images.

= What should I do before uninstalling? =

If you turned on "Delete the local copy", open **Health & Repair** and click **Copy files back** first. Deleting the plugin removes its settings and records but not the files in your cloud account.

= How does the plugin detect tampering? =

Two ways. Plugin files are checked daily against the SHA-256 checksum list from their release (Health & Repair > Security shows the result and any affected files). Media records are signed; a record changed directly in the database is ignored and the file is served from your server. The plugin alerts you but never switches itself off, because that would break your images. If files were modified, reinstall the plugin from the official release.

= I changed my wp-config.php salts and files show "Tampered". What now? =

Record signatures use a key from wp-config.php, so new salts make every signature invalid (your saved storage keys also need re-entering). Check that nothing else changed, then click "Trust current records" under Health & Repair > Security.

= Can I download a backup of my media? =

Yes. Open Health & Repair > Download a backup, choose what to include (media library, active theme, plugin settings) and click Create backup. When it is ready, click Download backup. Large libraries are split into parts of up to 500 MB. Files that live only in the cloud are fetched into the backup; anything that cannot be added is listed with the reason in backup-info.json inside the zip. Secret keys and sign-in tokens are never included. To restore, copy media/ into wp-content/uploads/ and themes/ into wp-content/themes/.

= Where are my keys stored? =

In your WordPress database, encrypted with AES-256-GCM. To use your own encryption key, define `CMO_ENCRYPTION_KEY` in `wp-config.php` before saving credentials.

== Changelog ==

= 1.4.1 =
* Fix: compare the complete public file with the local copy before deleting local or previous-provider files.
* Fix: report files that could not be added to a backup, and clean up stalled or failed backups.

= 1.4.0 =
* Licence: split licence. PHP code stays GPL v2 or later; CSS, JavaScript, images, documentation and the plugin's name and brand are now proprietary (all rights reserved). Reselling or redistributing the plugin needs written permission. See LICENSE.
* New: SECURITY.md explains how to report a vulnerability and how the plugin protects your site.
* New: Download a backup (Health & Repair). Media library, active theme (with parent) and plugin settings without secrets, in one zip or several 500 MB parts. Cloud-only files are fetched; files that cannot be added are listed with the reason. Administrator-only, nonce-checked download; deleted after 24 hours or on request.

= 1.3.0 =
* Security: tamper detection for plugin files. A SHA-256 checksum list ships with every release; files are checked daily, on demand and after updates, with a red admin alert listing changed, missing and unexpected files. Optional comparison with the list published on GitHub (off by default).
* Security: media records are signed (HMAC-SHA256, key from wp-config.php). Records edited in the database are ignored, served locally, never used to delete cloud files, and flagged "Tampered". Older records are signed automatically once.
* New Security section on Health & Repair, with "Check plugin files now" and "Trust current records".

= 1.2.2 =
* New plugin page: jeemplugins.com/cloud-media-offload (Settings screen link and readme updated).
* Author is now jeemplugins.com, with a contact address in the plugin header and readme.

= 1.2.1 =
* Passes the WordPress.org Plugin Check with no errors or warnings.
* Tested up to WordPress 7.1.
* Downloads and temporary files now use the WordPress filesystem API.
* Removed manual translation loading (WordPress.org loads translations automatically) and the unused Domain Path header.
* OAuth error messages are sanitised as soon as they are read; uninstall uses delete_post_meta_by_key().

= 1.2.0 =
* Renamed to Loom Cloud Media Offload. New plugin page, author details, and Settings, Documentation and Support links on the Plugins screen.
* Security fix: with "Delete the local copy" on, a new upload with the same file name could overwrite, and later delete, another file's cloud copy. Same-name uploads now get a unique name, overwrites are refused, and shared cloud files are never deleted.
* Pages now connect early to the media host (faster largest-image load).
* Settings screens follow your admin colour scheme; clearer field names; Connect warns about unsaved changes; Clear log asks for confirmation; progress errors are announced to screen readers.

= 1.1.0 =
* HTTPS-only connections with forced certificate checks; http endpoints refused.
* Every upload checked from its public HTTPS link; local copies deleted only after the check.
* Automatic fallback to the local copy, hourly self-repair, retry of failed uploads, activity log.
* Health & Repair screen and matching bulk actions; safe moves between providers.
* AES-256-GCM encryption for stored keys; PKCE sign-in.
* Fixes: Dropbox links that showed a preview page, Google Drive uploads over 5 MB, S3 file names with spaces, large files loaded into memory.
* Requires PHP 7.4 and WordPress 5.5.

= 1.0.0 =
* First release: Amazon S3 (and S3-compatible), Google Drive, Dropbox and OneDrive.

== Upgrade Notice ==

= 1.4.1 =
Improves cloud-file verification and backup reliability.

= 1.4.0 =
Adds "Download a backup" for media, the active theme and plugin settings.

= 1.3.0 =
Adds tamper detection for plugin files and signed media records. Existing records are signed automatically on the first admin page load.

= 1.2.2 =
New plugin page and author details. No code or settings change.

= 1.2.1 =
WordPress.org Plugin Check clean-up and WordPress 7.1 compatibility. No settings change.

= 1.2.0 =
Security fix for sites using "Delete the local copy": files with the same name could overwrite each other in the cloud. Update recommended.
