<?php
/**
 * 営業先の候補を、求人サイトから自動で集める（2026-12-08 運営者の依頼）。Claude は使わない。
 *
 * 毎日のサーバーの Cron（cron/check-closed.php）から zaito_lead_collect_run() を呼ぶ。
 * 完全在宅の求人を出している会社を集め、「求人 > 営業先リスト」（inc/sales-leads.php）に「候補」として足す。
 * - メールもフォームも送らない。候補を足すだけ（送るかは運営者がリストで決める）。
 * - すでにリストにある会社（ドメインか会社名が同じ）は、空いている項目だけ埋める（状況は変えない）。
 * - 相手のサイトに負担をかけないよう、読み込みのたびに待ち時間を入れ、1日に見る会社の数に上限を設ける。
 *
 * 今の集め先：
 * - HERP（herp.careers）：働き方が「フルリモート」のインターン・アルバイト・業務委託の求人
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'ZAITO_LC_WAIT', 1.5 );          // 秒。読み込みのあいだに待つ
define( 'ZAITO_LC_MAX_PAGES', 5 );       // 1つの種類あたり、一覧を何ページまで見るか
define( 'ZAITO_LC_MAX_COMPANIES', 120 ); // 1日に詳しく見る会社の数の上限

/** 会社のサイトとして扱わないドメイン（求人サイト・SNS など）。 */
function zaito_lc_not_company() {
    return array( 'herp.careers', 'herp.cloud', 'herp.co.jp', 'google.com', 'googletagmanager.com', 'forms.gle', 'twitter.com', 'x.com', 'facebook.com', 'instagram.com', 'linkedin.com', 'youtube.com', 'note.com', 'wantedly.com', 'prtimes.jp', 'apple.com', 'tiktok.com', 'line.me', 'github.com', 'in-fra.jp', 'legaseed.co.jp', 'amazonaws.com' );
}

function zaito_lc_fetch( $url ) {
    usleep( (int) ( ZAITO_LC_WAIT * 1000000 ) );
    $r = wp_remote_get( $url, array(
        'timeout'    => 20,
        'user-agent' => 'Mozilla/5.0 (compatible; zaito-leads/1.0; +https://zaito-work.com/)',
        'headers'    => array( 'Accept-Language' => 'ja' ),
    ) );
    if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
        return '';
    }
    return (string) wp_remote_retrieve_body( $r );
}

function zaito_lc_host( $url ) {
    return strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
}

function zaito_lc_is_company_site( $url ) {
    $h = zaito_lc_host( $url );
    if ( '' === $h ) {
        return false;
    }
    foreach ( zaito_lc_not_company() as $d ) {
        if ( $h === $d || substr( $h, -strlen( '.' . $d ) ) === '.' . $d ) {
            return false;
        }
    }
    return true;
}

function zaito_lc_size( $employees ) {
    if ( null === $employees ) {
        return '';
    }
    if ( $employees <= 1 ) {
        return 'solo';
    }
    if ( $employees <= 30 ) {
        return 'small';
    }
    return $employees <= 300 ? 'mid' : 'large';
}

/** 会社のサイトのトップページから、問い合わせフォームのURLかメールアドレスを探す。 */
function zaito_lc_find_contact( $site_url ) {
    $page = zaito_lc_fetch( $site_url );
    if ( '' === $page ) {
        return '';
    }
    $site_host = preg_replace( '/^www\./', '', zaito_lc_host( $site_url ) );
    if ( preg_match_all( '/<a\s[^>]*href="([^"#]+)"[^>]*>([\s\S]{0,200}?)<\/a>/i', $page, $m, PREG_SET_ORDER ) ) {
        foreach ( $m as $a ) {
            $href  = html_entity_decode( $a[1] );
            $label = wp_strip_all_tags( $a[2] );
            if ( ! preg_match( '/お問い?合わ?せ|問合せ|contact|inquiry/iu', $href . ' ' . $label ) ) {
                continue;
            }
            if ( preg_match( '/recruit|採用|entry|careers?/iu', $href ) ) {
                continue; // 採用の応募窓口は、営業の連絡先にしない
            }
            $url = WP_Http::make_absolute_url( $href, $site_url );
            if ( false !== strpos( zaito_lc_host( $url ), $site_host ) ) {
                return esc_url_raw( $url );
            }
        }
    }
    if ( preg_match_all( '/mailto:([\w.+-]+@[\w-]+(?:\.[\w-]+)+)/i', $page, $mm ) ) {
        foreach ( $mm[1] as $mail ) {
            $mail = strtolower( $mail );
            if ( ! preg_match( '/^(recruit|saiyo|jinji|hr|privacy|kojinjoho)@/', $mail ) && is_email( $mail ) ) {
                return $mail;
            }
        }
    }
    return '';
}

/**
 * 会社のサイトで公開されているメールアドレスを探す（2026-12-12 運営者「掲載営業を自動化したい」）。
 * トップページと、会社概要・お問い合わせ・採用のページ（同じサイトの中で3ページまで）を見る。
 * - 選ぶ順：問い合わせの窓口（info@・contact@ など）→ 採用の窓口（recruit@・saiyo@ など）→ そのほかの会社のアドレス。
 * - 使わない：個人情報の窓口・送信専用・サーバー管理のアドレス、会社のサイトと違うドメインのアドレス。
 * - そのページに「広告・営業のメールはお断り」の注意書きがあれば、そのサイトのアドレスは使わない（特定電子メール法）。
 * 戻り値はアドレス（見つからなければ空）。
 */
function zaito_lc_find_mail( $site_url ) {
    $site_host = preg_replace( '/^www\./', '', zaito_lc_host( $site_url ) );
    if ( '' === $site_host ) {
        return '';
    }
    $refuse = '/(営業|セールス|勧誘|売り込み|広告)[^。\n]{0,20}(お断り|ご遠慮|受け付けておりません|送らないで|お控え)/u';
    $top    = zaito_lc_fetch( $site_url );
    if ( '' === $top ) {
        return '';
    }
    $pages = array( $top );
    if ( preg_match_all( '/<a\s[^>]*href="([^"#]+)"[^>]*>([\s\S]{0,200}?)<\/a>/i', $top, $m, PREG_SET_ORDER ) ) {
        $next = array();
        foreach ( $m as $a ) {
            $href  = html_entity_decode( $a[1] );
            $label = wp_strip_all_tags( $a[2] );
            if ( ! preg_match( '/会社概要|会社情報|企業情報|お問い?合わ?せ|問合せ|採用|company|about|corporate|contact|inquiry|recruit|careers?/iu', $href . ' ' . $label ) ) {
                continue;
            }
            $url = WP_Http::make_absolute_url( $href, $site_url );
            if ( false === strpos( zaito_lc_host( $url ), $site_host ) || preg_match( '/\.(pdf|jpe?g|png|zip)$/i', $url ) ) {
                continue;
            }
            $next[ $url ] = true;
            if ( count( $next ) >= 3 ) {
                break;
            }
        }
        foreach ( array_keys( $next ) as $url ) {
            $page = zaito_lc_fetch( $url );
            if ( '' !== $page ) {
                $pages[] = $page;
            }
        }
    }
    $found = array();
    foreach ( $pages as $page ) {
        $text = html_entity_decode( wp_strip_all_tags( preg_replace( '/<(script|style)[\s\S]*?<\/\1>/i', ' ', $page ) ) );
        if ( preg_match( $refuse, $text ) ) {
            return ''; // 営業のメールを断っているサイト
        }
        // mailto: と、本文に書かれたアドレス（「＠」「(at)」で書かれたものも）
        $src = $page . ' ' . str_replace( array( '＠', '(at)', '[at]', '（at）', ' at ' ), '@', $text );
        if ( preg_match_all( '/([a-z0-9][a-z0-9._+-]*)@([a-z0-9-]+(?:\.[a-z0-9-]+)+)/i', $src, $mm, PREG_SET_ORDER ) ) {
            foreach ( $mm as $x ) {
                $mail   = strtolower( $x[1] . '@' . $x[2] );
                $domain = strtolower( $x[2] );
                if ( ! is_email( $mail ) || ( $domain !== $site_host && substr( $domain, -strlen( '.' . $site_host ) ) !== '.' . $site_host && substr( $site_host, -strlen( '.' . $domain ) ) !== '.' . $domain ) ) {
                    continue; // 会社のサイトと違うドメイン
                }
                if ( preg_match( '/^(privacy|kojinjoho|personal|no-?reply|do-?not-?reply|postmaster|webmaster|abuse|admin|root|mailer-daemon|example|test|sample\w*|xxx\w*|your\w*|name|mail-?address)\b/', $mail ) || preg_match( '/\.(png|jpe?g|gif|svg|webp)$/', $mail ) ) {
                    continue;
                }
                $found[ $mail ] = true;
            }
        }
    }
    if ( ! $found ) {
        return '';
    }
    $mails = array_keys( $found );
    foreach ( array( '/^(info|contact|inquiry|toiawase|otoiawase|support|hello|mail|office|pr)[@._+-]/', '/^(recruit|saiyo|jinji|hr|career|careers|job|jobs)[@._+-]/' ) as $re ) {
        foreach ( $mails as $mail ) {
            if ( preg_match( $re, $mail ) ) {
                return $mail;
            }
        }
    }
    return $mails[0];
}

/**
 * 営業先の会社に、サイトで公開されているメールアドレスを探して残す（_zl_mail）。
 * 連絡先が空の会社は、連絡先にも入れる。毎日の収集のあとに、まだ探していない会社を少しずつ見る。
 */
function zaito_lc_fill_mail( $limit = 30 ) {
    $ids = get_posts( array(
        'post_type'        => 'zaito_lead',
        'post_status'      => 'any',
        'posts_per_page'   => -1,
        'fields'           => 'ids',
        'suppress_filters' => true,
        'meta_query'       => array( array( 'key' => '_zl_status', 'value' => array( 'candidate', 'approved' ), 'compare' => 'IN' ) ),
    ) );
    $looked = 0;
    $hit    = 0;
    foreach ( $ids as $id ) {
        if ( $looked >= $limit ) {
            break;
        }
        if ( get_post_meta( $id, '_zl_mail_checked', true ) ) {
            continue;
        }
        $site = zaito_lead_get( $id, 'site_url' );
        if ( '' === $site ) {
            continue; // サイトが分かったら探す（あとで検索で見つかることがあるので、印は付けない）
        }
        update_post_meta( $id, '_zl_mail_checked', current_time( 'Y-m-d' ) );
        $looked++;
        $mail = zaito_lc_find_mail( $site );
        if ( '' === $mail ) {
            continue;
        }
        update_post_meta( $id, '_zl_mail', $mail );
        if ( '' === zaito_lead_get( $id, 'contact' ) ) {
            update_post_meta( $id, '_zl_contact', $mail );
        }
        $hit++;
    }
    return array( 'looked' => $looked, 'hit' => $hit );
}

/* ---------- HERP ---------- */

function zaito_lc_herp_types() {
    // 業務委託（FREELANCE）も、経験者向けかどうかを問わずに拾う（2026-12-13 運営者「経験者向けとかもう関係ない」）。
    return array( 'INTERNSHIP' => 'インターン', 'PART_TIME' => 'アルバイト', 'FREELANCE' => '業務委託' );
}

/** フルリモートの求人一覧から、会社のslug => array( 求人のURL, 種類 ) を集める。 */
function zaito_lc_herp_job_links() {
    $seen = array();
    foreach ( array_keys( zaito_lc_herp_types() ) as $t ) {
        for ( $p = 1; $p <= ZAITO_LC_MAX_PAGES; $p++ ) {
            $page = zaito_lc_fetch( 'https://herp.careers/careers/jobs?employment-type-id=' . $t . '&remote-work-type-ids=FULL_REMOTEWORK&page=' . $p );
            if ( ! preg_match_all( '#/careers/companies/([a-z0-9_-]+)/jobs/([A-Za-z0-9_-]+)#', $page, $m, PREG_SET_ORDER ) ) {
                break;
            }
            $new = 0;
            foreach ( $m as $x ) {
                if ( ! isset( $seen[ $x[1] ] ) ) {
                    $seen[ $x[1] ] = array( 'https://herp.careers/careers/companies/' . $x[1] . '/jobs/' . $x[2], $t );
                    $new++;
                }
            }
            if ( 0 === $new && $p > 1 ) {
                break;
            }
        }
    }
    return $seen;
}

function zaito_lc_herp_job_title( $job_url ) {
    $page = zaito_lc_fetch( $job_url );
    if ( ! preg_match( '/<title>([^<]+)<\/title>/', $page, $m ) ) {
        return '';
    }
    // タイトルの形：「会社名 の求人｜求人の名前｜【公式】ハープキャリア」
    $parts = array_filter( array_map( 'trim', explode( '｜', html_entity_decode( $m[1] ) ) ), function ( $x ) {
        return '' !== $x && ! preg_match( '/の求人$|ハープキャリア/u', $x );
    } );
    return mb_substr( implode( '｜', $parts ), 0, 120 );
}

function zaito_lc_herp_company( $slug ) {
    $page = zaito_lc_fetch( 'https://herp.careers/careers/companies/' . $slug );
    if ( '' === $page ) {
        return null;
    }
    $name = preg_match( '/<title>([^<]+?) の求人/u', $page, $m ) ? trim( html_entity_decode( $m[1] ) ) : '';
    $text = wp_strip_all_tags( preg_replace( '#<(script|style)[\s\S]*?</\1>#i', '', str_replace( '<', "\n<", $page ) ) );
    $employees = null;
    if ( preg_match( '/従業員数\s*\n\s*([\d,]+)/u', $text, $e ) ) {
        $employees = (int) str_replace( ',', '', $e[1] );
    }
    $site = '';
    if ( preg_match_all( '/href="(https?:\/\/[^"]+)"/', $page, $hs ) ) {
        foreach ( $hs[1] as $h ) {
            $h = html_entity_decode( $h );
            if ( zaito_lc_is_company_site( $h ) ) {
                $site = $h;
                break;
            }
        }
    }
    return array( 'company' => $name, 'site_url' => $site, 'employees' => $employees );
}

/**
 * HERP から集めて、営業先リストに足す。すでにリストにある会社は、会社のページを読みに行かない（相手の負担を減らすため）。
 * 戻り値：array( 'seen' => 一覧で見た会社, 'added' => 新しく足した候補, 'known' => すでにあった会社 )
 */
function zaito_lc_collect_herp() {
    $types = zaito_lc_herp_types();
    $links = zaito_lc_herp_job_links();
    $added = 0;
    $known = 0;
    $done  = 0;
    $seen_slugs = get_option( 'zaito_lc_herp_seen', array() );
    $seen_slugs = is_array( $seen_slugs ) ? $seen_slugs : array();
    foreach ( $links as $slug => $info ) {
        if ( isset( $seen_slugs[ $slug ] ) ) {
            $known++;
            continue; // 前に見た会社（リストに入っている）
        }
        if ( $done >= ZAITO_LC_MAX_COMPANIES ) {
            break; // 残りは次の日に
        }
        $done++;
        $c = zaito_lc_herp_company( $slug );
        if ( ! $c || '' === $c['company'] ) {
            continue;
        }
        $row = array(
            'company'    => $c['company'],
            'site_url'   => $c['site_url'],
            'contact'    => $c['site_url'] ? zaito_lc_find_contact( $c['site_url'] ) : '',
            'source'     => 'HERP',
            'source_url' => $info[0],
            'job_title'  => zaito_lc_herp_job_title( $info[0] ),
            'size'       => zaito_lc_size( $c['employees'] ),
            'note'       => 'HERPのフルリモート求人（' . $types[ $info[1] ] . '）から自動で追加' . ( null !== $c['employees'] ? '・従業員' . $c['employees'] . '人' : '' ),
        );
        if ( zaito_lc_is_listed( $c['company'] ) ) {
            $row['note'] .= '・zaitoのまとめ求人に掲載中';
        }
        list( $id, $created ) = zaito_lead_upsert( $row );
        if ( $created ) {
            $added++;
        } elseif ( $id ) {
            $known++;
        }
        $seen_slugs[ $slug ] = current_time( 'Y-m-d' );
    }
    update_option( 'zaito_lc_herp_seen', $seen_slugs, false );
    return array( 'seen' => count( $links ), 'added' => $added, 'known' => $known );
}

/* ---------- Infraインターン（2026-12-14 運営者「営業先リストを HERP 以外からも取りたい」） ---------- */

/**
 * Infraインターンの「フルリモート/オンライン/在宅勤務可」の長期インターン一覧（学生向け）から、会社を集めて営業先リストに足す。
 * robots.txt で禁止されていない一覧と募集のページだけを読む。前に見た募集は読みに行かない。募集終了の募集は足さない。
 */
function zaito_lc_collect_infra() {
    $seen = get_option( 'zaito_lc_infra_seen', array() );
    $seen = is_array( $seen ) ? $seen : array();
    $ids  = array();
    for ( $p = 1; $p <= ZAITO_LC_MAX_PAGES; $p++ ) {
        $page = zaito_lc_fetch( 'https://www.in-fra.jp/long-internships/features/22' . ( $p > 1 ? '?page=' . $p : '' ) );
        if ( ! preg_match_all( '#/long-internships/(\d+)#', $page, $m ) ) {
            break;
        }
        foreach ( $m[1] as $id ) {
            $ids[ $id ] = true;
        }
    }
    $added = 0;
    $known = 0;
    $done  = 0;
    foreach ( array_keys( $ids ) as $id ) {
        if ( isset( $seen[ $id ] ) ) {
            $known++;
            continue;
        }
        if ( $done >= ZAITO_LC_MAX_COMPANIES ) {
            break;
        }
        $done++;
        $url  = 'https://www.in-fra.jp/long-internships/' . $id;
        $page = zaito_lc_fetch( $url );
        $seen[ $id ] = current_time( 'Y-m-d' );
        if ( '' === $page || false !== strpos( $page, '募集終了しています' ) ) {
            continue;
        }
        // og:title は「募集のタイトル | 会社名」
        if ( ! preg_match( '/property="og:title" content="([^"]+)"/u', $page, $t ) && ! preg_match( '/content="([^"]+)" property="og:title"/u', $page, $t ) ) {
            continue;
        }
        $og      = html_entity_decode( $t[1], ENT_QUOTES );
        $cut     = mb_strrpos( $og, ' | ' );
        if ( false === $cut ) {
            continue;
        }
        $title   = trim( mb_substr( $og, 0, $cut ) );
        $company = trim( mb_substr( $og, $cut + 3 ) );
        $site    = '';
        if ( preg_match_all( '/href="(https?:\/\/[^"]+)"/', $page, $hs ) ) {
            foreach ( $hs[1] as $h ) {
                $h = html_entity_decode( $h );
                if ( zaito_lc_is_company_site( $h ) ) {
                    $site = $h;
                    break;
                }
            }
        }
        if ( '' === $company ) {
            continue;
        }
        // 営業メールの件名に使うので、キャッチコピーではなく職種の名前にする（<title> は「会社名 職種職の長期・有給インターンシップ - …」）
        if ( preg_match( '/<title>' . preg_quote( esc_html( $company ), '/' ) . '\s*(.+?)職の長期/u', $page, $jm ) || preg_match( '/<title>' . preg_quote( $company, '/' ) . '\s*(.+?)職の長期/u', $page, $jm ) ) {
            $title = trim( html_entity_decode( $jm[1], ENT_QUOTES ) ) . 'の長期インターン';
        }
        $row = array(
            'company'    => $company,
            'site_url'   => $site,
            'contact'    => $site ? zaito_lc_find_contact( $site ) : '',
            'source'     => 'Infra',
            'source_url' => $url,
            'job_title'  => $title,
            'size'       => '',
            'note'       => 'Infraの「フルリモート/在宅可」の長期インターンから自動で追加',
        );
        if ( zaito_lc_is_listed( $company ) ) {
            $row['note'] .= '・zaitoのまとめ求人に掲載中';
        }
        list( $lid, $created ) = zaito_lead_upsert( $row );
        if ( $created ) {
            $added++;
        } elseif ( $lid ) {
            $known++;
        }
    }
    update_option( 'zaito_lc_infra_seen', $seen, false );
    return array( 'seen' => count( $ids ), 'added' => $added, 'known' => $known );
}

/* ---------- ゼロワンインターン（2026-12-14 運営者「Infra 以外からも」） ---------- */

/**
 * ゼロワンインターンの「フルリモート/完全在宅勤務」の長期インターン一覧（学生向け）から、会社を集めて営業先リストに足す。
 * robots.txt で禁止されていないページだけを読む。会社のサイトのURLは載っていないので、連絡先は空のまま足す
 * （営業ダッシュボードで「連絡先なし」と出る。会社のサイトと窓口は、送る前に調べて営業先リストに入れる）。
 */
function zaito_lc_collect_01intern() {
    $seen = get_option( 'zaito_lc_01intern_seen', array() );
    $seen = is_array( $seen ) ? $seen : array();
    $ids  = array();
    for ( $p = 1; $p <= 12; $p++ ) {
        $page = zaito_lc_fetch( 'https://01intern.com/job/list.html?areas=999999999' . ( $p > 1 ? '&page=' . $p : '' ) );
        if ( ! preg_match_all( '#/job/(\d+)\.html#', $page, $m ) ) {
            break;
        }
        $before = count( $ids );
        foreach ( $m[1] as $id ) {
            $ids[ $id ] = true;
        }
        if ( count( $ids ) === $before ) {
            break; // 新しい募集が出てこなくなったら終わり
        }
    }
    $added = 0;
    $known = 0;
    $done  = 0;
    foreach ( array_keys( $ids ) as $id ) {
        if ( isset( $seen[ $id ] ) ) {
            $known++;
            continue;
        }
        if ( $done >= ZAITO_LC_MAX_COMPANIES ) {
            break;
        }
        $done++;
        $url  = 'https://01intern.com/job/' . $id . '.html';
        $page = zaito_lc_fetch( $url );
        $seen[ $id ] = current_time( 'Y-m-d' );
        if ( '' === $page || preg_match( '/募集(は)?終了|掲載(は)?終了/u', $page ) ) {
            continue;
        }
        if ( ! preg_match( '#href="/corporation/\d+"[^>]*>\s*([^<]+)#u', $page, $c ) ) {
            continue;
        }
        $company = trim( html_entity_decode( $c[1], ENT_QUOTES ) );
        $text    = wp_strip_all_tags( preg_replace( '#<(script|style)[\s\S]*?</\1>#i', '', str_replace( '<', "\n<", $page ) ) );
        $job     = preg_match( '/\n\s*職種\s*\n\s*([^\n]+)/u', $text, $j ) ? trim( $j[1] ) : '';
        if ( '' === $company ) {
            continue;
        }
        $row = array(
            'company'    => $company,
            'source'     => 'ゼロワンインターン',
            'source_url' => $url,
            'job_title'  => '' !== $job ? $job . 'の長期インターン' : '',
            'size'       => '',
            'note'       => 'ゼロワンインターンの「フルリモート/完全在宅」の長期インターンから自動で追加（会社のサイトと窓口は未確認）',
        );
        if ( zaito_lc_is_listed( $company ) ) {
            $row['note'] .= '・zaitoのまとめ求人に掲載中';
        }
        list( $lid, $created ) = zaito_lead_upsert( $row );
        if ( $created ) {
            $added++;
        } elseif ( $lid ) {
            $known++;
        }
    }
    update_option( 'zaito_lc_01intern_seen', $seen, false );
    return array( 'seen' => count( $ids ), 'added' => $added, 'known' => $known );
}

/** zaito のまとめ求人に、今載っている会社か。 */
function zaito_lc_is_listed( $company ) {
    static $listed = null;
    if ( null === $listed ) {
        $listed = array();
        if ( function_exists( 'zaito_remote_jobs' ) ) {
            foreach ( zaito_remote_jobs() as $j ) {
                if ( ! empty( $j['company'] ) && empty( $j['closed'] ) ) {
                    $listed[ zaito_lead_name_key( $j['company'] ) ] = true;
                }
            }
        }
    }
    return isset( $listed[ zaito_lead_name_key( $company ) ] );
}

/** 毎日の Cron から呼ぶ。結果は1行の文字にして返し、最後の結果を管理画面用に残す。 */
function zaito_lead_collect_run() {
    if ( ! function_exists( 'zaito_lead_upsert' ) ) {
        return 'leads: 営業先リストがない';
    }
    $h   = zaito_lc_collect_herp();
    $msg = 'leads: HERP 見た会社 ' . $h['seen'] . '・新しい候補 ' . $h['added'] . '・既知 ' . $h['known'];
    $i   = zaito_lc_collect_infra();
    $msg .= '／Infra 見た募集 ' . $i['seen'] . '・新しい候補 ' . $i['added'] . '・既知 ' . $i['known'];
    $z   = zaito_lc_collect_01intern();
    $msg .= '／ゼロワン 見た募集 ' . $z['seen'] . '・新しい候補 ' . $z['added'] . '・既知 ' . $z['known'];
    $f   = zaito_lc_fill_mail( 30 );
    $msg .= '・メールを探した ' . $f['looked'] . '社（見つかった ' . $f['hit'] . '社）';
    update_option( 'zaito_lc_last', array( 'at' => current_time( 'Y-m-d H:i' ), 'msg' => $msg ), false );
    return $msg;
}
