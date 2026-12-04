<?php
/**
 * マイページ（/mypage/）。中身（保存した求人・希望条件）は inc/mypage.php の admin-ajax から読み込む。
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
require_once __DIR__ . '/remote-parts.php';

zaito_remote_head( 'マイページ | zaito', '保存した求人と、新着メールの希望条件を確認・変更できます。', home_url( '/mypage/' ) );
$zaito_ajax = admin_url( 'admin-ajax.php' );
?>
<body>
<?php zaito_remote_header(); ?>
<main class="wrap doc">
  <a class="back" href="<?php echo esc_url( home_url( '/' ) ); ?>"><span class="ms" aria-hidden="true">arrow_back</span>求人一覧へ</a>
  <div class="my-done" id="zmy-done" role="status" hidden>
    <span class="ms" aria-hidden="true">check_circle</span>
    <div><b>登録が完了しました</b>
    <a class="btn btn-p" href="<?php echo esc_url( home_url( '/' ) ); ?>">求人を見る</a></div>
  </div>
  <h1>マイページ</h1>
  <p class="lead" id="zmy-who">読み込んでいます…</p>
  <div class="my-verify" id="zmy-verify" role="status" hidden>
    <p><b>メールアドレスの確認がまだです</b>確認メールのリンクを押してください。</p>
    <button type="button" class="btn btn-g" id="zmy-verify-send">確認メールを送り直す</button>
    <span class="my-ok" id="zmy-verify-sent" hidden>送りました。メールのリンクを押してください。</span>
  </div>

  <div class="my-verify" id="zmy-basic" role="status" hidden>
    <p><b>お名前と学校名を入力してください</b></p>
    <a class="btn btn-g" href="#zmy-pref-t">入力する</a>
  </div>

  <section class="my-login-sec" id="zmy-guest" hidden aria-labelledby="zmy-login-t">
    <link rel="stylesheet" href="<?php echo esc_url( zaito_lp_asset( 'u064.css' ) ); ?>">
    <div class="my-signin">
    <div class="u064" id="zmy-u064">
      <div class="u064-art" aria-hidden="true"><div class="u064-env"><span class="u064-clip"><span class="u064-back"></span><span class="u064-letter"><i></i><i></i><i></i></span></span><span class="u064-front"></span><span class="u064-flap"></span><span class="u064-badge"><svg viewBox="0 0 20 20"><path d="M5 10.5l3.5 3.5L15 7"/></svg></span></div></div>
      <form class="u064-pane u064-ask" id="zmy-login" novalidate>
        <h2 id="zmy-login-t">ログイン</h2>
        <p id="zmy-guest-text">登録したメールアドレスに、ログイン用のリンクを送ります。パスワードはいりません。</p>
        <label class="u064-box"><input type="email" id="zmy-email" required autocomplete="email" inputmode="email" placeholder="example@gmail.com" aria-label="登録したメールアドレス" aria-describedby="zmy-login-err"></label>
        <div class="hp" aria-hidden="true"><label>Webサイト<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
        <button class="u064-b" type="submit">ログインリンクを送る</button>
        <p class="u064-err" id="zmy-login-err" role="alert"></p>
      </form>
      <div class="u064-pane u064-done" id="zmy-sent" aria-hidden="true" aria-live="polite">
        <h3>メールを確認してください</h3>
        <p><b class="u064-to"></b> にログイン用のリンクを送りました。届かないときは迷惑メールのフォルダも見てください。</p>
        <a class="u064-b u064-mail" href="#" target="_blank" rel="noopener" tabindex="-1" hidden>メールを開く</a>
        <button class="u064-b ghost u064-re" type="button" tabindex="-1" aria-disabled="true"><svg class="u064-ring" viewBox="0 0 20 20" aria-hidden="true"><circle class="t" cx="10" cy="10" r="8"/><circle class="p" cx="10" cy="10" r="8" pathLength="100"/></svg><span>もう一度送る · 60秒</span></button>
        <button class="u064-link" type="button" tabindex="-1">別のメールアドレスで送る</button>
      </div>
    </div>
    <p class="my-or2"><span>または</span></p>
    <div class="my-social"><?php zaito_social_buttons( '/mypage/', 'ログイン' ); ?></div>
    </div>
    <p class="my-join2" id="zmy-join">はじめての方は、<a href="<?php echo esc_url( home_url( '/#signup' ) ); ?>">無料で登録する</a>（30秒）</p>
    <script src="<?php echo esc_url( zaito_lp_asset( 'u064.js' ) ); ?>"></script>
  </section>

  <section class="my-sec" id="zmy-apps-sec" hidden aria-labelledby="zmy-apps-t">
    <h2 id="zmy-apps-t">応募した求人</h2>
    <ul class="my-favs" id="zmy-apps"></ul>
  </section>

  <section class="my-sec" aria-labelledby="zmy-fav-t">
    <h2 id="zmy-fav-t">保存した求人</h2>
    <ul class="my-favs" id="zmy-favs"></ul>
    <p class="my-empty" id="zmy-empty" hidden>保存した求人はまだありません。<a href="<?php echo esc_url( home_url( '/' ) ); ?>">求人を探す</a></p>
  </section>



  <section class="my-sec" id="zmy-apply-sec" hidden aria-labelledby="zmy-apply-t">
    <h2 id="zmy-apply-t">応募に使う情報</h2>
    <p class="my-sub">ここで直した内容が、次に応募するときのフォームに入ります。すでに送った応募の内容は変わりません。</p>
    <form class="my-form" id="zmy-apply" novalidate>
      <div class="my-f"><span class="lb">氏名</span><div class="my-pair"><input type="text" name="name_last" maxlength="20" autocomplete="family-name" aria-label="姓" placeholder="姓"><input type="text" name="name_first" maxlength="20" autocomplete="given-name" aria-label="名" placeholder="名"></div></div>
      <div class="my-f"><span class="lb">ふりがな</span><div class="my-pair"><input type="text" name="kana_last" maxlength="30" aria-label="せい" placeholder="せい"><input type="text" name="kana_first" maxlength="30" aria-label="めい" placeholder="めい"></div></div>
      <div class="my-f"><span class="lb">生年月日</span><div class="my-ymd">
        <select name="birth_y" aria-label="生まれた年"><option value="">年</option><?php for ( $zaito_y = (int) current_time( 'Y' ) - 15; $zaito_y >= (int) current_time( 'Y' ) - 80; $zaito_y-- ) : ?><option value="<?php echo (int) $zaito_y; ?>"><?php echo (int) $zaito_y; ?>年</option><?php endfor; ?></select>
        <select name="birth_m" aria-label="生まれた月"><option value="">月</option><?php for ( $zaito_m = 1; $zaito_m <= 12; $zaito_m++ ) : ?><option value="<?php echo (int) $zaito_m; ?>"><?php echo (int) $zaito_m; ?>月</option><?php endfor; ?></select>
        <select name="birth_d" aria-label="生まれた日"><option value="">日</option><?php for ( $zaito_d = 1; $zaito_d <= 31; $zaito_d++ ) : ?><option value="<?php echo (int) $zaito_d; ?>"><?php echo (int) $zaito_d; ?>日</option><?php endfor; ?></select>
      </div></div>
      <div class="my-f"><label class="lb" for="zmy-pref">お住まいの都道府県</label><select id="zmy-pref" name="pref"><option value="">選んでください</option><?php foreach ( zaito_direct_prefectures() as $zaito_p ) : ?><option value="<?php echo esc_attr( $zaito_p ); ?>"><?php echo esc_html( $zaito_p ); ?></option><?php endforeach; ?></select></div>
      <div class="my-f"><label class="lb" for="zmy-tel">電話番号</label><input type="tel" id="zmy-tel" name="tel" maxlength="20" autocomplete="tel" inputmode="tel" placeholder="090-1234-5678"></div>
      <div class="my-acts">
        <button type="submit" class="btn btn-p btn-lg">保存する</button>
        <span class="my-ok" id="zmy-apply-saved" role="status" hidden>保存しました</span>
      </div>
      <p class="err" id="zmy-apply-err" role="alert"></p>
    </form>
  </section>

  <section class="my-sec" id="zmy-member" hidden aria-labelledby="zmy-pref-t">
    <h2 id="zmy-pref-t">新着メールの希望条件</h2>
    <form class="profile" id="zmy-prefs" style="margin-top:0;padding-top:0;border-top:0">
      <?php zaito_remote_profile_fields(); ?>
      <label class="my-mail"><input type="checkbox" name="mail" id="zmy-mail" value="on">新着求人のメールを受け取る</label>
      <div class="my-acts">
        <button type="submit" class="btn btn-p btn-lg">保存する</button>
        <span class="my-ok" id="zmy-saved" role="status" hidden>保存しました</span>
      </div>
      <p class="err" id="zmy-err" role="alert"></p>
    </form>
    <button type="button" class="my-out" id="zmy-logout">このブラウザでログアウト</button>
  </section>
</main>
<?php zaito_remote_footer(); ?>
<script>
(function () {
  var AJAX = <?php echo wp_json_encode( $zaito_ajax ); ?>;
  var F = window.zaitoFav;
  var who = document.getElementById('zmy-who');
  var favs = document.getElementById('zmy-favs');
  var empty = document.getElementById('zmy-empty');
  var guest = document.getElementById('zmy-guest');
  var member = document.getElementById('zmy-member');
  var prefs = document.getElementById('zmy-prefs');
  var stu = prefs.querySelector('.stu');
  var state = 'guest';

  function post(data) { return F.post(data); }

  function renderFavs(list) {
    favs.innerHTML = '';
    list.forEach(function (j) {
      var li = document.createElement('li');
      var a = document.createElement('a');
      a.className = 't';
      a.href = j.url;
      var b = document.createElement('b');
      b.textContent = j.title;
      var s = document.createElement('span');
      s.textContent = j.company + '・' + j.pay;
      a.appendChild(b);
      a.appendChild(s);
      if (j.closed) {
        var c = document.createElement('span');
        c.className = 'cl';
        c.textContent = '募集終了';
        a.appendChild(c);
      }
      var x = document.createElement('button');
      x.type = 'button';
      x.className = 'x';
      x.textContent = '外す';
      x.addEventListener('click', function () {
        F.save(F.load().filter(function (v) { return v !== j.slug; }));
        post({ action: 'zaito_fav', slug: j.slug, on: '', bid: F.bid() }).catch(function () {});
        li.remove();
        empty.hidden = favs.children.length > 0;
      });
      li.appendChild(a);
      li.appendChild(x);
      favs.appendChild(li);
    });
    empty.hidden = list.length > 0;
  }

  // 応募した求人（直接掲載の求人に、zaitoで応募したもの）。
  function renderApps(list) {
    var ul = document.getElementById('zmy-apps');
    ul.innerHTML = '';
    (list || []).forEach(function (j) {
      var li = document.createElement('li');
      var a = document.createElement('a');
      a.className = 't';
      a.href = j.url;
      var b = document.createElement('b');
      b.textContent = (j.unread ? '● ' : '') + j.title;
      var s = document.createElement('span');
      s.textContent = j.company + '・' + j.date + '応募・' + j.status + (j.unread ? '・新しいメッセージ' : '');
      a.appendChild(b);
      a.appendChild(s);
      li.appendChild(a);
      ul.appendChild(li);
    });
    document.getElementById('zmy-apps-sec').hidden = !(list && list.length);
  }

  function fillPrefs(p) {
    ['role', 'grade', 'days', 'min_pay'].forEach(function (k) {
      prefs.querySelectorAll('input[name="' + k + '"]').forEach(function (el) { el.checked = el.value === p[k]; });
    });
    prefs.querySelectorAll('input[name="interests[]"]').forEach(function (el) { el.checked = p.interests.indexOf(el.value) !== -1; });
    prefs.elements.school.value = p.school || '';
    // 以前の登録（メールアドレスだけ）で、名前か学校名がまだの人にお願いを出す。
    var isStu = !p.role || /生$/.test(p.role);
    document.getElementById('zmy-basic').hidden = !!(p.name && (p.school || !isStu || p.not_student));
    showStu();
  }
  function showStu() {
    var r = prefs.querySelector('input[name="role"]:checked');
    stu.hidden = !(r && /学生|高校生/.test(r.value));
  }
  prefs.addEventListener('change', showStu);

  // 本人確認が済んだブラウザで初めて開いたときだけ、このブラウザの保存を登録に移す。
  var local = F.load();
  var merged = false;
  try { merged = localStorage.getItem('zaito_favs_merged') === '1'; } catch (e) {}
  post({ action: 'zaito_my_data', local: local, merge: merged ? '' : '1' }).then(function (r) {
    var d = r && r.data;
    if (!r || !r.success || !d) throw new Error();
    state = d.state;
    renderFavs(d.favorites);
    if (d.state === 'member') {
      renderApps(d.apps);
      try { localStorage.setItem('zaito_favs_merged', '1'); } catch (e) {}
      F.save(d.favorites.map(function (j) { return j.slug; }));
      F.paint();
      who.textContent = d.email;
      if (/[?&]verified=1/.test(location.search)) {
        document.getElementById('zmy-done').hidden = false;
        if (typeof window.gtag === 'function') window.gtag('event', 'email_verified', {});
      }
      if (!d.verified) {
        document.getElementById('zmy-verify').hidden = false;
        // 確認メールの代わりに、開くと確認済みになるログインリンクを送る（同じアドレスへは60秒に1回まで）。
        document.getElementById('zmy-verify-send').addEventListener('click', function () {
          var btn = this;
          btn.disabled = true;
          post({ action: 'zaito_my_login', email: d.email }).then(function (r) {
            if (r && r.success) { document.getElementById('zmy-verify-sent').hidden = false; }
            else { btn.disabled = false; }
          }, function () { btn.disabled = false; });
        });
      }
      fillPrefs(d.prefs);
      fillApply(d.apply || {});
      document.getElementById('zmy-mail').checked = !d.unsubscribed;
      member.hidden = false;
      document.getElementById('zmy-apply-sec').hidden = false;
    } else {
      who.textContent = '';
      // 12/04 このブラウザで登録したことがある人（zaito_member の目印がある人）には「はじめての方」の案内を出さず、ログインだけを出す。
      if (d.registered) {
        document.getElementById('zmy-join').hidden = true;
        who.textContent = 'マイページを開くには、登録したメールアドレス' + (d.hint ? '（' + d.hint + '）' : '') + 'に届くリンクからログインしてください。';
      }
      if (/[?&]login=expired/.test(location.search)) {
        document.getElementById('zmy-guest-text').textContent = 'リンクの期限が切れているか、正しくありません。もう一度送ってください。';
      }
      // ログインしていないときの保存は、このブラウザだけのもの（ログインすると登録に移る）。
      document.getElementById('zmy-fav-t').textContent = 'このブラウザに保存した求人';
      if (!d.favorites.length) document.getElementById('zmy-fav-t').closest('section').hidden = true;
      guest.hidden = false;
    }
  }).catch(function () {
    who.textContent = '読み込めませんでした。時間をおいて、もう一度開いてください。';
  });

  // ログイン用リンクの送信（封筒の動きは lp/u064.js）。
  window.zaitoU064(document.getElementById('zmy-u064'), function (email) {
    return post({ action: 'zaito_my_login', email: email, website: document.querySelector('#zmy-login [name=website]').value }).then(function (r) {
      if (!r || !r.success) throw ((r && r.data && r.data.message) || '送信できませんでした');
      if (typeof window.gtag === 'function') window.gtag('event', 'mypage_login_link');
    }, function () { throw '送信できませんでした。通信状況を確認してください'; });
  });

  // 応募に使う情報（氏名・ふりがな・生年月日・都道府県・電話番号）。保存は inc/mypage.php の zaito_handle_my_save_apply。
  var af = document.getElementById('zmy-apply');
  function fillApply(a) {
    ['name_last', 'name_first', 'kana_last', 'kana_first', 'pref', 'tel'].forEach(function (k) { af.elements[k].value = a[k] || ''; });
    var b = (a.birthdate || '').split('-');
    af.elements.birth_y.value = b[0] || '';
    af.elements.birth_m.value = b[1] ? String(parseInt(b[1], 10)) : '';
    af.elements.birth_d.value = b[2] ? String(parseInt(b[2], 10)) : '';
  }
  af.addEventListener('submit', function (e) {
    e.preventDefault();
    var err = document.getElementById('zmy-apply-err'), ok = document.getElementById('zmy-apply-saved');
    err.textContent = ''; ok.hidden = true;
    var fd = new FormData(af);
    fd.set('action', 'zaito_my_save_apply');
    var data = {};
    fd.forEach(function (v, k) { data[k] = v; });
    var btn = af.querySelector('button[type=submit]');
    btn.disabled = true;
    post(data).then(function (r) {
      btn.disabled = false;
      if (!r || !r.success) { err.textContent = (r && r.data && r.data.message) || '保存できませんでした'; return; }
      fillApply(r.data.apply || {});
      ok.hidden = false;
    }, function () { btn.disabled = false; err.textContent = '保存できませんでした。通信状況を確認してください'; });
  });

  prefs.addEventListener('submit', function (e) {
    e.preventDefault();
    var fd = new FormData(prefs);
    fd.set('action', 'zaito_my_save');
    fd.set('mail', document.getElementById('zmy-mail').checked ? 'on' : 'off');
    var ok = document.getElementById('zmy-saved'), err = document.getElementById('zmy-err');
    ok.hidden = true; err.textContent = '';
    fetch(AJAX, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
      if (r && r.success) { ok.hidden = false; if (typeof window.gtag === 'function') window.gtag('event', 'mypage_save'); }
      else { err.textContent = (r && r.data && r.data.message) || '保存できませんでした'; }
    }).catch(function () { err.textContent = '保存できませんでした。通信状況を確認してください'; });
  });

  document.getElementById('zmy-logout').addEventListener('click', function () {
    post({ action: 'zaito_my_logout' }).then(function () {
      try { localStorage.removeItem('zaito_favs'); localStorage.removeItem('zaito_favs_merged'); } catch (e) {}
      location.reload();
    });
  });
})();
</script>
</body>
</html>
