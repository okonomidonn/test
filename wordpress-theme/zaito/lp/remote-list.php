<?php
/**
 * まとめ求人の一覧。トップページ（/）として inc/prelaunch.php から、
 * 条件別の一覧（/zaitaku/{slug}/）として inc/remote-jobs.php から（$zaito_list_cond をセットして）読み込む。
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
require_once __DIR__ . '/remote-parts.php';

$zaito_cond    = isset( $zaito_list_cond ) ? zaito_remote_conditions()[ $zaito_list_cond ] : null;
$zaito_jobs    = $zaito_cond ? zaito_remote_condition_jobs( $zaito_list_cond ) : zaito_remote_jobs();
$zaito_actives = zaito_remote_active_conditions();
$zaito_open   = array_values( array_filter( $zaito_jobs, function ( $j ) {
    return empty( $j['closed'] ) && zaito_remote_student_ok( $j );
} ) );
// 大学生には条件が合いにくい求人（社会人経験・実務経験・資格が条件、フルタイム、正社員）。トップでは消さずに、一覧の下に折りたたんで置く。
$zaito_others = $zaito_cond ? array() : array_values( array_filter( $zaito_jobs, function ( $j ) {
    return empty( $j['closed'] ) && ! zaito_remote_student_ok( $j );
} ) );
$zaito_closed = array_values( array_filter( $zaito_jobs, function ( $j ) {
    return ! empty( $j['closed'] );
} ) );

// 条件の書き添えがない求人、報酬が書かれている求人を先に並べる（同じ条件の中では元の順番）。
// トップページでは、その前に大学生が応募しやすい順に並べる（社会人・経験者向けの求人は消さずに下へ）。
// 報酬が書かれていない求人（Wantedlyに多い）は、学生向けでも、報酬が書かれた学生向け・未経験OKの求人のあと（社会人向けの前）に回す。
$zaito_rank = function ( $j ) use ( $zaito_cond ) {
    $unpaid = '' === $j['pay'] || false !== strpos( $j['pay'], '募集ページで確認' );
    if ( $zaito_cond ) {
        return ( empty( $j['caution'] ) ? 0 : 2 ) + ( $unpaid ? 1 : 0 );
    }
    $tier = zaito_remote_student_rank( $j );
    return ( $tier < 3 && $unpaid ? 25 : $tier * 10 ) + ( empty( $j['caution'] ) ? 0 : 2 ) + ( $unpaid ? 1 : 0 );
};
foreach ( $zaito_open as $zaito_i => $zaito_j ) {
    $zaito_open[ $zaito_i ]['_order'] = $zaito_i;
}
usort( $zaito_open, function ( $a, $b ) use ( $zaito_rank ) {
    $d = $zaito_rank( $a ) - $zaito_rank( $b );
    return $d ? $d : $a['_order'] - $b['_order'];
} );

// トップページでは、学生OK・経験なしで始められて時給の高い求人を最初の3件に置く（エンジニア・営業などの「その他」と、時給が書かれていない求人は除く。1社1件まで）。
if ( ! $zaito_cond ) {
    $zaito_cands = array_filter( $zaito_open, function ( $j ) {
        $g = zaito_remote_group( $j['category'] );
        return 0 === zaito_remote_student_rank( $j )
            && zaito_remote_hourly_min( $j['pay'] ) > 0
            && ! in_array( $g[0], array( 'エンジニア', 'その他' ), true );
    } );
    usort( $zaito_cands, function ( $a, $b ) {
        $d = zaito_remote_hourly_min( $b['pay'] ) - zaito_remote_hourly_min( $a['pay'] );
        return $d ? $d : $a['_order'] - $b['_order'];
    } );
    $zaito_picks = array();
    foreach ( $zaito_cands as $zaito_j ) {
        if ( count( $zaito_picks ) < 3 && ! isset( $zaito_picks[ $zaito_j['company'] ] ) ) {
            $zaito_picks[ $zaito_j['company'] ] = $zaito_j['slug'];
        }
    }
    $zaito_front = array();
    $zaito_rest  = array();
    foreach ( $zaito_open as $zaito_j ) {
        if ( in_array( $zaito_j['slug'], $zaito_picks, true ) ) {
            $zaito_j['_pick'] = true;
            $zaito_front[ array_search( $zaito_j['slug'], array_values( $zaito_picks ), true ) ] = $zaito_j;
        } else {
            $zaito_rest[] = $zaito_j;
        }
    }
    ksort( $zaito_front );
    $zaito_open = array_merge( array_values( $zaito_front ), $zaito_rest );

    // 運営がトップに固定した直接掲載の求人（固定の期間中だけ）は、一覧の上の「注目の求人」の枠に出す（2026-12-02 運営の判断）。
    // 一覧では、ほかの求人と同じ並びのまま（同じ求人が上に2回並ばないように、一覧の先頭には動かさない）。
    if ( function_exists( 'zaito_direct_is_pinned' ) ) {
        $zaito_pinned = array_values( array_filter( $zaito_open, 'zaito_direct_is_pinned' ) );
    }
}

// 分類ごとの件数（絞り込みボタンに表示）。
$zaito_groups = array();
foreach ( $zaito_open as $zaito_j ) {
    $zaito_g = zaito_remote_group( $zaito_j['category'] );
    if ( ! isset( $zaito_groups[ $zaito_g[0] ] ) ) {
        $zaito_groups[ $zaito_g[0] ] = array( 'icon' => $zaito_g[1], 'tone' => $zaito_g[2], 'n' => 0 );
    }
    $zaito_groups[ $zaito_g[0] ]['n']++;
}
// 時給の中央値（「地方から働ける理由」に出す）。時給の表示がある募集中の求人だけで数える。
$zaito_hourly = array();
foreach ( $zaito_open as $zaito_j ) {
    if ( preg_match( '/時給\s*([0-9,]+)/u', $zaito_j['pay'], $zaito_m ) ) {
        $zaito_hourly[] = (int) str_replace( ',', '', $zaito_m[1] );
    }
}
sort( $zaito_hourly );
$zaito_median = $zaito_hourly ? $zaito_hourly[ intdiv( count( $zaito_hourly ), 2 ) ] : 0;
$zaito_checked  = max( array_map( function ( $j ) {
    return $j['checked'];
}, $zaito_jobs ) );

if ( $zaito_cond ) {
    $zaito_title = $zaito_cond['title'] . ' | zaito';
    $zaito_desc  = mb_substr( $zaito_cond['body'][0], 0, 110 ) . '（' . count( $zaito_jobs ) . '件・運営が在宅の条件を確認済み）';
    $zaito_canon = zaito_remote_condition_url( $zaito_list_cond );
} else {
    // 「zaito」「ザイト」で検索した人に、このサイトだとすぐ分かるよう、名前を先頭に置く。
    $zaito_title = 'zaito（ザイト）｜大学生専門の完全在宅バイト・長期インターン求人';
    $zaito_desc  = 'zaitoは、大学生専門の完全在宅バイト・長期インターン求人サイトです。研修や会議も含めて出社のない求人だけを載せているので、地方に住んでいても、東京などの会社の仕事に家から応募できます。未経験OK・週1〜2日OKの求人も。事務、カスタマーサポート、SNS運用、ライター、エンジニアなど。';
    $zaito_canon = zaito_remote_url();
}

$zaito_items = array();
foreach ( $zaito_open as $zaito_i => $zaito_j ) {
    $zaito_items[] = array(
        '@type'    => 'ListItem',
        'position' => $zaito_i + 1,
        'url'      => zaito_remote_url( $zaito_j['slug'] ),
        'name'     => $zaito_j['title'] . '（' . $zaito_j['company'] . '）',
    );
}
$zaito_faq    = $zaito_cond && function_exists( 'zaito_remote_condition_faq' ) ? zaito_remote_condition_faq( $zaito_list_cond, $zaito_jobs ) : array();
$zaito_ld     = array(
    '@type'           => 'ItemList',
    'name'            => $zaito_cond ? $zaito_cond['h1'] : '完全在宅の求人',
    'itemListElement' => $zaito_items,
);
if ( $zaito_faq ) {
    $zaito_ld = array(
        '@context' => 'https://schema.org',
        '@graph'   => array(
            $zaito_ld,
            array(
                '@type'      => 'FAQPage',
                'mainEntity' => array_map( function ( $qa ) {
                    return array(
                        '@type'          => 'Question',
                        'name'           => $qa[0],
                        'acceptedAnswer' => array( '@type' => 'Answer', 'text' => trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( str_replace( '</p>', "</p>\n", $qa[1] ) ) ) ) ),
                    );
                }, $zaito_faq ),
            ),
        ),
    );
} else {
    $zaito_ld = array( '@context' => 'https://schema.org' ) + $zaito_ld;
}
// トップページには、zaitoがどんなサイトかを伝える Organization と WebSite も入れる（AIや検索エンジンがサイトの説明に使う）。
if ( ! $zaito_cond ) {
    $zaito_site = array(
        array(
            '@type'         => 'Organization',
            '@id'           => home_url( '/#organization' ),
            'name'          => 'zaito',
            'alternateName' => 'ザイト',
            'url'           => home_url( '/' ),
            'logo'          => get_template_directory_uri() . '/lp/apple-touch-icon.png',
            'image'         => get_template_directory_uri() . '/lp/ogp-student.png',
            'description'   => ZAITO_TAGLINE . '。研修や会議も含めて出社のない、完全在宅の求人だけを掲載しています。',
            'email'         => 'info@zaito-work.com',
            // 公式のSNS。検索エンジンが「zaito」という名前と、このサイト・アカウントを同じものとして結びつける手がかりになる。
            'sameAs'        => array( 'https://www.instagram.com/zaito_work/', 'https://x.com/zaito_work' ),
        ),
        array(
            '@type'       => 'WebSite',
            '@id'         => home_url( '/#website' ),
            'name'        => 'zaito',
            'alternateName' => 'ザイト',
            'url'         => home_url( '/' ),
            'description' => ZAITO_TAGLINE,
            'inLanguage'  => 'ja',
            'audience'    => array( '@type' => 'EducationalAudience', 'educationalRole' => 'student', 'audienceType' => '大学生' ),
            'publisher'   => array( '@id' => home_url( '/#organization' ) ),
        ),
    );
    if ( isset( $zaito_ld['@graph'] ) ) {
        $zaito_ld['@graph'] = array_merge( $zaito_site, $zaito_ld['@graph'] );
    } else {
        unset( $zaito_ld['@context'] );
        $zaito_ld = array( '@context' => 'https://schema.org', '@graph' => array_merge( $zaito_site, array( $zaito_ld ) ) );
    }
}
zaito_remote_head( $zaito_title, $zaito_desc, $zaito_canon, $zaito_ld );

$zaito_card = function ( $j ) {
    $g       = zaito_remote_group( $j['category'] );
    $pay     = zaito_remote_pay_parts( $j['pay'] );
    // カードに出す条件の印（最大4つ）。細かい条件は求人ページに出す。
    $chips = array();
    if ( ! empty( $j['closed'] ) ) {
        $chips[] = array( '募集終了', 'warn' );
    } elseif ( ! zaito_remote_student_ok( $j ) ) {
        $chips[] = array( preg_match( '/週5日|週4〜5日|週4日以上|フルタイム|週30時間以上|実働8時間/u', (string) $j['hours'] ) ? 'フルタイム' : '経験者・社会人向け', 'lvl' );
    }
    if ( ! empty( $j['_pick'] ) || preg_match( '/未経験|経験不問|経験は不問|経験は問わない/u', (string) $j['target'] ) ) {
        $chips[] = array( '未経験OK', 'nb' );
    }
    if ( preg_match( '/学生|大学|全学年/u', (string) $j['target'] ) ) {
        $chips[] = array( '学生歓迎', '' );
    }
    if ( preg_match( '/週([1-3])(?:日|〜)/u', (string) $j['hours'], $m ) ) {
        $chips[] = array( '週' . $m[1] . '日から', '' );
    }
    if ( preg_match( '/1日([1-4])時間/u', (string) $j['hours'], $m ) ) {
        $chips[] = array( '1日' . $m[1] . '時間から', '' );
    }
    $chips  = array_slice( $chips, 0, 4 );
    $where  = false !== mb_strpos( (string) $j['remote'], '全国' ) ? '完全在宅・全国どこからでも' : '完全在宅';
    $listed = ! empty( $j['listed'] ) ? $j['listed'] : $j['checked'];
    ?>
    <li class="card t-<?php echo esc_attr( $g[2] ); ?><?php echo ! empty( $j['closed'] ) ? ' closed' : ''; ?>" data-group="<?php echo esc_attr( $g[0] ); ?>" data-slug="<?php echo esc_attr( $j['slug'] ); ?>"<?php echo zaito_remote_card_attrs( $j ); // 数値と0/1だけ ?>>
      <a href="<?php echo esc_url( zaito_remote_url( $j['slug'] ) ); ?>">
        <div class="body">
          <h2><?php echo esc_html( $j['title'] ); ?></h2>
          <div class="mid">
            <div class="who">
              <span class="co"><?php echo esc_html( $j['company'] ); ?></span>
              <span class="where"><?php echo esc_html( $where ); ?></span>
            </div>
            <span class="th" aria-hidden="true"><span class="ms"><?php echo esc_html( $g[1] ); ?></span><small><?php echo str_replace( '・', '・<wbr>', esc_html( $g[0] ) ); // 職種名は固定の文字列 ?></small></span>
          </div>
          <?php if ( $chips ) : ?>
            <p class="chips"><?php foreach ( $chips as $c ) : ?><span<?php echo $c[1] ? ' class="' . esc_attr( $c[1] ) . '"' : ''; ?>><?php echo esc_html( $c[0] ); ?></span><?php endforeach; ?></p>
          <?php endif; ?>
          <div class="pay">
            <?php if ( $pay ) : ?>
              <span class="u"><?php echo esc_html( $pay[0] ); ?></span><b><?php echo esc_html( $pay[1] ); ?></b><span class="u"><?php echo esc_html( $pay[2] ); ?></span>
            <?php elseif ( '' !== $j['pay'] ) : ?>
              <span class="tx"><?php echo esc_html( $j['pay'] ); ?></span>
            <?php else : ?>
              <span class="none">報酬は募集ページで確認</span>
            <?php endif; ?>
            <?php if ( ! empty( $j['pay_extra'] ) ) : ?><span class="px">＋<?php echo esc_html( $j['pay_extra'] ); ?></span><?php endif; ?>
            <?php if ( ! empty( $j['contract'] ) ) : ?><span class="kt"><?php echo esc_html( preg_replace( '/（.*$/u', '', $j['contract'] ) ); ?></span><?php endif; ?>
          </div>
          <p class="meta"><?php echo esc_html( date_i18n( 'n月j日', strtotime( $listed ) ) ); ?>に掲載</p>
        </div>
      </a>
      <?php if ( empty( $j['closed'] ) ) : ?>
        <button type="button" class="fav u022" data-fav="<?php echo esc_attr( $j['slug'] ); ?>" aria-pressed="false" aria-label="<?php echo esc_attr( $j['title'] ); ?>を保存"><?php echo zaito_u022_heart(); // 固定のSVGのみ ?></button>
      <?php endif; ?>
    </li>
    <?php
};
?>
<body>
<?php
if ( ! $zaito_cond ) :
    // トップページのお知らせの帯（lp/u073.*）。新着は、最後に追加した日から2週間だけ出す。
    $zaito_last  = max( array_map( function ( $j ) {
        return ! empty( $j['listed'] ) ? $j['listed'] : $j['checked'];
    }, $zaito_open ) );
    $zaito_new_n = count( array_filter( $zaito_open, function ( $j ) use ( $zaito_last ) {
        return ( ! empty( $j['listed'] ) ? $j['listed'] : $j['checked'] ) === $zaito_last;
    } ) );
    $zaito_news  = array();
    if ( strtotime( $zaito_last ) >= strtotime( current_time( 'Y-m-d' ) . ' -14 days' ) ) {
        $zaito_news[] = array( '求人を' . $zaito_new_n . '件追加しました', date_i18n( 'n月j日', strtotime( $zaito_last ) ) . '・全' . count( $zaito_open ) . '件', home_url( '/?sort=new#zcards' ) );
    }
    $zaito_news[] = array( '気になる求人を保存できます', 'マイページでいつでも見られます', home_url( '/mypage/' ) );
    $zaito_news[] = array( '時給や学生OKで絞り込み', '押す前に件数が分かります', '#zrefine' );
    $zaito_news[] = array( '出社なしの求人だけを掲載', '運営が確かめていること', home_url( '/kijun/' ) );
    $zaito_news_json = wp_json_encode( $zaito_news, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
    ?>
<link rel="stylesheet" href="<?php echo esc_url( zaito_lp_asset( 'u073.css' ) ); ?>">
<div class="u073" data-items="<?php echo esc_attr( $zaito_news_json ); ?>" data-ver="<?php echo esc_attr( substr( md5( $zaito_news_json ), 0, 10 ) ); ?>"><div>
  <div class="u073-bar" role="region" aria-label="お知らせ" aria-roledescription="切り替わるお知らせ">
    <div class="u073-in">
      <div class="u073-msgs" aria-live="polite"></div>
      <span class="u073-segs" aria-hidden="true"></span>
      <button class="u073-b u073-nx" type="button" aria-label="次のお知らせ"><svg viewBox="0 0 14 14"><path d="M5 3l4 4-4 4"/></svg></button>
      <button class="u073-b u073-x" type="button" aria-label="お知らせを閉じる"><svg viewBox="0 0 14 14"><path d="M3.5 3.5l7 7M10.5 3.5l-7 7"/></svg></button>
    </div>
  </div>
</div></div>
<?php endif; ?>
<?php zaito_remote_header(); ?>

<section class="hero">
  <div class="wrap">
    <div class="hero-in">
      <div class="hero-copy">
        <?php if ( $zaito_cond ) : ?>
          <p class="crumb"><a href="<?php echo esc_url( home_url( '/' ) ); ?>">完全在宅の求人</a> ／ <?php echo esc_html( $zaito_cond['label'] ); ?></p>
          <h1><?php echo esc_html( $zaito_cond['h1'] ); ?></h1>
          <?php foreach ( $zaito_cond['body'] as $zaito_para ) : ?>
            <p><?php echo esc_html( $zaito_para ); ?></p>
          <?php endforeach; ?>
        <?php else : ?>
        <p class="eb-jp">地方の大学生のための、完全在宅バイト</p>
        <h1><em>完全在宅</em>の仕事だけを、<br>集めました。</h1>
        <p>研修も会議も出社なし。運営が1件ずつ確かめた求人だけを載せています。</p>
        <form class="ksearch" role="search" onsubmit="return false">
          <label class="sr" for="zq">キーワードで探す</label>
          <input type="search" id="zq" placeholder="キーワードで探す　例：SNS運用" autocomplete="off" enterkeyhint="search">
          <button type="submit" aria-label="検索"><span class="ms" aria-hidden="true">search</span></button>
        </form>
        <?php endif; ?>
        <a class="alert-link" href="#signup"><span class="ms" aria-hidden="true">notifications</span>新しい在宅求人をメールで受け取る</a>
      </div>
      <?php // 「今日のおすすめ」（lp/reco.js）は 2026-11 にトップから外した。登録・応募が増えた数字が出ず、ChatGPTから来た人の登録が減っていたため。求人メールの点数づけ（inc/reco.php）は今も使っている。 ?>
    </div>

    <?php // スマホでは、職種と条件を「絞り込む」ボタンから下に開く画面（#zfsheet）の中に出す。パソコンではそのまま並べる。 ?>
    <button type="button" class="fopen" id="zfopen" aria-controls="zfsheet" aria-expanded="false"><span class="ms" aria-hidden="true">tune</span>職種・条件で絞り込む<b class="fbadge" id="zfbadge" hidden></b><span class="ms fo-r" aria-hidden="true">expand_more</span></button>
    <div class="fs-bd" id="zfbd" hidden></div>
    <div class="fsheet" id="zfsheet" aria-label="職種・条件で絞り込む">
      <div class="fs-hd"><b>絞り込み</b><button type="button" class="fs-x" id="zfx" aria-label="閉じる"><span class="ms" aria-hidden="true">close</span></button></div>
    <?php if ( ! $zaito_cond && count( $zaito_groups ) > 1 ) : ?>
      <p class="fs-lb">職種</p>
      <div class="filters" role="group" aria-label="職種で絞り込む">
        <button type="button" data-filter="" aria-pressed="true"><span class="ms" aria-hidden="true">apps</span>すべて<small><?php echo esc_html( count( $zaito_open ) ); ?></small></button>
        <?php foreach ( $zaito_groups as $zaito_name => $zaito_g ) : ?>
          <button type="button" class="t-<?php echo esc_attr( $zaito_g['tone'] ); ?>" data-filter="<?php echo esc_attr( $zaito_name ); ?>" aria-pressed="false"><span class="ms" aria-hidden="true"><?php echo esc_html( $zaito_g['icon'] ); ?></span><?php echo esc_html( $zaito_name ); ?><small><?php echo esc_html( $zaito_g['n'] ); ?></small></button>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <div class="refine" id="zrefine" role="group" aria-label="条件で絞り込む">
      <span class="rl">条件</span>
      <div class="qchips">
        <button type="button" data-k="newbie" data-v="1" aria-pressed="false">未経験OK<small></small></button>
        <button type="button" data-k="days" data-v="2" aria-pressed="false">週1〜2日でOK<small></small></button>
        <button type="button" data-k="days" data-v="3" aria-pressed="false">週3日以下<small></small></button>
        <button type="button" data-k="who" data-v="student" aria-pressed="false">学生歓迎<small></small></button>
        <button type="button" data-k="pay" data-v="1200" aria-pressed="false">時給1,200円〜<small></small></button>
        <button type="button" data-k="pay" data-v="1500" aria-pressed="false">時給1,500円〜<small></small></button>
        <button type="button" data-k="pay" data-v="2000" aria-pressed="false">時給2,000円〜<small></small></button>
        <button type="button" class="qfav" data-k="fav" data-v="1" aria-pressed="false"><span class="ms" aria-hidden="true">bookmark</span>保存した求人<small></small></button>
      </div>
    </div>
      <div class="fs-ft">
        <button type="button" class="fs-clear" id="zfclear">クリア</button>
        <button type="button" class="btn btn-p fs-go" id="zfgo"><span id="zfn"><?php echo esc_html( count( $zaito_open ) ); ?></span>件を見る</button>
      </div>
    </div>
  </div>
</section>

<main class="wrap">
  <?php foreach ( ( isset( $zaito_pinned ) ? $zaito_pinned : array() ) as $zaito_fj ) : ?>
    <?php $zaito_fvq = ! empty( $zaito_fj['video_q'] ) ? count( $zaito_fj['video_q'] ) : 0; ?>
    <?php $zaito_fp = zaito_remote_pay_parts( $zaito_fj['pay'] ); ?>
    <section class="ft-job" aria-label="注目の求人">
      <p class="lb">注目の求人<?php echo function_exists( 'zaito_direct_is_urgent' ) && zaito_direct_is_urgent( $zaito_fj ) ? '<span class="kyu">急募</span>' : ''; ?></p>
      <h2><a href="<?php echo esc_url( zaito_remote_url( $zaito_fj['slug'] ) ); ?>"><?php echo esc_html( $zaito_fj['title'] ); ?></a></h2>
      <p class="co"><?php echo esc_html( $zaito_fj['company'] . ( ! empty( $zaito_fj['contract'] ) ? '・' . $zaito_fj['contract'] : '' ) ); ?></p>
      <?php if ( $zaito_fvq ) : ?><p class="pt"><span class="tg">録画面接</span>応募から面接まで、<span class="nw">スマホで約<?php echo (int) zaito_video_total_minutes( $zaito_fj['post_id'] ); ?>分</span></p><?php endif; ?>
      <div class="ft">
        <p class="pay"><?php echo $zaito_fp ? '<span>' . esc_html( $zaito_fp[0] ) . '</span><b>' . esc_html( $zaito_fp[1] ) . '</b><span>' . esc_html( $zaito_fp[2] ) . '</span>' : '<b>' . esc_html( $zaito_fj['pay'] ) . '</b>'; ?><?php if ( ! empty( $zaito_fj['pay_extra'] ) ) : ?><span class="px">＋<?php echo esc_html( $zaito_fj['pay_extra'] ); ?></span><?php endif; ?></p>
        <a class="btn btn-p" href="<?php echo esc_url( zaito_remote_url( $zaito_fj['slug'] ) ); ?>">求人を見る</a>
      </div>
    </section>
  <?php endforeach; ?>
  <div class="count-bar">
    <p class="count" aria-live="polite"><b id="zcount"><?php echo esc_html( count( $zaito_open ) ); ?></b>件の求人<span>・<?php echo esc_html( date_i18n( 'n月j日', strtotime( $zaito_checked ) ) ); ?>に運営が確認</span></p>
    <button type="button" class="clear" id="zclear" hidden><span class="ms" aria-hidden="true">close</span>条件をクリア</button>
    <label class="sort"><span class="sr">並び替え</span><span class="ms" aria-hidden="true">swap_vert</span><select id="zsort">
      <option value="">おすすめ順</option>
      <option value="pay">時給が高い順</option>
      <option value="new">新着順</option>
      <option value="saves">保存数が多い順</option>
    </select></label>
  </div>
  <ul class="cards" id="zcards">
    <?php foreach ( $zaito_open as $zaito_i => $zaito_j ) : ?>
      <?php $zaito_card( $zaito_j ); ?>
      <?php if ( 2 === $zaito_i ) : // 3件目のあとに、スクロールしなくても目に入る登録欄を置く ?>
        <li class="mini-cta" id="zmini">
          <div class="mc-copy">
            <span class="ms" aria-hidden="true">mark_email_unread</span>
            <p><b>希望に合う新着だけ、メールで受け取る</b>メールアドレスだけで登録できます。無料です。</p>
          </div>
          <form id="zminiform" novalidate>
            <label class="sr" for="zminiemail">メールアドレス</label>
            <input type="email" id="zminiemail" required autocomplete="email" inputmode="email" placeholder="example@gmail.com">
            <button type="submit" class="btn btn-p">無料で登録</button>
          </form>
          <p class="err" id="zminierr" role="alert"></p>
        </li>
      <?php endif; ?>
    <?php endforeach; ?>
  </ul>
  <p class="none" id="znone" hidden>条件に合う求人がありません。<button type="button" id="znone-reset">条件をリセット</button></p>

  <?php if ( $zaito_others ) : ?>
    <details class="others">
      <summary><span class="ms" aria-hidden="true">expand_more</span><b>経験者・社会人向けの求人（<?php echo esc_html( count( $zaito_others ) ); ?>件）</b><small>社会人経験や実務経験が条件のもの、フルタイムのものです。学生は応募の条件に合わないことが多いので、分けて載せています。</small></summary>
      <ul class="cards">
        <?php foreach ( $zaito_others as $zaito_j ) { $zaito_card( $zaito_j ); } ?>
      </ul>
    </details>
  <?php endif; ?>

  <?php // 募集が終わった求人は、一覧に出さない（労働局の助言・2026-11-25）。 ?>

  <?php if ( $zaito_faq ) : ?>
    <section class="cond-faq doc" aria-labelledby="cond-faq-title">
      <h2 id="cond-faq-title">大学生の在宅バイト よくある質問</h2>
      <?php foreach ( $zaito_faq as $zaito_qa ) : ?>
        <h3><?php echo esc_html( $zaito_qa[0] ); ?></h3>
        <?php echo wp_kses_post( $zaito_qa[1] ); ?>
      <?php endforeach; ?>
      <p>ほかの質問は<a href="<?php echo esc_url( home_url( '/faq/' ) ); ?>">よくある質問</a>をご覧ください。</p>
    </section>
  <?php endif; ?>

  <?php if ( $zaito_actives ) : ?>
    <nav class="conds" aria-labelledby="conds-title">
      <h2 id="conds-title">条件で探す</h2>
      <div class="conds-list">
      <?php foreach ( $zaito_actives as $zaito_cs => $zaito_cn ) : $zaito_cd = zaito_remote_conditions()[ $zaito_cs ]; ?>
        <a href="<?php echo esc_url( zaito_remote_condition_url( $zaito_cs ) ); ?>"<?php echo isset( $zaito_list_cond ) && $zaito_list_cond === $zaito_cs ? ' aria-current="page"' : ''; ?>><span class="ms" aria-hidden="true"><?php echo esc_html( $zaito_cd['icon'] ); ?></span><?php echo esc_html( $zaito_cd['label'] ); ?><small><?php echo esc_html( $zaito_cn ); ?></small></a>
      <?php endforeach; ?>
      </div>
    </nav>
  <?php endif; ?>

  <?php if ( ! $zaito_cond ) : ?>
  <section class="local" aria-labelledby="local-title">
    <h2 id="local-title">地方の大学生こそ、完全在宅</h2>
    <ul>
      <li><span class="ms" aria-hidden="true">payments</span><b>時給は、会社のある地域の水準</b><span>在宅で働くときも、最低賃金は住んでいる県ではなく、会社の事業場がある都道府県の額で決まります。<?php if ( $zaito_median ) : ?>zaitoの求人の時給は、まん中の値で<?php echo esc_html( number_format( $zaito_median ) ); ?>円です。<?php endif; ?></span></li>
      <li><span class="ms" aria-hidden="true">home</span><b>移動の時間も交通費もゼロ</b><span>バイト先まで車やバスで通う必要がありません。授業の合間や夜の時間も、そのまま働く時間にできます。</span></li>
      <li><span class="ms" aria-hidden="true">work_history</span><b>地元から、都市の会社で経験を</b><span>IT・Web・教育などの会社の仕事に、地元にいながら関われます。就活で話せる経験にもなります。</span></li>
    </ul>
  </section>
  <?php endif; ?>

  <section class="signup-band" id="signup" aria-labelledby="signup-title">
    <div class="sb-copy">
      <span class="ms" aria-hidden="true">mark_email_unread</span>
      <h2 id="signup-title">新しい在宅求人を、<br>メールで受け取る</h2>
      <p>希望に合う新しい求人だけを、メールでお知らせします。登録は無料です。</p>
    </div>
    <div class="sb-form">
      <form id="ztop" method="post" action="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" novalidate>
        <input type="hidden" name="action" value="zaito_remote_register">
        <input type="hidden" name="job" value="">
        <input type="hidden" name="utm_source" value=""><input type="hidden" name="utm_medium" value=""><input type="hidden" name="utm_campaign" value=""><input type="hidden" name="referrer" value="">
        <div class="hp" aria-hidden="true"><label>Webサイト<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
        <?php if ( zaito_social_buttons( '/?signup=done', '登録' ) ) : ?><div class="or-line">または</div><?php endif; ?>
        <?php zaito_remote_basic_fields( 'ztop' ); ?>
        <label for="ztopemail">メールアドレス</label>
        <div class="sb-row">
          <input type="email" id="ztopemail" name="email" required autocomplete="email" inputmode="email" placeholder="example@gmail.com">
          <button type="submit" class="btn btn-p btn-lg">無料で登録する</button>
        </div>
        <p class="legal">登録すると、<a href="<?php echo esc_url( home_url( '/terms/' ) ); ?>">利用規約</a>と<a href="<?php echo esc_url( home_url( '/privacy/' ) ); ?>">プライバシーポリシー</a>に同意したものとみなします。</p>
        <p class="err" id="ztoperr" role="alert"></p>
      </form>
      <form class="profile" id="zprofile" data-steps method="post" action="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" hidden>
        <b>登録できました</b>
        <p>希望に合う求人だけを送るために教えてください。</p>
        <input type="hidden" name="action" value="zaito_remote_profile">
        <?php zaito_remote_profile_fields( true ); ?>
        <button type="submit" class="btn btn-p btn-lg">保存する</button>
        <button type="button" class="skip" id="zskip">答えずに閉じる</button>
      </form>
<link rel="stylesheet" href="<?php echo esc_url( zaito_lp_asset( 'u063.css' ) ); ?>">
<script src="<?php echo esc_url( zaito_lp_asset( 'u063.js' ) ); ?>"></script>
      <div class="sb-done" id="zdone" hidden>
        <span class="ms" aria-hidden="true">check_circle</span>
        <b id="zdonetitle">登録が完了しました</b>
        <p id="zdonetext">確認メールを送りました。メールのリンクを押すと、新しい在宅求人のお知らせが届くようになります。気になる求人は「応募ページへ進む」からそのまま応募できます。</p>
        <?php zaito_share_box( '大学生専門の、出社なしの在宅バイト・インターンだけを集めたサイト', home_url( '/' ), '在宅バイトを探している友達に教える' ); ?>
      </div>
    </div>
  </section>

  <section class="how" aria-labelledby="how-title">
    <h2 id="how-title">zaitoの使い方</h2>
    <ol>
      <li><span class="ms" aria-hidden="true">search</span><b>求人を探す</b><span>載っているのは、運営が出社の有無を確かめた求人だけです。</span></li>
      <li><span class="ms" aria-hidden="true">mail</span><b>無料で登録</b><span>メールアドレスだけで登録でき、新しい求人もお知らせします。</span></li>
      <li><span class="ms" aria-hidden="true">open_in_new</span><b>募集ページから応募</b><span>応募と選考は、各企業の募集ページ（Wantedlyなど）で行います。</span></li>
    </ol>
  </section>

  <a class="biz" href="<?php echo esc_url( home_url( '/for-companies/' ) ); ?>">
    <span><b>在宅で働く人を募集している企業の方へ</b>zaitoへの求人掲載は無料です。求人原稿の作成もお手伝いします。</span>
    <span class="ms" aria-hidden="true">arrow_forward</span>
  </a>

  <div class="disc">
    <b>この一覧について</b><br>
    企業が公開している募集ページをもとに、zaito運営が会社名・職種・報酬・稼働条件・在宅の条件をまとめたものです。応募や選考は各企業の募集ページで行われ、zaitoは応募を受け付けたり取り次いだりしません。募集内容は変わることがあるため、応募前に必ず元のページをご確認ください。一部の求人は、提携している求人サイト（アルバイトEX）の求人で、応募ページへのリンクは提携先を経由します（PR）。掲載内容の修正・削除をご希望の企業の方は、<a href="mailto:info@zaito-work.com">info@zaito-work.com</a> までご連絡ください。
  </div>
</main>

<?php zaito_remote_footer(); ?>
<link rel="stylesheet" href="<?php echo esc_url( zaito_lp_asset( 'u022.css' ) ); ?>">
<script src="<?php echo esc_url( zaito_lp_asset( 'u022.js' ) ); ?>"></script>
<?php if ( ! $zaito_cond ) : ?><script src="<?php echo esc_url( zaito_lp_asset( 'u073.js' ) ); ?>"></script><?php endif; ?>
<div class="sbar" id="zbar" hidden>
  <p><b>新着の在宅求人をメールで</b>登録無料・メールアドレスだけ</p>
  <a class="btn btn-p" href="#signup" id="zbargo">登録する</a>
  <button type="button" class="sbar-x" id="zbarx" aria-label="閉じる"><span class="ms" aria-hidden="true">close</span></button>
</div>
<script>
(function () {
  // 絞り込み: 職種（1つ）＋条件のチップ（応募できる人・時給はどれか1つ、ほかはオン/オフ）＋並び替え。
  // 求人に書かれていない項目（日数が分からないなど）は、その条件を選んだときは出さない。
  // 選んだ条件はURLに残し、共有や戻るボタンでも同じ絞り込みで開けるようにする。
  var list = document.getElementById('zcards');
  var cards = Array.prototype.slice.call(list.querySelectorAll('.card'));
  cards.forEach(function (c, i) { c.dataset.i = i; });
  var groupBtns = document.querySelectorAll('.filters button');
  var chips = document.querySelectorAll('.qchips button');
  var count = document.getElementById('zcount');
  var none = document.getElementById('znone');
  var clearBtn = document.getElementById('zclear');
  var sortSel = document.getElementById('zsort');
  var st = { g: '', who: '', pay: 0, days: 0, newbie: 0, fav: 0, q: '' };
  var qIn = document.getElementById('zq');
  // キーワード検索のために、各カードの文字（職種・タイトル・会社名・条件）を小文字で持っておく。
  cards.forEach(function (c) { c.dataset.text = c.textContent.replace(/\s+/g, ' ').toLowerCase(); });
  function favs() { try { return JSON.parse(localStorage.getItem('zaito_favs') || '[]'); } catch (e) { return []; } }
  function match(d, s, saved) {
    return (!s.g || d.group === s.g)
      && (!s.who || (s.who === 'student' ? d.student === '1' : d.adult === '1'))
      && (!s.pay || +d.pay >= s.pay)
      && (!s.days || (+d.days > 0 && +d.days <= s.days))
      && (!s.newbie || d.newbie === '1')
      && (!s.fav || saved.indexOf(d.slug) !== -1)
      && (!s.q || s.q.split(' ').every(function (w) { return !w || (d.text || '').indexOf(w) !== -1; }));
  }
  function countWith(patch, saved) {
    var s = Object.assign({}, st, patch), n = 0;
    cards.forEach(function (c) { if (match(c.dataset, s, saved)) n++; });
    return n;
  }
  function sortCards() {
    var by = sortSel.value;
    var sorted = cards.slice().sort(function (a, b) {
      var x = a.dataset, y = b.dataset;
      if (by === 'pay' && +y.pay !== +x.pay) return +y.pay - +x.pay;
      if (by === 'new' && +y.listed !== +x.listed) return +y.listed - +x.listed;
      if (by === 'saves' && +y.saves !== +x.saves) return +y.saves - +x.saves;
      return x.i - y.i;
    });
    sorted.forEach(function (c) { list.appendChild(c); });
  }
  function apply(push) {
    var saved = favs(), n = 0, shown = [];
    list.querySelectorAll('.card').forEach(function (c) {
      var show = match(c.dataset, st, saved);
      c.style.display = show ? '' : 'none';
      if (show) { n++; shown.push(c); }
    });
    // 登録の案内は、表示中の3件目のあとに置き直す（少ないときは最後）。
    var mini = document.getElementById('zmini');
    if (mini) {
      var anchor = shown[Math.min(2, shown.length - 1)];
      if (anchor) anchor.after(mini); else list.appendChild(mini);
    }
    count.textContent = n;
    if (none) none.hidden = n > 0;
    groupBtns.forEach(function (b) {
      var g = b.getAttribute('data-filter');
      b.setAttribute('aria-pressed', g === st.g ? 'true' : 'false');
      var sm = b.querySelector('small');
      if (sm) sm.textContent = countWith({ g: g }, saved);
    });
    // 条件のチップには「押したら何件になるか」を出し、0件になるものは薄くする。
    chips.forEach(function (b) {
      var k = b.getAttribute('data-k'), v = b.getAttribute('data-v');
      var on = String(st[k]) === v;
      var p = {}; p[k] = k === 'who' ? v : +v;
      var c = on ? n : countWith(p, saved);
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
      b.querySelector('small').textContent = c;
      b.classList.toggle('zero', !on && c === 0);
    });
    var active = st.g || st.who || st.pay || st.days || st.newbie || st.fav || st.q;
    clearBtn.hidden = !active;
    // スマホの絞り込み画面：選んでいる数と、件数を出す。
    var fn = document.getElementById('zfn'), fb = document.getElementById('zfbadge');
    if (fn) fn.textContent = n;
    if (fb) { var k = ['g', 'who', 'pay', 'days', 'newbie', 'fav'].filter(function (x) { return st[x]; }).length; fb.textContent = k; fb.hidden = !k; }
    if (push !== false && window.history.replaceState) {
      var q = new URLSearchParams(location.search);
      ['g', 'who', 'pay', 'days', 'newbie', 'fav'].forEach(function (k) { if (st[k]) q.set(k, st[k]); else q.delete(k); });
      if (sortSel.value) q.set('sort', sortSel.value); else q.delete('sort');
      var qs = q.toString();
      history.replaceState(null, '', location.pathname + (qs ? '?' + qs : '') + location.hash);
    }
  }
  groupBtns.forEach(function (b) {
    b.addEventListener('click', function () { st.g = b.getAttribute('data-filter'); apply(); });
  });
  chips.forEach(function (b) {
    b.addEventListener('click', function () {
      var k = b.getAttribute('data-k'), v = b.getAttribute('data-v');
      var val = k === 'who' ? v : +v;
      st[k] = String(st[k]) === v ? (k === 'who' ? '' : 0) : val;
      apply();
      track('job_filter', { filter: k, value: String(st[k]) });
    });
  });
  sortSel.addEventListener('change', function () { sortCards(); apply(); track('job_sort', { sort: sortSel.value || 'default' }); });
  function reset() { st = { g: '', who: '', pay: 0, days: 0, newbie: 0, fav: 0, q: '' }; if (qIn) qIn.value = ''; apply(); }
  if (qIn) {
    var qT;
    qIn.addEventListener('input', function () { clearTimeout(qT); qT = setTimeout(function () { st.q = qIn.value.trim().toLowerCase().replace(/\s+/g, ' '); apply(); }, 150); });
    qIn.form.addEventListener('submit', function () { st.q = qIn.value.trim().toLowerCase().replace(/\s+/g, ' '); apply(); if (st.q) { track('job_search', { q: st.q.slice(0, 40) }); document.querySelector('.count-bar').scrollIntoView({ behavior: 'smooth', block: 'start' }); } });
  }
  clearBtn.addEventListener('click', reset);
  (function sheet() {
    var sh = document.getElementById('zfsheet'), op = document.getElementById('zfopen'), bd = document.getElementById('zfbd');
    if (!sh || !op) return;
    function open() {
      sh.classList.add('open'); bd.hidden = false; op.setAttribute('aria-expanded', 'true');
      sh.setAttribute('role', 'dialog'); sh.setAttribute('aria-modal', 'true');
      document.documentElement.classList.add('fs-lock');
      document.getElementById('zfx').focus({ preventScroll: true });
      track('filter_sheet_open', {});
    }
    function close(toList) {
      if (!sh.classList.contains('open')) return;
      sh.classList.remove('open'); bd.hidden = true; op.setAttribute('aria-expanded', 'false');
      sh.removeAttribute('role'); sh.removeAttribute('aria-modal');
      document.documentElement.classList.remove('fs-lock');
      if (toList) document.querySelector('.count-bar').scrollIntoView({ block: 'start' }); else op.focus({ preventScroll: true });
    }
    op.addEventListener('click', open);
    bd.addEventListener('click', function () { close(false); });
    document.getElementById('zfx').addEventListener('click', function () { close(false); });
    document.getElementById('zfgo').addEventListener('click', function () { close(true); });
    document.getElementById('zfclear').addEventListener('click', reset);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(false); });
    // 画面の幅が広がったら（パソコン表示になったら）閉じる。
    window.matchMedia('(min-width:641px)').addEventListener('change', function (m) { if (m.matches) close(false); });
  })();
  document.getElementById('znone-reset').addEventListener('click', reset);
  // ♡を押したら、保存した求人の件数・絞り込みを更新する。
  document.addEventListener('click', function (e) {
    if (e.target.closest && e.target.closest('[data-fav]')) setTimeout(function () { apply(false); }, 0);
  });
  // おすすめ（lp/reco.js）で保存したときも同じ。
  document.addEventListener('zaito:favs', function () { apply(false); });
  (function restore() {
    var q = new URLSearchParams(location.search);
    var groups = Array.prototype.map.call(groupBtns, function (b) { return b.getAttribute('data-filter'); });
    if (q.get('g') && groups.indexOf(q.get('g')) !== -1) st.g = q.get('g');
    if (q.get('who') === 'student') st.who = 'student';
    ['pay', 'days', 'newbie', 'fav'].forEach(function (k) {
      var v = +q.get(k);
      if (document.querySelector('.qchips [data-k="' + k + '"][data-v="' + v + '"]')) st[k] = v;
    });
    if (['pay', 'new', 'saves'].indexOf(q.get('sort')) >= 0) { sortSel.value = q.get('sort'); sortCards(); }
    apply(false);
  })();
  // 新着求人のメール登録（トップページ）
  var top = document.getElementById('ztop');
  var profile = document.getElementById('zprofile');
  var stu = profile.querySelector('.stu');
  var done = document.getElementById('zdone');
  var terr = document.getElementById('ztoperr');
  function track(name, params) { if (window.zaitoFb) { window.zaitoFb(name); } if (typeof window.gtag === 'function') { window.gtag('event', name, params); } }
  function showDone(title, text) {
    top.hidden = true; profile.hidden = true; done.hidden = false;
    if (title) document.getElementById('zdonetitle').textContent = title;
    if (text) document.getElementById('zdonetext').textContent = text;
  }
  if (/(?:^|;\s*)zaito_m=1/.test(document.cookie)) {
    showDone('登録済みです', '新しい在宅求人が入ったら、登録したメールアドレスにお知らせします。');
  }
  var q = new URLSearchParams(location.search);
  // Google・LINEで登録して戻ってきたときは、ページの上のまま「登録できました」を画面下に出す（ページ下の登録欄へは移らない）。
  if (q.get('signup') === 'done') {
    try { history.replaceState(null, '', location.pathname + location.search.replace(/([?&])signup=done&?/, '$1').replace(/[?&]$/, '') + location.hash); } catch (x) {}
    var toast = document.createElement('div');
    toast.className = 'sbar';
    toast.setAttribute('role', 'status');
    toast.innerHTML = '<p><b>登録できました</b>新しい在宅求人をメールでお知らせします</p><button type="button" class="btn btn-p">希望の条件を教える</button><button type="button" class="sbar-x" aria-label="閉じる"><span class="ms" aria-hidden="true">close</span></button>';
    document.body.appendChild(toast);
    document.body.classList.add('has-sbar');
    var closeToast = function () { toast.remove(); document.body.classList.remove('has-sbar'); };
    toast.querySelector('.sbar-x').addEventListener('click', closeToast);
    toast.querySelector('.btn').addEventListener('click', function () {
      closeToast();
      top.hidden = true; done.hidden = true; profile.hidden = false;
      document.getElementById('signup').scrollIntoView({ behavior: 'smooth' });
      track('profile_open', { from: 'social' });
    });
  }
  ['utm_source', 'utm_medium', 'utm_campaign'].forEach(function (k) { top.elements[k].value = q.get(k) || ''; });
  top.elements.referrer.value = document.referrer || '';
  var mini = document.getElementById('zmini');
  var bar = document.getElementById('zbar');
  // ヘッダーの「無料登録」は、ページ下の登録欄へ移ってメールアドレスの入力欄を選ぶ。
  document.querySelectorAll('.hd .js-signup').forEach(function (a) {
    a.addEventListener('click', function (e) {
      e.preventDefault();
      document.getElementById('signup').scrollIntoView({ behavior: 'smooth' });
      setTimeout(function () { if (!top.hidden) top.elements.email.focus({ preventScroll: true }); }, 500);
      track('signup_header_click', {});
    });
  });
  var isEmail = function (v) { return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v); };
  <?php echo zaito_remote_basic_check_js(); // 固定のJSのみ ?>
  // 下の登録欄・求人3件目のあとの登録欄のどちらからでも、同じフォーム(#ztop)で送る。
  function register(btn, err, method, after) {
    btn.disabled = true;
    // form.action は name="action" の入力欄を指してしまうため、属性から読む。
    fetch(top.getAttribute('action'), { method: 'POST', body: new FormData(top), credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res || !res.success) { throw new Error(res && res.data && res.data.message ? res.data.message : ''); }
        if (bar) { bar.hidden = true; }
        if (!res.data.created) { showDone('登録済みです', 'このメールアドレスはすでに登録されています。新しい在宅求人が入ったらお知らせします。'); after(false); return; }
        track('sign_up', { method: method });
        top.hidden = true; profile.hidden = false;
        zbasicCarry(top, profile);
        after(true);
      })
      .catch(function (x) {
        btn.disabled = false;
        var msg = x.message || '登録できませんでした。時間をおいてもう一度お試しください';
        // 一覧の途中の小さな登録欄（メールアドレスだけ）から、まだ登録のない人が送ったときは、名前と学校名をページ下の登録欄で入れてもらう。
        if (err !== terr && /^(お名前|学校名)/.test(msg) && top.elements.name_last) {
          err.textContent = '';
          terr.textContent = 'お名前と学校名を入れて、登録を続けてください';
          document.getElementById('signup').scrollIntoView({ behavior: 'smooth' });
          setTimeout(function () { top.elements.name_last.focus({ preventScroll: true }); }, 500);
          track('signup_inline_continue', {});
          return;
        }
        err.textContent = msg;
      });
  }
  top.addEventListener('submit', function (e) {
    e.preventDefault();
    terr.textContent = '';
    if (!isEmail(top.elements.email.value.trim())) { terr.textContent = '正しいメールアドレスを入力してください'; return; }
    // 名前・学校名が空でも送る（すでに登録のある人はメールアドレスだけで入れる。まだの人はサーバーが理由を返す）。
    register(top.querySelector('button[type=submit]'), terr, 'top', function () {});
  });
  if (mini) {
    var mform = document.getElementById('zminiform');
    var merr = document.getElementById('zminierr');
    mform.addEventListener('submit', function (e) {
      e.preventDefault();
      merr.textContent = '';
      var v = document.getElementById('zminiemail').value.trim();
      if (!isEmail(v)) { merr.textContent = '正しいメールアドレスを入力してください'; return; }
      top.elements.email.value = v;
      register(mform.querySelector('button'), merr, 'inline', function (created) {
        // 一覧を読んでいる途中なので、ページ下の登録欄へは自動で移らない（長い距離を一気にスクロールしてしまうため）。
        // 希望条件の質問は、押した人だけ下の登録欄へ案内する。
        mini.innerHTML = '<div class="mc-copy"><span class="ms" aria-hidden="true">check_circle</span><p><b>' + (created ? '登録できました' : '登録済みです') + '</b>' + (created ? '確認メールのリンクを押すと、新着のお知らせが届くようになります。' : '新しい完全在宅の求人が入ったら、メールでお知らせします。') + (created ? '<br><button type="button" class="mc-more">希望の条件を教える（任意）</button>' : '') + '</p></div>';
        var more = mini.querySelector('.mc-more');
        if (more) {
          more.addEventListener('click', function () {
            document.getElementById('signup').scrollIntoView({ behavior: 'smooth' });
            track('profile_open', { from: 'inline' });
          });
        }
      });
    });
  }
  // 広告から来た未登録の人には、画面の下に登録への帯を出す（登録欄が見えている間と、閉じたあとは出さない）。
  var member = /(?:^|;\s*)zaito_m=1/.test(document.cookie);
  var fromAd = q.get('utm_medium') === 'paid';
  try { if (fromAd) { sessionStorage.setItem('zaito_ad', '1'); } fromAd = fromAd || sessionStorage.getItem('zaito_ad') === '1'; } catch (x) {}
  if (member && mini) { mini.remove(); mini = null; }
  var closed = false;
  try { closed = sessionStorage.getItem('zaito_bar_x') === '1'; } catch (x) {}
  // 画面下の登録ボタンは、未登録の人全員に出す（スマホでは登録欄がページのかなり下にあり、たどり着く人が少ないため）。
  if (bar && !member && !closed) {
    var band = document.getElementById('signup');
    var inView = false;
    var sync = function () { bar.hidden = inView || window.scrollY < 300; document.body.classList.toggle('has-sbar', !bar.hidden); };
    if ('IntersectionObserver' in window) {
      new IntersectionObserver(function (es) { inView = es[0].isIntersecting; sync(); }).observe(band);
    }
    window.addEventListener('scroll', sync, { passive: true });
    sync();
    document.getElementById('zbargo').addEventListener('click', function (e) {
      e.preventDefault();
      band.scrollIntoView({ behavior: 'smooth' });
      setTimeout(function () { top.elements.email.focus({ preventScroll: true }); }, 500);
      track('signup_bar_click', {});
    });
    document.getElementById('zbarx').addEventListener('click', function () {
      bar.hidden = true; document.body.classList.remove('has-sbar');
      window.removeEventListener('scroll', sync);
      try { sessionStorage.setItem('zaito_bar_x', '1'); } catch (x) {}
    });
  }
  profile.addEventListener('change', function (e) {
    if (e.target.name === 'role') { stu.hidden = !/生$/.test(e.target.value); }
  });
  profile.addEventListener('submit', function (e) {
    e.preventDefault();
    profile.querySelector('button[type=submit]').disabled = true;
    fetch(profile.getAttribute('action'), { method: 'POST', body: new FormData(profile), credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function () { track('profile_complete', { from: 'top' }); }, function () {})
      .then(function () { showDone(); });
  });
  document.getElementById('zskip').addEventListener('click', function () { showDone(); });
})();
</script>
</body>
</html>
