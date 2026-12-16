<?php
/**
 * 本番で送ったメールの記録（2026-12-16 運営者「応募者にちゃんとメール送ったの？」）。
 * 通知メール・営業メール・確認メールなど、サイトが送ったメールの「時刻・件名・宛先のドメイン・送れたか」を、最新500件だけ残す。
 * 宛先のアドレスそのものは残さない（ドメインだけ）。送れたかどうかは、サーバーがメールを出せたかまでで、相手に届いたかまでは分からない。
 * 営業ダッシュボードの「送ったメール」タブで見る。試験環境は inc/staging.php の記録を使うので、ここでは記録しない。
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** 宛先を、ドメインだけにする（例 gmail.com）。複数なら「、」でつなぐ。 */
function zaito_mail_log_domains( $to ) {
    $out = array();
    foreach ( (array) $to as $addr ) {
        foreach ( preg_split( '/\s*,\s*/', (string) $addr ) as $a ) {
            if ( preg_match( '/@([A-Za-z0-9.-]+)/', $a, $m ) ) {
                $out[] = strtolower( $m[1] );
            }
        }
    }
    return implode( '、', array_unique( $out ) );
}

function zaito_mail_log_add( $ok, $to, $subject, $error = '' ) {
    if ( defined( 'ZAITO_STAGING' ) && ZAITO_STAGING ) {
        return;
    }
    $log   = get_option( 'zaito_mail_log', array() );
    $log   = is_array( $log ) ? $log : array();
    $log[] = array(
        't'  => current_time( 'mysql' ),
        'ok' => $ok ? 1 : 0,
        'to' => zaito_mail_log_domains( $to ),
        's'  => mb_substr( (string) $subject, 0, 120 ),
        'e'  => mb_substr( (string) $error, 0, 160 ),
    );
    update_option( 'zaito_mail_log', array_slice( $log, -500 ), false );
}

add_action(
    'wp_mail_succeeded',
    function ( $mail ) {
        zaito_mail_log_add( true, $mail['to'] ?? '', $mail['subject'] ?? '' );
    }
);
add_action(
    'wp_mail_failed',
    function ( $err ) {
        $d = (array) $err->get_error_data();
        zaito_mail_log_add( false, $d['to'] ?? '', $d['subject'] ?? '', $err->get_error_message() );
    }
);
