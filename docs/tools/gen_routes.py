"""Buat docs/ROUTES.md dari `php artisan route:list --json --except-vendor`.

Jalankan dari root proyek:
    python docs/tools/gen_routes.py
Opsional: --php <path php.exe> (default: php di PATH), atau <routes.json> [<output.md>].
"""
import json, os, subprocess, sys
from collections import OrderedDict

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
args = sys.argv[1:]
php = 'php'
if '--php' in args:
    i = args.index('--php')
    php = args[i + 1]
    del args[i:i + 2]

if args and args[0].endswith('.json'):
    raw = open(args[0], 'rb').read()
    # PowerShell 5.1 menulis redirect ">" sebagai UTF-16.
    text = raw.decode('utf-16') if raw[:2] in (b'\xff\xfe', b'\xfe\xff') else raw.decode('utf-8-sig')
    routes = json.loads(text)
    args = args[1:]
else:
    text = subprocess.run([php, 'artisan', 'route:list', '--json', '--except-vendor'],
                          cwd=ROOT, capture_output=True, check=True).stdout.decode('utf-8')
    routes = json.loads(text)
out = args[0] if args else os.path.join(ROOT, 'docs', 'ROUTES.md')

MODULE = OrderedDict([
    ('Auth', 'Login & profil'), ('AuthenticatedSession', 'Login & profil'), ('Profile', 'Login & profil'), ('Password', 'Login & profil'),
    ('Customer', 'Customer'), ('CustomerImport', 'Customer'),
    ('CustomerService', 'Layanan pelanggan'), ('PackageChange', 'Layanan pelanggan'),
    ('ServicePackage', 'Paket & katalog'), ('ServiceCatalog', 'Paket & katalog'),
    ('BillingPeriod', 'Periode billing'),
    ('Billing', 'Tagihan, laporan & suspend'),
    ('Payment', 'Pembayaran'), ('PaymentAdmin', 'Pembayaran'), ('OnlinePayment', 'Pembayaran'), ('Pay', 'Pembayaran'), ('DuitkuCallback', 'Pembayaran'),
    ('Deposit', 'Keuangan'), ('Compensation', 'Keuangan'), ('CollectionTarget', 'Keuangan'),
    ('ServiceRefund', 'Keuangan'), ('Finance', 'Keuangan'),
    ('Notification', 'Notifikasi'),
    ('NetworkRouter', 'Jaringan MikroTik'), ('PppoeMapping', 'Jaringan MikroTik'), ('NetworkAction', 'Jaringan MikroTik'),
    ('Configuration', 'Konfigurasi'), ('ReceiptDesign', 'Konfigurasi'),
    ('Role', 'Hak akses & audit'), ('UserAccess', 'Hak akses & audit'), ('Access', 'Hak akses & audit'), ('AuditLog', 'Hak akses & audit'),
    ('CustomerPortal', 'Admin portal pelanggan'), ('PortalAdmin', 'Admin portal pelanggan'),
    ('Portal', 'Portal pelanggan'),
    ('PublicCatalog', 'Landing page'),
    ('Collection', 'Penagihan kolektif'), ('CollectionSync', 'Penagihan kolektif'), ('Mobile', 'Penagihan kolektif'), ('Cashier', 'Pembayaran'), ('CollectionLocation', 'Penagihan kolektif'),
])

def area(r):
    u, mw = r['uri'], r['middleware']
    if u == 'site' or u.startswith('site/') or u.startswith('api/v1/landing/public') or u.startswith('api/v1/public'):
        return 'Landing page — Publik'
    if u.startswith('api/v1/portal/'):
        return 'API — Portal pelanggan'
    if u.startswith('api/'):
        return 'API — Admin & integrasi'
    if u == 'portal' or u.startswith('portal/'):
        return 'Web — Portal pelanggan'
    if u.startswith('bayar'):
        return 'Web — Publik'
    return 'Web — Admin'

def short(action):
    a = action.split('\\')[-1]
    return a.replace('Controller', '')

def module(r):
    a = r['action']
    cls = a.split('@')[0].split('\\')[-1].replace('Controller', '')
    if '\\Controllers\\Collection\\' in a:
        return 'Penagihan kolektif'
    if a.startswith('Landing\\'):
        return 'Landing page'
    if '\\Portal\\' in a and cls in ('Auth', 'Portal'):
        return 'Portal pelanggan'
    return MODULE.get(cls, 'Lain-lain')

def fallback(mw, other):
    if 'signed' in other:
        return '_signed URL_'
    for key, label in (('api.auth', '_token admin / API key_'), ('portal.auth', '_login portal_'), ('portal.api', '_token portal_'), ('billing.access', '_login + role Billing_'), ('auth', '_login_'), ('guest', '_belum login_')):
        if key in mw:
            return label
    return '_publik (signature HMAC)_' if any('gateway' in m for m in mw) else '_publik_'

skip_prefix = ('_boost', 'up', 'storage', 'sanctum', 'mcp', '_ignition')
rows = []
for r in routes:
    if r['uri'] == '/' or r['uri'].startswith(skip_prefix) or 'Controller' not in r['action']:
        continue
    if 'Laravel\\' in r['action']:
        continue
    methods = [m for m in r['method'].split('|') if m != 'HEAD']
    method = 'PUT/PATCH' if set(methods) == {'PUT', 'PATCH'} else '/'.join(methods)
    perms, thr, other = [], [], []
    for m in r['middleware']:
        if m.startswith('perm:'):
            perms.append(m.split(':', 1)[1].replace(',', ' / '))
        elif m.startswith('throttle:'):
            thr.append(m.split(':', 1)[1])
        elif m == 'signed':
            other.append('signed')
    rows.append({
        'area': area(r), 'module': module(r), 'method': method, 'uri': '/' + r['uri'],
        'name': r['name'] or '', 'perm': ' + '.join(perms) or fallback(r['middleware'], other),
        'thr': ', '.join(thr), 'action': short(r['action']),
    })

AREAS = ['Web — Admin', 'Web — Portal pelanggan', 'Web — Publik', 'Landing page — Publik', 'API — Admin & integrasi', 'API — Portal pelanggan']
order = list(OrderedDict.fromkeys(MODULE.values())) + ['Lain-lain']

lines = []
for ar in AREAS:
    sub = [x for x in rows if x['area'] == ar]
    if not sub:
        continue
    lines.append(f'## {ar}\n')
    for mod in order:
        ms = [x for x in sub if x['module'] == mod]
        if not ms:
            continue
        lines.append(f'### {mod}\n')
        lines.append('| Method | URL | Nama route | Permission | Throttle | Controller@method |')
        lines.append('|---|---|---|---|---|---|')
        for x in ms:
            lines.append(f"| {x['method']} | `{x['uri']}` | {x['name']} | {x['perm']} | {x['thr']} | {x['action']} |")
        lines.append('')
HEAD = open(__file__.replace('gen_routes.py', 'routes_head.md'), encoding='utf-8').read()
open(out, 'w', encoding='utf-8', newline='\n').write(HEAD + '\n'.join(lines))
print(len(rows), 'route ditulis ke', out, ';', {a: sum(1 for x in rows if x['area'] == a) for a in AREAS}, 'lain:', [x['uri'] for x in rows if x['module'] == 'Lain-lain'])
