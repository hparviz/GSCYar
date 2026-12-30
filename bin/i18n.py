#!/usr/bin/env python3
"""Builds gscyar/languages/*.po/.mo/.pot (GitHub edition) from the strings in the PHP files.

Persian translations live in bin/fa_IR.json (msgid -> msgstr). Run with --check in CI to fail
when a string in the code has no translation.
"""
import glob, json, os, re, struct, sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
PLUGIN = os.path.join(ROOT, 'gscyar')
DOMAIN = 'gscyar'
PLURALS = {('%s open task', '%s open tasks'): ['%s کار باز'], ('%s task', '%s tasks'): ['%s کار']}

def strings():
    out = set()
    rx = re.compile(r"\b(?:__|_e|esc_html__|esc_html_e|esc_attr__|esc_attr_e)\(\s*'((?:[^'\\]|\\.)*)'\s*,\s*'" + DOMAIN + "'")
    for f in glob.glob(os.path.join(PLUGIN, '**', '*.php'), recursive=True):
        for m in rx.finditer(open(f, encoding='utf-8').read()):
            out.add(m.group(1).replace("\\'", "'"))
    main = open(os.path.join(PLUGIN, DOMAIN + '.php'), encoding='utf-8').read()
    for h in ('Plugin Name', 'Description'):
        hdr = re.search(r'\* ' + h + r':\s*(.+)', main)
        if hdr:
            out.add(hdr.group(1).strip())
    return out

def main():
    T = json.load(open(os.path.join(ROOT, 'bin', 'fa_IR.json'), encoding='utf-8'))
    need = strings()
    missing = sorted(s for s in need if s not in T)
    if missing:
        print('Missing Persian translations:'); [print('  ' + s) for s in missing]
        sys.exit(1)
    if '--check' in sys.argv:
        print('ok: %d strings translated' % len(need)); return
    T = {k: v for k, v in T.items() if k in need}
    hdr = ('Project-Id-Version: Search Console Yar\nLanguage: fa_IR\nMIME-Version: 1.0\n'
           'Content-Type: text/plain; charset=UTF-8\nContent-Transfer-Encoding: 8bit\nPlural-Forms: nplurals=1; plural=0;\n')
    esc = lambda s: s.replace('\\', '\\\\').replace('"', '\\"')
    base = os.path.join(PLUGIN, 'languages', DOMAIN + '-fa_IR')
    with open(base + '.po', 'w', encoding='utf-8') as f:
        f.write('msgid ""\nmsgstr ""\n' + ''.join('"%s\\n"\n' % esc(l) for l in hdr.strip().split('\n')) + '\n')
        for k in sorted(T):
            f.write('msgid "%s"\nmsgstr "%s"\n\n' % (esc(k), esc(T[k])))
        for (a, b), v in PLURALS.items():
            f.write('msgid "%s"\nmsgid_plural "%s"\nmsgstr[0] "%s"\n\n' % (esc(a), esc(b), esc(v[0])))
    E = {'': hdr}; E.update(T)
    for (a, b), v in PLURALS.items():
        E[a + '\x00' + b] = '\x00'.join(v)
    keys = sorted(E); ids = b''; strs = b''; offs = []
    for k in keys:
        kb, vb = k.encode(), E[k].encode()
        offs.append((len(ids), len(kb), len(strs), len(vb))); ids += kb + b'\x00'; strs += vb + b'\x00'
    n = len(keys); ko = 28; vo = ko + n * 8; ido = vo + n * 8; so = ido + len(ids)
    out = struct.pack('Iiiiiii', 0x950412de, 0, n, ko, vo, 0, 0)
    for o in offs: out += struct.pack('ii', o[1], o[0] + ido)
    for o in offs: out += struct.pack('ii', o[3], o[2] + so)
    open(base + '.mo', 'wb').write(out + ids + strs)
    # Template for other languages (also the only translation file of the WordPress.org edition).
    pot = os.path.join(PLUGIN, 'languages', DOMAIN + '.pot')
    ph = 'Project-Id-Version: Search Console Yar\nMIME-Version: 1.0\nContent-Type: text/plain; charset=UTF-8\nContent-Transfer-Encoding: 8bit\nX-Domain: ' + DOMAIN + '\n'
    with open(pot, 'w', encoding='utf-8') as f:
        f.write('msgid ""\nmsgstr ""\n' + ''.join('"%s\\n"\n' % esc(l) for l in ph.strip().split('\n')) + '\n')
        for k in sorted(T):
            f.write('msgid "%s"\nmsgstr ""\n\n' % esc(k))
        for (a, b), v in PLURALS.items():
            f.write('msgid "%s"\nmsgid_plural "%s"\nmsgstr[0] ""\nmsgstr[1] ""\n\n' % (esc(a), esc(b)))
    print('built %s.po/.mo/.pot (%d strings)' % (base, n - 1))

main()
