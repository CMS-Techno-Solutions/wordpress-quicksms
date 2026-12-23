#!/usr/bin/env python3
"""Translation helper (no gettext needed).

  bin/i18n.py pot    Collects every text wrapped in __(), _e(), esc_html__() ... into languages/quicksms.pot
  bin/i18n.py mo     Compiles languages/*.po into languages/*.mo (what WordPress reads)
  bin/i18n.py check  Fails if a .po misses a text from the .pot, or changed a {placeholder} or %s
"""
import re, struct, sys, glob, os

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
LANG = os.path.join(ROOT, 'languages')
FUNCS = r'(?:__|_e|esc_html__|esc_html_e|esc_attr__|esc_attr_e)'
CALL = re.compile(FUNCS + r"\(\s*'((?:[^'\\]|\\.)*)'\s*,\s*'quicksms'\s*\)", re.S)
COMMENT = re.compile(r'/\*\s*translators:\s*(.*?)\*/', re.S)


def php_files():
    out = [os.path.join(ROOT, 'quicksms.php')]
    for base, _, files in os.walk(os.path.join(ROOT, 'includes')):
        out += [os.path.join(base, f) for f in files if f.endswith('.php')]
    return sorted(out)


def unescape(s):
    return s.replace("\\'", "'").replace('\\\\', '\\')


def po_quote(s):
    return '"' + s.replace('\\', '\\\\').replace('"', '\\"').replace('\n', '\\n') + '"'


def collect():
    found = {}  # msgid -> {refs, comment}
    for path in php_files():
        text = open(path, encoding='utf-8').read()
        rel = os.path.relpath(path, ROOT)
        for m in CALL.finditer(text):
            msgid = unescape(m.group(1))
            line = text.count('\n', 0, m.start()) + 1
            before = text[max(0, m.start() - 400):m.start()]
            comment = ''
            matches = list(COMMENT.finditer(before))
            if matches:
                tail = before[matches[-1].end():]
                # a translators comment counts only when it sits right before the call
                if tail.count('\n') <= 3 and ';' not in tail:
                    comment = ' '.join(matches[-1].group(1).split())
            entry = found.setdefault(msgid, {'refs': [], 'comment': ''})
            entry['refs'].append('%s:%d' % (rel, line))
            entry['comment'] = entry['comment'] or comment
    return found


def write_pot():
    found = collect()
    os.makedirs(LANG, exist_ok=True)
    version = re.search(r"Version:\s+([\d.]+)", open(os.path.join(ROOT, 'quicksms.php')).read()).group(1)
    out = ['# QuickSMS translation template.', 'msgid ""', 'msgstr ""',
           '"Project-Id-Version: QuickSMS %s\\n"' % version,
           '"Report-Msgid-Bugs-To: https://github.com/CMS-Techno-Solutions/wordpress-quicksms/issues\\n"',
           '"MIME-Version: 1.0\\n"', '"Content-Type: text/plain; charset=UTF-8\\n"',
           '"Content-Transfer-Encoding: 8bit\\n"', '"X-Domain: quicksms\\n"', '']
    for msgid in sorted(found):
        e = found[msgid]
        if e['comment']:
            out.append('#. translators: ' + e['comment'])
        out.append('#: ' + ' '.join(e['refs']))
        if re.search(r'%(?:\d\$)?[sd]', msgid):
            out.append('#, php-format')
        out.append('msgid ' + po_quote(msgid))
        out.append('msgstr ""')
        out.append('')
    open(os.path.join(LANG, 'quicksms.pot'), 'w', encoding='utf-8').write('\n'.join(out))
    print('quicksms.pot: %d texts' % len(found))


def parse_po(path):
    """Returns (header dict, {msgid: msgstr}) for a simple .po (no plurals or contexts)."""
    entries, cur, field = {}, {}, None
    def flush():
        if 'msgid' in cur and 'msgstr' in cur:
            entries[cur['msgid']] = cur['msgstr']
    def unq(s):
        s = s.strip()[1:-1]
        return re.sub(r'\\(.)', lambda m: {'n': '\n', 't': '\t'}.get(m.group(1), m.group(1)), s)
    for raw in open(path, encoding='utf-8'):
        line = raw.rstrip('\n')
        if line.startswith('msgid '):
            flush(); cur = {'msgid': unq(line[6:])}; field = 'msgid'
        elif line.startswith('msgstr '):
            cur['msgstr'] = unq(line[7:]); field = 'msgstr'
        elif line.startswith('"') and field:
            cur[field] += unq(line)
    flush()
    header = {}
    for l in entries.get('', '').split('\n'):
        if ':' in l:
            k, v = l.split(':', 1); header[k.strip()] = v.strip()
    return header, entries


def compile_mo(po_path):
    header, entries = parse_po(po_path)
    items = sorted((k, v) for k, v in entries.items() if v or k == '')
    ids = b''; strs = b''; offsets = []
    for k, v in items:
        kb, vb = k.encode('utf-8'), v.encode('utf-8')
        offsets.append((len(ids), len(kb), len(strs), len(vb)))
        ids += kb + b'\0'; strs += vb + b'\0'
    n = len(items)
    keystart = 7 * 4 + 16 * n
    valuestart = keystart + len(ids)
    koffsets, voffsets = [], []
    for o1, l1, o2, l2 in offsets:
        koffsets += [l1, o1 + keystart]
        voffsets += [l2, o2 + valuestart]
    out = struct.pack('Iiiiiii', 0x950412de, 0, n, 7 * 4, 7 * 4 + n * 8, 0, 0)
    out += struct.pack('%di' % len(koffsets), *koffsets) + struct.pack('%di' % len(voffsets), *voffsets) + ids + strs
    open(po_path[:-3] + '.mo', 'wb').write(out)
    print('%s: %d texts' % (os.path.basename(po_path[:-3] + '.mo'), n - 1))


TOKEN = re.compile(r'%(?:\d\$)?[sd]|\{[a-z_]+\}|\[field-\d+\]|\[[a-z-]+\]')


def check():
    pot_ids = set(parse_po(os.path.join(LANG, 'quicksms.pot'))[1]) - {''}
    bad = 0
    for po in sorted(glob.glob(os.path.join(LANG, '*.po'))):
        _, entries = parse_po(po)
        name = os.path.basename(po)
        for msgid in sorted(pot_ids):
            tr = entries.get(msgid, '')
            if not tr:
                print('%s: not translated: %s' % (name, msgid[:70])); bad += 1; continue
            if sorted(TOKEN.findall(msgid)) != sorted(TOKEN.findall(tr)):
                print('%s: placeholders differ: %s' % (name, msgid[:70])); bad += 1
        for msgid in entries:
            if msgid and msgid not in pot_ids:
                print('%s: not in the template (old?): %s' % (name, msgid[:70])); bad += 1
    print('check: %s' % ('FAILED, %d problem(s)' % bad if bad else 'ok'))
    return 1 if bad else 0


if __name__ == '__main__':
    cmd = sys.argv[1] if len(sys.argv) > 1 else ''
    if cmd == 'pot':
        write_pot()
    elif cmd == 'mo':
        for po in sorted(glob.glob(os.path.join(LANG, '*.po'))):
            compile_mo(po)
    elif cmd == 'check':
        sys.exit(check())
    else:
        print(__doc__)
