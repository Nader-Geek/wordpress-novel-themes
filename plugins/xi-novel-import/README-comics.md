# XI Novel Import — comic storage compatibility build

Custom version **2.0.0-comics.1**. Optional with XI Comics Library; normal chapter-image uploads work without this plugin.

The existing text import/scheduling functionality is retained. This patch does not add a new dedicated CBZ/CBR comic importer. The storage compatibility changes are:

- S3 mirror sources read the shared `_xin_pages` metadata rather than requiring an old XIN-Com theme function.
- Statistics/backfill resolve comic format through the parent title, with a fallback for standalone legacy comic chapters.
- Manual backfill scans at most 40 chapters and attempts at most 20 pending image uploads per click, with a per-user one-hour continuation cursor. Failed files cannot block later chapters; a new pass retries them.
- Only originals are offloaded; WordPress/media preview URLs and srcset no longer point at derivatives that do not exist remotely.
- `XNI_S3_KEY` and `XNI_S3_SECRET` constants override settings at runtime and are never copied into saved form options. A blank ordinary saved-secret field still preserves its existing value.

Use Tools → Chapter import → S3 settings. Keep local copies enabled during staging. Verify endpoint, region, bucket, ACL/bucket policy and public CDN URLs with your provider. Existing save-triggered offload remains synchronous; it is not a new background-queue system. Changing destinations is not an automatic storage migration.

Storage behavior was tested with intercepted HTTP, including signed requests, failures and mirrors. A real S3/R2 account was not used. Chapter UI locks do not make public storage objects private. Do not treat this as signed/private delivery or DRM.

Back up plugin files/database/uploads before replacing an existing installation. Full Arabic setup and technical notes are in the distribution/source documentation. Original XI Community attribution and GPL-2.0-or-later licensing are retained.
