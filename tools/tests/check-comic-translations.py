#!/usr/bin/env python3
"""Validate compiled comic-theme catalogs using only Python's standard library.

Run after: php tools/build-translations.php xin-v2
"""
import gettext
from pathlib import Path
import re
import sys

root = Path(__file__).resolve().parents[2]
pattern = re.compile(r"%(?:(\d+)\$)?[-+ 0#]*(?:\d+|\*)?(?:\.(?:\d+|\*))?[bcdeEfFgGosuxXhH]")


def placeholders(text):
    result = {}
    for sequential, match in enumerate(pattern.finditer(text.replace('%%', '')), 1):
        result[int(match[1] or sequential)] = match[0][-1]
    return result


failures = []
counts = []
for locale in ('ar', 'en_US', 'pt_BR'):
    path = root / 'themes/xin-v2/languages' / (locale + '.mo')
    with path.open('rb') as stream:
        catalog = gettext.GNUTranslations(stream)
    count = 0
    for source, translated in catalog._catalog.items():
        if not source or not isinstance(source, str):
            continue
        count += 1
        if not translated.strip() or placeholders(source) != placeholders(translated):
            failures.append(f'{locale}: invalid translation/placeholders for {source!r}')
    counts.append(count)
    if locale == 'ar' and 'nplurals=6;' not in catalog.info().get('plural-forms', ''):
        failures.append('Arabic must have its six-form plural header')
    po = path.with_suffix('.po').read_bytes()
    if not po.endswith(b'\n') or po.endswith(b'\n\n'):
        failures.append(f'{locale}: PO must end with exactly one newline')
    print(f'{locale}: {count} translated source entries; placeholder check complete')
if len(set(counts)) != 1:
    failures.append('Locale catalogs have different source coverage')
for failure in failures:
    print('FAIL ' + failure, file=sys.stderr)
print(f'{sum(counts)} entries checked; {len(failures)} failures')
sys.exit(bool(failures))
