/**
 * Pembentuk file .zip standar (Store / uncompressed, RFC PKZIP) tanpa dependensi eksternal
 * untuk tombol "Unduh template folder (zip)" pada langkah Susunan Folder.
 */

import { slugifyAppName } from './submissionHelpers.js';

const CRC_TABLE = (() => {
  const table = new Uint32Array(256);
  for (let i = 0; i < 256; i += 1) {
    let c = i;
    for (let k = 0; k < 8; k += 1) {
      c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
    }
    table[i] = c >>> 0;
  }
  return table;
})();

function crc32(bytes) {
  let crc = 0xffffffff;
  for (let i = 0; i < bytes.length; i += 1) {
    crc = CRC_TABLE[(crc ^ bytes[i]) & 0xff] ^ (crc >>> 8);
  }
  return (crc ^ 0xffffffff) >>> 0;
}

function concatUint8Arrays(chunks) {
  const total = chunks.reduce((sum, arr) => sum + arr.length, 0);
  const result = new Uint8Array(total);
  let offset = 0;
  for (const chunk of chunks) {
    result.set(chunk, offset);
    offset += chunk.length;
  }
  return result;
}

/**
 * Membangun arsip ZIP valid dari daftar entri { path, content }.
 * @param {Array<{ path: string, content?: string }>} entries
 * @returns {Uint8Array}
 */
export function buildZipArchive(entries) {
  const encoder = new TextEncoder();
  const localParts = [];
  const centralParts = [];
  let offset = 0;

  for (const entry of entries) {
    const nameBytes = encoder.encode(entry.path);
    const dataBytes = entry.path.endsWith('/') ? new Uint8Array(0) : encoder.encode(entry.content ?? '');
    const checksum = crc32(dataBytes);
    const isDir = entry.path.endsWith('/');

    const localHeader = new Uint8Array(30 + nameBytes.length);
    const lv = new DataView(localHeader.buffer);
    lv.setUint32(0, 0x04034b50, true); // Local file header signature
    lv.setUint16(4, 20, true); // Version needed
    lv.setUint16(6, 0x0800, true); // UTF-8 filename flag
    lv.setUint16(8, 0, true); // Compression method 0 (Store)
    lv.setUint16(10, 0, true); // Mod time
    lv.setUint16(12, 0x5977, true); // Mod date
    lv.setUint32(14, checksum, true);
    lv.setUint32(18, dataBytes.length, true);
    lv.setUint32(22, dataBytes.length, true);
    lv.setUint16(26, nameBytes.length, true);
    lv.setUint16(28, 0, true);
    localHeader.set(nameBytes, 30);

    localParts.push(localHeader, dataBytes);

    const centralHeader = new Uint8Array(46 + nameBytes.length);
    const cv = new DataView(centralHeader.buffer);
    cv.setUint32(0, 0x02014b50, true); // Central directory signature
    cv.setUint16(4, 20, true); // Version made by
    cv.setUint16(6, 20, true); // Version needed
    cv.setUint16(8, 0x0800, true); // UTF-8 flag
    cv.setUint16(10, 0, true); // Compression method 0
    cv.setUint16(12, 0, true);
    cv.setUint16(14, 0x5977, true);
    cv.setUint32(16, checksum, true);
    cv.setUint32(20, dataBytes.length, true);
    cv.setUint32(24, dataBytes.length, true);
    cv.setUint16(28, nameBytes.length, true);
    cv.setUint16(30, 0, true);
    cv.setUint16(32, 0, true);
    cv.setUint16(34, 0, true);
    cv.setUint16(36, 0, true);
    cv.setUint32(38, isDir ? 0x10 : 0, true);
    cv.setUint32(42, offset, true);
    centralHeader.set(nameBytes, 46);

    centralParts.push(centralHeader);
    offset += localHeader.length + dataBytes.length;
  }

  const centralSize = centralParts.reduce((sum, arr) => sum + arr.length, 0);
  const eocd = new Uint8Array(22);
  const ev = new DataView(eocd.buffer);
  ev.setUint32(0, 0x06054b50, true); // End of central directory signature
  ev.setUint16(4, 0, true);
  ev.setUint16(6, 0, true);
  ev.setUint16(8, entries.length, true);
  ev.setUint16(10, entries.length, true);
  ev.setUint32(12, centralSize, true);
  ev.setUint32(16, offset, true);
  ev.setUint16(20, 0, true);

  return concatUint8Arrays([...localParts, ...centralParts, eocd]);
}

function buildLaravelEntries(slug) {
  const root = `${slug}/`;

  return [
    { path: `${root}app/` },
    { path: `${root}app/.gitkeep`, content: '' },
    { path: `${root}bootstrap/` },
    { path: `${root}bootstrap/app.php`, content: "<?php\n// Inisialisasi aplikasi Laravel Anda di sini.\n" },
    { path: `${root}config/` },
    { path: `${root}config/app.php`, content: "<?php\nreturn ['name' => env('APP_NAME', 'DemoInd App')];\n" },
    { path: `${root}database/` },
    { path: `${root}database/migrations/.gitkeep`, content: '' },
    { path: `${root}public/` },
    { path: `${root}public/index.php`, content: "<?php\n// Entry point publik Laravel.\n" },
    { path: `${root}resources/` },
    { path: `${root}resources/views/.gitkeep`, content: '' },
    { path: `${root}routes/` },
    { path: `${root}routes/web.php`, content: "<?php\n// Daftarkan rute web aplikasi Anda di sini.\n" },
    { path: `${root}storage/` },
    { path: `${root}storage/logs/.gitkeep`, content: '' },
    { path: `${root}artisan`, content: "#!/usr/bin/env php\n<?php\n// CLI artisan Laravel.\n" },
    {
      path: `${root}composer.json`,
      content: JSON.stringify(
        {
          name: `demoind/${slug}`,
          type: 'project',
          require: { php: '^8.3', 'laravel/framework': '^11.0' },
        },
        null,
        2,
      ),
    },
    {
      path: `${root}.env.example`,
      content: [
        `APP_NAME="${slug}"`,
        'APP_KEY=',
        `APP_URL=https://${slug}.domain.com`,
        'DB_HOST=127.0.0.1',
        'DB_PORT=3306',
        `DB_DATABASE=${slug.replace(/-/g, '_')}`,
        'DB_USERNAME=',
        'DB_PASSWORD=',
      ].join('\n'),
    },
    {
      path: `${root}README-DEMOIN.txt`,
      content: [
        'Template Struktur Folder Laravel — DemoInd',
        '-----------------------------------------',
        '1. Salin kode aplikasi Laravel Anda ke dalam folder yang sesuai.',
        '2. Jangan sertakan file .env maupun folder vendor/, node_modules/, dan .git/.',
        '3. Kompres folder ini menjadi .zip (maksimal 50 MB) lalu unggah pada langkah 4.',
      ].join('\n'),
    },
  ];
}

function buildStaticHtmlEntries(slug) {
  const root = `${slug}/`;

  return [
    { path: `${root}css/` },
    { path: `${root}css/style.css`, content: "body { font-family: system-ui, sans-serif; margin: 2rem; }\n" },
    { path: `${root}js/` },
    { path: `${root}js/app.js`, content: "console.log('Static site ready');\n" },
    { path: `${root}assets/` },
    { path: `${root}assets/.gitkeep`, content: '' },
    {
      path: `${root}index.html`,
      content: `<!doctype html>\n<html lang="id">\n<head><meta charset="utf-8"><title>${slug}</title><link rel="stylesheet" href="css/style.css"></head>\n<body><h1>${slug}</h1><script src="js/app.js"></script></body>\n</html>\n`,
    },
  ];
}

function buildNodeJsEntries(slug) {
  const root = `${slug}/`;

  return [
    { path: `${root}src/` },
    {
      path: `${root}src/index.js`,
      content: "const port = process.env.PORT || 3000;\nconsole.log(`Server listening on ${port}`);\n",
    },
    {
      path: `${root}package.json`,
      content: JSON.stringify(
        {
          name: slug,
          version: '1.0.0',
          scripts: { start: 'node src/index.js' },
          dependencies: { express: '^4.19.0' },
        },
        null,
        2,
      ),
    },
    { path: `${root}.env.example`, content: "PORT=3000\nNODE_ENV=production\n" },
  ];
}

function buildViteSpaEntries(slug, framework) {
  const root = `${slug}/`;
  const isReact = framework === 'react';

  return [
    { path: `${root}src/` },
    {
      path: `${root}src/${isReact ? 'main.jsx' : 'main.js'}`,
      content: isReact
        ? "console.log('React Vite entry');\n"
        : "console.log('Vue Vite entry');\n",
    },
    { path: `${root}public/` },
    { path: `${root}public/.gitkeep`, content: '' },
    {
      path: `${root}index.html`,
      content: `<!doctype html>\n<html lang="id">\n<head><meta charset="utf-8"><title>${slug}</title></head>\n<body><div id="app"></div><script type="module" src="/src/${isReact ? 'main.jsx' : 'main.js'}"></script></body>\n</html>\n`,
    },
    {
      path: `${root}package.json`,
      content: JSON.stringify(
        {
          name: slug,
          private: true,
          scripts: { dev: 'vite', build: 'vite build' },
          dependencies: isReact ? { react: '^18.3.0', 'react-dom': '^18.3.0' } : { vue: '^3.5.0' },
          devDependencies: { vite: '^5.4.0' },
        },
        null,
        2,
      ),
    },
    { path: `${root}vite.config.js`, content: "export default {};\n" },
  ];
}

function getEntriesByStack(stackSlug, slug) {
  if (stackSlug === 'static-html') return buildStaticHtmlEntries(slug);
  if (stackSlug === 'nodejs') return buildNodeJsEntries(slug);
  if (stackSlug === 'vue') return buildViteSpaEntries(slug, 'vue');
  if (stackSlug === 'react') return buildViteSpaEntries(slug, 'react');
  return buildLaravelEntries(slug);
}

/**
 * Menghasilkan template struktur folder siap pakai (.zip) sesuai stack yang dipilih.
 * @param {string} [stackSlug='laravel']
 * @param {string} [appName='proyek-demoind']
 * @returns {{ fileName: string, bytes: Uint8Array }}
 */
export function buildStackTemplateZip(stackSlug = 'laravel', appName = 'proyek-demoind') {
  const slug = slugifyAppName(appName) || `proyek-${stackSlug || 'app'}`;

  return {
    fileName: `template-${stackSlug}-${slug}.zip`,
    bytes: buildZipArchive(getEntriesByStack(stackSlug, slug)),
  };
}

/**
 * Menghasilkan contoh arsip gagal untuk uji validator backend sesuai stack.
 * @param {string} [stackSlug='laravel']
 * @param {string} [appName='proyek-demoind']
 * @returns {{ fileName: string, bytes: Uint8Array }}
 */
export function buildStackInvalidSampleZip(stackSlug = 'laravel', appName = 'proyek-demoind') {
  const slug = slugifyAppName(appName) || `proyek-${stackSlug || 'app'}`;
  const root = `${slug}/`;
  let entries = getEntriesByStack(stackSlug, slug);

  if (stackSlug === 'static-html') {
    entries = [
      ...entries.filter((item) => item.path !== `${root}index.html`),
      { path: `${root}.env`, content: 'SECRET=oops\n' },
    ];
  } else if (stackSlug === 'nodejs' || stackSlug === 'vue' || stackSlug === 'react') {
    entries = [
      ...entries,
      { path: `${root}.env`, content: 'SECRET=oops\n' },
      { path: `${root}node_modules/` },
      { path: `${root}node_modules/.gitkeep`, content: '' },
    ];
  } else {
    entries = [
      ...entries,
      { path: `${root}.env`, content: 'APP_KEY=secret\n' },
      { path: `${root}vendor/` },
      { path: `${root}vendor/.gitkeep`, content: '' },
    ];
  }

  return {
    fileName: `sample-invalid-${stackSlug}-${slug}.zip`,
    bytes: buildZipArchive(entries),
  };
}

export function buildLaravelTemplateZip(appName = 'proyek-laravel') {
  return buildStackTemplateZip('laravel', appName);
}

export function buildLaravelInvalidSampleZip(appName = 'proyek-laravel') {
  return buildStackInvalidSampleZip('laravel', appName);
}
