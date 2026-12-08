"""Build the address suggestion files used by the registration form.

usage: python scripts/build_address_data.py <philippine_..._2019v2.json>

Source: github.com/flores-jacob/philippine-regions-provinces-cities-municipalities-barangays
(MIT licence, PSA list as of the 2019 elections). Writes assets/data/address/:
  provinces.json        {"Agusan Del Norte": "agusan-del-norte", ...}
  <province-slug>.json  {"Butuan City": ["Agao", "Ampayon", ...], ...}

Names are cleaned so every suggestion passes the address rules in
includes/services/validators.php (letters and spaces; barangays may also
have digits): bracketed notes are dropped, short forms are spelled out,
n-tilde becomes n, hyphens become spaces, and words are capitalised.
"""
import json
import re
import sys
import unicodedata
from pathlib import Path

OUT = Path(__file__).resolve().parent.parent / 'assets' / 'data' / 'address'

ROMAN = re.compile(r'^(X{0,3})(IX|IV|V?I{0,3})$')
SHORT = [  # applied to the upper-case name, before punctuation is removed
    (r'\bBGY\.?\s*NO\.?\s*', 'BARANGAY '), (r'\bBRGY\.?\s*', 'BARANGAY '), (r'\bBGY\.?\s*', 'BARANGAY '),
    (r'\bPOB\.', 'POBLACION'), (r'\bSTO\.\s*', 'SANTO '), (r'\bSTA\.\s*', 'SANTA '),
    (r'\bGEN\.\s*', 'GENERAL '), (r'\bPRES\.\s*', 'PRESIDENT '), (r'\bNO\.\s*', ''),
]
PROVINCE_NAMES = {  # source name -> name people use today
    'SAMAR (WESTERN SAMAR)': 'Samar',
    'DAVAO (DAVAO DEL NORTE)': 'Davao Del Norte',
    'COTABATO (NORTH COT.)': 'Cotabato',
    'COMPOSTELA VALLEY': 'Davao De Oro',
}


def clean(name: str, digits: bool) -> str:
    s = re.sub(r'\([^)]*\)?', ' ', name.upper())          # drop "(POB.)", old names
    for pat, rep in SHORT:
        s = re.sub(pat, rep, s)
    s = s.replace('Ñ', 'N')
    s = unicodedata.normalize('NFKD', s).encode('ascii', 'ignore').decode()
    s = re.sub(r'[-/,]', ' ', s)
    s = re.sub(r'[^A-Z0-9 ]' if digits else r'[^A-Z ]', '', s)
    words = [w if ROMAN.match(w) else w.capitalize() for w in s.split()]
    return ' '.join(words)


def city_name(name: str) -> str:
    s = clean(name, digits=False)
    m = re.match(r'^(?:Science )?City Of (.+)$', s)
    return f'{m.group(1)} City' if m else s


def province_name(name: str) -> str:
    if name.startswith('NATIONAL CAPITAL REGION') or name == 'TAGUIG - PATEROS':
        return 'Metro Manila'
    return PROVINCE_NAMES.get(name) or clean(name, digits=False)


def slug(name: str) -> str:
    return re.sub(r'[^a-z0-9]+', '-', name.lower()).strip('-')


def main(src: str) -> None:
    data = json.load(open(src, encoding='utf-8'))
    provinces: dict[str, dict[str, set]] = {}
    for region in data.values():
        for pname, pval in region['province_list'].items():
            cities = provinces.setdefault(province_name(pname), {})
            for cname, cval in pval['municipality_list'].items():
                city = city_name(cname)
                if len(city) < 2:
                    continue
                brgys = cities.setdefault(city, set())
                for b in cval['barangay_list']:
                    b = clean(b, digits=True)
                    if 2 <= len(b) <= 50:
                        brgys.add(b)

    OUT.mkdir(parents=True, exist_ok=True)
    for old in OUT.glob('*.json'):
        old.unlink()
    index = {}
    for pname in sorted(provinces):
        index[pname] = slug(pname)
        body = {c: sorted(provinces[pname][c]) for c in sorted(provinces[pname])}
        (OUT / f'{slug(pname)}.json').write_text(json.dumps(body, separators=(',', ':')), encoding='utf-8')
    (OUT / 'provinces.json').write_text(json.dumps(index, separators=(',', ':')), encoding='utf-8')
    n_c = sum(len(c) for c in provinces.values())
    n_b = sum(len(b) for c in provinces.values() for b in c.values())
    print(f'{len(provinces)} provinces, {n_c} cities/municipalities, {n_b} barangays -> {OUT}')


if __name__ == '__main__':
    main(sys.argv[1])
