"""Horizontal-overflow check for the dashboard snapshot HTML (headless Chrome).

For each page and width, the page is loaded with a probe script that compares document.documentElement.scrollWidth to
window.innerWidth. Internal horizontal scrolling of a table inside its card is allowed (by design); only PAGE-level
overflow is reported. Usage:
    python -I docs/ui/tools/overflow_check.py docs/ui/snapshots/after 1920 1366 768
"""
import os, re, subprocess, sys, tempfile

CHROME = r'C:\Program Files\Google\Chrome\Application\chrome.exe'
PROBE = """<script>window.addEventListener('load',function(){var d=document.documentElement;var p=document.createElement('pre');
p.id='ovf';p.textContent='W='+window.innerWidth+' SW='+d.scrollWidth;document.body.appendChild(p);});</script></body>"""


def main():
    src, widths = sys.argv[1], [int(w) for w in sys.argv[2:]]
    tmp = tempfile.mkdtemp(prefix='ovf-')
    failures, checked = [], 0
    for name in sorted(f for f in os.listdir(src) if f.endswith('.html')):
        html = open(os.path.join(src, name), encoding='utf-8').read().replace('</body>', PROBE)
        path = os.path.join(tmp, name)
        open(path, 'w', encoding='utf-8').write(html)
        for w in widths:
            out = subprocess.run([CHROME, '--headless=new', '--disable-gpu', '--hide-scrollbars', f'--window-size={w},1000',
                                  '--virtual-time-budget=2000', '--dump-dom', 'file:///' + path.replace('\\', '/')],
                                 capture_output=True, text=True, encoding='utf-8', errors='ignore').stdout
            m = re.search(r'<pre id="ovf">W=(\d+) SW=(\d+)', out)
            checked += 1
            if not m:
                failures.append((name, w, 'probe missing'))
            elif int(m.group(2)) > int(m.group(1)) + 1:
                failures.append((name, w, f'page {m.group(2)}px > viewport {m.group(1)}px'))
    print(f'checked {checked} page-widths; page-level overflow: {len(failures)}')
    for f in failures:
        print('  OVERFLOW', *f)


if __name__ == '__main__':
    main()
