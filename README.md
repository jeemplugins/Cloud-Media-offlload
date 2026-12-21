# Loom Cloud Media Offload

A WordPress plugin that moves your Media Library to Amazon S3 (and S3-compatible storage such as Cloudflare R2, DigitalOcean Spaces, Backblaze B2 and MinIO), Google Drive, Dropbox or OneDrive, without ever showing a broken image.

- **HTTPS only.** Every connection, redirect and file address.
- **Checked before it is used.** Each file is downloaded from its public link and compared to the local copy before the site switches to it.
- **Self-repairing.** Broken links fall back to the local copy and are fixed by an hourly check.
- **Safe moves.** Switching provider copies, checks, switches, then deletes the old copy.

Author: **jeemplugins.com** · Plugin page: [jeemplugins.com/cloud-media-offload](https://jeemplugins.com/cloud-media-offload) · Support: loomcloud.media@jeemplugins.com · Author contact: jassim.mohammad@jeemplugins.com

## Documentation

- [User guide](docs/user-guide.md): installation, connecting each provider, offloading, repair, switching providers, troubleshooting and FAQ.
- [readme.txt](readme.txt): the WordPress.org listing.
- [Security audit](docs/security-audit.md) and [design audit](reviews/audit-as-design-eng.md).
- [Keyword clusters](docs/seo/keyword-clusters.md) and [technical SEO notes](docs/seo/technical-seo-audit.md).

## Requirements

WordPress 5.5+, PHP 7.4+ with OpenSSL (AES-256-GCM), HTTPS on the site.

## Development

```
php tests/integration.php /path/to/disposable/wordpress
```

The suite runs against a real WordPress install with S3 and Dropbox simulated through `pre_http_request`. It changes settings and creates and deletes media, so never point it at a live site. The plugin folder must be installed as `wp-content/plugins/loom-cloud-media-offload`.

Files in `.distignore` (tests and repository files) are left out of release zips.

Build a release with `php tools/build-release.php`. It writes `dist/loom-cloud-media-offload-<version>.zip` and `dist/checksums.json`. **Attach both to the GitHub release `v<version>`**: the plugin's optional GitHub comparison downloads `checksums.json` from there to detect tampered plugin files.

Before a release, run [Plugin Check](https://github.com/WordPress/plugin-check) on the release build (the plugin folder with `.distignore` entries removed):

```
wp plugin check loom-cloud-media-offload --include-low-severity-errors
```

Install it from `dist/loom-cloud-media-offload-<version>.zip`, never from GitHub's **Code → Download ZIP**. That download unpacks to a `Cloud-Media-offlload-main` folder and still holds `tests/`, `tools/`, `.github/` and the dotfiles, so Plugin Check reports hundreds of false errors: a `TextDomainMismatch` on every translated string (the folder name is not the `loom-cloud-media-offload` text domain), plus file, escaping and offloading errors from the test and build scripts, which never ship.

It must report no errors. The two S3 host strings carry a documented `phpcs:ignore` for the Offloading sniff: they are the storage API the site owner configures (declared under "External services" in readme.txt), not plugin assets.

## License

Copyright (C) 2026 Jassim Mohammad (jeemplugins.com).

Loom Cloud Media Offload uses a **split licence** (from version 1.4.0):

| Part | Licence |
|---|---|
| PHP code (`*.php`) | GNU GPL v2 or later: see [licenses/GPL-2.0.txt](licenses/GPL-2.0.txt) |
| CSS, JavaScript, images, documentation, `checksums.json` | Proprietary, all rights reserved: see [licenses/PROPRIETARY.txt](licenses/PROPRIETARY.txt) |
| The name "Loom Cloud Media Offload" and its branding | Trademark of jeemplugins.com, not licensed |

You may use the plugin on sites you own or manage. You may not sell, resell or redistribute it, or publish copies or forks under its name, without written permission. Full terms: [LICENSE](LICENSE). Versions up to 1.3.0 remain GPL.

Security issues: see [SECURITY.md](SECURITY.md). Releasing a new version: see [docs/releasing.md](docs/releasing.md).
