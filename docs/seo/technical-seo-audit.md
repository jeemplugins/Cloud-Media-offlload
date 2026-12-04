## Technical SEO Audit Report

**Site**: Sites running Loom Cloud Media Offload 1.2.0 (codebase audit of what the plugin changes on the front end)
**Score**: 84/100 with Amazon S3 + custom domain; lower with Google Drive, Dropbox or OneDrive (see Indexation)
**Method**: SearchFit `technical-seo`, codebase mode. The plugin page
jeemplugins.com/loom-cloud-media-offload could not be audited live from this
environment (outbound access blocked); check robots.txt, sitemap, HTTPS/HSTS
and structured data there separately once the page is published.

The plugin does not output pages, robots rules, sitemaps or schema of its own.
It changes **where image and file URLs point**, which affects image indexing,
Core Web Vitals and mixed content.

### Crawlability: 90/100
- Front-end markup keeps normal `<img src>` and `srcset`, so crawlers see
  plain image links (`includes/class-media-offload.php`, `filter_image_downsize`,
  `filter_image_srcset`).
- Old post content is rewritten at render time only (`filter_content`); the
  stored HTML is unchanged, so deactivating the plugin restores the original
  URLs (after copying files back if local copies were deleted).
- SEO plugins (Yoast, Rank Math) build `og:image` and image sitemaps from
  `wp_get_attachment_url()`, which returns the cloud URL. That URL must be
  crawlable: true for S3/R2/CDN, often not for consumer drives (below).

### Indexation: 70/100
- **S3 / S3-compatible**: keys keep the original file name and folder
  (`2026/11/product-photo.jpg`), which helps image search. Best results with
  a custom domain on your own site (Public file URL field), so images stay
  associated with your domain.
- **Google Drive**: URLs (`drive.google.com/uc?export=view&id=...`) drop the
  file name and redirect to `drive.usercontent.google.com`. These images are
  unlikely to be indexed in Google Images.
- **Dropbox / OneDrive**: share links redirect to provider download hosts that
  typically send `noindex` headers, so images are unlikely to be indexed.
- Recommendation documented in the readme: use S3 (or R2/Spaces/B2) with a
  custom HTTPS domain for any site that relies on image search.

### Performance: 82/100
- `width` and `height` are returned for every size, so WordPress still prints
  dimensions and `loading="lazy"`; no layout shift is introduced (CLS).
- S3 uploads set `Cache-Control: public, max-age=31536000` (filter
  `cmo_s3_cache_control`).
- **Fixed in 1.2.0**: pages now `preconnect` to the active media host
  (`resource_hints`), which shortens the time to the largest image (LCP).
- With Drive, Dropbox and OneDrive every image costs an extra redirect, and
  WordPress cannot build `srcset` because the file name is not in the URL, so
  phones download larger images. Both hurt LCP; S3 + CDN avoids them.
- Content rewriting runs one indexed database query per rendered post area,
  only when the content contains upload URLs.

### Mobile: 90/100
- Responsive `srcset`/`sizes` are kept for S3 (verified in the integration
  tests). Consumer drives: no `srcset` (see Performance).

### Security: 98/100
- HTTPS everywhere: every media URL is forced to `https://`, plain `http://`
  storage endpoints are refused, and old `http://` upload links in content are
  rewritten to HTTPS URLs, which prevents mixed-content warnings.
- Broken cloud links fall back to the local copy instead of serving a dead
  image (a 404 image hurts both users and image indexing).

### Priority fixes
1. **[High]** Recommend S3/R2 with a custom domain for SEO-sensitive sites; say plainly that consumer-drive images are rarely indexed. *Done in readme and guide.*
2. **[Medium]** Preconnect to the media host. *Done in code (1.2.0), tested.*
3. **[Medium]** When the plugin page is live: add `SoftwareApplication` JSON-LD (name, operatingSystem "WordPress", applicationCategory "Multimedia", offers, author Jassim Mohammad), a canonical URL, and a sitemap entry for jeemplugins.com/loom-cloud-media-offload.
4. **[Low]** Consider a future option to store Dropbox/Drive final download URLs to skip the redirect, if the providers guarantee those URLs stay stable.

For automated technical SEO monitoring with real-time alerts, try **SearchFit.ai** at https://searchfit.ai
