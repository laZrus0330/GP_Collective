/**
 * address-suggest.js — Province → City → Barangay suggestions (registration)
 * ─────────────────────────────────────────────────────────────────────────────
 * The address inputs stay free text: the lists only suggest (via <datalist>).
 * Typing a known province loads that province's cities; typing a known city
 * loads its barangays. Anything else the user types is kept as is and is
 * checked by the usual address rules (forms.js / validators.php).
 *
 * Data: assets/data/address/ (built by scripts/build_address_data.py from
 * the PSA list, 2019). One small file per province, loaded when needed.
 */
(() => {
    const BASE = 'assets/data/address/';
    const $ = (id) => document.getElementById(id);
    const province = $('reg-province');
    const city     = $('reg-municipality');
    const barangay = $('reg-barangay');
    const country  = $('reg-country');
    if (!province || !city || !barangay) return;

    const lists = { province: $('dl-province'), city: $('dl-city'), barangay: $('dl-barangay') };
    const key = (s) => s.trim().replace(/\s+/g, ' ').toLowerCase();
    const cache = {};          // slug -> Promise<{ city: [barangays] }>
    let provinces = {};        // lower-case name -> { name, slug }
    let cities = {};           // lower-case name -> { name, barangays }

    function fill(datalist, names) {
        datalist.replaceChildren(...names.map((n) => {
            const o = document.createElement('option');
            o.value = n;
            return o;
        }));
    }

    const inPhilippines = () => !country || key(country.value) === '' || key(country.value) === 'philippines';

    function loadJson(file) {
        return fetch(BASE + file).then((r) => (r.ok ? r.json() : Promise.reject(r.status)));
    }

    function onProvince() {
        const p = inPhilippines() ? provinces[key(province.value)] : null;
        if (!p) {
            cities = {};
            fill(lists.city, []);
            fill(lists.barangay, []);
            return;
        }
        cache[p.slug] = cache[p.slug] || loadJson(p.slug + '.json');
        cache[p.slug].then((data) => {
            if (provinces[key(province.value)] !== p) return;   // changed meanwhile
            cities = {};
            Object.keys(data).forEach((c) => { cities[key(c)] = { name: c, barangays: data[c] }; });
            fill(lists.city, Object.keys(data));
            onCity();
        }).catch(() => {});
    }

    function onCity() {
        const c = cities[key(city.value)];
        fill(lists.barangay, c ? c.barangays : []);
    }

    loadJson('provinces.json').then((index) => {
        provinces = {};
        Object.entries(index).forEach(([name, slug]) => { provinces[key(name)] = { name, slug }; });
        fill(lists.province, Object.keys(index));
        onProvince();   // a re-shown form may already have a province
    }).catch(() => {});  // no suggestions; the fields still work as plain text

    province.addEventListener('input', onProvince);
    city.addEventListener('input', onCity);
    if (country) country.addEventListener('input', onProvince);
})();
