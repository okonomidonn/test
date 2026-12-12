<?php
/**
 * まとめ求人の詳細（/remote/{slug}/）。inc/remote-jobs.php から $zaito_remote_job をセットして読み込む。
 *
 * 「応募ページへ進む」は /remote/{slug}/go/ へのリンク。登録済みのブラウザ（Cookie zaito_m）なら
 * そのまま進み、未登録ならページ内の登録フォームを開く。JavaScriptが動かない場合も、
 * /go/ が未登録をこのページの #apply へ戻し、フォームの通常送信で登録できる。
 *
 * @var array $zaito_remote_job
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
require_once __DIR__ . '/remote-parts.php';

$zaito_j       = $zaito_remote_job;
$zaito_closed  = ! empty( $zaito_j['closed'] );
$zaito_direct  = ! empty( $zaito_j['direct'] ); // 企業がzaitoに直接掲載した求人（inc/direct.php）。応募はzaitoの中で受け付ける。
$zaito_go_lb   = $zaito_direct ? 'この求人に応募する' : '応募ページへ進む';
$zaito_go      = zaito_remote_url( $zaito_j['slug'] ) . 'go/';

// 募集が終わった求人は、中身を出さない（労働局の助言：終わった求人はいつまでも載せない。2026-11-25）。
// URLは営業のメールやマイページから開かれることがあるので、404ではなく 410（なくなった）で、終わったことだけを伝える。
if ( $zaito_closed ) {
    status_header( 410 );
    nocache_headers();
    zaito_remote_head( '募集は終了しました | zaito', 'この求人の募集は終了しました。', zaito_remote_url( $zaito_j['slug'] ), null, 'noindex, follow' );
    ?>
<body>
<?php zaito_remote_header(); ?>
<main class="wrap" style="padding-top:48px;padding-bottom:80px;max-width:640px">
  <h1 class="t" style="margin:0 0 12px">この求人の募集は終了しました</h1>
  <p style="margin:0 0 24px;color:var(--z-text-3)">ほかの完全在宅の求人から探してみてください。</p>
  <a class="btn btn-p btn-lg" href="<?php echo esc_url( zaito_remote_url() ); ?>">募集中の求人を見る</a>
</main>
<?php zaito_remote_footer(); ?>
</body>
</html>
    <?php
    return;
}
$zaito_initial = mb_substr( preg_replace( '/^(株式会社|合同会社|有限会社|学校法人)|(株式会社|合同会社|有限会社)$/u', '', $zaito_j['company'] ), 0, 1 );
$zaito_error   = isset( $_GET['signup'] ) && 'error' === $_GET['signup'];

$zaito_title = $zaito_j['title'] . '（' . $zaito_j['company'] . '）｜完全在宅の求人 | zaito';
$zaito_desc  = $zaito_j['company'] . 'の「' . $zaito_j['title'] . '」。' . $zaito_j['summary'] . '在宅の条件はzaito運営が確認済みです。';

$zaito_facts = array(
    array( 'home', '在宅の条件', $zaito_j['remote'], '' ),
    array( 'payments', '報酬', $zaito_j['pay'] ? $zaito_j['pay'] . ( ! empty( $zaito_j['pay_extra'] ) ? '＋' . $zaito_j['pay_extra'] : '' ) : '元のページで確認してください', '' ),
    array( 'schedule', '稼働条件', $zaito_j['hours'] ? $zaito_j['hours'] : '元のページで確認してください', '' ),
    array( 'school', '対象', $zaito_j['target'], '' ),
    array( 'description', '契約の形', ! empty( $zaito_j['contract'] ) ? $zaito_j['contract'] : '募集ページで確認してください', '' ),
    $zaito_direct
        ? array( 'fact_check', 'zaitoの審査日', date_i18n( 'Y年n月j日', strtotime( $zaito_j['checked'] ) ), '出社がないことなどを、掲載前にzaito運営が確認しています（<a href="' . esc_url( home_url( '/kijun/' ) ) . '">掲載基準</a>）' )
        : array( 'fact_check', 'zaitoの確認日', date_i18n( 'Y年n月j日', strtotime( $zaito_j['checked'] ) ), '募集内容はその後変わっている場合があります。確認していることは<a href="' . esc_url( home_url( '/kijun/' ) ) . '">掲載基準</a>をご覧ください' ),
);

$zaito_ld = array(
    array(
        '@type'           => 'BreadcrumbList',
        'itemListElement' => array(
            array( '@type' => 'ListItem', 'position' => 1, 'name' => 'zaito', 'item' => home_url( '/' ) ),
            array( '@type' => 'ListItem', 'position' => 2, 'name' => '完全在宅の求人', 'item' => zaito_remote_url() ),
            array( '@type' => 'ListItem', 'position' => 3, 'name' => $zaito_j['title'] ),
        ),
    ),
);
// よくある質問（inc/remote-jobs.php の faq）。AIや検索エンジンにも読み取れるよう、FAQPage でも出す。
$zaito_faq = ( ! $zaito_closed && ! empty( $zaito_j['faq'] ) && is_array( $zaito_j['faq'] ) ) ? $zaito_j['faq'] : array();
if ( $zaito_faq ) {
    $zaito_ld[] = array(
        '@type'      => 'FAQPage',
        'mainEntity' => array_map( function ( $qa ) {
            return array( '@type' => 'Question', 'name' => $qa[0], 'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $qa[1] ) );
        }, $zaito_faq ),
    );
}
$zaito_posting = zaito_remote_job_posting( $zaito_j );
if ( $zaito_posting ) {
    $zaito_ld[] = $zaito_posting;
}
// 募集が終わった求人のページは、URLは残したまま検索結果から外す（応募できないページが検索に残ると、薄いページとみなされるため）。
// 求人ページからほかの求人へのリンクはたどってもらうので follow は残す。
zaito_remote_head( $zaito_title, $zaito_desc, zaito_remote_url( $zaito_j['slug'] ), array(
    '@context' => 'https://schema.org',
    '@graph'   => $zaito_ld,
), $zaito_closed ? 'noindex, follow' : '' );
?>
<body class="has-spbar">
<?php zaito_remote_header(); ?>

<main class="wrap">
  <p class="crumb"><a href="<?php echo esc_url( zaito_remote_url() ); ?>">完全在宅の求人</a> ／ <?php echo esc_html( $zaito_j['company'] ); ?></p>

  <div class="dg">
    <div>
      <?php if ( $zaito_closed ) : ?>
        <div style="margin-top:8px"><span class="warn">募集終了</span></div>
      <?php endif; ?>
      <h1 class="t"><?php echo ! empty( $zaito_j['direct'] ) && function_exists( 'zaito_direct_is_urgent' ) && zaito_direct_is_urgent( $zaito_j ) ? '<span class="h1-kyu">急募</span>' : ''; ?><?php echo esc_html( $zaito_j['title'] ); ?></h1>
      <div class="coline"><?php echo esc_html( $zaito_j['company'] ); ?></div>
      <p class="lead"><?php echo esc_html( $zaito_j['summary'] ); ?></p>

      <dl class="facts">
        <?php foreach ( $zaito_facts as $zaito_f ) : ?>
          <div><dt><span class="ms" aria-hidden="true"><?php echo esc_html( $zaito_f[0] ); ?></span><?php echo esc_html( $zaito_f[1] ); ?></dt><dd><?php echo esc_html( $zaito_f[2] ); ?><?php if ( $zaito_f[3] ) : ?><small><?php echo wp_kses( $zaito_f[3], array( 'a' => array( 'href' => array() ) ) ); ?></small><?php endif; ?></dd></div>
        <?php endforeach; ?>
      </dl>
      <?php if ( ! empty( $zaito_j['caution'] ) ) : ?>
        <p class="caution"><span class="ms" aria-hidden="true">info</span><span><?php echo esc_html( $zaito_j['caution'] ); ?></span></p>
      <?php endif; ?>

      <?php if ( ! empty( $zaito_j['points'] ) && ! $zaito_closed ) : ?>
      <section class="blk">
        <h2>この仕事のポイント</h2>
        <ul class="jpoints">
          <?php foreach ( $zaito_j['points'] as $zaito_pt ) : ?>
            <li><?php echo esc_html( $zaito_pt ); ?></li>
          <?php endforeach; ?>
        </ul>
      </section>
      <?php endif; ?>

      <?php if ( $zaito_faq ) : ?>
      <section class="blk jfaq">
        <h2>よくある質問</h2>
        <?php foreach ( $zaito_faq as $zaito_qa ) : ?>
          <h3><?php echo esc_html( $zaito_qa[0] ); ?></h3>
          <p><?php echo esc_html( $zaito_qa[1] ); ?></p>
        <?php endforeach; ?>
        <p class="jfaq-note">募集ページ（<?php echo esc_html( date_i18n( 'Y年n月j日', strtotime( $zaito_j['checked'] ) ) ); ?>に確認）をもとに、zaito運営がまとめました。最新の条件は募集ページで確認してください。</p>
      </section>
      <?php endif; ?>

      <?php if ( $zaito_direct ) : ?>
      <section class="blk">
        <h2>仕事内容</h2>
        <p style="white-space:pre-wrap"><?php echo esc_html( $zaito_j['content'] ); ?></p>
      </section>

      <?php if ( ! empty( $zaito_j['conditions'] ) || ! empty( $zaito_j['conditions_more'] ) ) : ?>
      <section class="blk">
        <h2>労働条件</h2>
        <dl class="facts" style="margin-top:12px">
          <div><dt>募集している会社</dt><dd><?php echo esc_html( $zaito_j['company'] ); ?></dd></div>
          <div><dt>雇用形態</dt><dd><?php echo esc_html( $zaito_j['contract'] ); ?></dd></div>
          <div><dt>報酬</dt><dd><?php echo esc_html( $zaito_j['pay'] . ( ! empty( $zaito_j['pay_extra'] ) ? '＋' . $zaito_j['pay_extra'] : '' ) ); ?></dd></div>
          <?php foreach ( $zaito_j['conditions'] as $zaito_ck => $zaito_cv ) : ?>
            <div><dt><?php echo esc_html( $zaito_ck ); ?></dt><dd style="font-weight:400"><?php echo esc_html( $zaito_cv ); ?></dd></div>
          <?php endforeach; ?>
        </dl>
        <?php if ( ! empty( $zaito_j['conditions_more'] ) ) : ?>
        <details class="cond-more" style="margin-top:12px">
          <summary style="cursor:pointer;font-size:14px;color:var(--z-text-3,#4b5563)">そのほかの労働条件</summary>
          <dl class="facts" style="margin-top:8px">
            <?php foreach ( $zaito_j['conditions_more'] as $zaito_ck => $zaito_cv ) : ?>
              <div><dt><?php echo esc_html( $zaito_ck ); ?></dt><dd style="font-weight:400"><?php echo esc_html( $zaito_cv ); ?></dd></div>
            <?php endforeach; ?>
          </dl>
        </details>
        <?php endif; ?>
      </section>
      <?php endif; ?>

      <section class="blk">
        <h2>応募の流れ</h2>
        <?php
        // 録画面接のある求人は、そこがふつうのバイトの応募といちばん違うので、先に大きく説明する（inc/video-interview.php）。
        $zaito_vq  = function_exists( 'zaito_video_job_questions' ) ? zaito_video_job_questions( $zaito_j['post_id'] ) : array();
        $zaito_vsl = $zaito_vq ? zaito_video_seconds_label( $zaito_j['post_id'] ) : '';
        $zaito_vmn = $zaito_vq ? zaito_video_total_minutes( $zaito_j['post_id'] ) : 0;
        $zaito_img = function ( $f, $alt ) {
            return '<img src="' . esc_url( get_template_directory_uri() . '/assets/flow/' . $f ) . '" alt="' . esc_attr( $alt ) . '" width="600" loading="lazy" decoding="async">';
        };
        ?>
        <?php if ( $zaito_vq ) : ?>
        <div class="vbox">
          <p class="vbox-h">応募したら、その場で一次面接まで終わります</p>
          <p>この求人は録画面接です。応募フォームを送ると、そのまま質問<?php echo count( $zaito_vq ); ?>問に動画で答えます（約<?php echo (int) $zaito_vmn; ?>分）。面接の日程調整はいりません。</p>
        </div>
        <?php endif; ?>
        <ol class="aflow">
          <li><div class="tx"><b>応募フォームを送る</b><p>氏名や連絡先などを入れて送ります。はじめての方は、メールアドレスを入れると登録も済みます。</p></div><?php echo $zaito_img( '2-apply.webp', '応募フォームの画面' ); // エスケープ済み ?></li>
          <?php if ( $zaito_vq ) : ?>
          <li><div class="tx"><b>録画面接に答える（<?php echo count( $zaito_vq ); ?>問・約<?php echo (int) $zaito_vmn; ?>分）</b><p>応募フォームを送ると、そのまま始まります。スマホで答えられます。</p></div><?php echo $zaito_img( '3-video.webp', '録画面接の画面' ); // エスケープ済み ?></li>
          <?php endif; ?>
          <li><div class="tx"><b>企業とメッセージでやりとり</b><p><?php echo esc_html( $zaito_j['company'] ); ?>から、zaitoのメッセージで連絡が届きます。面接はオンラインです。</p></div><?php echo $zaito_img( '4-message.webp', 'メッセージの画面' ); // エスケープ済み ?></li>
        </ol>
        <p class="aflow-note">画面は見本です。</p>
      </section>

      <section class="blk">
        <h2>この求人情報について</h2>
        <p><?php echo esc_html( $zaito_j['company'] ); ?>がzaitoに直接掲載している求人です。掲載の前に、面接・初日・研修・会議も含めて出社がないことを、zaito運営が確認しています。応募と企業とのやりとりは、すべてzaitoの中で行います。</p>
        <p>出社を求められたなど、困ったことがあれば <a href="mailto:info@zaito-work.com?subject=<?php echo rawurlencode( '求人について（' . $zaito_j['company'] . '）' ); ?>">info@zaito-work.com</a> までお知らせください。</p>
      </section>
      <?php else : ?>
      <section class="blk">
        <h2>応募の流れ</h2>
        <ol class="steps">
          <li>「応募ページへ進む」を押す（はじめての方はメールアドレスで無料登録）</li>
          <li><?php echo esc_html( $zaito_j['company'] ); ?>の募集ページで、仕事内容と条件を確認する</li>
          <li>募集ページから応募する（選考は企業と直接やりとりします）</li>
        </ol>
      </section>

      <section class="blk">
        <h2>この求人情報について</h2>
        <p>企業が公開している募集ページをもとに、zaito運営が在宅の条件などを確認してまとめたものです。仕事内容のくわしい説明は、元の募集ページをご覧ください。zaitoは応募を受け付けたり取り次いだりしません。</p>
        <p>掲載内容の修正・削除をご希望の企業の方は、<a href="mailto:info@zaito-work.com?subject=<?php echo rawurlencode( 'まとめ求人の掲載について（' . $zaito_j['company'] . '）' ); ?>">info@zaito-work.com</a> までご連絡ください。</p>
      </section>
      <?php endif; ?>
    </div>

    <aside class="side">
      <div class="apply" id="apply">
        <div class="pay">報酬<b><?php echo esc_html( $zaito_j['pay'] ? $zaito_j['pay'] : '元のページで確認' ); ?></b><?php if ( ! empty( $zaito_j['pay_extra'] ) ) : ?><span class="px">＋<?php echo esc_html( $zaito_j['pay_extra'] ); ?></span><?php endif; ?></div>
        <?php if ( $zaito_closed ) : ?>
          <span class="btn btn-g btn-lg" aria-disabled="true">募集は終了しました</span>
          <p class="cap"><a href="<?php echo esc_url( zaito_remote_url() ); ?>">ほかの完全在宅の求人を見る</a></p>
        <?php else : ?>
          <a class="btn btn-p btn-lg" id="zgo" href="<?php echo esc_url( $zaito_go ); ?>" rel="nofollow"><?php echo esc_html( $zaito_go_lb ); ?><span class="ms" aria-hidden="true"><?php echo $zaito_direct ? 'arrow_forward' : 'open_in_new'; ?></span></a>
          <?php $zaito_cvq = $zaito_direct && function_exists( 'zaito_video_job_questions' ) ? zaito_video_job_questions( $zaito_j['post_id'] ) : array(); ?>
          <p class="cap"><?php echo $zaito_direct ? ( $zaito_cvq ? '応募したら、そのまま録画面接へ（' . count( $zaito_cvq ) . '問・約' . (int) zaito_video_total_minutes( $zaito_j['post_id'] ) . '分）。面接の日程調整はいりません' : 'zaitoの応募フォームが開きます' ) : esc_html( $zaito_j['company'] ) . 'の募集ページに移動します'; ?></p>
          <button type="button" class="btn btn-g fav-wide u022" data-fav="<?php echo esc_attr( $zaito_j['slug'] ); ?>" aria-pressed="false"><span class="u022-ico"><?php echo zaito_u022_heart(); // 固定のSVGのみ ?></span><span class="lb">保存する</span></button>
          <?php $zaito_favn = function_exists( 'zaito_fav_count' ) ? zaito_fav_count( $zaito_j['slug'] ) : 0; ?>
          <p class="u022-meta" data-fav-count="<?php echo esc_attr( $zaito_j['slug'] ); ?>" data-n="<?php echo esc_attr( $zaito_favn ); ?>"<?php echo $zaito_favn ? '' : ' hidden'; ?>><span class="u022-roll" aria-live="polite"><span><?php echo esc_html( $zaito_favn ); ?></span><span></span></span>人が保存しています</p>
          <?php zaito_share_box( '出社なしの在宅バイト：' . $zaito_j['title'] . ( $zaito_j['pay'] ? '（' . $zaito_j['pay'] . '）' : '' ), zaito_remote_url( $zaito_j['slug'] ) ); ?>

          <form class="signup<?php echo $zaito_error ? ' on' : ''; ?>" id="zsignup" method="post" action="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" novalidate>
            <b><?php echo $zaito_direct ? '無料登録して応募する' : '無料登録して応募ページへ'; ?></b>
            <input type="hidden" name="action" value="zaito_remote_register">
            <input type="hidden" name="job" value="<?php echo esc_attr( $zaito_j['slug'] ); ?>">
            <input type="hidden" name="utm_source" value="">
            <input type="hidden" name="utm_medium" value="">
            <input type="hidden" name="utm_campaign" value="">
            <input type="hidden" name="referrer" value="">
            <div class="hp" aria-hidden="true"><label>Webサイト<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
            <?php if ( zaito_social_buttons( wp_make_link_relative( $zaito_go ), '続ける' ) ) : ?><div class="or-line">または</div><?php endif; ?>
            <?php zaito_remote_basic_fields( 'zj' ); ?>
            <label for="zemail">メールアドレス</label>
            <input type="email" id="zemail" name="email" required autocomplete="email" inputmode="email" placeholder="example@gmail.com">
            <button type="submit" class="btn btn-p btn-lg"><?php echo $zaito_direct ? '登録して応募フォームへ' : '登録して応募ページへ進む'; ?></button>
            <p class="legal">登録すると、<a href="<?php echo esc_url( home_url( '/terms/' ) ); ?>">利用規約</a>と<a href="<?php echo esc_url( home_url( '/privacy/' ) ); ?>">プライバシーポリシー</a>に同意したものとみなします。</p>
            <p class="err" id="zerr" role="alert"><?php echo $zaito_error ? '登録できませんでした。メールアドレスを確認して、もう一度お試しください。' : ''; ?></p>
          </form>

          <form class="profile" id="zprofile" data-steps method="post" action="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" hidden>
            <b>登録できました</b>
            <p>希望に合う求人だけを送るために教えてください。</p>
            <input type="hidden" name="action" value="zaito_remote_profile">
            <?php zaito_remote_profile_fields( true ); ?>
            <button type="submit" class="btn btn-p btn-lg">保存して応募ページへ進む</button>
            <a class="skip" href="<?php echo esc_url( $zaito_go ); ?>" rel="nofollow">答えずに応募ページへ進む</a>
          </form>
<link rel="stylesheet" href="<?php echo esc_url( zaito_lp_asset( 'u063.css' ) ); ?>">
<script src="<?php echo esc_url( zaito_lp_asset( 'u063.js' ) ); ?>"></script>
        <?php endif; ?>
      </div>
    </aside>
  </div>
</main>

<?php if ( ! $zaito_closed ) : ?>
<dialog class="sheet" id="zsheet" aria-label="無料登録して応募ページへ進む">
  <div class="sheet-hd"><button type="button" class="sheet-x" id="zsheetx" aria-label="閉じる">×</button></div>
</dialog>
<?php endif; ?>

<div class="spbar">
  <?php if ( $zaito_closed ) : ?>
    <a class="btn btn-g" href="<?php echo esc_url( zaito_remote_url() ); ?>">ほかの求人を見る</a>
  <?php else : ?>
    <a class="btn btn-p" id="zgo-sp" href="<?php echo esc_url( $zaito_go ); ?>" rel="nofollow"><?php echo esc_html( $zaito_go_lb ); ?><span class="ms" aria-hidden="true"><?php echo $zaito_direct ? 'arrow_forward' : 'open_in_new'; ?></span></a>
  <?php endif; ?>
</div>

<?php zaito_remote_footer(); ?>
<link rel="stylesheet" href="<?php echo esc_url( zaito_lp_asset( 'u022.css' ) ); ?>">
<script src="<?php echo esc_url( zaito_lp_asset( 'u022.js' ) ); ?>"></script>
<?php if ( ! $zaito_closed ) : ?>
<script>
(function () {
  var slug = <?php echo wp_json_encode( $zaito_j['slug'] ); ?>;
  // 直接掲載の求人は、登録したらそのまま応募フォームへ（希望の質問は応募フォームで聞くので出さない）。
  var DIRECT = <?php echo $zaito_direct ? 'true' : 'false'; ?>;
  <?php echo zaito_remote_basic_check_js(); // 固定のJSのみ ?>
  var form = document.getElementById('zsignup');
  var err = document.getElementById('zerr');
  var profile = document.getElementById('zprofile');
  var stu = profile.querySelector('.stu');
  function member() { return /(?:^|;\s*)zaito_m=1/.test(document.cookie); }
  function track(name, params) { if (window.zaitoFb) { window.zaitoFb(name); } if (typeof window.gtag === 'function') { window.gtag('event', name, params); } }
  // 未登録の人が「応募ページへ進む」を押したら、登録フォームを画面の手前（スマホは下からのシート）に出す。
  // フォームと、登録後の希望条件の質問をシートに移すだけなので、送信の処理はそのまま。
  var sheet = document.getElementById('zsheet');
  function openForm() {
    form.classList.add('on');
    document.body.classList.add('form-open'); // スマホ下部の固定ボタンとフォームが重ならないようにする
    if (sheet && sheet.showModal) {
      if (form.parentNode !== sheet) { sheet.appendChild(form); sheet.appendChild(profile); }
      if (!sheet.open) sheet.showModal();
      track('signup_sheet_open', { job: slug });
    } else {
      document.getElementById('apply').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    setTimeout(function () { if (!form.hidden) document.getElementById('zemail').focus({ preventScroll: true }); }, 350);
  }
  if (sheet) {
    document.getElementById('zsheetx').addEventListener('click', function () { sheet.close(); });
    // 背景（シートの外）を押したら閉じる。
    sheet.addEventListener('click', function (e) { if (e.target === sheet) sheet.close(); });
    sheet.addEventListener('close', function () { document.body.classList.remove('form-open'); });
  }
  // ヘッダーの「無料登録」も、このページではシートを開く。
  document.querySelectorAll('.hd .js-signup').forEach(function (a) {
    a.addEventListener('click', function (e) { if (member()) return; e.preventDefault(); openForm(); });
  });

  // 流入経路（UTM・参照元）を登録データと一緒に保存する。
  var q = new URLSearchParams(location.search);
  ['utm_source', 'utm_medium', 'utm_campaign'].forEach(function (k) { form.elements[k].value = q.get(k) || ''; });
  form.elements.referrer.value = document.referrer || '';

  ['zgo', 'zgo-sp'].forEach(function (id) {
    var a = document.getElementById(id);
    if (!a) return;
    a.addEventListener('click', function (e) {
      // 直接掲載の求人は、登録していなくてもそのまま応募フォームへ（フォームで登録も一緒にする）。
      if (member() || DIRECT) { track('remote_apply_click', { job: slug }); return; }
      e.preventDefault();
      openForm();
    });
  });
  if (location.hash === '#apply' && !member() && !DIRECT) { openForm(); }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    err.textContent = '';
    var email = form.elements.email.value.trim();
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) { err.textContent = '正しいメールアドレスを入力してください'; return; }
    var btn = form.querySelector('button[type=submit]');
    btn.disabled = true;
    // form.action は name="action" の入力欄を指してしまうため、属性から読む。
    fetch(form.getAttribute('action'), { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res || !res.success) { throw new Error(res && res.data && res.data.message ? res.data.message : ''); }
        track('remote_apply_click', { job: slug });
        if (!res.data.created) { location.href = res.data.go; return; }
        if (DIRECT) { track('sign_up', { method: 'remote' }); location.href = res.data.go; return; }
        // はじめて登録した人にだけ、任意のプロフィールを聞いてから応募ページへ進める。
        track('sign_up', { method: 'remote' });
        form.hidden = true;
        profile.hidden = false;
        zbasicCarry(form, profile);
        profile.dataset.go = res.data.go;
        if (sheet && sheet.open) { sheet.scrollTop = 0; } else { profile.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
      })
      .catch(function (x) {
        btn.disabled = false;
        err.textContent = x.message || '登録できませんでした。時間をおいてもう一度お試しください';
      });
  });

  // 学生を選んだときだけ、学年と学校名を出す。
  profile.addEventListener('change', function (e) {
    if (e.target.name === 'role') { stu.hidden = !/生$/.test(e.target.value); }
  });
  profile.addEventListener('submit', function (e) {
    e.preventDefault();
    var btn = profile.querySelector('button[type=submit]');
    btn.disabled = true;
    var go = function () { location.href = profile.dataset.go; };
    fetch(profile.getAttribute('action'), { method: 'POST', body: new FormData(profile), credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function () { track('profile_complete', { job: slug }); }, function () {})
      .then(go, go);
  });
})();
</script>
<?php endif; ?>
</body>
</html>
