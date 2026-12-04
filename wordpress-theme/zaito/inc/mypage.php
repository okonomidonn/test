<?php
/**
 * マイページ（/mypage/）と、求人の保存（お気に入り）。
 *
 * - 本人確認: 登録フォームの zaito_member Cookie は「メールアドレスを入れただけ」でも付くため、
 *   それだけでは本人の希望条件や保存した求人は見せない。次のどれかを通ったブラウザにだけ
 *   zaito_my Cookie（登録ID.署名）を付け、マイページの中身を返す。
 *   1. このブラウザで新しく登録した（zaito_remote_registered）
 *   2. マイページのログインリンク（メールで届く、24時間有効）を開いた
 *   3. 新着メールのリンク（本人専用の署名つき）から来た
 * - 保存した求人: 本人確認済みなら登録（post meta 'favorites'）に、まだならブラウザ（localStorage）に保存する。
 *   本人確認が済んだ最初のマイページ表示で、ブラウザの保存を登録に移す。
 * - ページはキャッシュされても困らないよう中身を持たず、JSが admin-ajax から読み込む。
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'ZAITO_FAV_MAX', 100 );

function zaito_mypage_url() {
    return home_url( '/mypage/' );
}

/* ---------- 本人確認済みのCookie ---------- */

function zaito_my_sign( $interest_id ) {
    return hash_hmac( 'sha256', 'zaito_my|' . (int) $interest_id, wp_salt( 'auth' ) );
}

function zaito_my_set_cookie( $interest_id ) {
    $opts = array(
        'expires'  => time() + YEAR_IN_SECONDS,
        'path'     => '/',
        'secure'   => is_ssl(),
        'httponly' => true,
        'samesite' => 'Lax',
    );
    setcookie( 'zaito_my', (int) $interest_id . '.' . zaito_my_sign( $interest_id ), $opts );
    $_COOKIE['zaito_my'] = (int) $interest_id . '.' . zaito_my_sign( $interest_id );
    if ( ! zaito_remote_member_id() ) {
        zaito_remote_set_member_cookie( $interest_id );
    }
}

function zaito_my_id() {
    $raw = isset( $_COOKIE['zaito_my'] ) ? (string) wp_unslash( $_COOKIE['zaito_my'] ) : '';
    if ( ! preg_match( '/^(\d+)\.([a-f0-9]{64})$/', $raw, $m ) ) {
        return 0;
    }
    if ( ! hash_equals( zaito_my_sign( $m[1] ), $m[2] ) ) {
        return 0;
    }
    return 'zaito_interest' === get_post_type( (int) $m[1] ) ? (int) $m[1] : 0;
}

/**
 * 新しく登録したブラウザは本人とみなす（zaito_handle_remote_register から呼ばれる）。
 */
function zaito_my_on_register( $interest_id, $created ) {
    if ( $created ) {
        zaito_my_set_cookie( $interest_id );
    }
}
add_action( 'zaito_remote_registered', 'zaito_my_on_register', 10, 2 );

/**
 * 新着メールの本人専用リンクから来た人も本人とみなす（inc/newsletter.php）。
 */
function zaito_my_on_newsletter_return( $member ) {
    if ( ! get_post_meta( $member, 'verified', true ) ) {
        update_post_meta( $member, 'verified', current_time( 'Y-m-d H:i' ) );
    }
    if ( zaito_my_id() !== (int) $member ) {
        zaito_my_set_cookie( $member );
    }
}
add_action( 'zaito_nl_returned', 'zaito_my_on_newsletter_return' );

/* ---------- ログインリンク ---------- */

function zaito_my_login_sig( $id, $exp ) {
    return hash_hmac( 'sha256', 'zaito_my_login|' . (int) $id . '|' . (int) $exp, wp_salt( 'auth' ) );
}

function zaito_my_login_url( $id, $ttl = DAY_IN_SECONDS ) {
    $exp = time() + $ttl;
    return add_query_arg( 'k', (int) $id . '.' . $exp . '.' . zaito_my_login_sig( $id, $exp ), zaito_mypage_url() );
}

/**
 * ログインフォーム。登録の有無にかかわらず同じ返事をする（他人の登録の有無が分からないように）。
 */
function zaito_handle_my_login() {
    $email = isset( $_POST['email'] ) ? strtolower( trim( sanitize_email( wp_unslash( $_POST['email'] ) ) ) ) : '';
    if ( ! $email || ! is_email( $email ) ) {
        wp_send_json_error( array( 'message' => '正しいメールアドレスを入力してください' ), 400 );
    }
    if ( ! empty( $_POST['website'] ) ) {
        wp_send_json_success( array() );
    }
    if ( zaito_lp_rate_limited( 'mypage_login' ) ) {
        wp_send_json_error( array( 'message' => '送信回数が多すぎます。しばらくしてからお試しください' ), 400 );
    }
    $ids = get_posts( array(
        'post_type'      => 'zaito_interest',
        'post_status'    => 'any',
        'posts_per_page' => 1,
        'fields'         => 'ids',
        'meta_query'     => array( array( 'key' => 'email', 'value' => $email ) ),
    ) );
    if ( $ids ) {
        // 同じアドレスに送るのは60秒に1回まで（マイページの「もう一度送る」も60秒待つ）。
        $key = 'zaito_my_mail_' . md5( $email );
        if ( ! get_transient( $key ) ) {
            set_transient( $key, 1, MINUTE_IN_SECONDS );
            $host = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
            $done = zaito_interest_verified( $ids[0] );
            zaito_mail_button(
                $email,
                $done ? '【zaito】マイページを開くリンク' : '【zaito】登録ありがとうございます（メールアドレスの確認）',
                $done ? 'マイページを開く' : 'あと1ステップで登録が完了します',
                $done ? '下のボタンを押すと、zaitoのマイページが開きます。開いたブラウザでは、次回からそのまま使えます。' : '下のボタンを押すと、メールアドレスの確認が終わり、あなたに合う完全在宅の新着求人が届くようになります。',
                $done ? 'マイページを開く' : '登録を完了する',
                zaito_my_login_url( $ids[0] ),
                'ボタンは24時間有効です。',
                'お心当たりがない場合は、このメールを破棄してください。',
                'zaito <info@' . $host . '>'
            );
        }
    }
    wp_send_json_success( array() );
}
add_action( 'wp_ajax_zaito_my_login', 'zaito_handle_my_login' );
add_action( 'wp_ajax_nopriv_zaito_my_login', 'zaito_handle_my_login' );

/* ---------- 表示（/mypage/） ---------- */

function zaito_mypage_rewrite() {
    add_rewrite_rule( '^mypage/?$', 'index.php?zaito_page=mypage', 'top' );
}
add_action( 'init', 'zaito_mypage_rewrite' );

function zaito_mypage_template_redirect() {
    if ( 'mypage' !== get_query_var( 'zaito_page' ) ) {
        return;
    }
    nocache_headers();
    header( 'X-Robots-Tag: noindex, nofollow' );
    // ログインリンク: 確かめてCookieを付け、リンクの中身がURLに残らないよう付け外したURLへ移る。
    if ( isset( $_GET['k'] ) ) {
        $ok = false;
        if ( preg_match( '/^(\d+)\.(\d+)\.([a-f0-9]{64})$/', (string) wp_unslash( $_GET['k'] ), $m ) ) {
            $ok = (int) $m[2] >= time()
                && 'zaito_interest' === get_post_type( (int) $m[1] )
                && hash_equals( zaito_my_login_sig( $m[1], $m[2] ), $m[3] );
            if ( $ok ) {
                zaito_my_set_cookie( (int) $m[1] );
                // メールのリンクを開けた＝本人のアドレス。新着メールを送れるようにする。
                if ( ! get_post_meta( (int) $m[1], 'verified', true ) ) {
                    update_post_meta( (int) $m[1], 'verified', current_time( 'Y-m-d H:i' ) );
                    $newly = (bool) get_post_meta( (int) $m[1], 'needs_verify', true );
                }
            }
        }
        $to = $ok ? zaito_mypage_url() : add_query_arg( 'login', 'expired', zaito_mypage_url() );
        // 応募のやりとり・応募フォームのメールから来たときは、そのページを開く（行き先はこのサイトの決まったページだけ）。
        $next = isset( $_GET['next'] ) ? (string) wp_unslash( $_GET['next'] ) : '';
        if ( $ok && preg_match( '#^/(chat/\?c=\d+|remote/d\d+/apply/)$#', $next ) ) {
            $to = home_url( $next );
        }
        if ( ! empty( $newly ) ) {
            $to = add_query_arg( 'verified', '1', $to );
        }
        wp_safe_redirect( $to );
        exit;
    }
    status_header( 200 );
    header( 'Content-Type: text/html; charset=UTF-8' );
    include get_template_directory() . '/lp/mypage.php';
    exit;
}
add_action( 'template_redirect', 'zaito_mypage_template_redirect', -1 );

/* ---------- 保存した求人 ---------- */

function zaito_fav_clean( $slugs ) {
    $out = array();
    foreach ( (array) $slugs as $s ) {
        $s = sanitize_key( $s );
        if ( $s && zaito_remote_job( $s ) && ! in_array( $s, $out, true ) ) {
            $out[] = $s;
        }
    }
    return array_slice( $out, 0, ZAITO_FAV_MAX );
}

function zaito_fav_get( $id ) {
    $f = get_post_meta( $id, 'favorites', true );
    return is_array( $f ) ? zaito_fav_clean( $f ) : array();
}

/**
 * ♡の記録。求人ごとに「保存された回数」「外された回数」と、いま保存しているブラウザ（匿名のID）を残す。
 * ブラウザのIDは fav.js が localStorage に作る乱数で、サーバーには短いハッシュだけを置く。
 */
function zaito_fav_record( $slug, $on, $bid ) {
    $stats = get_option( 'zaito_fav_stats', array() );
    $stats = is_array( $stats ) ? $stats : array();
    if ( ! isset( $stats[ $slug ] ) ) {
        $stats[ $slug ] = array( 'adds' => 0, 'removes' => 0, 'saved' => array(), 'last' => '' );
    }
    $key = substr( hash_hmac( 'sha256', 'zaito_fav|' . $bid, wp_salt( 'auth' ) ), 0, 12 );
    $was = isset( $stats[ $slug ]['saved'][ $key ] );
    // 同じブラウザが同じ状態を送り直しただけなら数えない。
    if ( $on && ! $was ) {
        $stats[ $slug ]['adds']++;
        $stats[ $slug ]['saved'][ $key ] = current_time( 'Y-m-d' );
        $stats[ $slug ]['last']          = current_time( 'Y-m-d H:i' );
    } elseif ( ! $on && $was ) {
        $stats[ $slug ]['removes']++;
        unset( $stats[ $slug ]['saved'][ $key ] );
    } else {
        return;
    }
    update_option( 'zaito_fav_stats', $stats, false );
}

/**
 * いまその求人を保存しているブラウザの数（求人ページの「◯人が保存」）。
 */
function zaito_fav_count( $slug ) {
    $stats = get_option( 'zaito_fav_stats', array() );
    return is_array( $stats ) && isset( $stats[ $slug ]['saved'] ) ? count( $stats[ $slug ]['saved'] ) : 0;
}

/**
 * 同じIPからの♡は10分に60回まで数える（連打やボットで数字がふくらまないように）。
 */
function zaito_fav_rate_limited() {
    $ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : 'unknown';
    $key = 'zaito_fav_rl_' . md5( $ip );
    $n   = (int) get_transient( $key );
    if ( $n >= 60 ) {
        return true;
    }
    set_transient( $key, $n + 1, 10 * MINUTE_IN_SECONDS );
    return false;
}

/**
 * 求人ページで保存・解除したとき。だれの♡も記録し、本人確認済みのブラウザなら登録にも保存する。
 */
function zaito_handle_fav_toggle() {
    $slug = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
    if ( ! $slug || ! zaito_remote_job( $slug ) ) {
        wp_send_json_error( array( 'message' => 'not found' ), 400 );
    }
    $on  = ! empty( $_POST['on'] );
    $bid = isset( $_POST['bid'] ) ? (string) wp_unslash( $_POST['bid'] ) : '';
    if ( preg_match( '/^[a-z0-9]{16,40}$/', $bid ) && ! zaito_fav_rate_limited() ) {
        zaito_fav_record( $slug, $on, $bid );
    }
    $id = zaito_my_id();
    if ( ! $id ) {
        wp_send_json_success( array( 'saved' => 'browser' ) );
    }
    $favs = array_values( array_diff( zaito_fav_get( $id ), array( $slug ) ) );
    if ( $on ) {
        array_unshift( $favs, $slug );
    }
    update_post_meta( $id, 'favorites', array_slice( $favs, 0, ZAITO_FAV_MAX ) );
    wp_send_json_success( array( 'saved' => 'member' ) );
}
add_action( 'wp_ajax_zaito_fav', 'zaito_handle_fav_toggle' );
add_action( 'wp_ajax_nopriv_zaito_fav', 'zaito_handle_fav_toggle' );

/* ---------- マイページの中身 ---------- */

function zaito_my_job_summary( $slug ) {
    $j = zaito_remote_job( $slug );
    return $j ? array(
        'slug'    => $j['slug'],
        'title'   => $j['title'],
        'company' => $j['company'],
        'pay'     => $j['pay'] ? $j['pay'] : '報酬は募集ページで確認',
        'url'     => zaito_remote_url( $j['slug'] ),
        'closed'  => ! empty( $j['closed'] ),
    ) : null;
}

/**
 * 本人確認済みなら希望条件・保存した求人・配信の状態を返す。まだなら、ブラウザに保存した求人の情報だけ返す。
 * local: ブラウザ（localStorage）に保存されている求人。merge=1 のときは登録の保存に足す（初回の引き継ぎ）。
 */
function zaito_handle_my_data() {
    $local = isset( $_POST['local'] ) && is_array( $_POST['local'] ) ? zaito_fav_clean( wp_unslash( $_POST['local'] ) ) : array();
    $id    = zaito_my_id();
    if ( ! $id ) {
        $member = zaito_remote_member_id();
        $hint   = '';
        if ( $member ) {
            // 登録したアドレスを思い出せるよう、先頭2文字とドメインだけ見せる（例: ju•••@gmail.com）。
            $mail = (string) get_post_meta( $member, 'email', true );
            if ( false !== strpos( $mail, '@' ) ) {
                list( $local_part, $domain ) = explode( '@', $mail, 2 );
                $hint = mb_substr( $local_part, 0, 2 ) . '•••@' . $domain;
            }
        } elseif ( ! empty( $_COOKIE['zaito_m'] ) || ! empty( $_COOKIE['zaito_member'] ) ) {
            // 12/04 「登録済み」の目印（zaito_m）だけが残り、登録を確かめられないブラウザ（登録が消された・署名が合わない）。
            // 目印が残ったままだとトップは「登録済みです」と出して登録フォームを出さず、マイページはログインを出すので、行き止まりになる。
            // 目印を消して、トップで登録し直せるようにする（zaito_remote_go と同じ扱い）。
            $opts = array( 'expires' => time() - HOUR_IN_SECONDS, 'path' => '/', 'secure' => is_ssl(), 'samesite' => 'Lax' );
            setcookie( 'zaito_m', '', $opts );
            setcookie( 'zaito_member', '', $opts + array( 'httponly' => true ) );
        }
        wp_send_json_success( array(
            'state'     => 'guest',
            'registered' => (bool) $member,
            'hint'      => $hint,
            'favorites' => array_values( array_filter( array_map( 'zaito_my_job_summary', $local ) ) ),
        ) );
    }
    $favs = zaito_fav_get( $id );
    if ( ! empty( $_POST['merge'] ) && $local ) {
        $favs = array_slice( array_values( array_unique( array_merge( $favs, $local ) ) ), 0, ZAITO_FAV_MAX );
        update_post_meta( $id, 'favorites', $favs );
    }
    $prefs = array();
    foreach ( array( 'name', 'role', 'grade', 'school', 'days', 'min_pay', 'not_student' ) as $k ) {
        $prefs[ $k ] = (string) get_post_meta( $id, $k, true );
    }
    $interests          = get_post_meta( $id, 'interests', true );
    $prefs['interests'] = is_array( $interests ) ? array_values( $interests ) : array();
    wp_send_json_success( array(
        'state'        => 'member',
        'email'        => (string) get_post_meta( $id, 'email', true ),
        'prefs'        => $prefs,
        'apply'        => zaito_my_apply_values( $id ),
        'favorites'    => array_values( array_filter( array_map( 'zaito_my_job_summary', $favs ) ) ),
        'unsubscribed' => (bool) get_post_meta( $id, 'unsubscribed', true ),
        'verified'     => zaito_interest_verified( $id ),
        'apps'         => function_exists( 'zaito_direct_my_apps' ) ? zaito_direct_my_apps( $id ) : array(),
    ) );
}
add_action( 'wp_ajax_zaito_my_data', 'zaito_handle_my_data' );
add_action( 'wp_ajax_nopriv_zaito_my_data', 'zaito_handle_my_data' );

/**
 * 応募に使う情報（次の応募フォームに入る）。姓と名を分けて聞く前の登録は、名前を最初の空白で分けて返す。
 */
function zaito_my_apply_values( $id ) {
    $v = array();
    foreach ( array( 'name_last', 'name_first', 'kana_last', 'kana_first', 'birthdate', 'pref', 'tel' ) as $k ) {
        $v[ $k ] = (string) get_post_meta( $id, $k, true );
    }
    if ( '' === $v['name_last'] && '' !== (string) get_post_meta( $id, 'name', true ) ) {
        $parts           = preg_split( '/[\s　]+/u', trim( (string) get_post_meta( $id, 'name', true ) ), 2 );
        $v['name_last']  = $parts[0];
        $v['name_first'] = isset( $parts[1] ) ? $parts[1] : '';
    }
    return $v;
}

/**
 * 応募に使う情報の保存。空の欄はそのまま空にできる。入っている欄は、応募フォームと同じ決まりで確かめる。
 */
function zaito_handle_my_save_apply() {
    $id = zaito_my_id();
    if ( ! $id ) {
        wp_send_json_error( array( 'message' => 'ログインし直してください' ), 401 );
    }
    if ( zaito_lp_rate_limited( 'mypage_save' ) ) {
        wp_send_json_error( array( 'message' => '送信回数が多すぎます。しばらくしてからお試しください' ), 400 );
    }
    $f = function ( $k, $len ) {
        return isset( $_POST[ $k ] ) ? mb_substr( trim( sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) ), 0, $len ) : '';
    };
    $last  = $f( 'name_last', 20 );
    $first = $f( 'name_first', 20 );
    $kl_in = $f( 'kana_last', 30 );
    $kf_in = $f( 'kana_first', 30 );
    $kl    = '' === $kl_in ? '' : zaito_direct_kana( $kl_in );
    $kf    = '' === $kf_in ? '' : zaito_direct_kana( $kf_in );
    $by    = (int) $f( 'birth_y', 4 );
    $bm    = (int) $f( 'birth_m', 2 );
    $bd    = (int) $f( 'birth_d', 2 );
    $pref  = $f( 'pref', 10 );
    $tel_in = $f( 'tel', 20 );
    $tel   = '' === $tel_in ? '' : zaito_direct_normalize_tel( $tel_in );
    $errors = array();
    if ( ( '' === $last ) !== ( '' === $first ) ) {
        $errors[] = '氏名は、姓と名の両方を入れてください';
    }
    if ( ( '' !== $kl_in && '' === $kl ) || ( '' !== $kf_in && '' === $kf ) ) {
        $errors[] = 'ふりがなは、ひらがなで入れてください';
    }
    $birth = '';
    if ( $by || $bm || $bd ) {
        $birth = ( $by && $bm && $bd && checkdate( $bm, $bd, $by ) ) ? sprintf( '%04d-%02d-%02d', $by, $bm, $bd ) : '';
        $age   = '' === $birth ? -1 : zaito_direct_age( $birth );
        if ( '' === $birth || $age < 15 || $age > 100 ) {
            $errors[] = '生年月日を確かめてください';
        }
    }
    if ( '' !== $pref && ! in_array( $pref, zaito_direct_prefectures(), true ) ) {
        $errors[] = 'お住まいの都道府県を選び直してください';
    }
    if ( '' !== $tel_in && '' === $tel ) {
        $errors[] = '電話番号を正しく入れてください（例：090-1234-5678）';
    }
    if ( $errors ) {
        wp_send_json_error( array( 'message' => implode( '。', $errors ) . '。' ), 400 );
    }
    foreach ( array( 'name_last' => $last, 'name_first' => $first, 'kana_last' => $kl, 'kana_first' => $kf, 'birthdate' => $birth, 'pref' => $pref, 'tel' => $tel ) as $k => $v ) {
        '' === $v ? delete_post_meta( $id, $k ) : update_post_meta( $id, $k, $v );
    }
    if ( '' !== $last ) {
        update_post_meta( $id, 'name', $last . ' ' . $first );
    }
    wp_send_json_success( array( 'apply' => zaito_my_apply_values( $id ) ) );
}
add_action( 'wp_ajax_zaito_my_save_apply', 'zaito_handle_my_save_apply' );
add_action( 'wp_ajax_nopriv_zaito_my_save_apply', 'zaito_handle_my_save_apply' );

/**
 * 希望条件の保存。マイページでは、選び直した内容でそのまま置き換える（外した選択肢も反映する）。
 */
function zaito_handle_my_save() {
    $id = zaito_my_id();
    if ( ! $id ) {
        wp_send_json_error( array( 'message' => 'ログインし直してください' ), 401 );
    }
    if ( zaito_lp_rate_limited( 'mypage_save' ) ) {
        wp_send_json_error( array( 'message' => '送信回数が多すぎます。しばらくしてからお試しください' ), 400 );
    }
    $opts = zaito_remote_profile_options();
    foreach ( array( 'role', 'grade', 'days', 'min_pay' ) as $k ) {
        $v = isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : '';
        if ( in_array( $v, $opts[ $k ], true ) ) {
            update_post_meta( $id, $k, $v );
        } elseif ( '' === $v ) {
            delete_post_meta( $id, $k );
        }
    }
    $name = isset( $_POST['name'] ) ? mb_substr( trim( sanitize_text_field( wp_unslash( $_POST['name'] ) ) ), 0, 40 ) : '';
    if ( '' !== $name ) {
        update_post_meta( $id, 'name', $name );
    }
    $school = isset( $_POST['school'] ) ? sanitize_text_field( wp_unslash( $_POST['school'] ) ) : '';
    if ( '' !== $school ) {
        update_post_meta( $id, 'school', mb_substr( $school, 0, 80 ) );
    } else {
        delete_post_meta( $id, 'school' );
    }
    $picked = isset( $_POST['interests'] ) && is_array( $_POST['interests'] )
        ? array_values( array_intersect( array_map( 'sanitize_text_field', wp_unslash( $_POST['interests'] ) ), $opts['interests'] ) )
        : array();
    update_post_meta( $id, 'interests', $picked );

    // 新着メールの受け取り（マイページから止めた・再開した）。
    $mail = isset( $_POST['mail'] ) ? (string) $_POST['mail'] : '';
    if ( 'off' === $mail && ! get_post_meta( $id, 'unsubscribed', true ) ) {
        zaito_nl_mark_unsubscribed( $id );
    } elseif ( 'on' === $mail ) {
        delete_post_meta( $id, 'unsubscribed' );
    }
    wp_send_json_success( array() );
}
add_action( 'wp_ajax_zaito_my_save', 'zaito_handle_my_save' );
add_action( 'wp_ajax_nopriv_zaito_my_save', 'zaito_handle_my_save' );

/**
 * このブラウザのログインを解除する。
 */
function zaito_handle_my_logout() {
    $opts = array( 'expires' => time() - HOUR_IN_SECONDS, 'path' => '/', 'secure' => is_ssl(), 'samesite' => 'Lax' );
    foreach ( array( 'zaito_my', 'zaito_myf', 'zaito_member', 'zaito_m' ) /* zaito_myf は以前の目印 */ as $c ) {
        setcookie( $c, '', $opts );
    }
    wp_send_json_success( array() );
}
add_action( 'wp_ajax_zaito_my_logout', 'zaito_handle_my_logout' );
add_action( 'wp_ajax_nopriv_zaito_my_logout', 'zaito_handle_my_logout' );
