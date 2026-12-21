<!--
Title tag: Loom Cloud Media Offload: Complete WordPress Media Offload Guide
Meta description: Move your WordPress media library to Amazon S3, Cloudflare R2, Google Drive, Dropbox or OneDrive without broken images. Step-by-step setup, repair and FAQ.
URL slug: /loom-cloud-media-offload/guide/
-->
# Loom Cloud Media Offload: the complete guide to offloading WordPress media safely

Loom Cloud Media Offload is a WordPress media offload plugin. It moves the files in your Media Library to Amazon S3, Cloudflare R2, DigitalOcean Spaces, Backblaze B2, Google Drive, Dropbox or OneDrive, and it does this without ever showing your visitors a broken image. Before your site uses a cloud copy, Loom loads it from its public HTTPS link, exactly as a visitor's browser would. Your own copy stays on the server until the cloud copy has proved that it works.

This guide takes you from installation to everyday use. You do not need to be a developer. Technical notes for developers are collected at the end.

## What Loom Cloud Media Offload does

Loom stores your images, videos, PDFs and other uploads in cloud storage and serves them from there. Your server keeps less, your backups get smaller, and your media can come from a fast storage network.

Four rules keep your pages working:

1. **Checked before it is used.** After each upload, Loom downloads the public HTTPS response and compares it with the local file. The site switches to the cloud copy only when that check passes.
2. **A safety net stays in place.** If you ask Loom to delete local copies, it deletes them only after every size of the image has passed the check.
3. **Problems fix themselves where possible.** Every hour, Loom checks a few files. If a link has stopped working, visitors get the copy on your server while Loom repairs the link.
4. **Moves are reversible until they succeed.** When you switch storage, Loom copies and checks each file before it deletes the old copy. If the new links do not work, nothing changes.

Loom works with every image size WordPress creates, with the large original WordPress keeps for big photos, and with PDF previews. Links to your media that are already saved inside old posts keep working too, because Loom updates them as the page is shown.

Verification downloads a temporary copy of each file, so large uploads require additional bandwidth, time and temporary disk space. If the comparison cannot be completed, the local copy is kept.

Before you connect any storage, make sure your site meets three simple requirements.

## Before you start: requirements

Loom needs a reasonably modern server and a secure site.

| You need | Why |
|---|---|
| WordPress 5.5 or newer | Loom uses features added in that version. |
| PHP 7.4 or newer, with the OpenSSL extension | Loom encrypts your storage keys with AES-256-GCM, which needs both. Most hosts provide them. |
| HTTPS on your site (an SSL certificate) | Google, Dropbox and Microsoft only send you back to a secure address after you sign in. Loom also refuses any plain HTTP connection. |
| Outbound HTTPS from your server | Your server must be able to reach the storage service. Most hosts allow this. |

If you are unsure about PHP, look in **Tools > Site Health > Info > Server**. Your host can upgrade it for you if needed.

With the basics in place, the next decision is where your files should live.

## Which cloud storage should you choose?

Choose Amazon S3 or an S3-compatible service for any site that gets real traffic or relies on image search. Choose Google Drive, Dropbox or OneDrive for small sites, staging sites or archives.

| | Amazon S3, Cloudflare R2, DigitalOcean Spaces, Backblaze B2 | Google Drive | Dropbox | OneDrive |
|---|---|---|---|---|
| Built for serving website files | Yes | No | No | No |
| Your own domain (for example media.yoursite.com) | Yes | No | No | No |
| Images appear in Google Images | Yes, best with your own domain | Unlikely | Unlikely | Unlikely |
| Responsive images (smaller files for phones) | Yes | No | No | No |
| Speed | Fast, especially with a CDN | Slower, one extra redirect per image | Slower, one extra redirect per image | Slower, one extra redirect per image |
| Best for | Business sites, shops, blogs with traffic | Small sites, archives | Small sites, archives | Documents, small sites |

A CDN (content delivery network) is a network of servers that delivers files from a location close to each visitor. Cloudflare, Amazon CloudFront and Bunny are common examples.

Consumer drives work, and Loom checks every link they give, but they were not designed to host images for a website. If a drive returns a preview page instead of the file, Loom notices and keeps serving that file from your server.

Once you have chosen, install the plugin and open its settings.

## Install and open the settings

Installation takes a minute.

1. In WordPress, go to **Plugins > Add New > Upload Plugin**.
2. Choose the `loom-cloud-media-offload.zip` file and click **Install Now**.
3. Click **Activate**.
4. Open **Loom Cloud** in the left-hand admin menu. You can also click **Settings** under the plugin's name on the Plugins screen.

The settings screen has three parts:

- **Provider cards** at the top. Each card shows whether that storage is connected and which one is active.
- **Tabs**: General, Amazon S3, Google Drive, Dropbox, OneDrive and Health & Repair.
- **The HTTPS-only badge** in the corner, a reminder that Loom never uses an insecure connection.

Nothing is moved yet. Loom only starts working after you connect a storage service and choose it on the General tab.

## Connect your storage

Each storage service needs its own keys. Pick the one you chose above and follow its steps. The menus in the AWS, Google, Dropbox and Microsoft consoles change from time to time, so the steps below describe what to look for rather than exact button names.

### Amazon S3 and S3-compatible services (Cloudflare R2, DigitalOcean Spaces, Backblaze B2, MinIO)

You need a bucket (a storage container), an access key and a secret key.

1. **Create a bucket** in your provider's dashboard. Note its name and region (for example `us-east-1`; Cloudflare R2 uses `auto`).
2. **Create an access key** for a user that may upload, read and delete objects in that bucket. On AWS, give an IAM user `s3:PutObject`, `s3:GetObject`, `s3:DeleteObject` and `s3:AbortMultipartUpload` on the bucket.
3. **Make the files publicly readable.** Either allow public read access with a bucket policy, or put a CDN or custom domain in front of the bucket.
4. In WordPress, open the **Amazon S3** tab and fill in:
   - **Access Key ID** and **Secret Access Key**.
   - **Bucket name** and **Region**.
   - **Destination folder** (optional), for example `wp-content/uploads`. Files keep their year and month folders inside it.
   - **Public file URL** (optional), for example `https://media.yoursite.com`. Use it for a CDN or custom domain. Cloudflare R2 needs it, because R2's upload address is not public: enter your `r2.dev` address or your own domain.
5. For any service other than Amazon, open **Advanced** and enter the **Custom endpoint**, for example `https://<account-id>.r2.cloudflarestorage.com`. Tick **Use path-style URLs** if your provider asks for it.
6. Choose the **Object ACL** (access setting for each file):
   - **Public read** for most buckets.
   - **None** if your bucket has ACLs switched off. Many buckets created since 2023 do. In that case, make the files public with a bucket policy.
   - **Private** only if a CDN reads the files for you.
7. Click **Save Changes**, then **Test Connection**.

Addresses must start with `https://`. Loom will not save an `http://` endpoint.

### Google Drive

You need a Google Cloud project with the Drive API switched on.

1. In the Google Cloud Console, create a project and enable the **Google Drive API**.
2. Set up the **OAuth consent screen**. External is fine. Add your Google account as a test user.
3. Create **OAuth client** credentials of type **Web application**.
4. Copy the **Redirect URI** from Loom's Google Drive tab and add it to the client's authorized redirect URIs.
5. Paste the **Client ID** and **Client Secret** into Loom. Optionally add a **Destination folder ID**: the long code at the end of a Drive folder's web address.
6. Click **Save Changes**, then **Connect**, and approve access in the Google window.
7. Back in WordPress, click **Test Connection**.

Loom only asks for access to the files it creates, not to your whole Drive.

### Dropbox

You need a Dropbox app.

1. In the Dropbox App Console, click **Create app**. Choose **Scoped access** and either **App folder** or **Full Dropbox**.
2. On the app's **Permissions** tab, enable `files.content.write`, `files.content.read` and `sharing.write`, then submit.
3. On the **Settings** tab, add Loom's **Redirect URI** under OAuth 2 redirect URIs.
4. Paste the **App Key** and **App Secret** into Loom. The **Destination folder** is `wp-media` unless you change it.
5. Click **Save Changes**, then **Connect**, and approve access.
6. Click **Test Connection**.

### OneDrive

You need an app registration in Microsoft Azure.

1. In the Azure Portal, open **App registrations** and click **New registration**.
2. Under **Redirect URI**, choose **Web** and paste Loom's redirect URI.
3. Under **Certificates & secrets**, create a client secret. Copy its value straight away, because Azure hides it later.
4. Under **API permissions**, add the Microsoft Graph delegated permissions `Files.ReadWrite`, `User.Read` and `offline_access`.
5. Paste the **Application (client) ID** and **Client Secret** into Loom. Leave **Tenant** as `common` unless your app is limited to one organization. The **Destination folder** is `wp-media` unless you change it.
6. Click **Save Changes**, then **Connect**, and approve access.
7. Click **Test Connection**.

### What Test Connection proves

Test Connection does more than check your password. It uploads a tiny image, loads it from its public HTTPS link as a visitor would, and deletes it again. If visitors could not see your files, the test tells you why before anything goes live.

If you change a field, save first. Test Connection and Connect both use the saved settings, and Loom reminds you if you forget.

With a working connection, you can switch Loom on for new uploads.

## Turn it on for new uploads

New uploads go to the cloud as soon as you choose a provider.

1. Open the **General** tab.
2. Select your connected provider. The card shows **Connected** next to it.
3. Leave **Delete the local copy after a verified upload** off for now.
4. Leave **Check and repair cloud files automatically** on.
5. Click **Save Changes**.

Now upload one test image to the Media Library and add it to a draft post. Preview the post. The image should look exactly as before. In **Media > Library**, list view, the new **Storage** column shows the provider's name.

Your existing media is still on the server. Moving it is the next step.

## Offload your existing media library

Loom does not move existing files on its own, so you stay in control of when it happens.

1. Open the **Health & Repair** tab.
2. Under **Offload or move media**, click **Start offloading**.
3. Keep the page open. A progress bar shows how many files have been checked, and any problems are listed below it.
4. Click **Stop** at any time. Run it again later and it continues with the files that are not in the cloud yet.

Each file is uploaded, checked over HTTPS, and only then used by your site. A large library can take a while, because every image size is a separate file.

To move only a few files, go to **Media > Library** in list view, tick them, and choose **Offload to cloud storage** from **Bulk actions**.

Once your library is in the cloud, you may want the disk space back. Read the next section before you do.

## Should you delete the local copies?

Wait until you are sure your pages look right. Your local files are a safety net, and there is no rush to remove them.

When you are ready, tick **Delete the local copy after a verified upload** on the General tab. From then on:

- Loom deletes a file from your server only after every size of it has loaded from the cloud over HTTPS.
- If a file fails the check, the local copy stays and your site keeps using it.
- If a cloud link breaks later, Loom copies the file back from the cloud before it serves it from your server.

Two things need the local file. Editing an image in WordPress (crop, rotate, scale) and regenerating thumbnails both work on the original. If you plan to do either, copy the file back first with the bulk action **Copy files back to this server**.

Deleting local copies is safe because of the checks described next.

## How Loom prevents and fixes broken images

Loom watches your media for you and fixes most problems without your help.

**Every upload is checked.** Loom loads each new file from its public link over HTTPS. A link that answers with an error, or with a web page instead of the file, fails the check.

**Broken links fall back.** If a cloud link stops working, your site serves the copy on your server instead. If there is no local copy, Loom copies the file back from the cloud during its next check.

**Repairs run every hour.** When automatic checks are on, Loom checks a few files each hour, starting with the ones that need attention. For each broken link it tries, in order:

1. Creating the public link again.
2. Uploading the file again from your server.
3. Copying the file back to your server, so the site can serve it.

**Failed uploads are retried.** If the storage service is down when you upload, the file stays on your server, the Storage column says **Local - retry pending**, and Loom tries again each hour, up to five attempts in total.

**You can see everything.** The Health & Repair tab shows:

- **Media files**: everything in your library.
- **In cloud storage**: files served from the cloud.
- **Only on this server**: files not offloaded yet.
- **Need attention**: files Loom could not fix alone, plus uploads waiting for a retry.

The **Activity log** below lists what happened and when, with a link to each file. **Need attention** does not mean your site is broken. It means Loom is serving those files from your server and wants you to look at the reason in the log.

To check everything now, click **Check and repair now**. To check a few files, use the **Check and repair cloud files** bulk action in the Media Library.

Hourly checks rely on WordPress's built-in scheduler, which runs when your site gets visits. On a very quiet site, ask your host to set up a real cron job for `wp-cron.php`.

The same checks make it safe to change storage provider.

## Switch to a different storage provider

You can move from one storage service to another at any time, for example from Dropbox to Cloudflare R2.

1. Connect the new provider on its tab and click **Test Connection**.
2. Select it on the **General** tab and save. New uploads now go there.
3. Open **Health & Repair** and click **Start offloading**.

For each file, Loom works in a fixed order: copy, check, switch, clean up. It copies the file to the new storage (downloading it from the old one if your server no longer has it), checks the new link over HTTPS, switches your site to it, and only then deletes the old copy. If the new links do not work, Loom undoes the move and the file stays where it was.

Until you run **Start offloading**, older files keep working from the old provider. Keep the old provider connected until the move is finished, so Loom can still read from it.

Moving files safely depends on keeping your connections secure, which is the next topic.

## Security: HTTPS only and encrypted keys

Loom treats your files and keys as something worth protecting.

- **HTTPS only.** Every connection to a storage service, every redirect and every file address uses HTTPS. Loom refuses plain `http://` addresses and upgrades old `http://` media links in your posts, so visitors never see mixed-content warnings.
- **Certificates are always checked.** Even if another plugin switches certificate checks off, Loom keeps them on for its own connections.
- **Keys are encrypted.** Secret keys and sign-in tokens are encrypted with AES-256-GCM before they are saved, and they are never shown again on the settings screen.
- **Sign-in is protected.** Connecting Google Drive, Dropbox or OneDrive uses a one-time security code and PKCE, a standard that stops a stolen sign-in code from being reused.
- **Files never overwrite each other.** If you upload a second `logo.png` in the same month, Loom names it `logo-1.png`, so it cannot replace the first one in the cloud. Deleting one file never deletes a cloud file that another one still uses.
- **Only administrators can change settings.** Authors can offload their own media, but they cannot touch other people's files.

For extra protection, a developer can add your own encryption key to `wp-config.php`. See the developer section.

### Tamper detection

Loom watches for two kinds of tampering and tells you about both under **Health & Repair > Security**.

**Changed plugin files.** Every release includes a list of SHA-256 checksums, one for each plugin file. Once a day, and when you click **Check plugin files now**, Loom compares the files on your server with that list.

- **Unchanged** means every file matches the release.
- **Modified** means a file was changed, is missing, or was added. A new `.php` file inside the plugin is a common sign of malware. A red alert appears at the top of every admin screen, and **Show affected files** lists them.
- **Not available** means there is no checksum list. That happens with a copy taken straight from the code repository instead of a release download.

If files were modified, reinstall the plugin from the official release zip, then run the check again.

Someone who can change files on your server could also change the bundled list. To guard against that, tick **Compare plugin files with the checksums published on GitHub** on the General tab. Loom then also downloads the list attached to the official GitHub release, which nobody can change from your server. This is off by default because it contacts github.com.

**Changed media records.** For every offloaded file, Loom stores where it lives in the cloud. Each of these records is signed with a secret from your `wp-config.php` file. If someone edits a record directly in the database, for example to point your images at another website, the signature no longer matches. Loom then:

1. serves that file from your server instead,
2. refuses to delete anything in the cloud for it,
3. marks it **Tampered - served locally** in the Media Library, and
4. writes the event to the activity log.

Loom alerts you but never switches itself off, because switching off would break every offloaded image on your site.

**If you changed your wp-config.php salts,** every signature stops matching, and every file shows as tampered. Check that nothing else changed, then click **Trust current records** under Security. If you deleted local copies, those images stay unavailable until you do this.

Security also covers the day you stop using the plugin.

## Download a backup to your computer

You can save a copy of your media library, and optionally your active theme and the plugin's settings, as a zip file on your own computer.

1. Open **Health & Repair** and find **Download a backup**.
2. Choose what to include:
   - **Media library**: every file and image size. Files that are only in the cloud are fetched for the backup.
   - **Active theme**: if you use a child theme, its parent theme is included too.
   - **Plugin settings**: storage choices and folders. Secret keys and sign-in tokens are never included, so you re-enter them after restoring.
3. Click **Create backup** and keep the page open. A progress bar shows how far it has got. If you close the page, click **Continue backup** later.
4. When it is ready, click **Download backup**. A large library is split into parts of up to 500 MB, each with its own download button.

Only administrators can download a backup. The zip is kept in a protected folder under a random name, and it is deleted automatically after 24 hours. A stalled or failed backup is also cleaned up after 24 hours of inactivity. You can also click **Delete backup** once you have saved it.

Inside the zip, `backup-info.json` lists anything that could not be added and why, for example a file that is not on your server and not in the cloud, or a cloud download that failed.

**To restore:** copy the `media` folder's contents into `wp-content/uploads/`, and the `themes` folder's contents into `wp-content/themes/`.

## Before you deactivate or uninstall

Copy your files back first if you turned on **Delete the local copy**. Without the plugin, WordPress links to the files on your server again, and any file that is only in the cloud would be missing.

1. Open **Health & Repair**.
2. Under **Copy files back to this server**, click **Copy files back**.
3. Wait until it finishes, then deactivate the plugin.

Deactivating keeps your settings, so you can switch it back on later. Deleting the plugin from **Plugins > Installed Plugins** removes its settings, activity log and records. It does not delete anything from your cloud storage account.

If something goes wrong before then, the table below covers the most common causes.

## Troubleshooting

Start with the **Activity log** on the Health & Repair tab. It says what went wrong in plain words.

| What you see | Likely cause | What to do |
|---|---|---|
| Test Connection: "Uploading works, but visitors could not load the file" | The bucket or files are not public | Allow public reads with a bucket policy, choose **Public read**, or set a **Public file URL** for your CDN or domain |
| S3 error about ACLs | The bucket has ACLs switched off | Set **Object ACL** to **None** and use a bucket policy |
| Cloudflare R2 images do not load | R2's upload address is not public | Enter your `r2.dev` or custom domain as the **Public file URL** |
| "Only https:// addresses are allowed" | The endpoint or public URL starts with `http://` | Use the `https://` address of the same service |
| Connect fails or returns an error | Redirect URI mismatch, or the site is not on HTTPS | Copy the redirect URI from Loom exactly; make sure your site has an SSL certificate |
| "Could not refresh the access token" | The app secret changed or access was removed | Click **Reconnect** on the provider's tab |
| A file shows **Local - retry pending** | The storage service was unreachable during upload | Wait for the hourly retry, or use **Offload to cloud storage** on that file |
| A file shows **Needs repair** | Its cloud link failed and could not be fixed automatically | Read the log entry, fix the cause, then click **Check and repair now** |
| Google Drive or OneDrive images keep failing the check | The account serves preview pages instead of files | Use S3 or another S3-compatible service for images |
| Hourly checks never run | The site gets very few visits | Ask your host for a real cron job that calls `wp-cron.php` |

## Frequently asked questions

### Will my old posts break when I move images to the cloud?

No. Loom updates links to your media inside posts as each page is shown. The stored post text does not change.

### Is it safe to delete the images from my server?

Yes, once your pages look right. Loom deletes a local file only after every size of it has loaded from the cloud over HTTPS. Keep local copies if you edit images in WordPress often.

### What happens if my cloud storage goes down?

Files that fail the check are served from your server. If a file is only in the cloud and the service is down, that file is unavailable until the service returns. Keep local copies if this worries you.

### Can I use my own domain or a CDN?

Yes, with Amazon S3 and S3-compatible services. Enter the address in **Public file URL**, for example `https://media.yoursite.com`. It must use HTTPS.

### Does offloading help SEO and page speed?

It can. With S3 and a CDN on your own domain, images load quickly, keep responsive sizes for phones, and can appear in image search. Loom also tells browsers to connect to your media host early. Google Drive, Dropbox and OneDrive are slower and their images are rarely indexed.

### Does it work with WooCommerce product images?

Yes. Product images are ordinary Media Library images.

### Can I use more than one provider?

You can connect all four. New uploads go to the one selected on the General tab. Older files stay where they are until you move them.

### Where are my keys stored?

In your WordPress database, encrypted with AES-256-GCM. The settings screen never shows them again.

## For developers

Loom keeps its settings in the `cmo_settings` option and its per-file records in post meta (`_cmo_offload`, `_cmo_file`, `_cmo_health`, `_cmo_pending`).

**Constant**

- `CMO_ENCRYPTION_KEY`: define a long random string in `wp-config.php` to use your own encryption key instead of the WordPress salts. Set it before saving credentials. Changing it later makes saved secrets unreadable, so re-enter them afterwards.

**Filters**

| Filter | Purpose |
|---|---|
| `cmo_verify_uploads` | Return false to skip the HTTPS check (local copies are then never deleted) |
| `cmo_pre_verify_url` | Replace the URL check |
| `cmo_delete_local_copy` | Veto deleting local copies for an attachment |
| `cmo_content_filters` | Content filters whose upload URLs are rewritten (default: `the_content`, `the_excerpt`, `widget_text_content`, `widget_block_content`) |
| `cmo_s3_cache_control` | Cache-Control header for S3 objects (default one year) |
| `cmo_s3_multipart_threshold` | File size above which S3 uploads use multipart (default 32 MB) |
| `cmo_google_drive_public_url` | Public URL format for Drive files |
| `cmo_onedrive_public_url` | Public URL format for OneDrive files |
| `cmo_batch_size`, `cmo_scheduled_batch_size` | Files per Health & Repair request and per hourly run (default 5) |
| `cmo_reject_unsafe_urls` | Return false to allow a private-network S3-compatible server |

**Tests**

The repository includes an integration suite that runs against a disposable WordPress site with simulated S3 and Dropbox: `php tests/integration.php /path/to/wordpress`. Never run it on a live site.

## Get help

Email **loomcloud.media@jeemplugins.com** for support, or contact the author, jeemplugins.com, at **jassim.mohammad@jeemplugins.com**. The latest version and documentation are at [jeemplugins.com/cloud-media-offload](https://jeemplugins.com/cloud-media-offload).

If something is unclear, write to us. We read every message.
