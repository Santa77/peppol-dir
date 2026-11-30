#!/usr/bin/env python3
"""Porovná data/providers-sk.json so zoznamom certifikovaných poskytovateľov Finančnej správy (PDF).

Použitie:
  python3 tools/update-providers.py --discover            nájde najnovší zoznam, ukáže rozdiely
  python3 tools/update-providers.py --discover --write    a zapíše zmeny do data/providers-sk.json
  python3 tools/update-providers.py --pdf SÚBOR_ALEBO_URL [--write]
  python3 tools/update-providers.py --discover --check    koniec s kódom 1, ak je zoznam zastaraný (pre CI)

Vyžaduje: pip install pdfplumber
Zmeny vždy skontroluj (git diff) a spusti `composer test`. Skript nikdy nezmaže poštára bez --write
a pri podozrivom PDF (výrazne menej riadkov než doteraz) zápis odmietne.
"""
import argparse
import datetime
import json
import re
import sys
import tempfile
import urllib.request
from pathlib import Path

try:
    import pdfplumber
except ImportError:
    sys.exit('Chýba pdfplumber: pip install pdfplumber')

ROOT = Path(__file__).resolve().parent.parent
DATA = ROOT / 'data' / 'providers-sk.json'
BASE = 'https://www.financnasprava.sk/_img/pfsedit/Dokumenty_PFS/Podnikatelia/Dan_z_pridanej_hodnoty/efaktura/2026/'
NAMES = ['{d}_zoznam_cert.pdf', '{d}_Certif_poskyt_doruc_sluzby.pdf', '{d}_zoznam_certifik.pdf']
UA = 'Mozilla/5.0 (X11; Linux x86_64) Chrome/138'


def fetch(url: str, dest: Path) -> bool:
    req = urllib.request.Request(url, headers={'User-Agent': UA, 'Referer': 'https://www.financnasprava.sk/'})
    try:
        with urllib.request.urlopen(req, timeout=40) as resp:
            data = resp.read()
    except Exception:
        return False
    if not data.startswith(b'%PDF'):
        return False
    dest.write_bytes(data)
    return True


def discover(since: datetime.date, tmp: Path):
    """Prejde dátumy od `since` po dnes a vráti (dátum, URL, súbor) najnovšieho dostupného PDF."""
    found = None
    day = since
    while day <= datetime.date.today():
        stamp = day.strftime('%Y.%m.%d')
        for pattern in NAMES:
            url = BASE + pattern.format(d=stamp)
            target = tmp / f'{stamp}.pdf'
            if fetch(url, target):
                found = (day, url, target)
        day += datetime.timedelta(days=1)
    return found


def parse(pdf_path: Path):
    """Číta tabuľku podľa súradníc slov: stĺpce názov | krajina | PA SK ID | web."""
    rows = []
    with pdfplumber.open(pdf_path) as pdf:
        for page in pdf.pages:
            words = page.extract_words()
            ids = [w for w in words if re.fullmatch(r'EFSK\d{6}', w['text'])]
            if not ids:
                continue
            first = min(w['top'] for w in ids)
            footer = [w['top'] for w in words if w['text'].startswith('*Zoznam') or w['text'] == 'Strana']
            limit = min(footer) - 2 if footer else float('inf')
            slots = {w['text']: {'y': w['top'], 'name': [], 'country': [], 'web': []} for w in ids}
            anchors = [(w['top'] + 6, w['text']) for w in ids]
            for w in words:
                if re.fullmatch(r'EFSK\d{6}', w['text']) or w['top'] < first - 30 or w['top'] >= limit:
                    continue
                centre = (w['top'] + w['bottom']) / 2
                rid = min(anchors, key=lambda a: abs(a[0] - centre))[1]
                col = 'name' if w['x0'] < 205 else 'country' if w['x0'] < 325 else 'web' if w['x0'] >= 400 else None
                if col:
                    slots[rid][col].append(w)
            for rid, slot in slots.items():
                def join(items, sep):
                    items = sorted(items, key=lambda w: (round(w['bottom']), w['x0']))
                    return sep.join(w['text'] for w in items)
                rows.append({'id': rid, 'name': clean_name(join(slot['name'], ' ')),
                             'country': join(slot['country'], ' ').strip(), 'website': clean_web(join(slot['web'], ''))})
    return rows


def clean_name(name: str) -> str:
    return re.sub(r',(?=\S)', ', ', re.sub(r'\s+', ' ', name)).strip()


def clean_web(web: str) -> str:
    web = web.strip()
    if web and not re.match(r'https?://', web):
        web = 'https://' + web
    return web


def same_web(a: str, b: str) -> bool:
    norm = lambda u: re.sub(r'^https?://', '', u).rstrip('/').lower()
    return norm(a) == norm(b)


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument('--pdf', help='cesta alebo URL PDF')
    ap.add_argument('--discover', action='store_true', help='nájsť najnovší PDF na webe Finančnej správy')
    ap.add_argument('--write', action='store_true', help='zapísať zmeny do data/providers-sk.json')
    ap.add_argument('--check', action='store_true', help='skončiť kódom 1, ak existuje novší zoznam alebo sú rozdiely')
    args = ap.parse_args()

    current = json.loads(DATA.read_text(encoding='utf-8'))
    old = {p['id']: p for p in current['providers']}
    tmp = Path(tempfile.mkdtemp(prefix='peppol-providers-'))

    if args.discover:
        since = datetime.date.fromisoformat(current['asOf'])
        found = discover(since, tmp)
        if not found:
            print(f'Od {current["asOf"]} nebol nájdený novší zoznam. Zoznam je aktuálny.')
            return 0
        as_of, source, pdf = found
        print(f'Najnovší zoznam: {as_of} {source}')
    elif args.pdf:
        if args.pdf.startswith('http'):
            pdf = tmp / 'list.pdf'
            if not fetch(args.pdf, pdf):
                sys.exit('PDF sa nepodarilo stiahnuť.')
            source = args.pdf
        else:
            pdf, source = Path(args.pdf), None
        m = re.search(r'(\d{4})\.(\d{2})\.(\d{2})', args.pdf)
        as_of = datetime.date(*map(int, m.groups())) if m else None
        if source is None or as_of is None:
            sys.exit('Pre lokálny súbor použi názov s dátumom YYYY.MM.DD alebo --pdf URL.')
    else:
        ap.error('zadaj --discover alebo --pdf')

    rows = parse(pdf)
    new = {r['id']: r for r in rows}
    if len(new) != len(rows) or len(new) < len(old) - 5:
        sys.exit(f'Podozrivý PDF: {len(rows)} riadkov, {len(new)} jedinečných, doteraz {len(old)}. Zápis odmietnutý.')

    added = [new[i] for i in new if i not in old]
    removed = [old[i] for i in old if i not in new]
    changed = []
    for i, r in new.items():
        if i in old:
            o = old[i]
            diff = {}
            if r['name'] and r['name'] != o['name']:
                diff['name'] = (o['name'], r['name'])
            if r['country'] and r['country'] != o['country']:
                diff['country'] = (o['country'], r['country'])
            if r['website'] and len(r['website']) > 12 and not same_web(r['website'], o['website']):
                diff['website'] = (o['website'], r['website'])
            if diff:
                changed.append((i, diff))

    print(f'PDF: {len(new)} poštárov, v súbore: {len(old)}, dátum {as_of}')
    for r in added:
        print(f'  + {r["id"]} {r["name"]} ({r["country"]}) {r["website"]}')
    for r in removed:
        print(f'  - {r["id"]} {r["name"]}')
    for i, diff in changed:
        for field, (a, b) in diff.items():
            print(f'  ~ {i} {field}: {a!r} -> {b!r}')
    if not (added or removed or changed):
        print('  Žiadne zmeny v poštároch.')

    if args.write:
        incomplete = [r['id'] for r in added if not (r['name'] and r['country'] and r['website'])]
        if incomplete:
            sys.exit(f'Nové záznamy s chýbajúcimi poľami: {incomplete}. Doplň ručne.')
        merged = {i: dict(old[i]) for i in old if i in new}
        for i, diff in changed:
            for field, (_, b) in diff.items():
                merged[i][field] = b
        for r in added:
            merged[r['id']] = {k: r[k] for k in ('id', 'name', 'country', 'website')}
        current['asOf'] = as_of.isoformat()
        current['source'] = source
        current['providers'] = [merged[i] for i in sorted(merged)]
        DATA.write_text(json.dumps(current, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
        print(f'Zapísané do {DATA}. Skontroluj git diff a spusti composer test (smoke test pevne očakáva počet poštárov).')
    elif added or removed or changed:
        print('Pridaj --write na zápis.')
    outdated = bool(added or removed or changed) or as_of.isoformat() > current['asOf']
    return 1 if args.check and outdated and not args.write else 0


if __name__ == '__main__':
    sys.exit(main())
