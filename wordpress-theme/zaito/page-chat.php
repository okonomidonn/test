<?php
/**
 * 応募ごとのメッセージ（/chat/?c={応募ID}）。企業（求人を出した企業のログイン）と学生（マイページの本人確認）が使う。
 * 運営（管理者）は読むだけ。読み込みと送信は inc/direct.php の admin-ajax（zaito_direct_messages / zaito_direct_send）。
 */
require_once get_template_directory() . '/lp/biz-parts.php';

// 以前のURL（?conversation_id=）も開けるようにする。
if ( isset( $_GET['conversation_id'] ) && ! isset( $_GET['c'] ) ) {
    wp_safe_redirect( zaito_direct_chat_url( (int) $_GET['conversation_id'] ) );
    exit;
}
$zaito_app    = isset( $_GET['c'] ) ? (int) $_GET['c'] : 0;
$zaito_viewer = $zaito_app ? zaito_direct_viewer_role( $zaito_app ) : '';
nocache_headers();

if ( ! $zaito_viewer ) {
    if ( is_user_logged_in() && zaito_is_company() ) {
        wp_safe_redirect( home_url( '/company-applicants/' ) );
        exit;
    }
    // 見る権限がない（ログインしていない）。企業はログイン、学生はマイページのログインへ案内する。
    zaito_biz_head( 'メッセージ' );
    ?>
<body>
<?php zaito_remote_header(); ?>
<main class="auth">
  <h1>メッセージを開くには<br>ログインが必要です</h1>
  <p class="lead">応募した方は、マイページからログインしてください（メールアドレスに届くリンクで、パスワードは不要です）。</p>
  <a class="btn btn-p btn-lg" href="<?php echo esc_url( home_url( '/mypage/' ) ); ?>">マイページからログイン</a>
  <p class="alt">企業の方は <a href="<?php echo esc_url( add_query_arg( 'redirect_to', rawurlencode( home_url( add_query_arg( array() ) ) ), home_url( '/company-login/' ) ) ); ?>">企業ログイン</a></p>
</main>
<?php zaito_remote_footer(); ?>
</body>
</html>
    <?php
    exit;
}

$zaito_job     = get_post( (int) get_post_meta( $zaito_app, 'job_id', true ) );
$zaito_company = (int) get_post_meta( $zaito_app, 'company_id', true );
$zaito_st      = zaito_direct_app_status( $zaito_app );
$zaito_lbl     = zaito_direct_app_statuses();
$zaito_name    = (string) get_post_meta( $zaito_app, 'applicant_name', true );
$zaito_is_co   = 'company' === $zaito_viewer;
$zaito_can     = in_array( $zaito_viewer, array( 'company', 'student' ), true );
// 審査中・停止中の企業は読めるが、送れない。
if ( $zaito_is_co && 'approved' !== zaito_company_status( $zaito_company ) ) {
    $zaito_can = false;
}
// 開いたら既読にする。
if ( $zaito_can ) {
    delete_post_meta( $zaito_app, 'unread_' . $zaito_viewer );
}
$zaito_job_url = $zaito_job && 'publish' === $zaito_job->post_status ? home_url( '/remote/' . zaito_direct_slug( $zaito_job->ID ) . '/' ) : '';
// 動画で答える応募（inc/video-interview.php）。
$zaito_vs      = zaito_video_status( $zaito_app );
$zaito_vq      = zaito_video_questions( $zaito_app );
$zaito_vfiles  = zaito_video_files( $zaito_app );
// 学生が自分で応募を取り消すボタンは出さない（運営の判断。取り消しの処理 zaito_direct_withdraw は残してある）。
// 動画を消したいなどの相談は、注意書きの info@ で受ける。
$zaito_can_wd  = false;

zaito_biz_head( $zaito_is_co ? $zaito_name . 'さんとのメッセージ' : 'メッセージ' );
?>
<body>
<?php
if ( $zaito_is_co ) {
    zaito_biz_header( 'applicants' );
} else {
    zaito_remote_header();
}
?>
<main class="wrap chat">
  <div>
    <?php if ( isset( $_GET['applied'] ) && 'student' === $zaito_viewer ) : ?>
      <div class="note n-ok"><span class="ms" aria-hidden="true">check_circle</span><div><b>応募しました</b><p>企業から返信があると、メールでお知らせします。このページはマイページの「応募した求人」からいつでも開けます。</p></div></div>
    <?php endif; ?>
    <?php if ( isset( $_GET['withdrawn'] ) && 'student' === $zaito_viewer ) : ?>
      <div class="note n-info"><span class="ms" aria-hidden="true">undo</span><div><b>応募を取り消しました</b><p>動画の回答があった場合は、すでに消しました。</p></div></div>
    <?php endif; ?>
    <?php if ( 'student' === $zaito_viewer && 'pending' === $zaito_vs && 'declined' !== $zaito_st ) : ?>
      <div class="note n-warn"><span class="ms" aria-hidden="true">videocam</span><div><b>動画の回答がまだです</b><p>質問<?php echo count( $zaito_vq ); ?>問に動画で答えると、応募が<?php echo esc_html( zaito_company_name( $zaito_company ) ); ?>に届きます。</p>
        <a class="btn btn-p" href="<?php echo esc_url( zaito_video_interview_url( $zaito_app ) ); ?>" style="margin-top:4px">動画で質問に答える</a></div></div>
    <?php endif; ?>
    <?php if ( in_array( $zaito_viewer, array( 'company', 'admin' ), true ) && '' !== $zaito_vs ) : ?>
      <section class="side-card" aria-labelledby="zvid-t" style="margin-bottom:12px">
        <h3 id="zvid-t">動画の回答</h3>
        <?php if ( 'done' === $zaito_vs ) : ?>
          <p style="margin:0 0 8px">応募から30日（<?php echo esc_html( zaito_video_expire_label( $zaito_app ) ); ?>）で自動で消えます。zaitoは点数を付けたり、合否をすすめたりしません。</p>
          <div class="zvid-speed" role="group" aria-label="再生の速さ" style="display:flex;gap:6px;margin:0 0 8px">
            <?php foreach ( array( '1', '1.5', '2' ) as $zaito_r ) : ?>
              <button type="button" class="btn btn-g" data-r="<?php echo esc_attr( $zaito_r ); ?>" aria-pressed="<?php echo '1' === $zaito_r ? 'true' : 'false'; ?>" style="min-height:32px;padding:0 12px"><?php echo esc_html( $zaito_r ); ?>倍</button>
            <?php endforeach; ?>
          </div>
          <?php foreach ( $zaito_vq as $zaito_i => $zaito_q ) : ?>
            <div style="margin-top:12px">
              <p style="margin:0 0 6px;font-weight:700">Q<?php echo (int) ( $zaito_i + 1 ); ?>. <?php echo esc_html( $zaito_q ); ?></p>
              <?php if ( ! empty( $zaito_vfiles[ $zaito_i ]['file'] ) ) : ?>
                <video class="zvid" src="<?php echo esc_url( zaito_video_play_url( $zaito_app, $zaito_i ) ); ?>" controls playsinline preload="metadata" controlslist="nodownload" disablepictureinpicture oncontextmenu="return false" style="width:100%;max-height:360px;border-radius:10px;background:#000"></video>
              <?php else : ?>
                <p style="margin:0;color:var(--z-text-3)">回答がありません</p>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        <?php elseif ( 'pending' === $zaito_vs ) : ?>
          <p style="margin:0">応募者が回答の途中です（運営だけに見えています）。</p>
        <?php else : ?>
          <p style="margin:0"><?php echo 'withdrawn' === get_post_meta( $zaito_app, 'video_deleted_reason', true ) ? '応募が取り消されたため、動画は消しました。' : '保存期間（応募から30日）を過ぎたため、動画は消しました。'; ?></p>
        <?php endif; ?>
      </section>
    <?php endif; ?>
    <?php if ( 'admin' === $zaito_viewer ) : ?>
      <div class="note n-info"><span class="ms" aria-hidden="true">visibility_off</span><div><b>運営として閲覧しています</b><p>運営は読むだけで、送ることはできません。</p></div></div>
    <?php endif; ?>
    <?php if ( $zaito_is_co && ! $zaito_can ) : ?>
      <div class="note n-warn"><span class="ms" aria-hidden="true">pending</span><div><b>アカウントの審査が終わるまで、メッセージは送れません</b><p>読むことはできます。</p></div></div>
    <?php endif; ?>
    <section class="chat-main" aria-label="メッセージ">
      <div class="chat-top">
        <?php if ( $zaito_is_co ) : ?>
          <a href="<?php echo esc_url( home_url( '/company-applicants/' ) ); ?>" aria-label="応募者一覧に戻る"><span class="ms" aria-hidden="true">arrow_back</span></a>
        <?php elseif ( 'student' === $zaito_viewer ) : ?>
          <a href="<?php echo esc_url( home_url( '/mypage/' ) ); ?>" aria-label="マイページに戻る"><span class="ms" aria-hidden="true">arrow_back</span></a>
        <?php endif; ?>
        <div class="who">
          <b><?php echo esc_html( $zaito_is_co ? $zaito_name . ' さん' : zaito_company_name( $zaito_company ) ); ?></b>
          <span><?php echo esc_html( $zaito_job ? $zaito_job->post_title : '' ); ?></span>
        </div>
        <span id="zst"><?php echo zaito_biz_status_pill( $zaito_st, $zaito_lbl[ $zaito_st ] ); // エスケープ済み ?></span>
      </div>
      <div class="chat-log" id="zlog" aria-live="polite"><p class="chat-day">読み込んでいます…</p></div>
      <?php if ( $zaito_can ) : ?>
        <form class="chat-form" id="zform">
          <textarea id="ztext" rows="2" placeholder="メッセージを入力（Enterで改行・送信ボタンで送る）" aria-label="メッセージ" maxlength="4000"></textarea>
          <button type="submit" class="btn btn-p" aria-label="送信"><span class="ms" aria-hidden="true">send</span></button>
        </form>
        <p class="chat-err" id="zerr" role="alert"></p>
      <?php endif; ?>
    </section>
  </div>

  <aside class="chat-side">
    <?php if ( $zaito_is_co ) : ?>
      <div class="side-card">
        <h3>応募者</h3>
        <dl>
          <dt>名前</dt><dd><?php echo esc_html( $zaito_name ); ?></dd>
          <?php foreach ( zaito_direct_applicant_details( $zaito_app ) as $zaito_k => $zaito_d ) : ?>
            <dt><?php echo esc_html( $zaito_k ); ?></dt><dd><?php echo '電話番号' === $zaito_k ? '<a href="tel:' . esc_attr( str_replace( '-', '', $zaito_d ) ) . '">' . esc_html( $zaito_d ) . '</a>' : esc_html( $zaito_d ); ?></dd>
          <?php endforeach; ?>
          <dt>所属</dt><dd><?php echo esc_html( zaito_direct_applicant_line( $zaito_app ) ); ?></dd>
          <dt>応募日</dt><dd><?php echo esc_html( get_the_date( 'Y年n月j日 H:i', $zaito_app ) ); ?></dd>
          <dt>求人</dt><dd><?php echo esc_html( $zaito_job ? $zaito_job->post_title : '' ); ?></dd>
        </dl>
      </div>
      <div class="side-card">
        <h3>応募の状態</h3>
        <?php
        // 企業が押すのは「面接・面談に進める」「採用する」「見送る」の3つだけ。新着→やりとり中は、企業が最初に返信したときに自動で変わる。
        $zaito_sat   = (string) get_post_meta( $zaito_app, 'status_at', true );
        $zaito_start = (string) get_post_meta( $zaito_app, 'start_date', true );
        $zaito_final = in_array( $zaito_st, array( 'offer', 'rejected', 'declined' ), true );
        $zaito_sbtn  = function ( $to, $label, $cls, $confirm, $extra = '' ) use ( $zaito_app, $zaito_can ) {
            echo '<form class="st-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ')">';
            echo '<input type="hidden" name="action" value="zaito_direct_set_status"><input type="hidden" name="application_id" value="' . (int) $zaito_app . '"><input type="hidden" name="status" value="' . esc_attr( $to ) . '"><input type="hidden" name="back" value="' . esc_url( zaito_direct_chat_url( $zaito_app ) ) . '">';
            wp_nonce_field( 'zaito_direct_status_' . $zaito_app );
            echo $extra; // 呼び出し側で組み立てた固定のHTML
            echo '<button type="submit" class="btn ' . esc_attr( $cls ) . '"' . disabled( ! $zaito_can, true, false ) . '>' . esc_html( $label ) . '</button></form>';
        };
        ?>
        <p class="st-now">今の状態：<b><?php echo esc_html( $zaito_lbl[ $zaito_st ] ); ?></b><?php echo $zaito_sat ? '<span>（' . esc_html( mysql2date( 'n月j日', $zaito_sat ) ) . 'から）</span>' : ''; ?></p>
        <?php if ( 'offer' === $zaito_st ) : ?>
          <p>採用の連絡は、応募した人にメールでも届いています。<?php echo $zaito_start ? '働き始める日：<b>' . esc_html( mysql2date( 'Y年n月j日', $zaito_start ) ) . '</b>' : '働き始める日が決まったら、下で入れてください。'; ?></p>
          <?php $zaito_sbtn( 'offer', '働き始める日を保存', 'btn-g', '働き始める日を保存しますか？', '<label class="st-date">働き始める日<input type="date" name="start_date" value="' . esc_attr( $zaito_start ) . '" required></label>' ); ?>
        <?php elseif ( $zaito_final ) : ?>
          <p><?php echo 'rejected' === $zaito_st ? '見送りの連絡は、応募した人にメールでも届いています。' : 'この応募は辞退されました。'; ?></p>
        <?php else : ?>
          <div class="st-acts">
            <?php if ( 'interview' !== $zaito_st ) : ?>
              <?php $zaito_sbtn( 'interview', '面接・面談に進める', 'btn-g', '「面接・面談」にしますか？（応募した人にはメールは届きません。日程は、このメッセージで伝えてください）' ); ?>
            <?php endif; ?>
            <details class="st-offer"><summary class="btn btn-p">採用する（内定）</summary>
              <?php $zaito_sbtn( 'offer', 'この内容で採用を伝える', 'btn-p', '採用（内定）にしますか？応募した人に、採用の連絡がメールで届きます。', '<label class="st-date">働き始める日<small>決まっていれば</small><input type="date" name="start_date"></label><p class="st-note">採用した方が働き始めた時点で、掲載のお申し込みのときにご案内した成果報酬が発生します。</p>' ); ?>
            </details>
            <?php $zaito_sbtn( 'rejected', '見送る（不採用）', 'btn-g st-no', '見送り（不採用）にしますか？応募した人に、今回は見送りになったことがメールで届きます。元には戻せません。' ); ?>
          </div>
          <p class="st-note">「採用する」「見送る」を押すと、応募した人にメールで結果が届きます。「新着」から「やりとり中」へは、最初に返信したときに自動で変わります。</p>
        <?php endif; ?>
      </div>
      <div class="side-card">
        <h3>やりとりのお願い</h3>
        <ul>
          <li>応募から1営業日以内に、最初のご連絡をお願いします（電話でもこのメッセージでもかまいません）</li>
          <li>日程調整と結果の連絡は、このメッセージに残してください。電話で伝えたときも、ここに一言残すと行き違いを防げます</li>
          <li>面接で使うZoomやGoogle MeetのURLも、ここで送れます</li>
          <li>採用を決めたら、「応募の状態」の「採用する（内定）」を押してください</li>
        </ul>
      </div>
    <?php else : ?>
      <div class="side-card">
        <h3>応募した求人</h3>
        <dl>
          <dt>会社</dt><dd><?php echo esc_html( zaito_company_name( $zaito_company ) ); ?></dd>
          <dt>求人</dt><dd><?php echo esc_html( $zaito_job ? $zaito_job->post_title : '' ); ?></dd>
          <dt>報酬</dt><dd><?php echo esc_html( $zaito_job ? zaito_direct_pay_text( $zaito_job->ID ) : '' ); ?></dd>
          <dt>応募日</dt><dd><?php echo esc_html( get_the_date( 'Y年n月j日', $zaito_app ) ); ?></dd>
        </dl>
        <?php if ( $zaito_job_url ) : ?><a class="btn btn-g" href="<?php echo esc_url( $zaito_job_url ); ?>">求人の詳細を見る</a><?php endif; ?>
      </div>
      <?php if ( $zaito_can_wd ) : ?>
        <div class="side-card">
          <h3>応募の取り消し</h3>
          <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('応募を取り消しますか？動画の回答があれば、すぐに消えます。元には戻せません。')">
            <input type="hidden" name="action" value="zaito_direct_withdraw">
            <input type="hidden" name="c" value="<?php echo (int) $zaito_app; ?>">
            <?php wp_nonce_field( 'zaito_direct_withdraw_' . $zaito_app ); ?>
            <button type="submit" class="btn btn-g">応募を取り消す</button>
          </form>
          <?php if ( in_array( zaito_video_status( $zaito_app ), array( 'pending', 'done' ), true ) ) : ?>
            <p style="margin-top:10px">取り消すと、動画の回答はその場で消えます。</p>
          <?php endif; ?>
        </div>
      <?php endif; ?>
      <div class="side-card">
        <h3>安全に進めるために</h3>
        <ul>
          <li>企業から、応募のときに入力した電話番号に連絡が来ることがあります。</li>
          <li>内定が出るまでは、LINEなどの連絡先の交換は控えてください。</li>
          <li>出社や対面での面接、お金の支払いを求められたり、内定の前に身分証や口座の情報を求められたりしたら、応じずに <a href="<?php echo esc_url( add_query_arg( 'role', 'student', home_url( '/contact/' ) ) ); ?>">お問い合わせ</a> からご連絡ください。</li>
        </ul>
      </div>
    <?php endif; ?>
  </aside>
</main>
<?php
// 学生の画面には、サイト共通のフッター（登録済みなら「無料登録」を消す fav.js も読む）。
if ( ! $zaito_is_co ) {
    zaito_remote_footer();
}
?>

<script>
(function () {
  var AJAX = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
  var C = <?php echo (int) $zaito_app; ?>;
  var NONCE = <?php echo wp_json_encode( wp_create_nonce( 'zaito_chat_' . $zaito_app ) ); ?>;
  var log = document.getElementById('zlog');
  var form = document.getElementById('zform');
  var text = document.getElementById('ztext');
  var err = document.getElementById('zerr');
  var lastId = 0;

  function esc(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }
  // URLだけはリンクにする（面接のZoomなど）。中身はエスケープしてから置き換える。
  // esc で引用符も文字に変えてから、URLだけをリンクにする（URLに " を入れて属性を壊せないように）。
  function linkify(s) { return esc(s).replace(/https?:\/\/[^\s<"'&]+(?:&amp;[^\s<"'&]+)*/g, function (u) { return '<a href="' + u + '" target="_blank" rel="noopener noreferrer nofollow">' + u + '</a>'; }); }
  function render(list) {
    var newest = list.length ? list[list.length - 1].id : 0;
    if (newest === lastId) return;
    var atBottom = log.scrollHeight - log.scrollTop - log.clientHeight < 80;
    lastId = newest;
    if (!list.length) { log.innerHTML = '<p class="chat-day">まだメッセージはありません。</p>'; return; }
    log.innerHTML = list.map(function (m) {
      return '<div class="msg' + (m.own ? ' own' : '') + '"><div class="bub">' + linkify(m.text) + '</div><span class="tm">' + esc(m.time) + '</span></div>';
    }).join('');
    if (atBottom || !log.dataset.ready) { log.scrollTop = log.scrollHeight; log.dataset.ready = '1'; }
  }
  function post(action, extra) {
    var fd = new FormData();
    fd.append('action', action); fd.append('c', C);
    Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k]); });
    return fetch(AJAX, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
  }
  function load() {
    return post('zaito_direct_messages').then(function (r) {
      if (!r || !r.success) return;
      render(r.data.messages);
      // 状態（新着→やりとり中など）が変わったら、上のラベルも変える。
      var pill = document.querySelector('#zst .st');
      if (pill && r.data.status_key) { pill.className = 'st st-' + r.data.status_key; pill.textContent = r.data.status; }
    }).catch(function () {});
  }
  load();
  setInterval(function () { if (!document.hidden) load(); }, 8000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) load(); });

  if (form) {
    function grow() { text.style.height = 'auto'; text.style.height = Math.min(text.scrollHeight, 180) + 'px'; }
    text.addEventListener('input', grow);
    // 12/15 運営者「メッセージが変」：Enter で送っていたため、改行のつもりの Enter や変換の確定で、1行ずつ別のメッセージになっていた。
    // Enter は改行にして、送るのは送信ボタンか Ctrl（Mac は ⌘）＋Enter だけにする。
    text.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && (e.ctrlKey || e.metaKey) && !e.isComposing && e.keyCode !== 229) { e.preventDefault(); form.requestSubmit(); }
    });
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var v = text.value.trim();
      if (!v) return;
      var btn = form.querySelector('button');
      btn.disabled = true; err.textContent = '';
      post('zaito_direct_send', { text: v, nonce: NONCE }).then(function (r) {
        btn.disabled = false;
        if (!r || !r.success) { err.textContent = (r && r.data && r.data.message) || '送れませんでした。もう一度お試しください'; return; }
        text.value = ''; grow();
        log.dataset.ready = '';
        render(r.data.messages);
      }).catch(function () { btn.disabled = false; err.textContent = '送れませんでした。通信を確認してください'; });
    });
  }
  // 動画の再生の速さ（すべての回答にまとめてかける）。
  var rate = 1;
  document.querySelectorAll('.zvid-speed button').forEach(function (b) {
    b.addEventListener('click', function () {
      rate = +b.getAttribute('data-r');
      document.querySelectorAll('.zvid-speed button').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
      document.querySelectorAll('video.zvid').forEach(function (v) { v.playbackRate = rate; });
    });
  });
  document.querySelectorAll('video.zvid').forEach(function (v) { v.addEventListener('play', function () { v.playbackRate = rate; }); });
  var st = document.getElementById('zstatus');
  if (st) {
    st.addEventListener('submit', function (e) {
      if (st.elements.status.value === 'offer' && !confirm('「内定」にすると、成果報酬の対象になります。応募者にも内定のメールが届きます。よろしいですか？')) { e.preventDefault(); }
    });
  }
})();
</script>
</body>
</html>
