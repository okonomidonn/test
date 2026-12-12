#!/usr/bin/env node
/**
 * 問い合わせフォームに、営業の文面を自動で入れて送る（2026-12-10 運営者の依頼）。Claude は使わない。
 *
 * 使い方：
 *   node send_forms.js <一覧.json> --mode dry|send [--name "氏名"] [--kana "セイ メイ"] [--limit N] [--out 出力フォルダ]
 *   一覧.json は [{id, company, url, subject, body}]（sales/leads/make_send_files.py が作る）。
 *   本文の「〇〇」は --name の名前に変える（リポジトリに名前を残さないため）。
 *   電話番号が必須のフォームには、環境変数 ZAITO_SALES_TEL を入れる（なければ、その会社は送らない）。
 *
 * mode=dry：入力まで行い、送信ボタンは押さない。入力した画面の写真を撮る（確認用）。
 * mode=send：送信し、確認画面があればもう一度送信し、完了の表示を確かめる。
 *
 * 送らずに止める場合（理由を結果に残す）：
 *   - ページに「営業お断り」などの注意書きがある
 *   - ロボット確認（reCAPTCHA のチェックボックス、hCaptcha、Cloudflare Turnstile）がある
 *   - 埋められない必須の欄がある（住所、電話番号（未設定のとき）、意味の分からない欄など）
 *   - フォームが見つからない
 * 結果は <出力フォルダ>/results.json と、会社ごとの写真（<番号>.png）。
 */
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');

const args = process.argv.slice(2);
const opt = (k, d) => { const i = args.indexOf('--' + k); return i >= 0 ? args[i + 1] : d; };
const listFile = args[0];
const MODE = opt('mode', 'dry');
const NAME = opt('name', '');
const KANA = opt('kana', 'トリイ ジュン');
const LIMIT = parseInt(opt('limit', '999'), 10);
const OUT = opt('out', 'form-results');
const TEL = process.env.ZAITO_SALES_TEL || '';
const EMAIL = 'info@zaito-work.com';
// 会社名の欄で何の会社か分かるように（12/12 運営者が共有した X の投稿「営業メールは名前欄で読まれている」）
const COMPANY = 'zaito（大学生の在宅求人サイト）';
const SITE = 'https://zaito-work.com/';

if (!listFile || !['dry', 'send'].includes(MODE)) {
  console.error('使い方: node send_forms.js <一覧.json> --mode dry|send --name 氏名');
  process.exit(1);
}
if (MODE === 'send' && !NAME) {
  console.error('送るときは --name が必要です');
  process.exit(1);
}
fs.mkdirSync(OUT, { recursive: true });

const [LAST, FIRST] = (NAME || '〇〇 〇〇').split(/\s+/).length > 1 ? NAME.split(/\s+/) : [NAME.slice(0, 2), NAME.slice(2)];
const [KANA_LAST, KANA_FIRST] = KANA.split(/\s+/);
const toHira = (s) => s.replace(/[ァ-ヶ]/g, (c) => String.fromCharCode(c.charCodeAt(0) - 0x60));

// ロボットよけの見えない欄（空のままにするのが正しい）
const HONEYPOT = /_gotcha|honeypot|hp_|\bhp\b|leave.?(this|it).?(empty|blank)|空のまま|website_url_confirm/i;

// 営業を断る注意書き
const REFUSE = /営業目的の?(ご)?(連絡|お問い?合わ?せ)?ではありません|(営業|セールス|勧誘|売り込み|販売促進|広告)[^。\n]{0,15}(お断り|ご遠慮|受け?付けて(い|お)りません|お受け(いた)?しておりません|対応(いた)?しかね|お控え|お返事(いた)?しかね|返信(いた)?しかね|返答(いた)?しかね)/;

/** 欄の見出しの文字（label・aria-label・placeholder・name・id・近くの文字）を集める。 */
async function describe(el) {
  return el.evaluate((e) => {
    const parts = [];
    if (e.id) {
      const l = document.querySelector('label[for="' + CSS.escape(e.id) + '"]');
      if (l) parts.push(l.innerText);
    }
    const wrap = e.closest('label');
    if (wrap) parts.push(wrap.innerText);
    parts.push(e.getAttribute('aria-label') || '', e.getAttribute('placeholder') || '', e.name || '', e.id || '');
    // 欄のすぐ外側（その欄だけを包む箱）の文字（例：欄の下の「セイ」「メイ」）
    const par = e.parentElement;
    if (par && par.querySelectorAll('input, textarea, select').length === 1) parts.push((par.innerText || '').slice(0, 30));
    // 1つ上の見出しの箱（「名前（カタカナ）*」の下に「セイ」「メイ」の欄が並ぶ形）
    const grp = e.closest('fieldset, .form-group, .field, .hs-form-field, .zf-tempFrmWrapper, .form-item, .form-row, dd, td');
    if (grp && grp.parentElement) {
      const head = grp.parentElement.querySelector('legend, label, dt, th, .label, .zf-labelName');
      if (head && !head.contains(e)) parts.push((head.innerText || '').slice(0, 30));
    }
    // 表の形（th/td）や、直前の見出しの文字
    const row = e.closest('tr, dl, .form-group, .field, .hs-form-field, li, p, div');
    if (row) {
      // 近くの文字は、その箱の中に他の欄がないときだけ使う（隣の欄の見出しを拾わないため）
      const others = [...row.querySelectorAll('input, textarea, select')].filter((x) => x.type !== 'hidden' && x.name !== e.name);
      if (others.length === 0) {
        const th = row.querySelector('th, dt, .label, legend') || row.querySelector('label');
        if (th) parts.push(th.innerText);
        else parts.push((row.innerText || '').slice(0, 60));
      }
    }
    return parts.join(' ').replace(/\s+/g, ' ').trim();
  });
}

async function isRequired(el, desc) {
  const r = await el.evaluate((e) => e.required || e.getAttribute('aria-required') === 'true');
  return r || /必須|required|\*/i.test(desc);
}

/** 1つの欄に入れる値を決める。決められなければ null。 */
function valueFor(desc, type, subject, body, attr = '') {
  const d = desc;
  const a = String(attr || '').toLowerCase();
  if (type === 'email' || /メール|e-?mail|mail/i.test(d)) return EMAIL;
  if (type === 'tel' || /電話|tel|phone|携帯/i.test(d)) {
    if (!TEL) return null;
    // 「ハイフンなし」「数字のみ」と書いてある欄には、ハイフンを外して入れる
    return /ハイフン(なし|無し|不要|を?入れず)|数字のみ|半角数字/.test(d) ? TEL.replace(/[-ー－‐]/g, '') : TEL;
  }
  if (/郵便|〒|zip|postal|住所|address|都道府県|市区町村|番地/i.test(d)) return null; // 住所は入れない（運営者の判断）
  // 欄の内部の名前（name・id・autocomplete）がはっきりしていれば、それを先に使う（見出しの文字がまわりの欄に混ざることがあるため）
  if (a && !/kana|furigana|hurigana|yomi/.test(a) && !/フリガナ|ふりがな|カナ|かな|セイ|メイ|kana/i.test(d)) {
    if (/department|division|busho|(^|[^a-z])dept?([^a-z]|$)/.test(a)) return '運営';
    if (/job_?title|position|yakushoku|(^|[^a-z])pos([^a-z]|$)/.test(a)) return '代表';
    if (/(^|[^a-z])(last_?name|family_?name|lname|sei)([^a-z]|$)|lastname|family-name/.test(a)) return LAST;
    if (/(^|[^a-z])(first_?name|given_?name|fname|mei)([^a-z]|$)|firstname|given-name/.test(a)) return FIRST;
    if (/company|corporate|organi[sz]ation|cpname|kaisha|kigyou/.test(a)) return COMPANY;
  }
  if (type === 'url' || /url|ホームページ|ウェブサイト|website|サイト/i.test(d)) return SITE;
  if (/部署|所属|department|division|\bdept?\b/i.test(d) && !/会社|社名/.test(d)) return '運営';
  if (/役職|肩書|position|job.?title|\bpos\b|部長|課長/i.test(d)) return '代表';
  if (/件名|タイトル|subject|題名|表題|^title\b|\btitle$/i.test(d) && !/job.?title|役職/i.test(d)) return subject;
  if (/(フリガナ|ふりがな|カナ|かな|kana)/i.test(d)) {
    const hira = /ふりがな|ひらがな/.test(d);
    if (/(セイ|せい|姓|last|family)/i.test(d)) return hira ? toHira(KANA_LAST) : KANA_LAST;
    if (/(メイ|めい|名|first|given)/i.test(d)) return hira ? toHira(KANA_FIRST) : KANA_FIRST;
    return hira ? toHira(KANA) : KANA;
  }
  const isCompany = /会社|社名|法人|企業|組織|団体|屋号|company|corporate|organization|organisation/i.test(d);
  const isName = /氏名|お名前|担当者/.test(d);
  if (isCompany && isName) return COMPANY + '　' + NAME; // 「貴社名／お名前」が1つの欄
  if (isCompany) return COMPANY;

  if (/氏名|お名前|フルネーム|full.?name|your.?name/i.test(d) && !/(^|[^氏])姓|苗字|名字|セイ|メイ|last.?name|first.?name|lastname|firstname|お名前\s*[（(]?\s*(姓|名)/i.test(d)) return NAME;
  if (/(^|[^氏])姓|苗字|名字|last.?name|family.?name|lastname/i.test(d)) return LAST;
  if (/first.?name|given.?name|firstname/i.test(d)) return FIRST;
  if (/(^|[^氏])名(?!前)/.test(d) && !/社名|会社名|名前/.test(d)) return FIRST;
  if (/氏名|お名前|名前|担当者|your.?name|full.?name|^name$|\bname\b/i.test(d)) return NAME;
  if (/内容|本文|メッセージ|ご用件|ご質問|お問い?合わ?せ|詳細|message|inquiry|content|comment|body|detail/i.test(d)) return body;
  return null;
}

// 種別などの選び欄で、選んでよい選択肢（上ほど優先）
const COUNTRY = /country|国・地域|国\/地域|^国$|国名/i;
const CHOICE = [/その他|その他のお問い?合わ?せ|other/i, /(ご)?提案|協業|提携|アライアンス|partner/i, /採用|人事|recruit/i, /営業|sales/i, /お問い?合わ?せ|inquiry|contact/i];

async function chooseSelect(sel, desc) {
  const opts = await sel.evaluate((s) => [...s.options].map((o, i) => ({ i, t: o.text.trim(), v: o.value, disabled: o.disabled })));
  if (desc && /都道府県|prefecture/i.test(desc)) {
    const tk = opts.find((x) => /^東京都?$/.test(x.t));
    if (tk) { await sel.selectOption({ index: tk.i }); return tk.t; }
  }
  if (desc && COUNTRY.test(desc)) {
    const jp = opts.find((x) => /^(日本|Japan)$/i.test(x.t));
    if (jp) { await sel.selectOption({ index: jp.i }); return jp.t; }
  }
  for (const re of CHOICE) {
    const o = opts.find((x) => !x.disabled && x.v !== '' && re.test(x.t));
    if (o) { await sel.selectOption({ index: o.i }); return o.t; }
  }
  return null;
}

/** ページ（とiframe）の中から、本文の欄（textarea）があるフォームを探す。 */
async function findForm(page) {
  for (const frame of page.frames()) {
    const forms = await frame.$$('form');
    for (const f of forms) {
      if (await f.$('textarea')) return { frame, form: f };
    }
  }
  // form タグがないページ（Reactなど）：textarea のある、いちばん近い大きな箱
  // （本文の欄が見つからないときは、下の「本文の欄が分からない」で止まる）
  for (const frame of page.frames()) {
    const ta = await frame.$('textarea');
    if (ta) {
      const box = await ta.evaluateHandle((t) => t.closest('form, section, main, article, div') || document.body);
      return { frame, form: box.asElement() };
    }
  }
  return null;
}

/** お問い合わせの入口のページから、営業の連絡に合うフォームへのリンクを1つ選ぶ（なければ null）。 */
async function pickSubFormLink(page) {
  const links = await page.evaluate(() => [...document.querySelectorAll('a[href]')].map((a) => ({ t: (a.innerText || '').replace(/\s+/g, ' ').trim(), h: a.href })));
  const base = new URL(page.url()).hostname.replace(/^www\./, '');
  const ok = (h) => { try { const u = new URL(h); const host = u.hostname.replace(/^www\./, ''); return host === base || host.endsWith('.' + base) || /form\.run|jotform\.com|hsforms\.com|share\.hsforms/.test(host); } catch (e) { return false; } };
  const NG = /採用|recruit|career|見積|価格|料金|貸し出し|レンタル|ご利用中|サポート|support|取材|プレス|press|資料|download|ログイン|login|IR|株主|個人情報|privacy|English|\bEN\b/i;
  const PRIORITY = [/ご提案|提携|協業|パートナー|アライアンス|営業/, /その他/, /お問い?合わ?せフォーム|フォームを開く|フォームへ|法人.*お問い?合わ?せ|企業.*お問い?合わ?せ/];
  for (const re of PRIORITY) {
    const hit = links.find((l) => re.test(l.t) && !NG.test(l.t + ' ' + l.h) && ok(l.h) && l.h.split('#')[0] !== page.url().split('#')[0]);
    if (hit) return hit.h;
  }
  return null;
}

/**
 * 画面の写真を撮る。電話番号は写さない（写真は GitHub に残り、リポジトリは公開のため）。
 * 入力欄は黒く塗り、確認画面などの文字は ●●● に置き換えてから撮る（入力した値そのものは変えない）。
 */
async function safeShot(page, shot) {
  const digits = TEL ? TEL.replace(/\D/g, '') : '';
  const masks = [];
  if (digits) {
    for (const fr of page.frames()) {
      await fr.evaluate((dg) => {
        const same = (v) => (v || '').replace(/\D/g, '').includes(dg);
        document.querySelectorAll('input, textarea').forEach((e) => { if (same(e.value)) e.setAttribute('data-zaito-mask', '1'); });
        const w = document.createTreeWalker(document.body || document, NodeFilter.SHOW_TEXT);
        const re = new RegExp(dg.split('').join('[-ー－‐\\s]?'), 'g');
        for (let n = w.nextNode(); n; n = w.nextNode()) { if (re.test(n.nodeValue)) { n.nodeValue = n.nodeValue.replace(re, '●●●'); } re.lastIndex = 0; }
      }, digits).catch(() => {});
      masks.push(fr.locator('[data-zaito-mask]'));
    }
  }
  await page.screenshot({ path: shot, fullPage: true, mask: masks, maskColor: '#000' }).catch(() => {});
}

async function hasCaptcha(page) {
  for (const frame of page.frames()) {
    const u = frame.url();
    if (/recaptcha\/api2\/anchor/.test(u)) {
      // 見えない reCAPTCHA（invisible・v3）はチェックボックスを出さない。チェックボックスが見えるときだけ止める。
      const box = await frame.$('#recaptcha-anchor');
      if (box && await box.isVisible()) return 'reCAPTCHA';
    }
    if (/hcaptcha\.com/.test(u)) return 'hCaptcha';
    if (/challenges\.cloudflare\.com/.test(u)) return 'Cloudflare';
  }
  return null;
}

async function fillForm(frame, form, item) {
  const filled = [];
  const missing = [];
  const subject = item.subject;
  const body = item.body.replace(/〇〇/g, NAME || '〇〇');
  const fields = await form.$$('input, textarea, select');
  const radioGroups = new Set();
  for (const el of fields) {
    const info = await el.evaluate((e) => ({ tag: e.tagName.toLowerCase(), type: (e.type || '').toLowerCase(), name: e.name, attr: [e.name, e.id, e.getAttribute('autocomplete')].filter(Boolean).join(' '), visible: !!(e.offsetWidth || e.offsetHeight || e.getClientRects().length), value: e.value }));
    if (!info.visible || ['hidden', 'submit', 'button', 'image', 'reset', 'file', 'password'].includes(info.type)) continue;
    const desc = await describe(el);
    if (HONEYPOT.test(desc)) continue; // ロボットよけの欄は空のままにする
    const req = await isRequired(el, desc);
    if (info.tag === 'select') {
      const chosen = await chooseSelect(el, desc);
      if (chosen) filled.push(`選択「${chosen}」← ${desc.slice(0, 30)}`);
      else if (req) missing.push(`選び欄: ${desc.slice(0, 40)}`);
      continue;
    }
    if (info.type === 'checkbox') {
      if (/同意|承諾|プライバシー|個人情報|privacy|agree|accept|規約/i.test(desc)) {
        await el.check({ force: true, timeout: 3000 }).catch(() => {});
        if (!(await el.isChecked().catch(() => false))) await el.evaluate((e) => { const l = e.closest('label') || (e.id && document.querySelector('label[for="' + CSS.escape(e.id) + '"]')); (l || e).click(); }).catch(() => {});
        if (!(await el.isChecked().catch(() => false))) await el.evaluate((e) => { e.checked = true; e.dispatchEvent(new Event('change', { bubbles: true })); e.dispatchEvent(new Event('input', { bubbles: true })); }).catch(() => {});
        filled.push('同意にチェック');
        continue;
      }
      const same = info.name ? await form.$$(`input[type=checkbox][name="${info.name}"]`) : [];
      if (same.length < 2) { if (req) missing.push(`チェック: ${desc.slice(0, 40)}`); continue; }
      // 同じ名前のチェックが複数ある＝種別などを選ぶ欄。ラジオと同じように1つ選ぶ
    }
    if (info.type === 'radio' || info.type === 'checkbox') {
      if (radioGroups.has(info.name)) continue;
      radioGroups.add(info.name);
      const group = await form.$$(`input[type=${info.type}][name="${info.name}"]`);
      let done = false;
      for (const re of CHOICE) {
        for (const r of group) {
          const t = await describe(r);
          if (re.test(t)) { await r.check({ force: true }).catch(() => {}); filled.push(`ラジオ「${t.slice(0, 20)}」`); done = true; break; }
        }
        if (done) break;
      }
      if (!done && (req || info.type === 'checkbox')) missing.push(`選ぶ欄: ${desc.slice(0, 40)}`);
      continue;
    }
    if (info.tag === 'textarea') {
      await el.fill(body, { timeout: 5000 }).catch(() => {});
      filled.push('本文');
      continue;
    }
    const v = valueFor(desc, info.type, subject, body, info.attr);
    if (v === null || v === undefined) {
      if (req) missing.push(`入力欄: ${desc.slice(0, 40)}`);
      continue;
    }
    if (v === body) continue; // 1行の欄に本文は入れない
    const ok = await el.fill(v, { timeout: 5000 }).then(() => true).catch(() => false);
    if (!ok) { if (req) missing.push(`入力できない欄: ${desc.slice(0, 40)}`); continue; }
    filled.push(`${desc.slice(0, 20)} ← ${v === NAME ? '（名前）' : (TEL && v.replace(/\D/g, '') === TEL.replace(/\D/g, '')) ? '（電話番号）' : v.slice(0, 20)}`);
  }
  return { filled, missing };
}

/** 送る前の見直し：見えている必須の欄で、空のままのものを探し、分かるものは埋める。残った欄の説明を返す。 */
async function fixEmptyRequired(form, filled) {
  const left = [];
  const els = await form.$$('input, textarea, select');
  for (const el of els) {
    const st = await el.evaluate((e) => {
      const vis = !!(e.offsetWidth || e.offsetHeight || e.getClientRects().length);
      const t = (e.type || '').toLowerCase();
      const box = e.closest('tr, dl, .form-group, .field, .hs-form-field, .zf-tempFrmWrapper, .form-item, li, p, div');
      const near = box ? (box.innerText || '').slice(0, 80) : '';
      const req = e.required || e.getAttribute('aria-required') === 'true' || (e.matches(':invalid')) || /必須|\*/.test(near.split('\n')[0] || '');
      let empty = false;
      if (e.tagName === 'SELECT') empty = !e.value;
      else if (t === 'checkbox' || t === 'radio') empty = false; // まとまりは fillForm で見ている
      else empty = !e.value;
      return { vis, t, req, empty, invalid: e.matches(':invalid') };
    });
    if (!st.vis || !st.req || !st.empty || ['hidden', 'submit', 'button', 'image', 'reset', 'file', 'password'].includes(st.t)) continue;
    const desc = await describe(el);
    if (HONEYPOT.test(desc)) continue; // ロボットよけの欄は空のままにする
    let v = null;
    if (/(フリガナ|ふりがな|カナ|かな|kana|セイ|メイ)/i.test(desc)) {
      const hira = /ふりがな|ひらがな/.test(desc);
      v = /(メイ|めい|first|given)/i.test(desc) ? KANA_FIRST : /(セイ|せい|last|family)/i.test(desc) ? KANA_LAST : KANA;
      if (hira) v = toHira(v);
    } else if (/都道府県|prefecture|state/i.test(desc)) {
      v = '東京都';
    } else if (/その他|other|詳細|具体/i.test(desc)) {
      v = '求人掲載のご提案';
    }
    if (v) {
      const tag = await el.evaluate((e) => e.tagName);
      const ok = tag === 'SELECT'
        ? await el.selectOption({ label: v }).then(() => true).catch(() => false)
        : await el.fill(v, { timeout: 5000 }).then(() => true).catch(() => false);
      if (ok) { filled.push(`見直しで ${desc.slice(0, 16)} ← ${v}`); continue; }
    }
    left.push(`空の必須の欄: ${desc.slice(0, 40)}`);
  }
  return left;
}

async function clickSubmit(frame, form) {
  const buttons = await form.$$('button, input[type=submit], input[type=button], a.btn, a.button');
  for (const b of buttons) {
    const t = (await b.evaluate((e) => e.innerText || e.value || '')).trim();
    if (/送信|確認|submit|send|次へ|進む|問い?合わ?せ/i.test(t) && !/戻る|リセット|クリア|reset|back/i.test(t) && await b.isVisible()) {
      await b.click();
      return t;
    }
  }
  return null;
}

async function processOne(browser, item, idx) {
  const res = { id: item.id, company: item.company, url: item.url, result: '', reason: '', filled: [] };
  const ctx = await browser.newContext({ locale: 'ja-JP', viewport: { width: 1280, height: 1600 } });
  const page = await ctx.newPage();
  const shot = path.join(OUT, `${String(idx).padStart(2, '0')}.png`);
  try {
    await page.goto(item.url, { waitUntil: 'networkidle', timeout: 45000 }).catch(() => page.waitForTimeout(3000));
    await page.waitForTimeout(1500);
    await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight)).catch(() => {});
    await page.waitForTimeout(2000);
    const text = await page.evaluate(() => document.body ? document.body.innerText : '');
    if (REFUSE.test(text)) { res.result = '送らなかった'; res.reason = '営業お断りの注意書き'; return res; }
    const cap = await hasCaptcha(page);
    if (cap) { res.result = '止まった'; res.reason = `ロボット確認（${cap}）`; return res; }
    let f = await findForm(page);
    for (let w = 0; !f && w < 3; w++) { await page.waitForTimeout(3000); f = await findForm(page); }
    if (!f) {
      const next = await pickSubFormLink(page);
      if (next) {
        res.reason = 'リンク先のフォーム：' + next;
        await page.goto(next, { waitUntil: 'networkidle', timeout: 45000 }).catch(() => page.waitForTimeout(3000));
        await page.waitForTimeout(2500);
        const text2 = await page.evaluate(() => document.body ? document.body.innerText : '');
        if (REFUSE.test(text2)) { res.result = '送らなかった'; res.reason = '営業お断りの注意書き'; return res; }
        const cap2 = await hasCaptcha(page);
        if (cap2) { res.result = '止まった'; res.reason = `ロボット確認（${cap2}）`; return res; }
        f = await findForm(page);
        for (let w = 0; !f && w < 3; w++) { await page.waitForTimeout(3000); f = await findForm(page); }
        res.reason = '';
      }
    }
    if (!f) { res.result = '止まった'; res.reason = 'フォームが見つからない'; return res; }
    const { filled, missing } = await fillForm(f.frame, f.form, item);
    res.filled = filled;
    await safeShot(page, shot);
    const left = await fixEmptyRequired(f.form, filled);
    missing.push(...left.filter((x) => !missing.includes(x)));
    await safeShot(page, shot);
    if (missing.length) { res.result = '止まった'; res.reason = '埋められない必須の欄：' + missing.join('／'); return res; }
    if (!filled.includes('本文')) { res.result = '止まった'; res.reason = '本文の欄が分からない'; return res; }
    if (!filled.some((x) => x.includes(EMAIL))) { res.result = '止まった'; res.reason = 'メールアドレスの欄が分からない'; return res; }
    if (MODE === 'dry') { res.result = '入力まで（送っていない）'; return res; }

    const before = page.url();
    const t1 = await clickSubmit(f.frame, f.form);
    if (!t1) { res.result = '止まった'; res.reason = '送信ボタンが見つからない'; return res; }
    await page.waitForTimeout(4000);
    // 確認画面があれば、もう一度「送信」
    let after = await page.evaluate(() => document.body.innerText);
    if (/確認|内容をご確認|以下の内容/.test(after) && !/完了|ありがとう|受け付け|送信しました/.test(after)) {
      const f2 = await findForm(page) || { frame: page.mainFrame(), form: await page.$('body') };
      await clickSubmit(f2.frame, f2.form);
      await page.waitForTimeout(4000);
      after = await page.evaluate(() => document.body.innerText);
    }
    await safeShot(page, shot);
    if (/送信(が)?完了|ありがとうございま|受け付け(いた)?しました|受付(を)?(いた)?しました|送信(いた)?しました|お問い?合わ?せいただき|thank you|thanks for|has been sent|submitted|successfully/i.test(after) || page.url() !== before && /thanks|thank|complete|done|finish|success|kanryo/i.test(page.url())) {
      res.result = '送った';
    } else {
      const err = /失敗|入力してください|正しく入力|入力されていません|選択してください|エラーが|invalid|Enter a value|Select a choice|must accept/i.test(after);
      res.result = '止まった';
      // 「送信に失敗しました」は、相手のサイトが自動の送信を受け付けなかったもの。自動ではもう送らない（PCのChromeか手で送る）。
      res.reason = /送信に失敗|送信できませんでした|failed to send/i.test(after) ? '相手のサイトが自動の送信を受け付けなかった（手で送る）'
        : err ? '送信後に入力エラーの表示' : '完了の表示を確かめられない';
    }
  } catch (e) {
    res.result = '止まった';
    res.reason = 'エラー：' + String(e.message || e).slice(0, 120);
  } finally {
    await ctx.close();
  }
  return res;
}

(async () => {
  const items = JSON.parse(fs.readFileSync(listFile, 'utf8')).slice(0, LIMIT);
  const browser = await chromium.launch(process.env.PW_EXECUTABLE ? { executablePath: process.env.PW_EXECUTABLE } : {});
  const results = [];
  for (let i = 0; i < items.length; i++) {
    const r = await processOne(browser, items[i], i + 1);
    results.push(r);
    console.log(`${i + 1}. ${r.company}：${r.result}${r.reason ? '（' + r.reason + '）' : ''}`);
  }
  await browser.close();
  fs.writeFileSync(path.join(OUT, 'results.json'), JSON.stringify(results, null, 1));
  const count = {};
  results.forEach((r) => { count[r.result] = (count[r.result] || 0) + 1; });
  console.log('まとめ：' + JSON.stringify(count));
})();
