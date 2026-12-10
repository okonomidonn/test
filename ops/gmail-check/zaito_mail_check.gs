/**
 * zaito：毎朝のメール確認（Google Apps Script・Gmailの中で動く。Claudeのクレジットは使わない）
 *
 * 毎朝1回、運営者のGmailから次のメールを探し、まとめた1通を運営者のGmailに送る。
 *   1. 営業先などからの返事（info@zaito-work.com 宛て。自動返信・宣伝は除く）
 *   2. 直接掲載の求人への応募・内定・企業の登録などの知らせ（件名に「zaito運営」）
 *   3. バリューコマースからの提携の結果（承認・否認など）
 * 見たメールには「zaito/確認済み」のラベルを付け、次の日には出さない。
 * 人の返事には「zaito/返事」、自動返信には「zaito/自動返信」のラベルも付ける（Gmailの左の一覧から見られる）。
 * 新しいものが何もない日は、メールを送らない。
 *
 * 使い方は ops/gmail-check/README.md。
 * 変えてよい設定は、すぐ下の CONFIG だけ。
 */

var CONFIG = {
  // 何日前までのメールを見るか（毎朝動かすので 2 で十分。確認済みのものは出さない）。
  days: 2,
  // zaito の受付アドレス。
  infoAddress: 'info@zaito-work.com',
  // まとめのメールの件名。
  subject: '【zaito】今朝のメール確認',
  // 自分で送った控えや、zaito 自身の通知は見ない。
  ignoreSubjects: ['試験環境', '募集終了チェック'],
  ignoreSenders: ['info@zaito-work.com', 'github.com', 'vercel.com', 'mail.kyujinbox.com', 'google.com'],
  // 自動返信・宣伝とみなす言葉（件名か本文の最初の600字に入っていたら「自動返信」）。
  autoWords: [
    '自動返信', '自動送信', '自動配信', 'システムからの', 'このメールは送信専用',
    'お問い合わせありがとうございます', 'お問合せいただきありがとうございます', 'お問い合わせいただきありがとうございます',
    'お問い合わせを受け付けました', 'お問い合わせ受付', '受付のお知らせ', '受け付けいたしました',
    '営業日以内に', '担当者よりご連絡', '担当者より改めて', 'Thank you for contacting', 'auto-reply', 'Auto-Reply'
  ],
  // 送り主のアドレスにこの文字が入っていたら自動返信とみなす。
  autoSenders: ['noreply', 'no-reply', 'no_reply', 'donotreply', 'mailer-daemon', 'postmaster'],
  // 宣伝メール（配信停止のリンク付きの一斉配信）とみなす言葉。返事として数えない。
  promoWords: ['配信停止', 'メールマガジン', 'unsubscribe', 'Unsubscribe'],
  labels: {
    done: 'zaito/確認済み',
    reply: 'zaito/返事',
    auto: 'zaito/自動返信'
  }
};

/** 毎朝動かす本体。 */
function dailyCheck() {
  var since = CONFIG.days + 'd';
  var done = getLabel_(CONFIG.labels.done);
  var replyLabel = getLabel_(CONFIG.labels.reply);
  var autoLabel = getLabel_(CONFIG.labels.auto);

  var replies = [];
  var autos = [];

  // 1. info@ 宛ての返事
  var q1 = 'in:anywhere newer_than:' + since + ' to:' + CONFIG.infoAddress +
    ' -label:' + labelQuery_(CONFIG.labels.done) + ' -in:sent -in:drafts';
  GmailApp.search(q1, 0, 100).forEach(function (thread) {
    var m = lastIncoming_(thread);
    if (!m || shouldIgnore_(m)) return;
    if (isAuto_(m)) {
      autos.push(describe_(m));
      thread.addLabel(autoLabel);
    } else {
      replies.push(describe_(m));
      thread.addLabel(replyLabel);
    }
    thread.addLabel(done);
  });

  // 2. 直接掲載の知らせ（応募・内定・働き始める日・審査依頼・企業の登録）
  var notices = [];
  var q2 = 'newer_than:' + since + ' subject:"zaito運営" ' +
    '(応募がありました OR 内定が出ました OR 働き始める日 OR 審査依頼 OR 企業の登録) ' +
    '-subject:試験環境 -label:' + labelQuery_(CONFIG.labels.done);
  GmailApp.search(q2, 0, 50).forEach(function (thread) {
    var m = thread.getMessages()[thread.getMessageCount() - 1];
    notices.push(describe_(m));
    thread.addLabel(done);
  });

  // 3. バリューコマース（アルバイトEXなどの提携の結果）
  var affiliates = [];
  var q3 = 'in:anywhere newer_than:' + since + ' from:valuecommerce.ne.jp ' +
    '(提携 OR 承認 OR 否認 OR 審査 OR お問い合わせ) -label:' + labelQuery_(CONFIG.labels.done);
  GmailApp.search(q3, 0, 50).forEach(function (thread) {
    var m = thread.getMessages()[thread.getMessageCount() - 1];
    var text = (m.getSubject() + ' ' + m.getPlainBody().slice(0, 800));
    if (/メンテナンス|キャンペーン|セミナー/.test(text) && !/承認|否認/.test(text)) {
      thread.addLabel(done);
      return; // 宣伝・メンテナンスのお知らせは数えない
    }
    affiliates.push(describe_(m));
    thread.addLabel(done);
  });

  if (!replies.length && !notices.length && !affiliates.length) {
    Logger.log('新しい返事・応募はありません（自動返信 ' + autos.length + '件）');
    return; // 何もない日は送らない
  }
  sendSummary_(replies, notices, affiliates, autos);
}

/** まとめのメールを、このスクリプトを動かしている人（運営者）のGmailに送る。 */
function sendSummary_(replies, notices, affiliates, autos) {
  var lines = [];
  if (notices.length) {
    lines.push('■ 応募・内定などの知らせ（' + notices.length + '件）');
    notices.forEach(function (d) { lines.push(formatItem_(d)); });
    lines.push('→ 管理画面で企業が返信しているかを確認：https://zaito-work.com/wp-admin/admin.php?page=zaito-direct&tab=apps');
    lines.push('');
  }
  if (replies.length) {
    lines.push('■ 人からの返事（' + replies.length + '件）');
    replies.forEach(function (d) { lines.push(formatItem_(d)); });
    lines.push('');
  }
  if (affiliates.length) {
    lines.push('■ バリューコマース（' + affiliates.length + '件）');
    affiliates.forEach(function (d) { lines.push(formatItem_(d)); });
    lines.push('');
  }
  lines.push('（自動返信・受付のお知らせ：' + autos.length + '件。Gmailのラベル「' + CONFIG.labels.auto + '」にまとめています）');
  lines.push('');
  lines.push('このメールは、Gmailの Apps Script「zaito 毎朝のメール確認」が自動で送っています。止めるときは、Apps Script の「トリガー」から削除してください。');

  var to = Session.getEffectiveUser().getEmail();
  var subject = CONFIG.subject + '：' +
    [notices.length ? '応募など' + notices.length + '件' : '', replies.length ? '返事' + replies.length + '件' : '', affiliates.length ? '提携' + affiliates.length + '件' : '']
      .filter(String).join('・');
  GmailApp.sendEmail(to, subject, lines.join('\n'));
}

/* ---------- 小さな関数 ---------- */

function getLabel_(name) {
  return GmailApp.getUserLabelByName(name) || GmailApp.createLabel(name);
}

/** 検索の label: に使う形（「/」と空白は「-」にする）。 */
function labelQuery_(name) {
  return name.replace(/[\/\s]/g, '-');
}

/** スレッドの中で、自分（info@）以外から届いた最後のメール。 */
function lastIncoming_(thread) {
  var msgs = thread.getMessages();
  for (var i = msgs.length - 1; i >= 0; i--) {
    var from = msgs[i].getFrom().toLowerCase();
    if (from.indexOf(CONFIG.infoAddress) === -1) return msgs[i];
  }
  return null;
}

function shouldIgnore_(m) {
  var subject = m.getSubject() || '';
  var from = m.getFrom().toLowerCase();
  if (CONFIG.ignoreSubjects.some(function (w) { return subject.indexOf(w) !== -1; })) return true;
  if (CONFIG.ignoreSenders.some(function (s) { return from.indexOf(s) !== -1; })) return true;
  return false;
}

function isAuto_(m) {
  // 一斉配信のメール（メルマガ・セミナー案内など）には、配信停止の印（List-Unsubscribe）が付いている。返事として数えない。
  if (m.getHeader('List-Unsubscribe')) return true;
  var from = m.getFrom().toLowerCase();
  if (CONFIG.autoSenders.some(function (s) { return from.indexOf(s) !== -1; })) return true;
  var text = (m.getSubject() || '') + '\n' + m.getPlainBody().slice(0, 600);
  if (CONFIG.autoWords.some(function (w) { return text.indexOf(w) !== -1; })) return true;
  // 配信停止のリンクが付いた一斉配信（宣伝）も、返事としては数えない。
  var tail = m.getPlainBody().slice(-1500);
  if (CONFIG.promoWords.some(function (w) { return tail.indexOf(w) !== -1; })) return true;
  return false;
}

function describe_(m) {
  return {
    date: Utilities.formatDate(m.getDate(), 'Asia/Tokyo', 'M/d HH:mm'),
    from: m.getFrom(),
    subject: m.getSubject(),
    snippet: m.getPlainBody().replace(/\s+/g, ' ').slice(0, 140),
    url: 'https://mail.google.com/mail/u/0/#all/' + m.getThread().getId()
  };
}

function formatItem_(d) {
  return '・' + d.date + '　' + d.from + '\n　件名：' + d.subject + '\n　' + d.snippet + '…\n　' + d.url;
}

/* ---------- 最初に1回だけ動かす ---------- */

/** 毎朝7時台（日本時間）に dailyCheck が動くように予約する。2回動かしても1つだけになる。 */
function setupTrigger() {
  ScriptApp.getProjectTriggers().forEach(function (t) {
    if (t.getHandlerFunction() === 'dailyCheck') ScriptApp.deleteTrigger(t);
  });
  ScriptApp.newTrigger('dailyCheck').timeBased().everyDays(1).atHour(7).inTimezone('Asia/Tokyo').create();
  Logger.log('毎朝7時台に dailyCheck が動くように予約しました');
}

/** 試しに動かす（メールを送らず、見つかったものをログに出すだけ。ラベルも付けない）。 */
function dryRun() {
  var since = CONFIG.days + 'd';
  var q1 = 'in:anywhere newer_than:' + since + ' to:' + CONFIG.infoAddress + ' -in:sent -in:drafts';
  GmailApp.search(q1, 0, 100).forEach(function (thread) {
    var m = lastIncoming_(thread);
    if (!m || shouldIgnore_(m)) return;
    Logger.log((isAuto_(m) ? '[自動返信] ' : '[返事] ') + m.getFrom() + '｜' + m.getSubject());
  });
}
