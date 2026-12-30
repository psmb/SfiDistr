// Run with Playwright and Chrome installed. Compare two captures from the same
// content revision. Each directory holds one HTML file per slug (no extension).
// node Build/Tests/disclosure-markup.cjs before after path/to/Built/index.js
// Include "static" in the second directory to check the education snapshot too.
const {chromium} = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const [before, after, bundle] = process.argv.slice(2);
const sections = 'common struct document education eduStandarts managers employees objects grants paid-edu budget vacant inter catering poleznaya-informaciya'.split(' ');

function inspect({reference, candidate}) {
    const parse = html => new DOMParser().parseFromString(html, 'text/html');
    if (!window.jQuery?.fn.slick) throw Error('SFI frontend did not load');
    if (document.querySelector('main .slick-cloned[itemprop], main .slick-cloned [itemprop]')) {
        throw Error('Carousel duplicated disclosure metadata');
    }
    function capture(doc, scripted) {
        const main = doc.querySelector('main');
        // Empty heading permalinks are added by the frontend and carry no disclosure data.
        main.querySelectorAll('a.HeadingAnchor-Link[href^="#"]:not([itemprop]):not([data-signature])').forEach(a => {
            if (!a.textContent.trim()) a.remove();
        });
        const nodes = [...main.querySelectorAll('[itemprop],[itemscope],[itemtype],[itemref],[itemid]')];
        const indices = new Map(nodes.map((el, i) => [el, i]));
        const rows = [...main.querySelectorAll('tr')];
        const links = [...main.querySelectorAll('a')];
        const linkIndices = new Map(links.map((el, i) => [el, i]));
        const text = el => el.textContent.replace(/\s+/g, ' ').trim();
        return {
            fields: nodes.map(el => ({
                tag: el.tagName,
                attributes: ['itemprop','itemscope','itemtype','itemref','itemid','content','datetime','value','src'].map(a => el.getAttribute(a)),
                parent: indices.get(el.parentElement.closest('[itemprop],[itemscope],[itemtype],[itemref],[itemid]')),
                row: rows.indexOf(el.closest('tr')),
                value: text(el),
                enclosingLink: linkIndices.get(el.closest('a')),
                links: [...el.querySelectorAll('a')].map(a => linkIndices.get(a))
            })),
            tables: [...main.querySelectorAll('table')].map(table => [...table.rows].map(row =>
                [...row.cells].map(cell => [cell.tagName, cell.rowSpan, cell.colSpan, text(cell)]))),
            links: links.map(a => {
                const href = a.getAttribute('href');
                if (!a.hasAttribute('data-signature')) return [text(a), href];
                const signature = JSON.parse(a.dataset.signature);
                if (!scripted) return [text(a), href, signature];
                const url = new URL(a.href);
                if (url.origin !== 'https://docs.sfi.ru') throw Error('Signed link was not converted');
                const payload = JSON.parse(decodeURIComponent(atob(url.searchParams.get('data').replaceAll(' ', '+'))));
                const original = payload.url;
                delete payload.url;
                if (JSON.stringify(payload) !== JSON.stringify(signature)) throw Error('Signature changed');
                return [text(a), original, signature];
            })
        };
    }
    const source = capture(parse(candidate), false);
    if (location.pathname.endsWith('/education.html')) {
        const fields = ['opMain', 'educationPlan', 'educationRpd', 'educationShedule', 'eduPr', 'methodology'];
        const rows = [...document.querySelectorAll('main table tr')].filter(row =>
            fields.some(name => row.querySelector('[itemprop~="' + name + '"]')));
        if (!rows.length) throw Error('No education programs found');
        for (const row of rows) {
            for (const name of fields) {
                if (row.querySelectorAll('[itemprop~="' + name + '"]').length !== 1) {
                    throw Error('Missing or duplicated ' + name + ' in program row ' + row.rowIndex);
                }
            }
        }
    }
    const previous = capture(parse(reference), false);
    const rendered = capture(document, true);
    const changes = [];
    for (const [phase, result] of [['baseline', previous], ['JavaScript', rendered]]) {
        for (const key of Object.keys(source)) {
            const n = Math.max(source[key].length, result[key].length);
            for (let i = 0; i < n; i++) {
                if (JSON.stringify(source[key][i]) !== JSON.stringify(result[key][i])) {
                    changes.push([phase, key, i, source[key][i]?.attributes?.[0]]);
                }
            }
        }
    }
    return {changes, fields: document.querySelectorAll('main [itemprop]').length,
        tables: rendered.tables.length, signatures: rendered.links.filter(a => a.length === 3).length};
}

async function run() {
    const browser = await chromium.launch({channel: 'chrome', chromiumSandbox: true});
    try {
        const page = await browser.newPage();
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        // Replay only captured HTML and the real SFI frontend. No analytics, network or credentials.
        let candidate;
        await page.route('**/*', route => {
            const request = route.request();
            if (request.isNavigationRequest() && request.frame() === page.mainFrame()) {
                return route.fulfill({contentType: 'text/html; charset=utf-8', body: candidate});
            }
            if (new URL(request.url()).pathname === '/_Resources/Static/Packages/Sfi.Sfi/Built/index.js') {
                return route.fulfill({contentType: 'application/javascript', path: bundle});
            }
            return route.abort();
        });
        if (fs.existsSync(path.join(after, 'static'))) sections.push('static');
        for (const slug of sections) {
            candidate = fs.readFileSync(path.join(after, slug), 'utf8');
            const reference = fs.readFileSync(slug === 'static' ? path.join(after, 'education') : path.join(before, slug), 'utf8');
            const uri = slug === 'static' ? '/sveden/education.html' : '/about/sveden/' + slug + '.html';
            await page.goto('https://sfi.ru' + uri);
            const result = await page.evaluate(inspect, {reference, candidate});
            console.log(slug, result.fields, 'itemprops,', result.tables, 'tables,', result.signatures, 'signed links');
            if (result.changes.length) {
                console.error(slug, result.changes.length, 'differences', result.changes.slice(0, 5));
                process.exitCode = 1;
            }
        }
        assert.deepEqual(errors, []);
    } finally {
        await browser.close();
    }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
