<?php
/**
 * サーバーのCronから平日10時に動かす：営業先リストで「送信OK」になった、連絡先がメールの会社に、
 * 掲載のお願いを自動で送る（inc/sales-mail-auto.php。1日20社まで。土日は送らない）。
 * ブラウザからは動かさない（コマンドラインのときだけ動く）。
 * Cronのコマンド: /usr/bin/php8.3 zaito-work.com/public_html/wp-content/themes/zaito/cron/sales-mail.php >> zaito-work.com/cron-sales-mail.log 2>&1
 */
if ( 'cli' !== PHP_SAPI ) {
    http_response_code( 404 );
    exit;
}
$_SERVER['HTTPS']     = 'on';
$_SERVER['HTTP_HOST'] = 'zaito-work.com';
define( 'WP_USE_THEMES', false );
require dirname( __DIR__, 4 ) . '/wp-load.php';
set_time_limit( 0 );
echo wp_date( 'Y-m-d H:i' ) . ' ' . ( function_exists( 'zaito_lm_run' ) ? zaito_lm_run() : 'sales mail: 関数がない' ) . "\n";
