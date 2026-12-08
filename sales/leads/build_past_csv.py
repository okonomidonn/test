# 営業の記録（sales/ のMarkdownとメールのJSON）から、営業先リストに取り込むCSVを作る。
import csv, glob, io, json, os, re, sys
os.chdir('/home/user/test/sales')
URL = re.compile(r'https?://[^\s）)｜|>」、]+')
MAIL = re.compile(r'[\w.+-]+@[\w-]+(?:\.[\w-]+)+')
SKIP_HOSTS = ('zaito-work.com', 'herp.careers', 'wantedly.com', 'en-gage.net', 'github.com', 'x.com', 'twitter.com', 'indeed.com', 'note.com', 'docs.google.com', 'forms.gle', 'jukukoushi.jp', 'katekyoinfo.com', 'renew-career.com', 'careercross.com', 'baitoru.com', 'townwork.net', 'mynavi.jp')
leads = {}  # 会社名 -> dict

def norm(name):
    name = re.sub(r'[（(].*?[）)]', '', name).strip()
    return name

def add(company, status, date, src, site='', contact='', note='', force=False):
    company = norm(company)
    if not company or len(company) > 40 or re.search(r'送る理由|会社ごと|^B-\d|@', company):
        return
    key = re.sub(r'\s|株式会社|合同会社|有限会社|一般社団法人', '', company)
    cur = leads.get(key)
    rank = {'送信済み': 3, '送らない': 2, '候補': 1}
    if cur is None:
        leads[key] = dict(company=company, site=site, contact=contact, source=src, status=status, date=date, note=note)
        return
    if site and not cur['site']: cur['site'] = site
    if contact and not cur['contact']: cur['contact'] = contact
    if force or rank.get(status, 0) > rank.get(cur['status'], 0):
        cur['status'] = status; cur['date'] = date or cur['date']
    if note and note not in cur['note']:
        cur['note'] = (cur['note'] + ' / ' + note).strip(' /')

def first_link(block):
    site = contact = ''
    for line in block.split('\n'):
        if re.search(r'送り先|宛先|窓口|フォーム', line):
            m = MAIL.search(line)
            if m and not contact and 'zaito' not in m.group(0): contact = m.group(0)
            u = URL.search(line)
            if u and not any(h in u.group(0) for h in SKIP_HOSTS):
                site = site or u.group(0); contact = contact or u.group(0)
    return site, contact

# 1. 送る文面・Chromeの指示のファイル（「## 1. 会社名」の形）
for f in sorted(glob.glob('送信用_*.md') + glob.glob('ClaudeInChrome用_送信の指示_*.md')):
    date = re.search(r'(\d{4}-\d{2}-\d{2})', f).group(1)
    text = open(f, encoding='utf-8').read()
    parts = re.split(r'\n#{2,4} (?:\d+\.\s*)?', text)
    for p in parts[1:]:
        head = p.split('\n', 1)[0].strip()
        if re.search(r'進め方|本文|共通|送らない|メモ|ここから|件名|文面|報告|A\.|B\.|最後', head):
            continue
        site, contact = first_link(p)
        add(head, '送信済み', date, f, site, contact, '記録から取り込み（' + f + '）')

# 2. メールで送ったもの
for f in sorted(glob.glob('mail/*.json')):
    date = re.search(r'(\d{4}-\d{2}-\d{2})', f).group(1)
    try:
        rows = json.load(open(f, encoding='utf-8'))
    except Exception:
        continue
    for r in rows if isinstance(rows, list) else []:
        to = r.get('to', '')
        if not to or 'zaito' in to: continue
        add(r.get('company', ''), '送信済み', date, f, '', to, 'メールで送信（' + f + '）')

# 3. 引き継ぎメモの結果の表（送らなかった・止まった）
memo = open('営業状況_引き継ぎ.md', encoding='utf-8').read()
for line in memo.split('\n'):
    c = [x.strip() for x in line.strip().strip('|').split('|')]
    if len(c) >= 4 and re.match(r'^\d+$', c[0]):
        name, result, note = c[1], c[2], c[3]
        if result.startswith('送らなかった'):
            add(name, '送らない', '', '営業状況_引き継ぎ.md', '', '', '送らなかった：' + note, force=True)
        elif result.startswith('止まった'):
            add(name, '候補', '', '営業状況_引き継ぎ.md', '', '', '12/04に止まった（運営者が手で送る）：' + note, force=True)
        else:
            add(name, '送信済み', '2026-12-04', '営業状況_引き継ぎ.md', '', '', note)
    elif len(c) >= 2 and not re.match(r'^-+$', c[0]) and c[0] not in ('企業', 'No.', '会社'):
        if re.search(r'株式会社|合同会社|Inc|組合|学園|Japan|asia', c[0]):
            add(c[0], '送信済み', '', '営業状況_引き継ぎ.md', '', (MAIL.search(line) or [''])[0] if MAIL.search(line) else '', '')

out = io.StringIO()
w = csv.writer(out)
w.writerow(['会社名', '会社のサイト', '連絡先', '見つけた場所', '見つけた求人のURL', '状況', '送った日', '大きさ', 'メモ'])
for v in sorted(leads.values(), key=lambda x: (x['status'], x['date'])):
    w.writerow([v['company'], v['site'], v['contact'], '過去の営業', '', v['status'], v['date'], '', v['note'][:200]])
open('/home/user/test/sales/leads/取り込み_2026-12-08_過去の営業.csv', 'w', encoding='utf-8').write(out.getvalue())
from collections import Counter
print(len(leads), Counter(v['status'] for v in leads.values()))
