// 営業で企業に見せる「実際の画面」と、求人ページの「応募の流れ」の画面を、試験環境で見本の求人と応募を作って撮る（Sales Link Japan 向け）。
// flow.js と同じ道具を使う。撮った画面には試験環境の赤いボタンを出さない。データは workflow の最後で消す。
// 使い方: BASE=https://staging.zaito-work.com HELPER="ssh ... wp --path=... eval-file -" node tests/staging/flow.js
// HELPER は、標準入力の PHP をそのサイトの WordPress の中で動かすコマンド（合鍵・管理者のログイン・本人確認のリンクを作るのに使う）。
// 結果は1行ずつ「OK / NG 段階: 内容」で出す。画面は SHOTS のフォルダに保存する。
const { chromium } = require('playwright');
const { execSync } = require('child_process');
const fs = require('fs');

const BASE = (process.env.BASE || 'http://localhost:8088').replace(/\/$/, '');
const SHOTS = process.env.SHOTS || 'shots';
const VIDEO = process.env.VIDEO === '1';
const RUN = process.env.RUN_ID || String(Date.now()).slice(-8);
const TAG = 's' + RUN;
// SAMPLE=generic のときは、求人ページの「応募の流れ」に載せる画面を、見本の会社（株式会社見本）で撮る。
const GENERIC = process.env.SAMPLE === 'generic';
const CO_NAME = GENERIC ? '株式会社見本' : 'Sales Link Japan';
const P = GENERIC ? 'flow' : 'slj';
const results = [];
fs.mkdirSync(SHOTS, { recursive: true });

function php(code) {
  return execSync(process.env.HELPER, { input: '<?php ' + code, encoding: 'utf8' }).trim();
}
function ok(step, msg) { results.push(['OK', step, msg]); console.log(`OK  ${step}: ${msg}`); }
function ng(step, msg) { results.push(['NG', step, msg]); console.log(`NG  ${step}: ${msg}`); }
// 画面の写真。全体を撮るときは、画面に固定された帯（ヘッダーや応募ボタン）が重ならないよう一時的に隠し、撮ったら元に戻す。
// 登録の窓など、固定された窓が開いているときは full=false で見えている範囲だけ撮る。
async function shot(page, name, full = true) {
  await page.evaluate(() => document.querySelectorAll('a[href*="zaito_stg_panel"]').forEach(e => e.remove())).catch(() => {});
  if (full) await page.evaluate(() => document.querySelectorAll('*').forEach(e => { if (getComputedStyle(e).position === 'fixed') { e.dataset.e2eHide = e.style.display; e.style.display = 'none'; } })).catch(() => {});
  await page.screenshot({ path: `${SHOTS}/${TAG}_${name}.png`, fullPage: full }).catch(() => {});
  if (full) await page.evaluate(() => document.querySelectorAll('[data-e2e-hide]').forEach(e => { e.style.display = e.dataset.e2eHide; delete e.dataset.e2eHide; })).catch(() => {});
}
async function go(page, path) {
  await page.goto(path.startsWith('http') ? path : BASE + path, { waitUntil: 'domcontentloaded', timeout: 60000 });
  await page.waitForTimeout(800);
}
async function submit(page, form, btnText) {
  const btn = btnText ? form.locator('button, input[type=submit]', { hasText: btnText }).first() : form.locator('button[type=submit], input[type=submit], button:not([type])').last();
  await Promise.all([page.waitForLoadState('domcontentloaded'), btn.click()]);
  await page.waitForTimeout(1200);
}
async function errorsOn(page) {
  return (await page.locator('.form-errors, .errors, .notice-error, .err, [role=alert]').allInnerTexts().catch(() => [])).join(' / ').trim();
}


if (/^https?:\/\/(www\.)?zaito-work\.com/.test(BASE)) { console.log('本番には使わない（試験環境だけ）'); process.exit(2); }

(async () => {
  php(`if ( ! defined( 'ZAITO_STAGING' ) ) { exit; } global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%zaito\\_lp\\_rl\\_%'" );`);
  const host = new URL(BASE).hostname;
  const secure = BASE.startsWith('https');
  const camArgs = process.env.CAM ? ['--use-file-for-fake-video-capture=' + process.env.CAM] : [];
  const browser = await chromium.launch({ args: ['--use-fake-ui-for-media-stream', '--use-fake-device-for-media-stream', ...camArgs] });
  const ctxOpts = { viewport: { width: 1280, height: 900 }, locale: 'ja-JP', permissions: ['camera', 'microphone'], deviceScaleFactor: 2 };
  const gate = process.env.STG_KEY ? [{ name: 'zaito_stg', value: process.env.STG_KEY, domain: host, path: '/', secure, httpOnly: true }] : [];
  const cookieCode = (uidExpr) => `
    $u = get_userdata( ${uidExpr} );
    $exp = time() + HOUR_IN_SECONDS;
    $s = ${secure ? 'true' : 'false'};
    echo wp_json_encode( array(
      'auth_name' => $s ? SECURE_AUTH_COOKIE : AUTH_COOKIE,
      'auth' => wp_generate_auth_cookie( $u->ID, $exp, $s ? 'secure_auth' : 'auth' ),
      'li_name' => LOGGED_IN_COOKIE,
      'li' => wp_generate_auth_cookie( $u->ID, $exp, 'logged_in' ),
      'uid' => $u->ID ) );`;
  const cookiesFor = (c) => (process.env.GITHUB_ACTIONS && console.log('::add-mask::' + c.auth + '\n::add-mask::' + c.li), [
    { name: c.auth_name, value: c.auth, domain: host, path: '/wp-admin', secure, httpOnly: true },
    { name: c.auth_name, value: c.auth, domain: host, path: '/wp-content/plugins', secure, httpOnly: true },
    { name: c.li_name, value: c.li, domain: host, path: '/', secure, httpOnly: true }]);
  const adminInfo = JSON.parse(php(cookieCode(`get_users( array( 'role' => 'administrator', 'number' => 1, 'orderby' => 'ID' ) )[0]->ID`)));
  const admin = await browser.newContext(ctxOpts);
  await admin.addCookies([...gate, ...cookiesFor(adminInfo)]);
  const ap = await admin.newPage();
  async function adminTab(tab) {
    await go(ap, `/wp-admin/admin.php?page=zaito-direct&tab=${tab}`);
    if (!/アクセスが拒否/.test(await ap.title())) return;
    const html = php(`$_COOKIE[ LOGGED_IN_COOKIE ] = ${JSON.stringify(adminInfo.li)}; wp_set_current_user( ${adminInfo.uid} ); require_once ABSPATH . 'wp-admin/includes/template.php'; ob_start(); zaito_direct_admin_tab_${tab}(); echo ob_get_clean();`);
    await go(ap, '/');
    await ap.setContent('<!doctype html><meta charset="utf-8"><body>' + html + '</body>');
  }
  const company = await browser.newContext(ctxOpts); await company.addCookies(gate);
  const cp = await company.newPage();
  const student = await browser.newContext({ ...ctxOpts, viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
  await student.addCookies(gate);
  const sp = await student.newPage();
  const visitor = await browser.newContext(ctxOpts); await visitor.addCookies(gate);
  const vp = await visitor.newPage();

  const coEmail = `sample-co-${TAG}@example.invalid`;
  const coPass = 'Smp-' + Math.random().toString(36).slice(2) + '-Pw9';
  const stEmail = `sample-st-${TAG}@example.invalid`;
  const jobTitle = GENERIC ? '【見本】在宅のお問い合わせ対応（週2日から）' : '完全在宅の法人向け電話アポ取り（週2〜3日・未経験OK）';
  let jobId = 0, appId = 0;
  try {
    await go(cp, '/company-register/');
    const f = cp.locator('form[action*="admin-post.php"]').first();
    await f.locator('[name=company_name]').fill(CO_NAME);
    await f.locator('[name=company_url]').fill(GENERIC ? 'https://example.com/' : 'https://saleslinkjapan.com/');
    await f.locator('[name=contact_person]').fill('ご担当者');
    await f.locator('[name=phone]').fill('03-0000-0000');
    await f.locator('[name=email]').fill(coEmail);
    await f.locator('[name=password]').fill(coPass);
    await f.locator('[name=agree_terms]').check();
    await submit(cp, f);
    const coId = Number(php(`$u = get_user_by( 'email', '${coEmail}' ); echo $u ? $u->ID : 0;`));
    if (!coId) throw new Error('企業の登録ができなかった ' + await errorsOn(cp));
    await adminTab('companies');
    await submit(ap, ap.locator(`form:has(input[name=user_id][value="${coId}"]):has(input[name=to][value=approved])`).first());
    await company.clearCookies(); await company.addCookies(gate);
    await company.addCookies(cookiesFor(JSON.parse(php(cookieCode(coId)))));
    await go(cp, '/company-jobs/?new=1');
    const jf = cp.locator('form:has([name=title])').first();
    await jf.locator('[name=title]').fill(jobTitle);
    await jf.locator('[name=summary]').fill(GENERIC ? 'メールやチャットで届くお問い合わせに、マニュアルを見ながら返信するお仕事です。完全在宅で、週2日・1日3時間から。' : 'メールやフォームで案内済みの法人企業に、フォローの電話をかけて商談のアポイントを取るお仕事です。リストとトークスクリプトは用意されています。完全在宅で、平日の週2〜3日・1日5時間ほど。営業未経験の大学生も歓迎です。');
    await jf.locator('[name=content]').fill(GENERIC ? '見本の求人です。\n\n■仕事内容\nメールやチャットで届くお問い合わせへの返信\n\n■働き方\n完全在宅、週2日・1日3時間から' : '法人向けの営業支援を行うSales Link Japanで、電話のフォローを担当するお仕事です（2名募集）。\n\n■仕事内容\n・法人企業への電話でのアポイント取り（メールやフォームで案内済みの企業へのフォローの電話です。リストとトークスクリプトは用意されています）\n・通話結果の記録（エクセル・スプレッドシート）\n・アポイントが取れたら、予約リンクへのご案内まで\n・その日の結果を、日報メールで簡単に報告\n※商談や営業訪問は代表が担当します。飛び込み営業はありません。\n\n■報酬\n時給1,450円に加えて、有効なアポイント1件ごとに2,000円のボーナスがあります（実際に商談が開かれ、認定された時点で支払い）。四半期の目標を達成すると、10,000円のボーナスもあります（支給日に在籍している方が対象）。\n\n■働き方\n・完全在宅で、平日の週2〜3日・1日5時間ほど（担当により異なります）\n・通話はクラウド電話（Zoom）を使います。自分の電話番号を使うことはありません。\n・業務委託契約（試用期間3か月）\n\n■こんな方に\n・営業は未経験でも、意欲のある方。大学生も歓迎です（営業歴8年の代表のもとで、営業のスキルを身につけられます）\n・丁寧な言葉づかいができる方\n・基本的なPC入力ができる方\n・自宅など、静かな環境で通話ができる方\n\n■選考\nオンラインで30分ほどの面談があります。');
    await jf.locator('label', { hasText: GENERIC ? 'カスタマーサポート' : 'テレアポ・営業' }).first().click();
    await jf.locator('label', { hasText: '業務委託' }).first().click();
    await jf.locator('[name=pay_type]').selectOption({ label: '時給' }).catch(() => {});
    await jf.locator('[name=pay_min]').fill('1450');
    await jf.locator('[name=hours]').fill(GENERIC ? '週2日・1日3時間から' : '平日の週2〜3日・1日5時間ほど');
    await jf.locator('[name=target]').fill(GENERIC ? '大学生歓迎・未経験OK' : '大学生歓迎・営業未経験OK');
    await jf.locator('label', { hasText: '学生OK' }).first().click();
    await jf.locator('label', { hasText: '未経験OK' }).first().click();
    if (!GENERIC) await jf.locator('[name=question]').fill('週に何日くらい働けそうですか？');
    await jf.locator('[name=auto_reply]').fill(`ご応募ありがとうございます。${CO_NAME}です。内容を確認して、こちらからご連絡します。`);
    const vq = jf.locator('[name^=video_q], [name="video_questions[]"]');
    const qs = GENERIC ? ['自己紹介をお願いします（氏名・学校名・学年など）。', '週に何日、1日に何時間ほど働けるか教えてください（例：週3日・1日5時間）。', 'この仕事に応募した理由を教えてください。'] : ['自己紹介をしてください。', 'これまでに、人と話す仕事やアルバイトをした経験があれば教えてください。', 'この仕事で身につけたいことを教えてください。'];
    for (let k = 0; k < Math.min(await vq.count(), qs.length); k++) await vq.nth(k).fill(qs[k]);
    await jf.locator('[name=confirm_remote]').check({ force: true });
    await jf.locator('[name=confirm_fee]').check({ force: true });
    const btns = await jf.locator('button, input[type=submit]').allInnerTexts();
    await submit(cp, jf, btns.find(t => /審査/.test(t)) || btns[btns.length - 1]);
    jobId = Number(php(`$p = get_posts( array( 'post_type' => 'job_listing', 'post_status' => 'any', 'title' => ${JSON.stringify(jobTitle)}, 'author' => ${coId}, 'fields' => 'ids', 'posts_per_page' => 1 ) ); echo $p ? $p[0] : 0;`));
    if (!jobId) throw new Error('求人ができなかった ' + await errorsOn(cp));
    await adminTab('jobs');
    await Promise.all([ap.waitForLoadState('domcontentloaded'), ap.locator(`form:has(input[name=job_id][value="${jobId}"])`).first().locator('button[value=approve]').click()]);
    await ap.waitForTimeout(1200);
    ok('求人', `見本の求人を公開した（${jobId}）`);
    const slug = 'd' + jobId;

    // 1. 求人のページ（PC と スマホ）
    await go(vp, `/remote/${slug}/`);
    await shot(vp, P + '_1_job_pc');
    await go(sp, `/remote/${slug}/`);
    await shot(sp, P + '_1_job_sp');

    // 2. 学生の登録と応募
    await sp.locator('a,button', { hasText: 'この求人に応募する' }).filter({ visible: true }).first().click();
    await sp.waitForTimeout(800);
    const rf = sp.locator('#zsignup');
    await rf.locator('[name=name_last]').fill('佐藤');
    await rf.locator('[name=name_first]').fill('美咲');
    await rf.locator('[name=school]').fill('〇〇大学');
    await rf.locator('[name=email]').fill(stEmail);
    await shot(sp, P + '_2_signup', false);
    await rf.locator('button').filter({ hasText: '登録して' }).click();
    // 直接掲載の求人は、登録したらそのまま応募フォームへ進む。
    await Promise.race([sp.waitForURL(/\/apply\//, { timeout: 20000 }), sp.locator('#zprofile').waitFor({ state: 'visible', timeout: 20000 })]);
    for (let k = 0; k < 8; k++) {
      if (/\/apply\//.test(sp.url())) break;
      const save = sp.locator('#zprofile button', { hasText: '保存して応募ページへ進む' });
      if (await save.isVisible()) { await Promise.all([sp.waitForLoadState('domcontentloaded'), save.click()]); await sp.waitForTimeout(1500); break; }
      const opt = sp.locator('#zprofile label:visible').first();
      if (await opt.count()) await opt.click({ timeout: 3000 }).catch(() => {});
      await sp.locator('#zprofile button', { hasText: '次へ' }).filter({ visible: true }).first().click({ timeout: 10000 });
      await sp.waitForTimeout(600);
    }
    const stId = Number(php(`$p = get_posts( array( 'post_type' => 'zaito_interest', 'post_status' => 'any', 'fields' => 'ids', 'posts_per_page' => 1, 'meta_query' => array( array( 'key' => 'email', 'value' => '${stEmail}' ) ) ) ); echo $p ? $p[0] : 0;`));
    await go(sp, php(`echo zaito_my_login_url( ${stId} );`));
    await go(sp, `/remote/${slug}/apply/`);
    const pf = sp.locator('form:has([name=message])').first();
    await pf.locator('[name=name_last]').fill('佐藤');
    await pf.locator('[name=name_first]').fill('美咲');
    await pf.locator('[name=kana_last]').fill('さとう');
    await pf.locator('[name=kana_first]').fill('みさき');
    await pf.locator('label').filter({ hasText: /^\s*大学生\s*$/ }).first().click();
    await pf.locator('label').filter({ hasText: /^\s*2年\s*$/ }).first().click().catch(() => {});
    await pf.locator('[name=school]').fill('〇〇大学');
    await pf.locator('[name=birth_y]').selectOption('2006');
    await pf.locator('[name=birth_m]').selectOption('6');
    await pf.locator('[name=birth_d]').selectOption('12');
    await pf.locator('[name=pref]').selectOption('福岡県');
    await pf.locator('[name=tel1]').click();
    await sp.keyboard.type('09000000000');
    await pf.locator('[name=message]').fill(GENERIC ? 'はじめまして。授業のない日に、家で続けられる仕事を探して応募しました。どうぞよろしくお願いいたします。' : 'はじめまして。人と話すことが好きで、在宅で営業の経験を積みたいと思い応募しました。どうぞよろしくお願いいたします。');
    if (await pf.locator('[name=answer]').count()) await pf.locator('[name=answer]').fill('週3日ほど働けます。');
    await shot(sp, P + '_2_apply_sp');
    await sp.evaluate(() => window.scrollTo(0, 0));
    await shot(sp, P + '_3_apply_top', false);
    await submit(sp, pf);
    appId = Number(php(`$p = get_posts( array( 'post_type' => 'zaito_application', 'post_status' => 'any', 'fields' => 'ids', 'posts_per_page' => 1, 'meta_query' => array( array( 'key' => 'job_id', 'value' => ${jobId} ), array( 'key' => 'interest_id', 'value' => ${stId} ) ) ) ); echo $p ? $p[0] : 0;`));
    if (!appId) throw new Error('応募ができなかった ' + await errorsOn(sp));
    ok('応募', `見本の応募（${appId}）`);

    // 3. 録画面接（学生の画面）
    if (/interview/.test(sp.url())) {
      await sp.locator('#agree').check();
      await sp.locator('#startBtn').click();
      await sp.locator('#toFirst').waitFor({ state: 'visible', timeout: 20000 });
      await sp.locator('#blurBg').check().catch(() => {});
      await sp.waitForTimeout(4000);
      await shot(sp, P + '_4_camera_check', false);
      await sp.locator('#toFirst').click();
      for (let q = 0; q < 8; q++) {
        await Promise.race([sp.locator('#recNow').waitFor({ state: 'visible', timeout: 30000 }), sp.locator('#s-done').waitFor({ state: 'visible', timeout: 30000 })]).catch(() => {});
        if (await sp.locator('#s-done').isVisible()) break;
        if (q === 1) await shot(sp, P + '_4_question', false);
        await sp.locator('#recNow').click();
        await sp.waitForTimeout(2500);
        if (q === 1) await shot(sp, P + '_4_recording', false);
        await sp.waitForTimeout(1500);
        await sp.locator('#stopRec').click();
        await sp.locator('#nextQ').waitFor({ state: 'visible', timeout: 20000 });
        await sp.locator('#nextQ').click();
        await sp.waitForTimeout(1500);
      }
      await sp.locator('#s-done').waitFor({ state: 'visible', timeout: 60000 }).catch(() => {});
      await shot(sp, P + '_4_done', false);
      ok('録画面接', php(`echo get_post_meta( ${appId}, 'video_status', true );`));
    } else ng('録画面接', '録画の画面に進まなかった ' + sp.url());

    // 4. 企業の画面（応募者の一覧・メッセージと動画の回答）
    await go(cp, '/company-applicants/');
    await shot(cp, P + '_6_applicants');
    await go(cp, `/chat/?c=${appId}`);
    await cp.locator('#ztext').fill('佐藤さん、ご応募ありがとうございます。動画の回答も拝見しました。一度オンラインでお話しできればと思いますが、今週でご都合のよい日時はありますか？');
    await cp.locator('button[aria-label="送信"]').click();
    await cp.waitForTimeout(2500);
    await go(cp, `/chat/?c=${appId}`);
    await shot(cp, P + '_6_company_chat');
    // 5. 学生の画面（メッセージ）
    await go(sp, `/chat/?c=${appId}`);
    await sp.locator('#ztext').fill('ご連絡ありがとうございます。木曜日の15時以降でしたら、いつでも大丈夫です。').catch(() => {});
    await sp.locator('button[aria-label="送信"]').click().catch(() => {});
    await sp.waitForTimeout(2500);
    await go(sp, `/chat/?c=${appId}`);
    await shot(sp, P + '_5_student_chat', false);
    await go(cp, `/chat/?c=${appId}`);
    await shot(cp, P + '_6_company_chat_2');
    fs.writeFileSync(`${SHOTS}/${TAG}_state.json`, JSON.stringify({ coEmail, coId, jobId, stEmail }));
  } catch (e) {
    ng('中断', e.message.split('\n')[0]);
    for (const [n, p] of [['company', cp], ['admin', ap], ['student', sp]]) await shot(p, 'zz_error_' + n);
  }
  await browser.close();
  const bad = results.filter(r => r[0] === 'NG').length;
  console.log(`\n結果: OK ${results.length - bad} / NG ${bad}`);
  process.exit(bad ? 1 : 0);
})();
