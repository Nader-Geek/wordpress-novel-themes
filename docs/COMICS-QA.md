# Comic customization — QA report

**Build:** XI Comics Library `3.0.4-beta.1-comics.1`

**Date:** 2026-12-02

**Outcome:** the local checks below passed. This is not a production deployment or an external S3-provider certification. The fork handoff targets `Nader-Geek/wordpress-novel-themes` on `feature/xin-v2-manga-comics`; changes are not merged directly into `main`.

## Environment

- Base: upstream main `37656049aad570ea257f229ddc00f65527a7a307`; XI Novels 3 beta `3.0.4-beta.1` theme tree.
- WordPress **7.1.5**, PHP **8.4.28**, SQLite integration/drop-in; PHP GD, mbstring and zip available.
- Customized `xin-v2` theme; tests repeated with `xin-v2-kit` enabled and disabled. Patched optional `xi-novel-import` active for storage/mirror testing.
- Playwright with Chromium headless shell **159.0.8154.6**. Desktop viewports 1360/1440px; mobile viewports 390px and 320px, including touch emulation.
- Arabic core language pack matching WordPress 7.1.5 installed successfully; site default `ar`. Administrator locale was temporarily set to Arabic for the dedicated admin test, then returned to English for reproducible automated editor controls.
- Disposable demo: five comic types, ten readable chapters, one locked chapter, a preserved legacy text title/chapter, numbered sample pages and an 800×5000 image. All artwork is geometric QA sample artwork, not licensed manga content.

## Results

| Suite | Result |
|---|---|
| Content/settings/security integration, Kit enabled | **43 passed / 0 failed** |
| Same integration suite, Kit disabled | **43 passed / 0 failed** |
| Optional S3/CDN adapter and backfill, HTTP intercepted | **23 passed / 0 failed** |
| Public reader, mobile navigation, studio and native admin browser workflow | **44 passed / 0 failed** |
| Alternate servers, keyboard, scrolling, width preference and live account-progress browser workflow | **11 passed / 0 failed** |
| Native touch swipe and mobile-reader layout | **5 passed / 0 failed** |
| Native Arabic wp-admin and media-modal workflow | **5 passed / 0 failed** |
| Additional public smoke across routes/locales | **7 responses HTTP 200; 0 JS exceptions; 0 horizontal document overflow** |
| PHP lint | **97 files checked / 0 syntax failures** |
| JavaScript syntax | **15 files checked / 0 syntax failures** |
| Compiled ar/en_US/pt_BR placeholder/coverage validation | **2,250 source entries checked / 0 failures** |
| Translation rebuild | **750 source strings; 751 MO entries per locale including header; no missing strings** |
| Whitespace/patch checks | `git diff --check` passed; binary patch round-trip checked during packaging. |

The translation builder reports unused map entries because the upstream reference maps are shared across UI variants. These are not missing translations. New comic vocabulary in the Portuguese catalog can fall back to English; the Arabic theme mapping is authored separately.

## What the integration suites exercise

- Comic taxonomy/five standard types, format/direction settings, existing text remaining text, and imported chapters resolving format from parents without duplicated chapter flags.
- Home/catalog/search/updates filtering, hybrid restoration, unpublished-parent exclusion, announcement retention, legacy chapter-index preservation, accurate genre choices/counts and shared term-cache integrity.
- Comic chapter native editor versus legacy text block editor; registered chapter page IDs not exposed as REST metadata.
- Exact ordered ID persistence, deduplication and deliberate empty-list save.
- Bad nonce, missing manager fields, wrong JSON/ID types, foreign/private attachments, non-image IDs, missing upload tokens, truncated uploads and insufficient user capability preserving the original list.
- Detachment preserving originals; full dimensions and WordPress attachment-URL/CDN filters.
- Authenticated available-chapter progress, with locked/unpublished-parent/anonymous requests rejected.
- Storage parent resolution, legacy fallback, counts, signed PUT/payload hashes, kept local copies, failed uploads retaining readable local files, ignored unrelated posts, complete/partial mirrors and unsafe source rejection.
- Original-only remote previews/media responses/srcset; resumable backfill beyond 40 completed chapters, within-chapter budgets, progress past failures and subsequent retry.
- Saved-secret blank-field preservation and ensuring wp-config credential constants are never copied into saved form settings.

## What the browser actually did

These were real browser actions against the disposable WordPress install, not screenshots alone or mocked component tests:

- Opened Arabic home/catalog/readers and filtered the catalog to manhwa.
- Verified the manga begins at page 1, with no double RTL reversal; tested page controls, focused keyboard arrows and native horizontal scrolling.
- Changed direction, reloaded to verify per-title preference, and opened a different work to confirm its own vertical default.
- Loaded a real 5000px strip and verified the image's natural dimensions on desktop/mobile.
- Opened the mobile drawer, checked RTL placement and measured document width at mobile/desktop sizes.
- Sent touch events that advanced a right-to-left manga page; checked a 320px reader.
- Logged in as an author, moved pages with buttons and drag/drop, opened/closed a preview, replaced through the actual WordPress media modal, selected local files, reordered pending files, submitted the multipart studio form and reloaded to verify attachment-ID persistence.
- Removed a page, saved/reloaded, and confirmed its original attachment remained available.
- Opened the same page manager in wp-admin, reordered and saved through WordPress Update, uploaded through native asynchronous media, verified a 5000px upload stayed unscaled and saved a second file through the classic multipart fallback.
- Changed the admin user's locale to Arabic, checked native RTL/no overflow and opened the Arabic media modal.
- Switched a complete alternate server, loaded its images through intercepted requests, checked exact order and saved source preference; verified that locked guest HTML includes neither page images nor alternate-source JSON/URLs.
- Sent the reader's real authenticated REST progress request and received HTTP 200 with `saved: true`.

Seven additional public smoke requests covered Arabic home, catalog, open reader and locked reader, plus English/Portuguese/Russian home. They all returned 200 with no JS exceptions and no document overflow. Arabic pages used `lang="ar" dir="rtl"`.

## Fixes driven by browser testing

- The old offscreen `left:-9999px` skip link expanded an RTL document by 9999px; clipped/focusable skip-link styling removed the overflow.
- Horizontal page sizing previously centered the second image on load; full-width slides now begin at page 1.
- Replacement now opens the WordPress media-library view rather than leaving the user on an empty upload tab.
- Comic chapters use a native multipart editor by default; file inputs are no longer presented as though Gutenberg's independent metabox save path were a normal multipart form.
- The reader consumes the REST response body rather than leaving the account-progress fetch body unread.
- Latin wordmark direction and inherited fixed text-reader spacing were corrected for the separate comic reader/RTL layout.

## Scope and caveats

- S3 operations were intercepted. No real AWS S3, R2, MinIO, paid service, DNS failover, ACL policy or billing behavior was exercised.
- Chromium is the only browser engine exercised here. Physical iOS/Android devices, Safari/Firefox, assistive-technology certification, MySQL/MariaDB scale and older supported WordPress/PHP versions require additional staging QA.
- No production migration, automatic main-branch merge, payment-gateway flow or load test was performed.
- Locked image suppression is an application-level reader behavior, not private/signed storage or DRM. Standard public uploads/CDN files remain directly accessible by URL.
- Some original optional-plugin administration remains in its upstream languages. The theme Arabic catalog and WordPress core language pack are separate.
- The classic editor is the default for image chapters. A filter allows an advanced block-editor opt-in, but that opt-in is not covered by the default workflow certification; use media-modal uploads there.
- Existing text content is preserved and may still be opened by its old direct links or private editorial/library workflows. Comic-only discovery is not a private-content flag.
- Already-scaled historical attachments are not automatically restored to their original quality.
- The QA users/database, admin/author passwords and storage settings are deliberately excluded from release files. The installable archives contain code/assets only, not the disposable WordPress install.

## Re-running

The two PHP suites and translation checker are in `tools/tests/`; commands are in [COMICS.md](COMICS.md). Browser runs used disposable local fixtures and Playwright; sanitized pass/fail logs and representative screenshots are included in the handoff bundle, not the private fixture credentials.

Full-page home screenshots render the upstream lazy sections for capture so below-the-fold content is visible; the `content-visibility` performance optimization stays enabled on the actual site. Screenshots use sample content for functional verification, not final production branding/content.
