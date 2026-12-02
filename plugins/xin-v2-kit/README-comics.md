# XIN-V2 Kit — comic customization

Custom version **2.0.0-comics.1**, based on the Kit bundled with XI Novels 3 beta 3.0.4-beta.1. Optional but recommended with XI Comics Library.

Preserves the upstream data plugin's original responsibilities and identifiers. Adds the public `comic_type` taxonomy for `novel` works and registers the compatible format/direction/pages metadata. Chapter `_xin_pages` is not exposed as REST meta. The theme provides the management interface and a standalone fallback when the Kit is disabled.

Install by uploading this plugin ZIP in WordPress, activate it, then save permalinks. Do not rename its directory or activate a second copy alongside an existing `xin-v2-kit` installation; replace the existing files after backup.

No database migration/deletion or forced conversion of existing text works is performed. No production data or credentials are bundled. Original XI Community attribution and GPL-2.0-or-later licensing are retained.
