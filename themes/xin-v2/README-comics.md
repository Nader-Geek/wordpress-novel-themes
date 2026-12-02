# XI Comics Library

Custom `3.0.4-beta.1-comics.1` build of **XI Novels 3 beta 3.0.4-beta.1**. Original author attribution and GPL-2.0-or-later license are retained. Theme folder and text domain remain `xin-v2`.

## البدء السريع

1. خُد نسخة احتياطية وجرّب على staging؛ النسخة مبنية على beta.
2. فعّل القالب وإضافة `xin-v2-kit` المعدّلة المرفقة إن أمكن. القالب يعمل أيضًا بدون Kit.
3. احفظ الروابط الدائمة، واختر العربية في إعدادات ووردبريس لو عايزها اللغة الافتراضية.
4. أنشئ عملًا بصيغة القصص المصوّرة، واختر مانجا/مانهوا/مانها/كوميكس/ويبتون واتجاه القراءة.
5. أضف فصلًا، واختر صوره من مكتبة الوسائط أو ارفعها، ورتّبها ثم احفظ الفصل.

السحب والإفلات وأزرار ↑ و↓ متاحان. إزالة الصورة من الفصل لا تحذف المرفق الأصلي. الأعمال النصية القديمة لا تُحذف؛ يمكن إظهارها في كتالوج مختلط بإلغاء وضع القصص المصوّرة فقط.

فصول الصور تستخدم محرر ووردبريس التقليدي افتراضيًا للرفع المباشر عند الحفظ؛ الرفع من نافذة الوسائط أيضًا مدعوم. فصول النصوص تحتفظ بمحررها السابق.

## Technical notes

- Requires WordPress 6.4+ / PHP 8.0+ as declared upstream. This build was exercised on WordPress 7.1.5 / PHP 8.4.28 / SQLite, not every supported version/database combination.
- Keep the original `novel`/`chapter` and `_xin_*` model. `_xin_pages` is an ordered attachment-ID array. No destructive migration is required.
- Public comic defaults do not rewrite private/editorial lists or legacy text content.
- S3/CDN is optional through the patched `xi-novel-import` package; ordinary local image uploading does not need it. Live provider connectivity must be tested with your own settings.
- Chapter locking hides image markup in the reader; public uploads/CDN objects are not made private or signed by this theme.
- Do not overwrite this customized directory with a vanilla upstream update without merging the changes.

Full setup, extension points, test commands and caveats are in `docs/COMICS.ar.md`, `docs/COMICS.md` and `docs/COMICS-QA.md` in the source patch / distribution guide. No passwords, database export or demo uploads are part of this installable theme.
