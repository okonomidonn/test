<?php
/**
 * 記事「授業と両立できる在宅バイト」の本文。件数・求人例は、掲載中の求人の「働く時間」（hours）から毎回つくる。
 * 2026-12-11 追加。ChatGPT から来る学生が多く、授業との両立は学生がいちばん気にすることなので、答えになるページを用意した。
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$zaito_all   = zaito_guide_jobs( '__return_true' );
$zaito_conds = zaito_remote_conditions();
$zaito_h     = function ( $j ) {
    return (string) $j['hours'];
};
// 夜に働ける（20時以降まで入れる時間帯か、「夜」「深夜」と書かれている）。9〜18時・10〜19時などの日中の求人は入れない
$zaito_night = array_values( array_filter( $zaito_all, function ( $j ) use ( $zaito_h ) {
    return (bool) preg_match( '/[〜～~\-－]\s*(2[0-4])(:\d\d|時)|夜|(1[89]|2[0-3])(時|:\d\d)(以降|から|〜|～)/u', $zaito_h( $j ) );
} ) );
// 土日に働ける（「土日祝休み」「平日のみ」は除く）
$zaito_weekend = array_values( array_filter( $zaito_all, function ( $j ) use ( $zaito_h ) {
    $h = $zaito_h( $j );
    return (bool) preg_match( '/土日|週末|土曜|日曜/u', $h ) && ! preg_match( '/土日祝?(は)?休み|平日のみ|土日.{0,2}(不可|なし)/u', $h );
} ) );
// 働く時間を自分で決めやすい（時間自由・好きな時間など）
$zaito_free = array_values( array_filter( $zaito_all, function ( $j ) use ( $zaito_h ) {
    return (bool) preg_match( '/自由|好きな時間|いつでも|選べ|問わ|裁量/u', $zaito_h( $j ) );
} ) );
// 短い時間から（条件「短時間」と同じ判定）
$zaito_short = isset( $zaito_conds['tanjikan'] )
    ? array_values( array_filter( $zaito_all, $zaito_conds['tanjikan']['match'] ) )
    : array();
?>
<p class="lead">在宅バイトは通勤がないぶん、授業のあとや空きコマ、土日に入れやすい働き方です。ただ、平日の日中しか働けない求人や、週の最低時間が長い求人もあります。ここでは、zaitoに掲載中の出社なしの求人を、働ける時間帯ごとに分けて紹介します。</p>

<?php
zaito_guide_stats( array(
    array( count( $zaito_night ), '件', '夜（20時以降）にも入れる求人' ),
    array( count( $zaito_weekend ), '件', '土日にも働ける求人' ),
    array( count( $zaito_free ), '件', '働く時間を自分で決めやすい求人' ),
), 'zaitoに掲載中の、出社なしで学生が応募できる求人の「働く時間」から集計しています（' . date_i18n( 'Y年n月j日' ) . '時点）。' );

zaito_guide_summary( array(
    '授業のあとに働くなら、<b>夜（20時以降）も入れる求人</b>を選ぶ',
    '平日に入りにくい人は、<b>土日に働ける求人</b>や、<b>時間を自分で決められる求人</b>が合う',
    '応募の前に、<b>週の最低日数・時間</b>と、<b>平日の日中に連絡が必要か</b>を確かめる',
) );
zaito_guide_toc( array(
    array( 'night', '授業のあと（夜）に働ける求人' ),
    array( 'weekend', '土日に働ける求人' ),
    array( 'free', '働く時間を自分で決めやすい求人' ),
    array( 'short', '週の時間が短い求人' ),
    array( 'check', '応募の前に確かめたい5つのこと' ),
) );
?>

<h2 id="night">授業のあと（夜）に働ける求人</h2>
<?php
if ( $zaito_night ) {
    zaito_guide_kind( 'night-list', '夜にも入れる求人', '働ける時間帯が20時以降まである求人や、夜のシフトがある求人です。授業が終わってから家で働けます。', zaito_guide_by_pay( $zaito_night ), array(), 6 );
} else {
    echo '<p>いま掲載中の、夜に入れる求人はありません。</p>';
}
zaito_guide_note( 'point', '夜の時間帯は、仕事によって向き不向きがある', '電話をかける仕事は、相手が会社の場合、夜はつながりにくいことがあります。夜に働きたいなら、文章を書く仕事や、データの入力・確認など、一人で進められる仕事のほうが時間を選びやすいです。' );
?>

<h2 id="weekend">土日に働ける求人</h2>
<?php
if ( $zaito_weekend ) {
    zaito_guide_kind( 'weekend-list', '土日にも働ける求人', '働く時間に、土日も入れると書かれている求人です。平日は授業やサークルで埋まっている人に向いています。', zaito_guide_by_pay( $zaito_weekend ), array(), 6 );
} else {
    echo '<p>いま掲載中の、土日に働ける求人はありません。</p>';
}
?>

<h2 id="free">働く時間を自分で決めやすい求人</h2>
<?php
if ( $zaito_free ) {
    zaito_guide_kind( 'free-list', '時間の自由がきく求人', '決まった時間帯の中で好きな時間に入れる、または時間を自分で決められると書かれている求人です。週ごとに時間割が変わる人や、テスト期間に減らしたい人に向いています。', zaito_guide_by_pay( $zaito_free ), array(), 6 );
} else {
    echo '<p>いま掲載中の、時間を自分で決めやすい求人はありません。</p>';
}
?>

<h2 id="short">週の時間が短い求人</h2>
<?php
if ( $zaito_short ) {
    zaito_guide_kind( 'short-list', '短い時間から働ける求人', '週の日数や1日の時間が少なめから始められる求人です。初めての在宅バイトで、まずは少しずつ慣れたい人に向いています。', zaito_guide_by_pay( $zaito_short ), array(), 6 );
} else {
    echo '<p>いま掲載中の、短い時間から働ける求人はありません。</p>';
}
?>

<h2 id="check">応募の前に確かめたい5つのこと</h2>
<?php
zaito_guide_cards( array(
    array( '週の最低日数と時間', '「週2日・1日3時間から」のように、最低限の働く時間が決まっている求人が多いです。時間割を見ながら、授業のある週でも続けられるかを考えておきましょう。' ),
    array( '平日の日中に連絡が必要か', '働くのは夜でも、研修や打ち合わせ、チャットへの返信が平日の日中にある求人もあります。授業中に連絡が来ても大丈夫かを確かめましょう。' ),
    array( 'テスト期間や長期休みの扱い', 'テスト期間にシフトを減らせるか、春休みや夏休みに多く入れるかは、求人によって違います。気になる場合は、面接のときに聞いておくと安心です。' ),
    array( 'どのくらい続ける前提か', '3か月以上、6か月以上など、続ける期間が条件になっている求人があります。卒業や留学の予定がある人は先に確かめましょう。' ),
    array( '時間の記録のしかた', '在宅では、働いた時間を自分で記録して報告することが多いです。何分単位で記録するか、休憩の扱いがどうなるかも見ておきましょう。' ),
) );
zaito_guide_note( 'point', '仕事の内容で探すなら', '職種ごとの仕事内容と時給は、<a href="' . esc_url( zaito_guide_url( 'daigakusei-zaitaku-baito' ) ) . '">大学生におすすめの在宅バイト</a>にまとめています。' );
?>

<?php zaito_guide_cta( '出社なしの求人をすべて見る', '時給・週の日数・学生OKなどで絞り込めます。', home_url( '/' ), '求人一覧を見る' ); ?>
