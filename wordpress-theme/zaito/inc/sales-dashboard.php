<?php
/**
 * 営業ダッシュボード（管理画面のメニュー「営業ダッシュボード」）。
 * 2026-12-14 運営者「いまどこに送った、誰が応募した、メールをこの文で送る、などが見られるダッシュボードの管理ツールが欲しい。Salesforce みたいな」。
 *
 * 1画面で次を見る（運営者だけ。一般には出さない）。
 * - 概要：営業先の状況の数、今週・今月に送った数、直接掲載の応募、最近送った会社と最近の応募
 * - 送った記録：いつ・どの会社に・何で（メール／フォーム）・どの件名と本文で送ったか（zaito_sales_log）
 * - 返事・掲載：返事があった会社、掲載OKの会社
 * - 応募：直接掲載の応募（応募者・状態・最後のメッセージ・未読）
 * - 文面：いま自動送信で使っている営業メールの件名と本文
 *
 * 送った記録は、送る仕組みが送るたびに残す（zaito_sales_log_add）。
 * - 自動送信（inc/sales-mail-auto.php の zaito_lm_tick と追いかけのメール）
 * - info@ からの送信（.github/workflows/send-sales-mail.yml）
 * - PCの Chrome でフォームから送った分（prod-leads-import.yml の set_status / import_logs）
 * 12/14 より前に送った分は、リポジトリに残っている送信ファイル（sales/mail, sales/forms）から取り込んだものだけ本文がある。
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function zaito_sales_log_register_type() {
    register_post_type( 'zaito_sales_log', array(
        'label'               => '送った記録',
        'public'              => false,
        'show_ui'             => false,
        'exclude_from_search' => true,
        'publicly_queryable'  => false,
        'show_in_rest'        => false,
        'supports'            => array( 'title', 'editor' ),
    ) );
}
add_action( 'init', 'zaito_sales_log_register_type' );

/**
 * 送った記録を1件残す。
 * $a = array( company, to（メールアドレスかフォームのURL）, subject, body, channel（表示名）, lead_id（任意）, date（任意・Y-m-d か Y-m-d H:i:s） )
 * 同じ会社・同じ件名・同じ日の記録がすでにあれば、2件にしない（取り込みを何度動かしてもよいように）。
 */
function zaito_sales_log_add( array $a ) {
    $company = trim( (string) ( $a['company'] ?? '' ) );
    if ( '' === $company ) {
        return 0;
    }
    $date = (string) ( $a['date'] ?? '' );
    if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
        $date .= ' 10:00:00';
    }
    if ( ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $date ) ) {
        $date = current_time( 'mysql' );
    }
    $subject = (string) ( $a['subject'] ?? '' );
    // 同じ会社に同じ件名で送った記録は1件にする。取り込み直しで日付が分かったときは、日付だけ直す。
    $dup = get_posts( array(
        'post_type'        => 'zaito_sales_log',
        'post_status'      => 'any',
        'posts_per_page'   => 1,
        'fields'           => 'ids',
        'suppress_filters' => true,
        'title'            => $company,
        'meta_query'       => array( array( 'key' => '_sl_subject', 'value' => $subject ) ),
    ) );
    if ( $dup ) {
        if ( ! empty( $a['date'] ) && get_post_field( 'post_date', $dup[0] ) !== $date ) {
            wp_update_post( array( 'ID' => (int) $dup[0], 'post_date' => $date, 'post_date_gmt' => get_gmt_from_date( $date ) ) );
        }
        return (int) $dup[0];
    }
    $lead = (int) ( $a['lead_id'] ?? 0 );
    if ( ! $lead && function_exists( 'zaito_lead_find' ) ) {
        $to   = (string) ( $a['to'] ?? '' );
        $lead = (int) zaito_lead_find( $to ? zaito_lead_domain( $to ) : '', $company );
    }
    $id = wp_insert_post( array(
        'post_type'    => 'zaito_sales_log',
        'post_status'  => 'publish',
        'post_title'   => $company,
        'post_content' => (string) ( $a['body'] ?? '' ),
        'post_date'    => $date,
    ) );
    if ( ! $id || is_wp_error( $id ) ) {
        return 0;
    }
    update_post_meta( $id, '_sl_to', (string) ( $a['to'] ?? '' ) );
    update_post_meta( $id, '_sl_subject', $subject );
    update_post_meta( $id, '_sl_channel', (string) ( $a['channel'] ?? '' ) );
    update_post_meta( $id, '_sl_lead_id', $lead );
    return (int) $id;
}

/** 送った記録（新しい順）。 */
function zaito_sales_logs( $per = 50, $paged = 1, $q = '' ) {
    $args = array(
        'post_type'        => 'zaito_sales_log',
        'post_status'      => 'any',
        'posts_per_page'   => $per,
        'paged'            => $paged,
        'orderby'          => 'date',
        'order'            => 'DESC',
        'suppress_filters' => true,
    );
    if ( '' !== $q ) {
        $args['s'] = $q;
    }
    return new WP_Query( $args );
}

/** 営業先のうち、送った日が $since 以降の会社の数。 */
function zaito_sales_sent_since( $since ) {
    global $wpdb;
    return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type = 'zaito_lead' AND m.meta_key = '_zl_sent_at' AND m.meta_value >= %s", $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/* ---------- 管理画面 ---------- */

function zaito_sales_dash_menu() {
    add_menu_page( '営業ダッシュボード', '営業ダッシュボード', 'manage_options', 'zaito-sales', 'zaito_sales_dash_render', 'dashicons-chart-area', 3 );
}
add_action( 'admin_menu', 'zaito_sales_dash_menu' );

/** 小さな数字のカード。 */
function zaito_sales_dash_tile( $label, $num, $sub = '', $url = '' ) {
    $inner = '<span class="zsd-l">' . esc_html( $label ) . '</span><b>' . esc_html( $num ) . '</b>' . ( $sub ? '<span class="zsd-s">' . esc_html( $sub ) . '</span>' : '' );
    echo $url ? '<a class="zsd-tile" href="' . esc_url( $url ) . '">' . $inner . '</a>' : '<div class="zsd-tile">' . $inner . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

function zaito_sales_dash_style() {
    ?>
    <style>
      .zsd-tabs{display:flex;gap:4px;margin:16px 0 20px;border-bottom:1px solid #dcdfe6;flex-wrap:wrap}
      .zsd-tabs a{padding:8px 14px;text-decoration:none;color:#3B4256;border:1px solid transparent;border-bottom:0;border-radius:6px 6px 0 0;font-weight:600}
      .zsd-tabs a.on{background:#fff;border-color:#dcdfe6;color:#1F4FD6;margin-bottom:-1px}
      .zsd-row{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px;margin:0 0 18px}
      .zsd-tile{display:flex;flex-direction:column;gap:2px;background:#fff;border:1px solid #e3e6ee;border-radius:10px;padding:12px 14px;text-decoration:none;color:#1B2238}
      a.zsd-tile:hover{border-color:#1F4FD6}
      .zsd-tile b{font-size:26px;line-height:1.2}
      .zsd-l{font-size:12px;color:#6B7590;font-weight:600}
      .zsd-s{font-size:12px;color:#6B7590}
      .zsd-cols{display:grid;grid-template-columns:1fr 1fr;gap:18px}
      @media (max-width:1100px){.zsd-cols{grid-template-columns:1fr}}
      .zsd-card{background:#fff;border:1px solid #e3e6ee;border-radius:10px;padding:14px 16px}
      .zsd-card h2{margin:0 0 10px;font-size:15px}
      .zsd-pill{display:inline-block;padding:2px 9px;border-radius:999px;font-size:12px;font-weight:600;white-space:nowrap}
      .zsd-body{white-space:pre-wrap;background:#F7F8FB;border:1px solid #e3e6ee;border-radius:8px;padding:10px 12px;margin:6px 0 0;font-size:12.5px;line-height:1.7;max-width:760px}
      .zsd-muted{color:#6B7590}
      .zsd-dot{display:inline-block;width:8px;height:8px;border-radius:50%;background:#C8313B;margin-right:4px}
      table.zsd-t td,table.zsd-t th{vertical-align:top}
    </style>
    <?php
}

function zaito_sales_dash_render() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'この画面を表示する権限がありません。' );
    }
    $tabs = array(
        'overview' => '概要',
        'send'     => '送る',
        'logs'     => '送った記録',
        'replies'  => '返事・掲載',
        'apps'     => '応募',
        'collect'  => '候補を集める',
        'mails'    => '送ったメール',
        'template' => '文面',
    );
    $notice = zaito_sales_dash_handle_post();
    if ( '' === $notice && function_exists( 'zaito_lm_handle_post' ) ) {
        $notice = zaito_lm_handle_post();
    }
    $tab  = isset( $_GET['tab'] ) && isset( $tabs[ $_GET['tab'] ] ) ? sanitize_key( $_GET['tab'] ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $base = admin_url( 'admin.php?page=zaito-sales' );
    zaito_sales_dash_style();
    echo '<div class="wrap"><h1>営業ダッシュボード</h1>';
    echo '<p class="description">送った会社・送った文面・返事・応募を、ここでまとめて見られます。営業先の状況を変えるときは「<a href="' . esc_url( admin_url( 'edit.php?post_type=job_listing&page=zaito-leads' ) ) . '">営業先リスト</a>」、応募の対応は「<a href="' . esc_url( admin_url( 'admin.php?page=zaito-direct&tab=apps' ) ) . '">直接掲載</a>」から。</p>';
    if ( $notice ) {
        echo '<div class="notice notice-success"><p>' . esc_html( $notice ) . '</p></div>';
    }
    echo '<nav class="zsd-tabs">';
    foreach ( $tabs as $k => $label ) {
        echo '<a class="' . ( $k === $tab ? 'on' : '' ) . '" href="' . esc_url( add_query_arg( 'tab', $k, $base ) ) . '">' . esc_html( $label ) . '</a>';
    }
    echo '</nav>';
    call_user_func( 'zaito_sales_dash_' . $tab, $base );
    echo '</div>';
}

/** 直接掲載の応募の一覧（新しい順）。 */
function zaito_sales_dash_apps_list() {
    return function_exists( 'zaito_direct_applications' ) ? zaito_direct_applications( 'all' ) : array();
}

function zaito_sales_dash_overview( $base ) {
    $counts   = function_exists( 'zaito_lead_counts' ) ? zaito_lead_counts() : array();
    $leads    = admin_url( 'edit.php?post_type=job_listing&page=zaito-leads' );
    $week     = wp_date( 'Y-m-d', strtotime( '-6 days', current_time( 'timestamp' ) ) );
    $month    = wp_date( 'Y-m-01' );
    $apps     = zaito_sales_dash_apps_list();
    $app_st   = function_exists( 'zaito_direct_app_statuses' ) ? zaito_direct_app_statuses() : array();
    $by_st    = array();
    $unread   = 0;
    foreach ( $apps as $a ) {
        $s           = zaito_direct_app_status( $a->ID );
        $by_st[ $s ] = ( $by_st[ $s ] ?? 0 ) + 1;
        if ( get_post_meta( $a->ID, 'unread_company', true ) || get_post_meta( $a->ID, 'unread_student', true ) ) {
            $unread++;
        }
    }

    echo '<h2>営業</h2><div class="zsd-row">';
    zaito_sales_dash_tile( '候補', (int) ( $counts['candidate'] ?? 0 ), '送るか決める会社', add_query_arg( 'st', 'candidate', $leads ) );
    zaito_sales_dash_tile( '送信OK', (int) ( $counts['approved'] ?? 0 ), '送る順番待ち', add_query_arg( 'st', 'approved', $leads ) );
    zaito_sales_dash_tile( '送った', (int) ( $counts['sent'] ?? 0 ) + (int) ( $counts['followed'] ?? 0 ), '返事待ち', add_query_arg( 'st', 'sent', $leads ) );
    zaito_sales_dash_tile( '返事あり', (int) ( $counts['replied'] ?? 0 ), '', add_query_arg( 'tab', 'replies', $base ) );
    zaito_sales_dash_tile( '掲載OK', (int) ( $counts['won'] ?? 0 ), '', add_query_arg( 'tab', 'replies', $base ) );
    zaito_sales_dash_tile( '今週送った', zaito_sales_sent_since( $week ), '直近7日（会社の数）', add_query_arg( 'tab', 'logs', $base ) );
    zaito_sales_dash_tile( '今月送った', zaito_sales_sent_since( $month ), wp_date( 'n月' ), add_query_arg( 'tab', 'logs', $base ) );
    echo '</div>';

    echo '<h2>応募（直接掲載）</h2><div class="zsd-row">';
    zaito_sales_dash_tile( '応募', count( $apps ), 'すべて', add_query_arg( 'tab', 'apps', $base ) );
    foreach ( $app_st as $k => $label ) {
        if ( ! empty( $by_st[ $k ] ) ) {
            zaito_sales_dash_tile( $label, (int) $by_st[ $k ], '', add_query_arg( 'tab', 'apps', $base ) );
        }
    }
    zaito_sales_dash_tile( '未読があるやりとり', $unread, '企業か学生がまだ開いていない', add_query_arg( 'tab', 'apps', $base ) );
    echo '</div>';

    $last = get_option( 'zaito_lm_last' );
    echo '<p class="zsd-muted">メールの自動送信（平日10時）：' . ( get_option( 'zaito_lm_paused' ) ? '止めています' : '動かしています' )
        . ( is_array( $last ) ? esc_html( '　前回 ' . $last['at'] . '：' . $last['msg'] ) : '　まだ一度も動いていません' )
        . '　送る順番待ち（メール）：' . ( function_exists( 'zaito_lm_queue' ) ? count( zaito_lm_queue() ) : 0 ) . '社</p>';

    echo '<div class="zsd-cols"><div class="zsd-card"><h2>最近送った会社</h2>';
    $logs = zaito_sales_logs( 10 );
    if ( ! $logs->posts ) {
        echo '<p class="zsd-muted">まだ記録がありません。</p>';
    } else {
        echo '<table class="widefat striped zsd-t"><tbody>';
        foreach ( $logs->posts as $p ) {
            echo '<tr><td style="width:84px">' . esc_html( get_the_date( 'n/j H:i', $p ) ) . '</td><td><b>' . esc_html( $p->post_title ) . '</b><br><span class="zsd-muted">' . esc_html( get_post_meta( $p->ID, '_sl_channel', true ) . '　' . get_post_meta( $p->ID, '_sl_subject', true ) ) . '</span></td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '<p><a href="' . esc_url( add_query_arg( 'tab', 'logs', $base ) ) . '">送った記録をすべて見る</a></p></div>';

    echo '<div class="zsd-card"><h2>最近の応募</h2>';
    if ( ! $apps ) {
        echo '<p class="zsd-muted">まだ応募はありません。</p>';
    } else {
        echo '<table class="widefat striped zsd-t"><tbody>';
        foreach ( array_slice( $apps, 0, 10 ) as $a ) {
            $job = get_post( (int) get_post_meta( $a->ID, 'job_id', true ) );
            echo '<tr><td style="width:84px">' . esc_html( get_the_date( 'n/j H:i', $a ) ) . '</td><td><b>' . esc_html( (string) get_post_meta( $a->ID, 'applicant_name', true ) ) . '</b>　' . esc_html( $app_st[ zaito_direct_app_status( $a->ID ) ] ?? '' ) . '<br><span class="zsd-muted">' . esc_html( zaito_company_name( (int) get_post_meta( $a->ID, 'company_id', true ) ) . '「' . ( $job ? $job->post_title : '' ) . '」' ) . '</span></td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '<p><a href="' . esc_url( add_query_arg( 'tab', 'apps', $base ) ) . '">応募をすべて見る</a></p></div></div>';
}

function zaito_sales_dash_logs( $base ) {
    $q     = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $paged = max( 1, isset( $_GET['paged'] ) ? (int) $_GET['paged'] : 1 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $logs  = zaito_sales_logs( 50, $paged, $q );
    echo '<form method="get" style="margin:0 0 12px"><input type="hidden" name="page" value="zaito-sales"><input type="hidden" name="tab" value="logs">';
    echo '<input type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="会社名・本文で探す"> <button class="button">探す</button></form>';
    echo '<p class="zsd-muted">全 ' . (int) $logs->found_posts . ' 件。1行が1回の送信です。会社名の下の色の印は、その会社のいまの状況（営業先リストと同じ）です。本文は「本文を見る」で開きます。12/14 より前の分は、リポジトリに送信ファイルが残っているものだけ本文があります（それ以外は営業先リストの「送った日」とメモで確かめられます）。</p>';
    echo '<table class="widefat striped zsd-t"><thead><tr><th style="width:90px">日時</th><th style="width:20%">会社</th><th style="width:110px">手段</th><th>件名と本文</th></tr></thead><tbody>';
    if ( ! $logs->posts ) {
        echo '<tr><td colspan="4">記録がありません。</td></tr>';
    }
    foreach ( $logs->posts as $p ) {
        $to   = (string) get_post_meta( $p->ID, '_sl_to', true );
        $lead = (int) get_post_meta( $p->ID, '_sl_lead_id', true );
        $st   = $lead && function_exists( 'zaito_lead_get' ) ? zaito_lead_get( $lead, 'status' ) : '';
        $sts  = function_exists( 'zaito_lead_statuses' ) ? zaito_lead_statuses() : array();
        echo '<tr><td>' . esc_html( get_the_date( 'Y/n/j H:i', $p ) ) . '</td>';
        echo '<td><b>' . esc_html( $p->post_title ) . '</b>';
        if ( $st && isset( $sts[ $st ] ) ) {
            echo '<br><span class="zsd-pill" style="color:' . esc_attr( $sts[ $st ][1] ) . ';background:' . esc_attr( $sts[ $st ][2] ) . '">' . esc_html( $sts[ $st ][0] ) . '</span>';
        }
        echo '<br><span class="zsd-muted" style="word-break:break-all">' . ( preg_match( '#^https?://#', $to ) ? '<a href="' . esc_url( $to ) . '" target="_blank" rel="noopener">フォーム</a>' : esc_html( $to ) ) . '</span></td>';
        echo '<td>' . esc_html( (string) get_post_meta( $p->ID, '_sl_channel', true ) ) . '</td>';
        echo '<td><b>' . esc_html( (string) get_post_meta( $p->ID, '_sl_subject', true ) ) . '</b>';
        if ( '' !== trim( $p->post_content ) ) {
            // 送るときに「〇〇」を名前に変えて送っている。記録の本文に〇〇が残っていれば、差出人の名前（営業先リストで設定）で表示する。
            $sender = trim( (string) get_option( 'zaito_lm_sender', '' ) );
            $body   = '' !== $sender ? str_replace( '〇〇', $sender, $p->post_content ) : $p->post_content;
            echo '<details><summary>本文を見る</summary><div class="zsd-body">' . esc_html( $body ) . '</div></details>';
        } else {
            echo '<br><span class="zsd-muted">本文の記録なし</span>';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table>';
    if ( $logs->max_num_pages > 1 ) {
        echo '<p>';
        for ( $i = 1; $i <= $logs->max_num_pages; $i++ ) {
            echo $i === $paged ? '<b>' . (int) $i . '</b> ' : '<a href="' . esc_url( add_query_arg( array( 'tab' => 'logs', 'q' => $q, 'paged' => $i ), $base ) ) . '">' . (int) $i . '</a> ';
        }
        echo '</p>';
    }
}

function zaito_sales_dash_replies( $base ) {
    $sts = zaito_lead_statuses();
    foreach ( array( 'replied', 'won', 'lost' ) as $s ) {
        $ids = get_posts( array(
            'post_type'        => 'zaito_lead',
            'post_status'      => 'any',
            'posts_per_page'   => 200,
            'suppress_filters' => true,
            'meta_query'       => array( array( 'key' => '_zl_status', 'value' => $s ) ),
        ) );
        echo '<h2>' . esc_html( $sts[ $s ][0] ) . '（' . count( $ids ) . '社）</h2>';
        if ( ! $ids ) {
            echo '<p class="zsd-muted">ありません。</p>';
            continue;
        }
        echo '<table class="widefat striped zsd-t"><thead><tr><th style="width:22%">会社</th><th style="width:110px">送った日</th><th style="width:110px">返事の日</th><th>メモ</th></tr></thead><tbody>';
        foreach ( $ids as $p ) {
            $site = zaito_lead_get( $p->ID, 'site_url' );
            echo '<tr><td><b>' . esc_html( $p->post_title ) . '</b>' . ( $site ? '<br><a href="' . esc_url( $site ) . '" target="_blank" rel="noopener">' . esc_html( zaito_lead_get( $p->ID, 'domain' ) ) . '</a>' : '' ) . '</td>';
            echo '<td>' . esc_html( zaito_lead_get( $p->ID, 'sent_at' ) ) . '</td><td>' . esc_html( zaito_lead_get( $p->ID, 'replied_at' ) ) . '</td>';
            echo '<td><div style="white-space:pre-wrap">' . esc_html( zaito_lead_get( $p->ID, 'note' ) ) . '</div></td></tr>';
        }
        echo '</tbody></table>';
    }
}

function zaito_sales_dash_apps( $base ) {
    $apps   = zaito_sales_dash_apps_list();
    $app_st = zaito_direct_app_statuses();
    $who    = array( 'company' => '企業', 'student' => '学生', 'admin' => '運営' );
    echo '<p class="zsd-muted">直接掲載の求人への応募です。「やりとりを開く」で、企業と学生のメッセージを読めます（運営は読むだけ）。<span class="zsd-dot"></span>は、相手がまだ開いていないメッセージがあるしるしです。</p>';
    echo '<table class="widefat striped zsd-t"><thead><tr><th style="width:90px">応募日</th><th style="width:16%">応募者</th><th>求人</th><th style="width:90px">状態</th><th style="width:170px">最後のメッセージ</th><th style="width:150px">未読</th><th style="width:110px"></th></tr></thead><tbody>';
    if ( ! $apps ) {
        echo '<tr><td colspan="7">まだ応募はありません。</td></tr>';
    }
    foreach ( $apps as $a ) {
        $job  = get_post( (int) get_post_meta( $a->ID, 'job_id', true ) );
        $last = (string) get_post_meta( $a->ID, 'last_message_at', true );
        $uc   = get_post_meta( $a->ID, 'unread_company', true );
        $us   = get_post_meta( $a->ID, 'unread_student', true );
        echo '<tr><td>' . esc_html( get_the_date( 'Y/n/j H:i', $a ) ) . '</td>';
        echo '<td><b>' . esc_html( (string) get_post_meta( $a->ID, 'applicant_name', true ) ) . '</b></td>';
        echo '<td>' . esc_html( $job ? $job->post_title : '（削除された求人）' ) . '<br><span class="zsd-muted">' . esc_html( zaito_company_name( (int) get_post_meta( $a->ID, 'company_id', true ) ) ) . '</span></td>';
        echo '<td>' . esc_html( $app_st[ zaito_direct_app_status( $a->ID ) ] ?? '' ) . '</td>';
        echo '<td>' . ( $last ? esc_html( mysql2date( 'n/j H:i', $last ) . '（' . ( $who[ (string) get_post_meta( $a->ID, 'last_sender', true ) ] ?? '' ) . '）' ) : '<span class="zsd-muted">まだなし</span>' ) . '</td>';
        echo '<td>' . ( $us ? '<span class="zsd-dot"></span>学生が未読<br>' : '' ) . ( $uc ? '<span class="zsd-dot"></span>企業が未読' : '' ) . ( ! $us && ! $uc ? '<span class="zsd-muted">なし</span>' : '' ) . '</td>';
        echo '<td><a class="button button-small" style="white-space:nowrap" href="' . esc_url( zaito_direct_chat_url( $a->ID ) ) . '" target="_blank" rel="noopener">やりとりを開く</a></td></tr>';
    }
    echo '</tbody></table>';
}

/** 本番だけで送る（試験環境から相手の会社に送らないため）。 */
function zaito_sales_dash_can_send() {
    return 'zaito-work.com' === wp_parse_url( home_url(), PHP_URL_HOST ) && ! ( defined( 'ZAITO_STAGING' ) && ZAITO_STAGING );
}

/** フォームに貼る本文（メールの本文から、返信のお願いをメールアドレスあてに変え、配信停止の一文を外したもの）。 */
function zaito_sales_form_body( $id, $name ) {
    $body = zaito_lm_body( $id, $name );
    $body = str_replace( '本メールにご返信いただけますと幸いです。', 'info@zaito-work.com までご連絡いただけますと幸いです。', $body );
    return preg_replace( '/\n本メールは、御社ウェブサイトに掲載のアドレス宛に[^\n]*\n?/u', '', $body );
}

/** 候補集め・アドレス探しを、画面を待たせずに裏で動かす（WP-Cron）。 */
function zaito_sales_collect_event() {
    if ( function_exists( 'zaito_lead_collect_run' ) ) {
        @set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
        zaito_lead_collect_run();
    }
}
add_action( 'zaito_sales_collect_event', 'zaito_sales_collect_event' );

function zaito_sales_findmail_event() {
    if ( function_exists( 'zaito_lc_fill_mail' ) ) {
        @set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
        $f = zaito_lc_fill_mail( 30 );
        update_option( 'zaito_lc_mail_last', array( 'at' => current_time( 'Y-m-d H:i' ), 'msg' => 'メールを探した ' . $f['looked'] . '社（見つかった ' . $f['hit'] . '社）' ), false );
    }
}
add_action( 'zaito_sales_findmail_event', 'zaito_sales_findmail_event' );

/** ダッシュボードのボタンの処理。表示する一言を返す。 */
function zaito_sales_dash_handle_post() {
    if ( empty( $_POST['zsd_action'] ) || ! current_user_can( 'manage_options' ) ) {
        return '';
    }
    check_admin_referer( 'zaito_sales_dash' );
    $action = sanitize_key( wp_unslash( $_POST['zsd_action'] ) );
    $ids    = array_map( 'intval', (array) ( $_POST['ids'] ?? array() ) );
    $ids    = array_values( array_filter( $ids, function ( $id ) {
        return 'zaito_lead' === get_post_type( $id );
    } ) );
    $name   = trim( (string) get_option( 'zaito_lm_sender', '' ) );

    if ( 'save_tpl' === $action ) {
        $subj = isset( $_POST['tpl_subject'] ) ? sanitize_text_field( wp_unslash( $_POST['tpl_subject'] ) ) : '';
        $body = isset( $_POST['tpl_body'] ) ? sanitize_textarea_field( wp_unslash( $_POST['tpl_body'] ) ) : '';
        update_option( 'zaito_lm_tpl_subject', $subj === zaito_lm_default_template( 'subject' ) ? '' : $subj, false );
        update_option( 'zaito_lm_tpl_body', str_replace( "\r\n", "\n", $body ) === zaito_lm_default_template( 'body' ) ? '' : str_replace( "\r\n", "\n", $body ), false );
        $fol = isset( $_POST['tpl_followup'] ) ? str_replace( "\r\n", "\n", sanitize_textarea_field( wp_unslash( $_POST['tpl_followup'] ) ) ) : '';
        update_option( 'zaito_lm_tpl_followup', $fol === zaito_lm_default_template( 'followup' ) ? '' : $fol, false );
        return '文面を保存しました。次に送るメールから、この文面になります。';
    }
    if ( 'reset_tpl' === $action ) {
        delete_option( 'zaito_lm_tpl_subject' );
        delete_option( 'zaito_lm_tpl_body' );
        delete_option( 'zaito_lm_tpl_followup' );
        return '文面を最初のものに戻しました。';
    }
    if ( 'send_mail' === $action ) {
        if ( ! zaito_sales_dash_can_send() ) {
            return '本番ではないので送りませんでした。';
        }
        if ( '' === $name ) {
            return '差出人の名前が空なので送りませんでした。上の「本文の差出人の名前」を入れて保存してください。';
        }
        $ok = 0; $ng = 0;
        foreach ( array_slice( $ids, 0, ZAITO_LM_DAILY ) as $id ) {
            if ( 'approved' !== zaito_lead_get( $id, 'status' ) ) {
                continue;
            }
            zaito_lm_send_one( $id, $name, 'メール（ダッシュボード）' ) ? $ok++ : $ng++;
            sleep( 1 );
        }
        return "送りました：{$ok}社" . ( $ng ? "／送れなかった：{$ng}社（営業先リストのメモに残しています）" : '' );
    }
    if ( 'mark_form_sent' === $action ) {
        $n = 0;
        foreach ( $ids as $id ) {
            if ( ! in_array( zaito_lead_get( $id, 'status' ), array( 'candidate', 'approved' ), true ) ) {
                continue;
            }
            zaito_lead_set_status( $id, 'sent' );
            update_post_meta( $id, '_zl_note', trim( zaito_lead_get( $id, 'note' ) . "\n" . current_time( 'Y-m-d' ) . ' フォームで送信（ダッシュボードで記録）' ) );
            zaito_sales_log_add( array( 'company' => get_the_title( $id ), 'to' => zaito_lead_get( $id, 'contact' ), 'subject' => zaito_lm_subject( $id ), 'body' => zaito_sales_form_body( $id, '' !== $name ? $name : '〇〇' ), 'channel' => 'フォーム（手で送信）', 'lead_id' => $id ) );
            $n++;
        }
        return "{$n}社を「送った」にして、送った記録に残しました。";
    }
    if ( 'approve' === $action || 'skip' === $action ) {
        $n = 0;
        foreach ( $ids as $id ) {
            if ( 'candidate' === zaito_lead_get( $id, 'status' ) ) {
                zaito_lead_set_status( $id, 'approve' === $action ? 'approved' : 'skip' );
                $n++;
            }
        }
        return 'approve' === $action ? "{$n}社を「送信OK」にしました。「送る」タブから送れます。" : "{$n}社を「送らない」にしました。";
    }
    if ( 'collect_now' === $action || 'find_mail_now' === $action ) {
        if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
            return 'サーバーの設定で、この画面から裏で動かせませんでした。毎朝の自動の候補集めをお待ちください。';
        }
        $hook = 'collect_now' === $action ? 'zaito_sales_collect_event' : 'zaito_sales_findmail_event';
        if ( ! wp_next_scheduled( $hook ) ) {
            wp_schedule_single_event( time(), $hook );
        }
        spawn_cron();
        return 'collect_now' === $action ? '候補集めを始めました。数分かかります。しばらくしてからこの画面を開き直してください。' : 'メールアドレス探しを始めました。数分かかります。しばらくしてからこの画面を開き直してください。';
    }
    return '';
}

/** 送信OKの会社（メールで送れる会社と、フォームの会社）。 */
function zaito_sales_dash_approved() {
    $ids  = get_posts( array(
        'post_type'        => 'zaito_lead',
        'post_status'      => 'any',
        'posts_per_page'   => 300,
        'fields'           => 'ids',
        'orderby'          => 'date',
        'order'            => 'ASC',
        'suppress_filters' => true,
        'meta_query'       => array( array( 'key' => '_zl_status', 'value' => 'approved' ) ),
    ) );
    $mail = array();
    $form = array();
    foreach ( $ids as $id ) {
        if ( '' !== zaito_lm_address( $id ) && ! get_post_meta( $id, '_zl_mail_tried', true ) ) {
            $mail[] = (int) $id;
        } elseif ( preg_match( '#^https?://#', (string) zaito_lead_get( $id, 'contact' ) ) ) {
            $form[] = (int) $id;
        }
    }
    return array( $mail, $form );
}

function zaito_sales_dash_send( $base ) {
    list( $mail, $form ) = zaito_sales_dash_approved();
    $name = trim( (string) get_option( 'zaito_lm_sender', '' ) );
    $shown = '' !== $name ? $name : '〇〇';
    if ( function_exists( 'zaito_lm_render_box' ) ) {
        zaito_lm_render_box();
    }
    if ( ! zaito_sales_dash_can_send() ) {
        echo '<p style="color:#b32d2e">ここは本番ではないので、送るボタンを押しても送りません。</p>';
    }

    echo '<h2>メールで送る（' . count( $mail ) . '社）</h2>';
    echo '<p class="zsd-muted">「送信OK」で、メールアドレスが分かっている会社です。チェックして「いま送る」を押すと、info@zaito-work.com から、下の件名と本文で送ります（1回に' . (int) ZAITO_LM_DAILY . '社まで）。送らずに置いておけば、平日10〜18時の自動送信でも順に送られます。</p>';
    if ( $mail ) {
        echo '<form method="post" onsubmit="return confirm(\'チェックした会社に、いまメールを送ります。よろしいですか？\');">';
        wp_nonce_field( 'zaito_sales_dash' );
        echo '<input type="hidden" name="zsd_action" value="send_mail">';
        echo '<table class="widefat striped zsd-t"><thead><tr><th style="width:24px"><input type="checkbox" onclick="this.closest(\'table\').querySelectorAll(\'.zsd-pick\').forEach(c=>c.checked=this.checked)"></th><th style="width:22%">会社</th><th style="width:20%">送り先</th><th>件名と本文</th></tr></thead><tbody>';
        foreach ( $mail as $id ) {
            echo '<tr><td><input type="checkbox" class="zsd-pick" name="ids[]" value="' . (int) $id . '"></td><td><b>' . esc_html( get_the_title( $id ) ) . '</b></td><td>' . esc_html( zaito_lm_address( $id ) ) . '</td>';
            echo '<td><b>' . esc_html( zaito_lm_subject( $id ) ) . '</b><details><summary>本文を見る</summary><div class="zsd-body">' . esc_html( zaito_lm_body( $id, $shown ) ) . '</div></details></td></tr>';
        }
        echo '</tbody></table><p><button class="button button-primary">チェックした会社にいま送る</button></p></form>';
    } else {
        echo '<p>いまはありません。「候補を集める」タブで候補を「送信OK」にすると、ここに出ます。</p>';
    }

    echo '<h2 style="margin-top:28px">フォームで送る（' . count( $form ) . '社）</h2>';
    echo '<p class="zsd-muted">メールアドレスが分からず、問い合わせフォームしかない会社です。サーバーからは送れないので、「フォームを開く」でページを開き、件名と本文をコピーして貼って送ってください（PCの Chrome に頼むこともできます）。送ったら「送った」にチェックして下のボタンを押すと、送った記録に残ります。</p>';
    if ( $form ) {
        echo '<form method="post">';
        wp_nonce_field( 'zaito_sales_dash' );
        echo '<input type="hidden" name="zsd_action" value="mark_form_sent">';
        echo '<table class="widefat striped zsd-t"><thead><tr><th style="width:44px">送った</th><th style="width:22%">会社</th><th>件名と本文</th></tr></thead><tbody>';
        foreach ( $form as $id ) {
            $subj = zaito_lm_subject( $id );
            $body = zaito_sales_form_body( $id, $shown );
            echo '<tr><td><input type="checkbox" name="ids[]" value="' . (int) $id . '"></td><td><b>' . esc_html( get_the_title( $id ) ) . '</b><br><a class="button button-small" style="margin-top:4px" href="' . esc_url( zaito_lead_get( $id, 'contact' ) ) . '" target="_blank" rel="noopener">フォームを開く</a></td>';
            echo '<td><b>' . esc_html( $subj ) . '</b> <button type="button" class="button button-small" data-copy="' . esc_attr( $subj ) . '">件名をコピー</button>';
            echo '<details><summary>本文を見る</summary><div class="zsd-body">' . esc_html( $body ) . '</div><button type="button" class="button button-small" style="margin-top:6px" data-copy="' . esc_attr( $body ) . '">本文をコピー</button></details></td></tr>';
        }
        echo '</tbody></table><p><button class="button">チェックした会社を「送った」にする</button></p></form>';
        echo '<script>document.querySelectorAll("[data-copy]").forEach(function(b){b.addEventListener("click",function(){navigator.clipboard.writeText(b.dataset.copy).then(function(){var t=b.textContent;b.textContent="コピーしました";setTimeout(function(){b.textContent=t},1500)})})});</script>';
    } else {
        echo '<p>いまはありません。</p>';
    }
}

function zaito_sales_dash_collect( $base ) {
    $last  = get_option( 'zaito_lc_last' );
    $mlast = get_option( 'zaito_lc_mail_last' );
    $sizes = zaito_lead_sizes();
    echo '<div class="zsd-card" style="margin-bottom:18px"><h2>候補を集める</h2>';
    echo '<p>毎朝6時15分に、HERP のフルリモートの求人（インターン・アルバイト・業務委託）と、Infra の在宅可の長期インターンから、まだリストにない会社を自動で集め、会社のサイトでメールアドレスも探しています。待たずに今すぐ動かすこともできます。</p>';
    echo '<p class="zsd-muted">前回の候補集め：' . ( is_array( $last ) ? esc_html( $last['at'] . '（' . $last['msg'] . '）' ) : 'まだ一度も動いていません' ) . '<br>前回のアドレス探し（このボタンから）：' . ( is_array( $mlast ) ? esc_html( $mlast['at'] . '（' . $mlast['msg'] . '）' ) : 'まだありません' ) . '</p>';
    echo '<form method="post" style="display:inline-block;margin-right:8px">';
    wp_nonce_field( 'zaito_sales_dash' );
    echo '<input type="hidden" name="zsd_action" value="collect_now"><button class="button button-primary">いま候補を集める</button></form>';
    echo '<form method="post" style="display:inline-block">';
    wp_nonce_field( 'zaito_sales_dash' );
    echo '<input type="hidden" name="zsd_action" value="find_mail_now"><button class="button">候補のメールアドレスを探す（30社）</button></form>';
    echo '<p class="zsd-muted" style="margin-top:8px">1社ずつ手で足すときや、CSV でまとめて足すときは「<a href="' . esc_url( admin_url( 'edit.php?post_type=job_listing&page=zaito-leads' ) ) . '">営業先リスト</a>」の下のほうから。</p></div>';

    $ids = get_posts( array(
        'post_type'        => 'zaito_lead',
        'post_status'      => 'any',
        'posts_per_page'   => 100,
        'orderby'          => 'date',
        'order'            => 'DESC',
        'suppress_filters' => true,
        'meta_query'       => array( array( 'key' => '_zl_status', 'value' => 'candidate' ) ),
    ) );
    echo '<h2>候補（新しい順に100社まで）</h2>';
    echo '<p class="zsd-muted">送ってよい会社にチェックを入れて「送信OKにする」を押すと、「送る」タブに出ます。合わない会社は「送らないにする」へ。</p>';
    if ( ! $ids ) {
        echo '<p>いまは候補がありません。</p>';
        return;
    }
    echo '<form method="post">';
    wp_nonce_field( 'zaito_sales_dash' );
    echo '<table class="widefat striped zsd-t"><thead><tr><th style="width:24px"><input type="checkbox" onclick="this.closest(\'table\').querySelectorAll(\'.zsd-pick\').forEach(c=>c.checked=this.checked)"></th><th style="width:22%">会社</th><th>見つけた求人</th><th style="width:110px">連絡先</th><th style="width:120px">大きさ</th><th style="width:90px">足した日</th></tr></thead><tbody>';
    foreach ( $ids as $p ) {
        $id   = $p->ID;
        $kind = '' !== zaito_lm_address( $id ) ? 'メール' : ( preg_match( '#^https?://#', (string) zaito_lead_get( $id, 'contact' ) ) ? 'フォーム' : 'なし' );
        $src  = zaito_lead_get( $id, 'source_url' );
        $site = zaito_lead_get( $id, 'site_url' );
        echo '<tr><td><input type="checkbox" class="zsd-pick" name="ids[]" value="' . (int) $id . '"></td>';
        echo '<td><b>' . esc_html( $p->post_title ) . '</b>' . ( $site ? '<br><a href="' . esc_url( $site ) . '" target="_blank" rel="noopener">' . esc_html( zaito_lead_get( $id, 'domain' ) ) . '</a>' : '' ) . '</td>';
        echo '<td>' . ( $src ? '<a href="' . esc_url( $src ) . '" target="_blank" rel="noopener">' . esc_html( zaito_lead_get( $id, 'job_title' ) ?: '求人を開く' ) . '</a>' : esc_html( zaito_lead_get( $id, 'job_title' ) ) ) . '<br><span class="zsd-muted">' . esc_html( zaito_lead_get( $id, 'source' ) ) . '</span></td>';
        echo '<td>' . esc_html( $kind ) . '</td><td>' . esc_html( $sizes[ zaito_lead_get( $id, 'size' ) ] ?? '不明' ) . '</td><td>' . esc_html( get_the_date( 'n/j', $p ) ) . '</td></tr>';
    }
    echo '</tbody></table><p><button class="button button-primary" name="zsd_action" value="approve">チェックした会社を送信OKにする</button> <button class="button" name="zsd_action" value="skip">チェックした会社を送らないにする</button></p></form>';
}

function zaito_sales_dash_template( $base ) {
    $name  = trim( (string) get_option( 'zaito_lm_sender', '' ) );
    $name  = '' === $name ? '〇〇' : $name;
    $edited = '' !== trim( (string) get_option( 'zaito_lm_tpl_body', '' ) ) || '' !== trim( (string) get_option( 'zaito_lm_tpl_subject', '' ) );
    echo '<p class="zsd-muted">営業メールの件名と本文です。ここで直すと、メールの自動送信・「送る」タブのメール・フォームに貼る本文が、すべてこの文面になります。' . ( $edited ? '<b>いまは編集した文面を使っています。</b>' : 'いまは最初の文面を使っています。' ) . '</p>';
    echo '<p class="zsd-muted">差し込み：<code>{会社名}</code> 相手の会社名　<code>{求人名}</code> 見つけた求人の名前　<code>{求人名（短く）}</code> 件名用に短くした求人の名前　<code>{名前}</code> 差出人の名前　<code>{紹介中の一文}</code> zaitoで紹介中の会社にだけ入る一文（改行つき）　<code>{掲載のしかた}</code> 紹介中なら「zaitoで直接」、それ以外は「zaitoに」</p>';
    echo '<form method="post">';
    wp_nonce_field( 'zaito_sales_dash' );
    echo '<p><label><b>件名</b><br><input type="text" name="tpl_subject" value="' . esc_attr( zaito_lm_template( 'subject' ) ) . '" class="large-text" style="width:100%;max-width:900px"></label></p>';
    echo '<p><label><b>追いかけのメール（送って7日たっても返事がない会社に1回だけ。件名は「Re: 」＋上の件名）</b><br><textarea name="tpl_followup" rows="16" class="large-text" style="width:100%;max-width:900px;font-size:13px;line-height:1.7">' . esc_textarea( zaito_lm_template( 'followup' ) ) . '</textarea></label></p>';
    echo '<p><label><b>本文</b><br><textarea name="tpl_body" rows="34" class="large-text" style="width:100%;max-width:900px;font-size:13px;line-height:1.7">' . esc_textarea( zaito_lm_template( 'body' ) ) . '</textarea></label></p>';
    echo '<p><button class="button button-primary" name="zsd_action" value="save_tpl">文面を保存</button> ';
    echo '<button class="button" name="zsd_action" value="reset_tpl" onclick="return confirm(\'最初の文面に戻します。よろしいですか？\')">最初の文面に戻す</button></p></form>';

    // 見本は、送信OKか送った会社のうち、いちばん新しい1社で作る（実際に送る文面と同じ作り方）。
    $ids = get_posts( array(
        'post_type'        => 'zaito_lead',
        'post_status'      => 'any',
        'posts_per_page'   => 1,
        'fields'           => 'ids',
        'suppress_filters' => true,
        'meta_query'       => array( array( 'key' => '_zl_status', 'value' => array( 'approved', 'sent' ), 'compare' => 'IN' ) ),
    ) );
    if ( ! $ids ) {
        return;
    }
    echo '<h2 style="margin-top:24px">見本（保存した文面で、' . esc_html( get_the_title( $ids[0] ) ) . 'に送るとき）</h2>';
    echo '<div class="zsd-card" style="max-width:820px"><p><b>件名：</b>' . esc_html( zaito_lm_subject( $ids[0] ) ) . '</p>';
    echo '<p><b>差出人：</b>zaito 大学生の在宅求人サイト &lt;info@zaito-work.com&gt;（控えは info@ にBCC）</p>';
    echo '<div class="zsd-body">' . esc_html( zaito_lm_body( $ids[0], $name ) ) . '</div></div>';
}

/** 送ったメールの記録（inc/mail-log.php）。新しい順に200件。 */
function zaito_sales_dash_mails( $base ) {
    $log = get_option( 'zaito_mail_log', array() );
    $log = is_array( $log ) ? array_reverse( $log ) : array();
    $q   = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ( '' !== $q ) {
        $log = array_values( array_filter( $log, function ( $r ) use ( $q ) {
            return false !== mb_stripos( $r['s'] . ' ' . $r['to'], $q );
        } ) );
    }
    echo '<p class="zsd-muted">サイトが送ったメール（応募・メッセージの通知、営業メール、登録の確認メールなど）の記録です。宛先はドメインだけを残しています。「送れた」は、サーバーがメールを出せたという意味で、相手の受信箱に届いたかまでは分かりません。12/16 から記録しています。</p>';
    echo '<form method="get" style="margin:0 0 12px"><input type="hidden" name="page" value="zaito-sales"><input type="hidden" name="tab" value="mails">';
    echo '<input type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="件名・ドメインで探す"> <button class="button">探す</button></form>';
    echo '<table class="widefat striped zsd-t"><thead><tr><th style="width:130px">日時</th><th style="width:80px">結果</th><th style="width:22%">宛先のドメイン</th><th>件名</th></tr></thead><tbody>';
    if ( ! $log ) {
        echo '<tr><td colspan="4">まだ記録がありません。</td></tr>';
    }
    foreach ( array_slice( $log, 0, 200 ) as $r ) {
        echo '<tr><td>' . esc_html( mysql2date( 'n/j H:i', $r['t'] ) ) . '</td>';
        echo '<td>' . ( $r['ok'] ? '送れた' : '<b style="color:#C8313B">送れなかった</b>' ) . '</td>';
        echo '<td>' . esc_html( $r['to'] ) . '</td>';
        echo '<td>' . esc_html( $r['s'] ) . ( $r['e'] ? '<br><span class="zsd-muted">' . esc_html( $r['e'] ) . '</span>' : '' ) . '</td></tr>';
    }
    echo '</tbody></table>';
}
