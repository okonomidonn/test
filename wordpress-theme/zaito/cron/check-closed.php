<?php
/**
 * サーバーのCronから毎日動かす：まとめ求人の募集終了チェック（inc/job-check.php）と、30日たった面接動画の削除。
 * ブラウザからは動かさない（コマンドラインのときだけ動く）。
 * Cronのコマンド: /usr/bin/php8.3 zaito-work.com/public_html/wp-content/themes/zaito/cron/check-closed.php
 */
if ( 'cli' !== PHP_SAPI ) {
    http_response_code( 404 );
    exit;
}
// コマンドラインでは https で動いていると分からないため、メールのリンクが http になる。本番と同じく https として動かす。
$_SERVER['HTTPS']     = 'on';
$_SERVER['HTTP_HOST'] = 'zaito-work.com';
define( 'WP_USE_THEMES', false );
require dirname( __DIR__, 4 ) . '/wp-load.php';
set_time_limit( 0 );
$r = zaito_job_check_run();
echo 'checked ' . $r['checked'] . ', closed ' . count( $r['new_closed'] ) . ', notes ' . count( $r['notes'] ) . "\n";
// 動画で答える応募：応募から30日たった動画を消す（inc/video-interview.php）。件数だけ出す。
if ( function_exists( 'zaito_video_purge' ) ) {
    echo 'video purged ' . zaito_video_purge() . "\n";
}
// 営業先の候補を求人サイトから集めて、営業先リストに足す（inc/lead-collect.php。送信はしない）。
if ( function_exists( 'zaito_lead_collect_run' ) ) {
    echo zaito_lead_collect_run() . "\n";
}
