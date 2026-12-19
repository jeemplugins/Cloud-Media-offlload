# How to release a new version

Follow these steps every time you publish a new version of Loom Cloud Media Offload. They take about 15 minutes. The example uses version **1.4.0**: replace it with your new version number.

## What a release is made of

A release on GitHub has three parts:

1. **A tag** such as `v1.4.0`: a permanent marker on the exact code you released.
2. **The plugin zip**, `loom-cloud-media-offload-1.4.0.zip`: what people install.
3. **`checksums.json`**: the list of file fingerprints. The plugin's optional GitHub file check downloads it from the release at this exact address:

   `https://github.com/jeemplugins/Cloud-Media-offlload/releases/download/v1.4.0/checksums.json`

   So the tag must be named `v` + the version, and the file must be named exactly `checksums.json`.

Always attach the zip and `checksums.json` from **the same build**. If they come from different builds, sites using the GitHub check will show a false "files changed" alert.

## Step 1: Update the version number

Change the version in these four places, in one pull request:

| File | What to change |
|---|---|
| `loom-cloud-media-offload.php` | `Version:` in the header |
| `loom-cloud-media-offload.php` | `define( 'CMO_VERSION', '…' );` |
| `readme.txt` | `Stable tag:` |
| `readme.txt` | add a `= 1.4.0 =` entry at the top of `== Changelog ==`, and one under `== Upgrade Notice ==` |

If a new WordPress version is out and you've tested it, also update `Tested up to:` in `readme.txt`.

Version numbers: change the last number for bug fixes only (1.4.0 → 1.4.1), the middle number for new features (1.4.1 → 1.5.0), and the first number for big changes that break something for existing users (1.5.0 → 2.0.0).

## Step 2: Test and merge

1. Make sure the automated checks on the pull request are green.
2. If you can, run the test suite and Plugin Check (see `README.md` → Development).
3. Merge the pull request into `main`.

## Step 3: Build the zip

On a computer with PHP and git installed:

```bash
git checkout main
git pull
php tools/build-release.php
```

The build refuses to run if you have uncommitted changes. That's on purpose: only committed code can go into a release. Commit or discard your changes, then run it again.

It creates two files in the `dist/` folder:

- `dist/loom-cloud-media-offload-1.4.0.zip`
- `dist/checksums.json`

It also prints the zip's SHA-256 fingerprint. Copy it for the release notes.

Don't commit the `dist/` folder or the zip. They're ignored by git on purpose.

**If you can't build it yourself:** ask Claude Code to "build the release zip from main". It runs the same script and gives you both files.

## Step 4: Check the zip (2 minutes)

1. Open the zip and confirm the folder inside is `loom-cloud-media-offload`. It must contain `checksums.json`, `LICENSE`, `SECURITY.md` and `readme.txt`, and must **not** contain `tests`, `docs`, `tools`, `.github` or `.10x`.
2. Install it on a test site (Plugins → Add New → Upload Plugin), activate it and open **Loom Cloud** in the admin menu.
3. On the **Health & Repair** tab, under **Security**, click **Check plugin files now**. It should say all files match.

## Step 5: Publish the release on GitHub

1. Go to https://github.com/jeemplugins/Cloud-Media-offlload/releases and click **Draft a new release**.
2. **Choose a tag:** type `v1.4.0` and click **Create new tag: v1.4.0 on publish**. Make sure **Target** is `main`.
3. **Release title:** `Loom Cloud Media Offload 1.4.0`.
4. **Description:** paste the changelog entry for this version from `readme.txt`, plus the SHA-256 line printed by the build:

   ```text
   SHA-256 of the zip: <paste the fingerprint here>
   ```

5. **Attach binaries:** drag in **both** files from `dist/`: the zip and `checksums.json`. Before you click Publish, check the names shown under the upload box. They must be exactly `checksums.json` and `loom-cloud-media-offload-1.4.0.zip`, with nothing added (see "File names are wrong" below).
6. Leave **Set as a pre-release** unticked, keep **Set as the latest release** ticked, and click **Publish release**.

## Step 6: Confirm it worked

1. On the release page, check that both files are listed under **Assets**.
2. Open this address in your browser, with your version number. It should download `checksums.json`, not show "Not Found":

   `https://github.com/jeemplugins/Cloud-Media-offlload/releases/download/v1.4.0/checksums.json`

3. On your test site, go to **Loom Cloud → General**, tick **Compare plugin files with the checksums published on GitHub** and save. Then click **Check plugin files now** on the **Health & Repair** tab. It should say all files match.
4. Upload the same zip to your plugin page on jeemplugins.com, so both download sources are identical.

## Fixing mistakes

- **File names are wrong, and the checksums.json link says "Not Found":** GitHub keeps the exact name of the file you upload, and the plugin only looks for `checksums.json`. Two common causes:
  - **`checksums_1.json`**: your browser saved a second download as `checksums (1).json` because an older copy was already in your Downloads folder. Delete the old copies, rename the files and upload them again.
  - **`checksums.json.json`**: your computer hides file extensions, so typing `.json` added it a second time. Turn extensions on (Windows File Explorer: **View → Show → File name extensions**; Mac Finder: **Settings → Advanced → Show all filename extensions**), rename the files and upload them again.

  To replace them: edit the release, delete the wrongly named files, drag in the correctly named ones, wait for the uploads to finish and click **Update release**. Then repeat Step 6.
- **Forgot a file, or attached the wrong one:** edit the release, remove the wrong file and upload the right one. Both files must come from the same build.
- **Found a bug right after publishing:** don't replace the zip under the same version number. Sites that already updated wouldn't get the fix, and their file checks would fail. Release a new version (for example 1.4.1) instead.
- **Tagged the wrong code:** delete the release and its tag on GitHub, then repeat Step 5.

## Never

- Never edit files inside a built zip by hand. The file check will flag every changed file on every site.
- Never attach a `checksums.json` from a different build.
- Never reuse a version number that was already published.
