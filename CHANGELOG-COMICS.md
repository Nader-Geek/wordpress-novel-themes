# Comic customization changelog

## 3.0.4-beta.1-comics.1 — 2026-12-02

Custom build based on XI Novels 3 beta 3.0.4-beta.1. Not an official upstream release.

### Added

- Shared chapter-image manager for the author studio and WordPress editor: bulk media selection/upload, multipart fallback, previews, natural filename sorting, drag/drop, keyboard/touch move buttons, removal/replacement and ordered attachment persistence.
- Explicit manga/manhwa/manhua/comics/webtoon taxonomy and work format/reading-direction settings.
- Comic-only discovery defaults for catalog, home, updates, ranking, related works and public profile/activity lists, with parent-resolved imported chapters and correct taxonomy counts. Hybrid text/comic mode remains available.
- Arabic theme catalogs and RTL layout, with UI direction separate from manga page direction.
- Reader page controls, keyboard/native swipe support, full-size new strips, per-title direction/width preferences, complete alternate-server selection and account chapter progress.
- Disposable integration/storage suites and compiled translation placeholder checks.

### Compatibility and fixes

- Preserved `novel`/`chapter` post types, links and `_xin_format` / `_xin_direction` / `_xin_novel` / ordered `_xin_pages` metadata. No destructive migration or automatic conversion of legacy text works.
- Nonce/capability/image ownership checks and atomic list validation prevent malformed/truncated requests from clearing existing pages. Removal/replacement leaves media files intact.
- Image chapters use a native multipart editor by default; existing text chapters retain their editor.
- Locked guest readers emit no chapter images or alternate-server JSON; chapter progress rejects unavailable content.
- Fixed RTL skip-link overflow, horizontal reader first-page sizing, Latin wordmark order and inherited text-reader spacing.
- Patched optional importer S3 mirrors to work without the old theme's functions; backfill/statistics resolve parents, resume beyond completed batches and advance past failed files.
- Offloaded image previews/srcset no longer invent nonexistent remote derivatives. Credential constants are never copied into saved options.
- Refreshed English/Portuguese catalogs with English fallback for new feature strings; Arabic translations are included for theme labels.

### Limits

This remains beta-derived software. Live S3/R2, MySQL/MariaDB scale, alternate browser engines, production hosting and payment gateways were not certified in this session. No private-media/DRM service or new dedicated CBZ/CBR importer was added. The fork handoff targets `Nader-Geek/wordpress-novel-themes` on `feature/xin-v2-manga-comics`, without a direct merge to `main` or a production deployment.
