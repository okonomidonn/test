<?php
/**
 * 記事「在宅でできるイラスト・デザインの仕事」の本文。件数・求人例は、掲載中のデザイン・動画の求人から毎回つくる。
 * 2026-12-13 追加。運営者「絵を描く仕事も入れたい。藝大の友達がそういうのを探している」。美大・藝大生など、絵や制作のスキルを活かしたい学生向け。
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$zaito_djobs = zaito_guide_jobs( function ( $j ) {
    return 'デザイン・動画' === zaito_remote_group( $j['category'] )[0]
        || (bool) preg_match( '/イラスト|作画/u', $j['category'] );
} );
$zaito_is   = function ( $re ) {
    return function ( $j ) use ( $re ) {
        return (bool) preg_match( $re, $j['title'] . $j['category'] );
    };
};
$zaito_illust = array_values( array_filter( $zaito_djobs, $zaito_is( '/イラスト|作画|アニメ|キャラクター/u' ) ) );
$zaito_motion = array_values( array_filter( $zaito_djobs, function ( $j ) use ( $zaito_is, $zaito_illust ) {
    return ! in_array( $j, $zaito_illust, true ) && $zaito_is( '/動画|モーション|映像/u' )( $j );
} ) );
$zaito_design = array_values( array_filter( $zaito_djobs, function ( $j ) use ( $zaito_illust, $zaito_motion ) {
    return ! in_array( $j, $zaito_illust, true ) && ! in_array( $j, $zaito_motion, true );
} ) );
$zaito_piece = array_values( array_filter( $zaito_djobs, function ( $j ) {
    return (bool) preg_match( '/成果報酬|1枚|案件ごと/u', $j['pay'] . $j['contract'] );
} ) );
?>
<p class="lead">絵を描くこと、デザインをすること、映像をつくることは、家でできる仕事にしやすい分野です。美大・藝大生のように制作を学んでいる学生なら、授業や自分の作品づくりと両立しながら、スキルをそのまま仕事にできます。ここでは、zaitoに掲載中の出社なしの求人を、仕事の種類ごとに紹介します。</p>

<?php
zaito_guide_stats( array(
    array( count( $zaito_djobs ), '件', '出社なしのイラスト・デザイン・動画の求人' ),
    array( count( $zaito_illust ), '件', 'そのうちイラスト・作画の求人' ),
    array( count( $zaito_piece ), '件', '1枚・1案件ごとに報酬が決まる求人' ),
), 'zaitoに掲載中の、出社なしで学生が応募できる求人から集計しています（' . date_i18n( 'Y年n月j日' ) . '時点）。' );

zaito_guide_summary( array(
    '仕事は大きく<b>イラスト・作画</b>、<b>デザイン</b>、<b>動画・モーション</b>の3つ',
    'イラストの求人では、<b>作品（ポートフォリオ）の提出</b>が選考の中心になる',
    '業務委託の仕事は、<b>報酬の決まり方・著作権・確定申告</b>を応募前に確かめる',
) );
zaito_guide_toc( array(
    array( 'illust', 'イラスト・作画の仕事' ),
    array( 'design', 'デザインの仕事' ),
    array( 'motion', '動画・モーションの仕事' ),
    array( 'portfolio', 'ポートフォリオの準備' ),
    array( 'check', '業務委託で働く前に確かめたい4つのこと' ),
) );
?>

<h2 id="illust">イラスト・作画の仕事</h2>
<?php
if ( $zaito_illust ) {
    zaito_guide_kind( 'illust-list', 'イラスト・作画', 'アニメや漫画動画のキャラクター・背景、SNSに投稿するイラストなどを描く仕事です。1枚や1案件ごとに報酬が決まる業務委託の求人が多く、描くペースを自分で決めやすいのが特徴です。', $zaito_illust, array(), 6 );
} else {
    echo '<p>いま掲載中の、イラスト・作画の求人はありません。</p>';
}
zaito_guide_note( 'point', '絵柄が合うかで選ぶ', 'イラストの求人は、作品の世界観に合わせて描くことが多いです。求人ページにある作品例を見て、自分の得意な絵柄に近いものを選ぶと、選考でも仕事でも力を出しやすくなります。' );
?>

<h2 id="design">デザインの仕事</h2>
<?php
if ( $zaito_design ) {
    zaito_guide_kind( 'design-list', 'デザイン', 'Webサイトやアプリの画面、広告のバナー、YouTubeのサムネイル、SNS投稿の画像などをつくる仕事です。', zaito_guide_by_pay( $zaito_design ), array(), 6 );
} else {
    echo '<p>いま掲載中の、デザインの求人はありません。</p>';
}
?>

<h2 id="motion">動画・モーションの仕事</h2>
<?php
if ( $zaito_motion ) {
    zaito_guide_kind( 'motion-list', '動画・モーション', 'ショート動画の撮影・編集や、アプリの画面の動き（モーション）をつくる仕事です。Premiere ProやAfter Effectsなどのソフトを使うことが多いです。', zaito_guide_by_pay( $zaito_motion ), array(), 6 );
} else {
    echo '<p>いま掲載中の、動画・モーションの求人はありません。</p>';
}
?>

<h2 id="portfolio">ポートフォリオの準備</h2>
<?php
zaito_guide_cards( array(
    array( '応募する仕事に近い作品を先に', 'キャラクターの求人ならキャラクター、背景の求人なら背景、というように、応募する仕事に近い作品を最初に並べます。数より、求人に合った作品が何点あるかが見られます。' ),
    array( '授業や個人の制作も載せてよい', '仕事の経験がなくても、授業の課題や自分で描いた作品で応募できる求人があります。いつ、何のために、どのソフトで作ったかを一言ずつ添えると伝わりやすくなります。' ),
    array( 'URLで見られる形にしておく', 'pixiv・X・Instagram・ポートフォリオサイトなど、URLを送れば見られる形にしておくと、応募がすぐにできます。大きなファイルを送るときは、ダウンロードの期限に気をつけましょう。' ),
    array( '使えるソフトを書く', 'Photoshop、CLIP STUDIO PAINT、Illustrator、After Effectsなど、使えるソフトと使ってきた年数を書いておきます。ソフトの経験年数を条件にしている求人もあります。' ),
) );
?>

<h2 id="check">業務委託で働く前に確かめたい4つのこと</h2>
<?php
zaito_guide_cards( array(
    array( '報酬の決まり方', '時給なのか、1枚・1案件ごとなのかを確かめます。1枚ごとの報酬なら、1枚にどれくらい時間がかかりそうかを考えて、時給に直すといくらになるかを見ておくと安心です。' ),
    array( '描いた絵の著作権', '描いた絵の権利が会社に移るのか、自分の作品として公開してよいのかは、仕事によって違います。ポートフォリオに載せてよいかも、契約の前に聞いておきましょう。' ),
    array( 'テストや試し作業の扱い', '選考のときに、テストの作品や試しの作業をお願いされることがあります。そのぶんの報酬が出るかどうかは、求人ページか面談で確かめます。' ),
    array( '確定申告と扶養', '業務委託の報酬は、アルバイトの給料とは扱いが違い、金額によっては自分で確定申告が必要になります。親の扶養に入っている人は、年間の金額にも気をつけましょう。' ),
) );
zaito_guide_note( 'warn', '扱う作品の内容も確かめる', '漫画やイラストの仕事には、成人向けの作品を扱うものもあります。どんな作品を描くのかは、応募の前に求人ページや面談で確かめましょう。' );
zaito_guide_note( 'point', '税金と扶養のくわしい話', '業務委託の報酬があるときの考え方は、<a href="' . esc_url( zaito_guide_url( 'daigakusei-fuyou-zaitaku' ) ) . '">大学生の在宅バイトと扶養の壁</a>にまとめています。' );
?>

<?php zaito_guide_cta( 'デザイン・動画の求人をすべて見る', '新しい求人が入ったら、この一覧にも追加されます。', home_url( '/zaitaku/design/' ), 'デザイン・動画の求人を見る' ); ?>
