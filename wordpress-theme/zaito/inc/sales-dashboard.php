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
 * - 自動送信（inc/sales-mail-auto.php の zaito_lm_run）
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
        'logs'     => '送った記録',
        'replies'  => '返事・掲載',
        'apps'     => '応募',
        'template' => '文面',
    );
    $tab  = isset( $_GET['tab'] ) && isset( $tabs[ $_GET['tab'] ] ) ? sanitize_key( $_GET['tab'] ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $base = admin_url( 'admin.php?page=zaito-sales' );
    zaito_sales_dash_style();
    echo '<div class="wrap"><h1>営業ダッシュボード</h1>';
    echo '<p class="description">送った会社・送った文面・返事・応募を、ここでまとめて見られます。営業先の状況を変えるときは「<a href="' . esc_url( admin_url( 'edit.php?post_type=job_listing&page=zaito-leads' ) ) . '">営業先リスト</a>」、応募の対応は「<a href="' . esc_url( admin_url( 'admin.php?page=zaito-direct&tab=apps' ) ) . '">直接掲載</a>」から。</p>';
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

function zaito_sales_dash_template( $base ) {
    $name = trim( (string) get_option( 'zaito_lm_sender', '' ) );
    $name = '' === $name ? '〇〇' : $name;
    // 見本は、送信OKか送った会社のうち、いちばん新しい1社で作る（実際に送る文面と同じ作り方）。
    $ids = get_posts( array(
        'post_type'        => 'zaito_lead',
        'post_status'      => 'any',
        'posts_per_page'   => 1,
        'fields'           => 'ids',
        'suppress_filters' => true,
        'meta_query'       => array( array( 'key' => '_zl_status', 'value' => array( 'approved', 'sent' ), 'compare' => 'IN' ) ),
    ) );
    echo '<p class="zsd-muted">メールの自動送信（平日10時・送信OKの会社）で、いま使っている文面です。件名と本文の「求人名」「会社名」は、送る会社ごとに入れ替わります。フォームから送る分（PCの Chrome）は、sales/leads/make_send_files.py で同じ文面から作っています。</p>';
    if ( ! $ids || ! function_exists( 'zaito_lm_body' ) ) {
        echo '<p>見本を作れる会社がありません。</p>';
        return;
    }
    echo '<div class="zsd-card" style="max-width:820px"><p class="zsd-l">見本の会社：' . esc_html( get_the_title( $ids[0] ) ) . '</p>';
    echo '<p><b>件名：</b>' . esc_html( zaito_lm_subject( $ids[0] ) ) . '</p>';
    echo '<p><b>差出人：</b>zaito 大学生の在宅求人サイト &lt;info@zaito-work.com&gt;（控えは info@ にBCC）</p>';
    echo '<div class="zsd-body">' . esc_html( zaito_lm_body( $ids[0], $name ) ) . '</div></div>';
}
