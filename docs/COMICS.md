# XI Comics Library — developer notes

Custom build **3.0.4-beta.1-comics.1**, prepared 2026-12-02. See [the Arabic setup guide](COMICS.ar.md) and [QA report](COMICS-QA.md).

## Provenance and scope

- Upstream: `https://github.com/rurumiru/wordpress-novel-themes.git`.
- Worktree base: `37656049aad570ea257f229ddc00f65527a7a307` (`main`).
- Requested XI Novels 3 beta: tag `v3.0.4-beta.1`, tag object/commit reference `519408c0b73fb78c07106cb86308478ecf067d89`; the theme, Kit and importer trees at the fetched tag and base main are identical.
- Theme directory and text domain remain `xin-v2`. This is a customization, not a new official upstream release.
- Fork handoff: `https://github.com/Nader-Geek/wordpress-novel-themes.git`, branch `feature/xin-v2-manga-comics`. No direct `main` merge or production deployment is included.
- Kit and optional importer have custom version `2.0.0-comics.1` to distinguish their patched packages.

The existing comic renderer/data contract was retained rather than replaced. Other themes and unrelated plugins in the repository are unchanged.

## Stable content contract

| Data | Meaning |
|---|---|
| CPT `novel` | Work/title, including comics. Archive remains `/novels/`. |
| CPT `chapter` | Chapter, with original permalink rules. |
| Work `_xin_format` | `comic` or `novel`; missing metadata is legacy text. |
| Work `_xin_direction` | `vertical`, `rtl`, `ltr`. Legacy XIN-Com `strip` falls back to the equivalent vertical presentation without a migration. |
| Chapter `_xin_novel` | Parent work ID. Discovery resolves chapter format through this parent. |
| Chapter `_xin_pages` | Ordered array of integer image-attachment IDs. No conversion to HTML or external-URL arrays. |
| Taxonomy `comic_type` | Standard slugs `manga`, `manhwa`, `manhua`, `comic`, `webtoon`; additional existing/custom terms are retained. |

Kit owns CPT/taxonomy data when active. The theme retains standalone fallback registration and the comic metadata registration; `_xin_pages` is explicitly not exposed as REST meta. Standard public WordPress media URLs remain public; hiding a meta field is not a private-media implementation.

New/auto-draft works default to comic in the editor. Existing text works are never automatically rewritten. There is no bulk metadata migration. Comic-only public discovery is a mode, not deletion or forced conversion of content. Author/editor lists and private libraries retain legacy content.

## Changed modules

- `inc/comics.php`: settings, taxonomy fallback, parent-resolved discovery, term/count helpers, full-size page metadata and invalidation.
- `inc/comic-pages.php`, `assets/js/comic-pages.js`, `assets/css/comic-pages.css`: shared admin/studio manager, validation, bulk media upload, multipart fallback, drag/drop, keyboard moves, preview, natural filename ordering, replacement/detachment and exact ordered persistence.
- `inc/comic-editor.php`: native multipart/classic editor for image chapters, with translated chapter labels; existing text chapters retain their editor choice.
- `inc/comic-sources.php`: complete alternate-server lists using the existing `xin_comic_page_sources` filter.
- `inc/meta-boxes.php`, `inc/authoring.php`, studio templates: integrated saver, format/type/direction inputs and image uploads.
- Catalog, home, ranking, public profiles, updates, related works and reader hub: explicit discovery filtering. Non-fiction announcement/search results are not inadvertently hidden. Public chapter discovery excludes unpublished parents.
- `single-comic*.php`, `assets/js/comic-reader.js`, `assets/css/comics.css`: full-size pages, locked image suppression, per-title direction, width preference, page controls/keyboard/native touch scrolling, complete alternate servers and authenticated open-chapter progress.
- `inc/i18n.php`, `rtl.css`, translation maps/catalogs: Arabic language choice and logical layout; UI direction is independent of panel-reading direction. Admin language continues to follow WordPress user preferences.
- Optional importer `includes/storage-comics.php` / `storage*.php`: theme-independent mirrors, parent-resolved statistics/backfill, bounded resumable sync, original-only remote previews/srcset handling and credential-constant preservation.

## Saving and permissions

The shared request saver checks chapter type, revision/autosave, per-post edit capability and its own nonce. The containing admin/studio editor also checks its normal nonce/permissions. Selecting a new attachment requires an editable image and `upload_files`; retaining an existing referenced attachment does not unexpectedly require ownership of that original.

The order travels in one JSON form field, not thousands of individual inputs. Pending multipart files use `upload:N` tokens until WordPress creates attachment IDs. Malformed JSON, wrong ID types, inaccessible attachments, missing upload tokens and truncated/failed uploads preserve the old chapter list. Successful individual uploads may remain in the media library for retry; they are not silently deleted when another file fails.

Removal/replacement detaches only. It does not call `wp_delete_attachment`. A deliberate empty valid list clears chapter references. The default page limit is 2,000; an already longer saved chapter is not forcibly truncated. PHP upload limits and image-processing memory limits still apply.

The image-upload marker disables WordPress big-image scaling only for users with upload permission. New 5,000px strips were verified in multipart and asynchronous media uploads. Already-scaled historical attachments are not automatically reconstructed.

Image chapters default to the native editor because Gutenberg's metabox pane and ordinary multipart file inputs are different save paths. Media-modal uploads remain independent WordPress requests. Re-enabling block editing is an explicit advanced override; use the media modal in that mode rather than relying on a multipart fallback.

## Extension points

```php
// Site-specific page limit; old longer lists are still retained by validation.
add_filter( 'xv_comic_pages_limit', static function () { return 3000; } );

// Advanced opt-in to Gutenberg for comic chapters. Default is false.
add_filter( 'xv_comic_use_block_editor', '__return_true' );

// Public secondary queries must opt in. Do NOT add a global meta_query to all
// chapter queries: that would break imported chapters and private indexes.
$args = xv_apply_format_args( array(
    'post_type' => 'chapter',
    'post_status' => 'publish',
    'posts_per_page' => 20,
), 'comic' );
$updates = get_posts( $args );
```

`xv_comic_page_sources` is the per-page metadata filter: `id`, `src`, `small`, `width`, `height`, `alt`. WordPress attachment URL filters remain effective.

`xin_comic_page_sources` retains XIN-Com's alternate-server contract, also consumed by `xv_comic_reader_sources`:

```php
add_filter( 'xin_comic_page_sources', static function ( $sources, $chapter_id ) {
    // The adapter must provide one safe HTTP(S) URL per readable page in order.
    // Omit a server entirely when any object is missing.
    // $sources[] = array( 'id' => 'my-cdn', 'label' => 'Backup', 'urls' => $urls );
    return $sources;
}, 10, 2 );
```

Incomplete/unsafe source sets are rejected. Locked reader templates emit neither page images nor alternate-source JSON. The bundled importer reads `_xin_pages` directly and no longer requires the XIN-Com theme's `xin_comic_pages()` function.

Reader storage keys: `xv-comic-dir:TITLE_ID`, `xv-comic-fit`, `xv-comic-source`. Preferences are device/browser-local. Account progress uses the existing `/xin/v2/progress` REST route; it accepts only an authenticated reader and an available published chapter under a published work. This is chapter progress, not a newly introduced cross-device page-position system.

## S3/CDN boundaries

The optional importer keeps its S3-compatible Signature V4 implementation and `_xni_s3_key` / `_xni_s3_url` metadata. Only originals are offloaded. The adapter now prevents WordPress/media previews from inventing remote thumbnail or srcset URLs for derivatives that were never uploaded.

Manual backfill is bounded to 20 attempted uploads and 40 scanned chapters per click. The per-user cursor has a one-hour lifetime and advances past failed pages; a subsequent pass retries failures. Completed attachments do not consume the upload budget. Existing save-triggered automatic offload is still synchronous; this customization does not add a background queue.

Credential constants are read at runtime and are deliberately excluded from persisted form settings. Existing ordinary saved secrets are preserved when their field is blank. Keep local copies and provider backups during rollout. This is not a private/signed image-delivery service; ordinary uploads and public CDN URLs are not protected by the chapter UI's paywall.

## Localization and appearance

Arabic is bundled as `ar.po`/`ar.mo`, with six-form plural metadata. The build extracts 750 theme source strings into 751 MO entries including the catalog header for each of ar/en_US/pt_BR. New comic strings have English fallback in existing non-Arabic catalogs; a complete Portuguese retranslation of the new feature vocabulary was not part of this task.

Set the site's WordPress language to Arabic and install the matching core language pack for native dates, media UI and administration. Front-end `?lang=ar` can independently select Arabic and stores a language cookie. Content itself is not automatically translated. Names of custom taxonomy terms remain user content.

The upstream visual system/assets remain in place. RTL fixes use logical properties, isolate the Latin wordmark, fix the offscreen skip link and keep the manga image flow independent of Arabic document direction. Low-cost below-the-fold `content-visibility` rendering is retained. Full-page QA screenshots force those sections to render only for capture; production performance behavior was not disabled.

## Reproducible local checks

Run ONLY against a disposable WordPress install with GD and the customized theme active. The PHP fixtures clean up their own posts/users, but these are integration tests, not production maintenance commands.

```sh
php tools/build-translations.php xin-v2
python3 tools/tests/check-comic-translations.py

wp --path="$WP_PATH" plugin activate xin-v2-kit
wp --path="$WP_PATH" eval-file tools/tests/comics-integration.php
wp --path="$WP_PATH" plugin deactivate xin-v2-kit
wp --path="$WP_PATH" eval-file tools/tests/comics-integration.php
wp --path="$WP_PATH" plugin activate xin-v2-kit

wp --path="$WP_PATH" plugin activate xi-novel-import
wp --path="$WP_PATH" eval-file tools/tests/comics-storage.php
```

The storage test intercepts all HTTP and rejects installs with storage credential constants. It intentionally uses fake credentials. Actual provider connectivity, ACLs, billing, MySQL/MariaDB scale, alternate browser engines and production deployment require separate staging verification. Browser workflow evidence and tested viewports are recorded in the QA report; the disposable local users/database/password files are deliberately not distributed.

## User-fork handoff and patch workflow

The handoff targets [Nader-Geek/wordpress-novel-themes](https://github.com/Nader-Geek/wordpress-novel-themes) on `feature/xin-v2-manga-comics`, leaving `main` unchanged. Review the feature branch and perform staging verification before merging.

For an offline application of the supplied patch, use a clean working tree based on the recorded base commit, or review conflicts if the fork has diverged. The patch includes binary catalogs and new files; do not reapply it to a branch that already contains these changes.

```sh
git switch -c feature/xin-v2-manga-comics
git apply --check /path/to/xi-comics-3.0.4-beta.1-comics.1.patch
git apply --binary /path/to/xi-comics-3.0.4-beta.1-comics.1.patch
git diff --check
# Review and run staging checks before committing/pushing to your own remote.
```

Repository delivery is separate from deploying the theme on a live WordPress site. Replacing the customized theme/plugins with vanilla upstream packages would discard these code changes. No production database export, uploads, passwords or storage credentials are included in the release files.

Original project attribution and GPL-2.0-or-later licensing are retained. See the repository LICENSE.
