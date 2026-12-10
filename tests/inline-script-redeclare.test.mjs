// Penjaga: hx-boost menjalankan ulang <script> halaman di dokumen yang sama.
// `const`/`let`/`class` di level teratas melempar "already declared" pada
// kunjungan kedua dan SELURUH script batal (tab Verifikasi Admin macet,
// ADHOC-369). Jalankan: node --test tests/inline-script-redeclare.test.mjs
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';

const root = fileURLToPath(new URL('../resources/views', import.meta.url));

// vendor/ = halaman dokumentasi API berdiri sendiri, di luar layout ber-hx-boost.
const files = (dir) => readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
    if (entry.isDirectory()) return entry.name === 'vendor' ? [] : files(join(dir, entry.name));
    return entry.name.endsWith('.blade.php') ? [join(dir, entry.name)] : [];
});

// Buang sintaks Blade supaya sisanya JavaScript yang bisa dikompilasi.
function stripBlade(source) {
    let text = source.replace(/@php\b(?!\s*\()[\s\S]*?@endphp/g, '');
    const helper = /@(js|json)\(/g;
    let out = '';
    let last = 0;
    let match;
    while ((match = helper.exec(text))) {
        let depth = 1;
        let end = helper.lastIndex;
        for (; end < text.length && depth; end++) {
            if (text[end] === '(') depth++;
            if (text[end] === ')') depth--;
        }
        // `null`, bukan angka: `@js([...]).includes()` harus tetap sah.
        out += text.slice(last, match.index) + 'null';
        last = helper.lastIndex = end;
    }
    text = out + text.slice(last);

    return text
        .replace(/\{!![\s\S]*?!!\}/g, '0')
        .replace(/(?<!@)\{\{[\s\S]*?\}\}/g, '0')
        .replace(/^[ \t]*@(?!@)[a-zA-Z]+.*$/gm, '');
}

function topLevelLexicalNames(body) {
    const context = vm.createContext({});
    // Deklarasi level teratas dibuat sebelum baris pertama dieksekusi, jadi
    // `throw` di depan cukup untuk mendaftarkannya tanpa menjalankan halaman.
    try { vm.runInContext(`throw 0;\n${body}`, context); } catch { /* disengaja */ }

    const names = [...body.matchAll(/\b(?:const|let|class)\s+([A-Za-z_$][\w$]*)/g)].map((m) => m[1]);
    for (const m of body.matchAll(/\b(?:const|let)\s*[{[]([^}\]=]*)[}\]]/g)) {
        names.push(...m[1].split(',').map((part) => part.split(':').pop().trim()));
    }

    return [...new Set(names)].filter((name) => /^[A-Za-z_$][\w$]*$/.test(name)).filter((name) => {
        try { vm.runInContext(`var ${name};`, context); return false; } catch (e) { return e.name === 'SyntaxError'; }
    });
}

test('script halaman aman dijalankan ulang oleh hx-boost', () => {
    const problems = [];
    let checked = 0;

    for (const file of files(root)) {
        const source = readFileSync(file, 'utf8').replace(/\{\{--[\s\S]*?--\}\}|<!--[\s\S]*?-->/g, '');
        for (const [, attributes, raw] of source.matchAll(/<script\b([^>]*)>([\s\S]*?)<\/script>/g)) {
            if (/\bsrc=|type=["'](module|application\/(ld\+)?json|text\/template|importmap)/.test(attributes)) continue;

            const body = stripBlade(raw);
            const name = relative(root, file).replaceAll('\\', '/');
            try { new vm.Script(body); } catch (e) { problems.push(`${name}: tak terbaca (${e.message})`); continue; }
            checked++;

            const names = topLevelLexicalNames(body);
            if (names.length) problems.push(`${name}: ${names.join(', ')}`);
        }
    }

    assert.ok(checked > 50, `hanya ${checked} script terbaca`);
    assert.deepEqual(problems, []);
});
