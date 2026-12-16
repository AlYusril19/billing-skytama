/**
 * Menyusun folder www/ untuk Capacitor:
 *  - src/ (index.html, native.js, escpos.js, native.css)
 *  - aset bersama dari ../../public (app.js offline yang sama dengan PWA, CSS Sneat, Dexie)
 *  - config.js & capacitor.config.json sesuai mode.
 *
 * Pemakaian:
 *   node scripts/build-web.mjs                  → debug (boleh server http untuk uji LAN)
 *   node scripts/build-web.mjs --release        → rilis (wajib https, debugging WebView mati)
 *   KOLEKTIF_SERVER=https://billing.contoh.id node scripts/build-web.mjs --release --lock-server
 */
import { cpSync, mkdirSync, rmSync, writeFileSync, readFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const pub = resolve(root, '../../public');
const www = join(root, 'www');
const release = process.argv.includes('--release');
const lockServer = process.argv.includes('--lock-server');
const server = (process.env.KOLEKTIF_SERVER || (release ? '' : 'http://10.0.2.2:8082')).replace(/\/+$/, '');
const pkg = JSON.parse(readFileSync(join(root, 'package.json'), 'utf8'));

if (release && server && !server.startsWith('https://')) {
    console.error('Build rilis wajib memakai server https:// (KOLEKTIF_SERVER).');
    process.exit(1);
}

rmSync(www, { recursive: true, force: true });
mkdirSync(www, { recursive: true });
cpSync(join(root, 'src'), www, { recursive: true });

const shared = [
    'assets/vendor/css/core.css',
    'assets/vendor/css/theme-default.css',
    'assets/vendor/fonts/boxicons.css',
    'assets/vendor/fonts/boxicons/boxicons.woff2',
    'assets/vendor/fonts/boxicons/boxicons.woff',
    'assets/vendor/fonts/boxicons/boxicons.ttf',
    'assets/vendor/libs/dexie/dexie.min.js',
    'assets/css/kolektif-app.css',
    'assets/js/kolektif/app.js',
    'assets/img/pwa/kolektif-any-192.png',
    'assets/js/kolektif/escpos.js', // penyusun struk ESC/POS (sama dengan pratinjau Desain Struk di web)
];
for (const rel of shared) {
    mkdirSync(dirname(join(www, rel)), { recursive: true });
    cpSync(join(pub, rel), join(www, rel));
}

writeFileSync(join(www, 'config.js'), '/* Dibuat oleh scripts/build-web.mjs */\nwindow.KOLEKTIF_CONFIG = ' + JSON.stringify({
    version: pkg.version,
    release,
    defaultServer: server,
    lockServer: lockServer && !!server,
    allowHttp: !release,
}, null, 2) + ';\n');

writeFileSync(join(root, 'capacitor.config.json'), JSON.stringify({
    appId: 'id.skytama.kolektif',
    appName: 'Skytama Kolektif',
    webDir: 'www',
    server: {
        // Debug memakai skema http agar bisa memanggil server LAN http tanpa diblokir mixed content.
        androidScheme: release ? 'https' : 'http',
    },
    android: {
        allowMixedContent: false,
        webContentsDebuggingEnabled: !release,
        // Android 15 memaksa edge-to-edge: tanpa ini header tertutup status bar & bawah tertutup navigasi.
        adjustMarginsForEdgeToEdge: 'auto',
    },
}, null, 2) + '\n');

console.log(`www/ siap (${release ? 'RILIS' : 'debug'}), server bawaan: ${server || '(diisi saat login)'}`);
