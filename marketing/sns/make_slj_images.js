// 録画面接とSales Link Japanの宣伝画像（2026-12-03）を作る。
// 使い方: node make_slj_images.js a（または b） → img/slj/a/（b/）に
//   ig_01.png〜ig_04.png（Instagramのフィード・1080×1350・カルーセル）
//   story.png（Instagramのストーリーズ・1080×1920）
//   x.png（X・1600×900）
// 色と字はこれまでの投稿（../carousel/）と同じ。箱や飾りは使わず、細い線で区切る。
// 「即採用」「面接なし」とは書かない（選考はある）。
const { chromium } = require('playwright');
const cp = require('child_process');
const fs = require('fs');
const path = require('path');

// 見出しのパターン（12/03 運営者「1,2で作って両方見たい」）。node make_slj_images.js a / b
//   a: 応募したら、その場で面接
//   b: 応募から面接まで、スマホで5分
const VARIANTS = {
  a: {
    ig: '<h1 style="margin-top:36px;font-size:146px">応募したら、<br><em>その場で面接</em></h1>',
    igSub: 'zaitoで「録画面接」が始まりました。<br>スマホで動画に答える面接です（約5分）。',
    story: '<h1 style="margin-top:36px;font-size:146px">応募したら、<br><em>その場で面接</em></h1>',
    storySub: 'スマホで動画に答える面接です（約5分）',
    x: '<h1 style="margin-top:30px;font-size:108px">応募したら、<br><em>その場で面接</em></h1>',
    xSub: 'zaitoで「録画面接」が始まりました。<br>スマホで動画に答える面接です（約5分）。',
    flowK: '応募から面接まで', flowH: 'スマホで<em>約5分</em>',
  },
  b: {
    ig: '<h1 style="margin-top:36px;font-size:150px"><span style="font-size:100px">応募から面接まで、</span><br>スマホで<em>5分</em></h1>',
    igSub: 'zaitoで「録画面接」が始まりました。<br>応募したら、その場でスマホで面接。',
    story: '<h1 style="margin-top:36px;font-size:150px"><span style="font-size:100px">応募から面接まで、</span><br>スマホで<em>5分</em></h1>',
    storySub: '応募したら、その場でスマホで面接',
    x: '<h1 style="margin-top:30px;font-size:116px;white-space:nowrap"><span style="font-size:72px">応募から面接まで、</span><br>スマホで<em>5分</em></h1>',
    xSub: 'zaitoで「録画面接」が始まりました。<br>応募したら、その場でスマホで面接。',
    flowK: '応募の流れ', flowH: 'その場で<em>録画面接</em>',
  },
};
const KEY = process.argv[2] || 'a';
const V = VARIANTS[KEY];
const OUT = path.join(__dirname, 'img', 'slj', KEY);
fs.mkdirSync(OUT, { recursive: true });

const CSS = `
*{box-sizing:border-box;margin:0}
body{overflow:hidden;font-family:'Noto Sans JP',sans-serif;font-feature-settings:'palt';color:#0B1530;background:#F3F5FF}
.s{position:absolute;inset:0;display:flex;flex-direction:column}
.top{display:flex;align-items:center;justify-content:space-between}
.logo{font-family:'Outfit',sans-serif;font-weight:800;letter-spacing:-.02em}.logo span{color:#3D5AFE}
.pg{font-family:'Outfit',sans-serif;font-weight:700;opacity:.5}
.mid{flex:1;display:flex;flex-direction:column;justify-content:center}
.kyu{display:inline-block;align-self:flex-start;border:4px solid #D92D20;border-radius:10px;color:#D92D20;font-weight:900;line-height:1.5}
.k{font-weight:900;color:#3D5AFE}
h1{font-weight:900;line-height:1.22;letter-spacing:-.02em}
h1 em{font-style:normal;color:#3D5AFE}
.sub{font-weight:700;color:#3A4563;line-height:1.65}
.co{font-weight:700;color:#4A5573}
.pay{display:flex;align-items:baseline;flex-wrap:wrap;column-gap:10px;font-weight:900}
.pay b{font-family:'Outfit',sans-serif;line-height:1;letter-spacing:-.03em;color:#3D5AFE}
.pay .u{color:#4A5573}
.rows{border-top:3px solid #DCE1EE}
.rows div{display:flex;border-bottom:3px solid #DCE1EE;font-weight:700;line-height:1.5}
.rows span{flex:none;color:#6B7590}
.steps div{display:flex;align-items:baseline;border-bottom:3px solid #DCE1EE}
.steps div:first-child{border-top:3px solid #DCE1EE}
.steps b{flex:none;font-family:'Outfit',sans-serif;font-weight:800;color:#3D5AFE}
.steps p{font-weight:900;line-height:1.45}
.steps small{display:block;font-weight:700;color:#6B7590}
.foot{display:flex;align-items:flex-end;justify-content:space-between;font-weight:900;color:#6B7590}
.cta{align-self:flex-start;border-radius:999px;background:#3D5AFE;color:#fff;display:flex;align-items:center;font-weight:900}
.url{font-family:'Outfit',sans-serif;font-weight:700;color:#3D5AFE}
`;
const page = (w, h, extra, body) => `<!doctype html><html lang="ja"><head><meta charset="utf-8">
<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+JP:wght@500;700;900&family=Outfit:wght@700;800&display=swap" rel="stylesheet">
<style>${CSS}body{width:${w}px;height:${h}px}${extra}</style></head><body>${body}</body></html>`;

// ---------- Instagram フィード（1080×1350） ----------
const IG = `
.s{padding:80px 84px}
.logo{font-size:56px}.pg{font-size:30px}
.kyu{font-size:34px;padding:0 18px}
.k{font-size:36px}
.foot{height:100px;font-size:28px}
`;
const ig = (i, n, body, foot = '完全在宅の仕事だけを集めたサイト') => page(1080, 1350, IG,
  `<div class="s"><div class="top"><div class="logo">za<span>i</span>to</div><div class="pg">${i} / ${n}</div></div>${body}
<div class="foot"><span>${foot}</span><span>${i < n ? 'スワイプ →' : ''}</span></div></div>`);
const N = 4;

const ig1 = ig(1, N, `<div class="mid">
<div class="kyu">急募</div>
${V.ig}
<p class="sub" style="margin-top:48px;font-size:42px">${V.igSub}</p>
</div>`);

const ig2 = ig(2, N, `<div class="mid">
<div class="k">録画面接で応募できる求人</div>
<h1 style="margin-top:20px;font-size:74px">完全在宅の<br>法人向け電話アポ取り</h1>
<p class="co" style="margin-top:20px;font-size:34px">Sales Link Japan</p>
<div class="pay" style="margin-top:44px;font-size:40px"><span class="u">時給</span><b style="font-size:124px">1,450</b><span>円</span></div>
<div class="pay" style="margin-top:14px;font-size:40px"><span>＋ アポ1件ごとに</span><b style="font-size:84px">2,000</b><span>円</span></div>
<div class="rows" style="margin-top:44px;font-size:32px">
<div style="padding:22px 0"><span style="width:150px">働き方</span>週2日・1日5時間から、完全在宅</div>
<div style="padding:22px 0"><span style="width:150px">対象</span>学生歓迎・営業未経験OK</div>
<div style="padding:22px 0"><span style="width:150px">身につく</span>営業歴8年の代表のもとで、営業のスキル</div>
</div></div>`, 'zaito-work.com/remote/d523/');

const ig3 = ig(3, N, `<div class="mid">
<div class="k">${V.flowK}</div>
<h1 style="margin-top:24px;font-size:96px">${V.flowH}</h1>
<div class="steps" style="margin-top:64px">
<div style="gap:36px;padding:34px 0"><b style="font-size:72px;width:56px">1</b><p style="font-size:44px">応募フォームを送る</p></div>
<div style="gap:36px;padding:34px 0"><b style="font-size:72px;width:56px">2</b><p style="font-size:44px">そのまま録画面接に答える<small style="margin-top:8px;font-size:30px">質問は5問。答える前に練習もできます</small></p></div>
<div style="gap:36px;padding:34px 0"><b style="font-size:72px;width:56px">3</b><p style="font-size:44px">結果は3営業日以内に届く</p></div>
</div>
<p class="sub" style="margin-top:48px;font-size:36px">面接の日程調整も、移動も、待ち時間もありません。</p>
</div>`);

const ig4 = ig(4, N, `<div class="mid">
<div class="kyu">急募</div>
<h1 style="margin-top:36px;font-size:92px">すぐにでも<br>人を採用したい<br>求人です</h1>
<p class="sub" style="margin-top:40px;font-size:38px">今のバイトにプラスして。<br>部活やサークルで忙しい人にも。</p>
<div class="cta" style="margin-top:60px;height:128px;padding:0 54px;font-size:46px">プロフィールのリンクから</div>
<div class="url" style="margin-top:28px;font-size:40px">zaito-work.com/remote/d523/</div>
</div>`);

// ---------- ストーリーズ（1080×1920）。下のほうはリンクスタンプを置くために空けておく ----------
const story = page(1080, 1920, `
.s{padding:150px 84px 0}
.logo{font-size:60px}
.kyu{font-size:38px;padding:0 20px}
.k{font-size:38px}
`, `<div class="s"><div class="top"><div class="logo">za<span>i</span>to</div></div>
<div style="margin-top:150px">
<div class="kyu">急募</div>
${V.story}
<p class="sub" style="margin-top:40px;font-size:42px">${V.storySub}</p>
</div>
<div style="margin-top:110px">
<div class="k">完全在宅の法人向け電話アポ取り</div>
<div class="pay" style="margin-top:28px;font-size:42px"><span class="u">時給</span><b style="font-size:120px">1,450</b><span>円</span><span style="margin-left:10px">＋ アポ1件</span><b style="font-size:72px">2,000</b><span>円</span></div>
<div class="rows" style="margin-top:44px;font-size:36px">
<div style="padding:22px 0"><span style="width:150px">働き方</span>週2日・1日5時間から</div>
<div style="padding:22px 0"><span style="width:150px">対象</span>学生歓迎・営業未経験OK</div>
</div></div>
<p class="sub" style="margin-top:auto;margin-bottom:330px;font-size:36px;color:#6B7590">↓ リンクから応募</p>
</div>`);

// ---------- X（1600×900） ----------
const x = page(1600, 900, `
.s{padding:72px 88px;flex-direction:row;gap:88px}
.l{flex:1.05;display:flex;flex-direction:column}
.r{flex:1;display:flex;flex-direction:column;justify-content:center;padding-left:88px;border-left:3px solid #DCE1EE}
.logo{font-size:52px}
.kyu{font-size:34px;padding:0 16px}
.k{font-size:32px}
`, `<div class="s">
<div class="l"><div class="logo">za<span>i</span>to</div>
<div class="mid"><div class="kyu">急募</div>
${V.x}
<p class="sub" style="margin-top:34px;font-size:34px">${V.xSub}</p></div></div>
<div class="r">
<div class="k">完全在宅の法人向け電話アポ取り</div>
<p class="co" style="margin-top:10px;font-size:28px">Sales Link Japan</p>
<div class="pay" style="margin-top:40px;font-size:36px"><span class="u">時給</span><b style="font-size:112px">1,450</b><span>円</span></div>
<div class="pay" style="margin-top:10px;font-size:34px"><span>＋ アポ1件ごとに</span><b style="font-size:68px">2,000</b><span>円</span></div>
<div class="rows" style="margin-top:44px;font-size:30px">
<div style="padding:18px 0"><span style="width:130px">働き方</span>週2日・1日5時間から</div>
<div style="padding:18px 0"><span style="width:130px">対象</span>学生歓迎・営業未経験OK</div>
</div></div></div>`);

(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ deviceScaleFactor: 1 });
  // Google Fonts はブラウザから直接取れないことがあるので、curl で取ってきて渡す。
  await p.route(/fonts\.(googleapis|gstatic)\.com/, async r => {
    const u = r.request().url();
    const body = cp.execFileSync('curl', ['-sS', '-A', r.request().headers()['user-agent'], u]);
    await r.fulfill({ status: 200, body, headers: { 'content-type': u.includes('googleapis') ? 'text/css' : 'font/woff2', 'access-control-allow-origin': '*' } });
  });
  const shot = async (html, w, h, file) => {
    // 12/03 運営者「画像から急募を消して」。急募の札は画像に入れない（本文の【急募】はそのまま）。
    html = html.replace('<div class="kyu">急募</div>', '');
    await p.setViewportSize({ width: w, height: h });
    await p.setContent(html, { waitUntil: 'networkidle' });
    await p.evaluate(() => document.fonts.ready);
    await p.screenshot({ path: path.join(OUT, file) });
    console.log('wrote', file);
  };
  await shot(ig1, 1080, 1350, 'ig_01.png');
  await shot(ig2, 1080, 1350, 'ig_02.png');
  await shot(ig3, 1080, 1350, 'ig_03.png');
  await shot(ig4, 1080, 1350, 'ig_04.png');
  await shot(story, 1080, 1920, 'story.png');
  await shot(x, 1600, 900, 'x.png');
  await b.close();
})();
