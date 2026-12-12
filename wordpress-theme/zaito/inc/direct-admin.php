<?php
/**
 * 直接掲載: 運営の管理画面（WordPress管理画面「直接掲載」）。
 * 企業の承認・求人の審査・応募のようす・内定（成果報酬）の記録・設定をタブで切り替える。
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function zaito_direct_admin_menu() {
    $pending = zaito_direct_admin_counts();
    $badge   = $pending['todo'] ? ' <span class="awaiting-mod">' . (int) $pending['todo'] . '</span>' : '';
    add_menu_page( '直接掲載', '直接掲載' . $badge, 'manage_options', 'zaito-direct', 'zaito_direct_admin_page', 'dashicons-groups', 4 );
}
add_action( 'admin_menu', 'zaito_direct_admin_menu' );

function zaito_direct_admin_counts() {
    static $c = null;
    if ( null !== $c ) {
        return $c;
    }
    $companies = get_users( array( 'role' => 'zaito_company', 'fields' => 'ID' ) );
    $c         = array( 'companies' => 0, 'jobs' => 0, 'stale' => 0, 'offers' => 0 );
    foreach ( $companies as $uid ) {
        if ( 'pending' === zaito_company_status( $uid ) ) {
            $c['companies']++;
        }
    }
    $c['jobs'] = count( get_posts( array(
        'post_type'      => 'job_listing',
        'post_status'    => 'any',
        'posts_per_page' => 200,
        'fields'         => 'ids',
        'meta_query'     => array( array( 'key' => '_zaito_review', 'value' => 'pending' ) ),
    ) ) );
    foreach ( zaito_direct_applications( 'all' ) as $a ) {
        if ( zaito_direct_is_stale( $a ) ) {
            $c['stale']++;
        }
        if ( 'unbilled' === get_post_meta( $a->ID, 'fee_status', true ) ) {
            $c['offers']++;
        }
    }
    $c['todo'] = $c['companies'] + $c['jobs'];
    return $c;
}

/** 企業がまだ一度も返信しておらず、応募から3日以上たっている応募。 */
function zaito_direct_is_stale( $app ) {
    return ! get_post_meta( $app->ID, 'first_reply_at', true )
        && in_array( zaito_direct_app_status( $app->ID ), array( 'new' ), true )
        && strtotime( $app->post_date ) < current_time( 'timestamp' ) - 3 * DAY_IN_SECONDS;
}

function zaito_direct_admin_url( $tab, $args = array() ) {
    return add_query_arg( array_merge( array( 'page' => 'zaito-direct', 'tab' => $tab ), $args ), admin_url( 'admin.php' ) );
}

function zaito_direct_admin_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    $tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'overview';
    $c    = zaito_direct_admin_counts();
    $tabs = array(
        'overview'  => '概要',
        'companies' => '企業' . ( $c['companies'] ? '（承認待ち ' . $c['companies'] . '）' : '' ),
        'jobs'      => '求人の審査' . ( $c['jobs'] ? '（' . $c['jobs'] . '）' : '' ),
        'apps'      => '応募・やりとり',
        'offers'    => '内定・成果報酬' . ( $c['offers'] ? '（未請求 ' . $c['offers'] . '）' : '' ),
        'starts'    => '働き始めたかの確認' . ( count( zaito_direct_start_check_apps() ) ? '（' . count( zaito_direct_start_check_apps() ) . '）' : '' ),
        'settings'  => '設定',
    );
    if ( ! isset( $tabs[ $tab ] ) ) {
        $tab = 'overview';
    }
    echo '<div class="wrap"><h1>直接掲載</h1>';
    if ( isset( $_GET['done'] ) ) {
        echo '<div class="notice notice-success is-dismissible"><p>保存しました。</p></div>';
    }
    echo '<nav class="nav-tab-wrapper">';
    foreach ( $tabs as $k => $label ) {
        printf( '<a href="%s" class="nav-tab%s">%s</a>', esc_url( zaito_direct_admin_url( $k ) ), $k === $tab ? ' nav-tab-active' : '', esc_html( $label ) );
    }
    echo '</nav><div style="margin-top:16px">';
    call_user_func( 'zaito_direct_admin_tab_' . $tab );
    echo '</div></div>';
}

function zaito_direct_admin_tab_overview() {
    $c     = zaito_direct_admin_counts();
    $apps  = zaito_direct_applications( 'all' );
    $count = array_fill_keys( array_keys( zaito_direct_app_statuses() ), 0 );
    foreach ( $apps as $a ) {
        $count[ zaito_direct_app_status( $a->ID ) ]++;
    }
    $open = count( zaito_direct_jobs() );
    $rows = array(
        array( '承認待ちの企業', $c['companies'], 'companies' ),
        array( '審査待ちの求人', $c['jobs'], 'jobs' ),
        array( '掲載中の求人', $open, 'jobs' ),
        array( '応募（すべて）', count( $apps ), 'apps' ),
        array( '3日以上返信がない応募', $c['stale'], 'apps' ),
        array( '内定（すべて）', $count['offer'], 'offers' ),
        array( '未請求の成果報酬', $c['offers'], 'offers' ),
    );
    echo '<table class="widefat striped" style="max-width:520px"><tbody>';
    foreach ( $rows as $r ) {
        printf( '<tr><th><a href="%s">%s</a></th><td style="text-align:right;font-size:16px"><b>%d</b></td></tr>', esc_url( zaito_direct_admin_url( $r[2] ) ), esc_html( $r[0] ), (int) $r[1] );
    }
    echo '</tbody></table>';
    echo '<p>企業の登録ページ: <a href="' . esc_url( home_url( '/company-register/' ) ) . '" target="_blank">' . esc_html( home_url( '/company-register/' ) ) . '</a></p>';
}

function zaito_direct_admin_tab_companies() {
    $users  = get_users( array( 'role' => 'zaito_company', 'orderby' => 'registered', 'order' => 'DESC' ) );
    $labels = array( 'pending' => '承認待ち', 'approved' => '承認済み', 'suspended' => '停止中' );
    echo '<table class="widefat striped"><thead><tr><th>会社</th><th>担当・連絡先</th><th>登録日</th><th>メール確認</th><th>求人</th><th>状態</th><th>操作</th></tr></thead><tbody>';
    if ( ! $users ) {
        echo '<tr><td colspan="7">まだ企業の登録はありません。</td></tr>';
    }
    foreach ( $users as $u ) {
        $st   = zaito_company_status( $u->ID );
        $url  = (string) get_user_meta( $u->ID, 'company_url', true );
        $jobs = count( get_posts( array( 'post_type' => 'job_listing', 'post_status' => 'any', 'posts_per_page' => 100, 'fields' => 'ids', 'meta_query' => array( array( 'key' => '_company_user_id', 'value' => $u->ID ), array( 'key' => '_zaito_direct', 'value' => '1' ) ) ) ) );
        echo '<tr>';
        echo '<td><b>' . esc_html( zaito_company_name( $u->ID ) ) . '</b>' . ( $url ? '<br><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $url ) . '</a>' : '' ) . '</td>';
        echo '<td>' . esc_html( $u->first_name ) . '<br>' . esc_html( $u->user_email ) . '<br>' . esc_html( get_user_meta( $u->ID, 'company_phone', true ) ) . '</td>';
        echo '<td>' . esc_html( mysql2date( 'Y/n/j', $u->user_registered ) ) . '</td>';
        echo '<td>' . ( zaito_is_email_verified( $u->ID ) ? '済み' : 'まだ' ) . '</td>';
        echo '<td>' . (int) $jobs . '</td>';
        echo '<td><b>' . esc_html( $labels[ $st ] ) . '</b></td><td>';
        foreach ( array( 'approved' => '承認する', 'suspended' => '停止する', 'pending' => '承認待ちに戻す' ) as $to => $label ) {
            if ( $to === $st ) {
                continue;
            }
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 4px 4px 0">';
            wp_nonce_field( 'zaito_direct_admin_company_' . $u->ID );
            echo '<input type="hidden" name="action" value="zaito_direct_admin_company"><input type="hidden" name="user_id" value="' . (int) $u->ID . '"><input type="hidden" name="to" value="' . esc_attr( $to ) . '">';
            echo '<button class="button' . ( 'approved' === $to ? ' button-primary' : '' ) . '"' . ( 'suspended' === $to ? ' onclick="return confirm(\'この企業を停止しますか？求人は一覧から消え、メッセージも送れなくなります。\')"' : '' ) . '>' . esc_html( $label ) . '</button></form>';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table>';
}

function zaito_handle_direct_admin_company() {
    $uid = isset( $_POST['user_id'] ) ? (int) $_POST['user_id'] : 0;
    check_admin_referer( 'zaito_direct_admin_company_' . $uid );
    $to = isset( $_POST['to'] ) ? sanitize_key( $_POST['to'] ) : '';
    if ( ! current_user_can( 'manage_options' ) || ! in_array( $to, array( 'pending', 'approved', 'suspended' ), true ) ) {
        wp_die( '権限がありません' );
    }
    $user = get_userdata( $uid );
    if ( $user && zaito_is_company( $user ) ) {
        $was = zaito_company_status( $uid );
        update_user_meta( $uid, 'zaito_company_status', $to );
        if ( 'approved' === $to && 'approved' !== $was ) {
            zaito_mail_button(
                $user->user_email,
                '【zaito】企業アカウントの審査が完了しました',
                '審査が完了しました',
                zaito_company_name( $uid ) . ' 様' . "\n\n" . 'zaitoの企業アカウントの審査が完了しました。求人を作成して審査に出すと、運営が出社の有無などを確認したうえで公開します。',
                '求人を作成する',
                home_url( '/company-jobs/?new=1' ),
                '',
                '採用を決めたら、応募のやりとりの画面で「採用する（内定）」を押してください。成果報酬は、その応募者が働き始めた時点で発生します。',
                zaito_direct_from()
            );
        }
    }
    wp_safe_redirect( zaito_direct_admin_url( 'companies', array( 'done' => 1 ) ) );
    exit;
}
add_action( 'admin_post_zaito_direct_admin_company', 'zaito_handle_direct_admin_company' );

function zaito_direct_admin_tab_jobs() {
    $jobs = get_posts( array(
        'post_type'      => 'job_listing',
        'post_status'    => 'any',
        'posts_per_page' => 200,
        'orderby'        => 'modified',
        'order'          => 'DESC',
        'meta_query'     => array( array( 'key' => '_zaito_direct', 'value' => '1' ) ),
    ) );
    // 審査待ちを先に。
    usort( $jobs, function ( $a, $b ) {
        return ( 'pending' === zaito_direct_review( $b->ID ) ) - ( 'pending' === zaito_direct_review( $a->ID ) );
    } );
    $fields = array(
        '_job_category' => '職種', '_job_employment_type' => '契約の形', '_job_hours' => '稼働条件', '_job_target_text' => '応募できる人',
        '_job_screening_question' => '応募者への質問',
    );
    if ( ! $jobs ) {
        echo '<p>まだ求人はありません。</p>';
    }
    foreach ( $jobs as $p ) {
        $owner  = (int) get_post_meta( $p->ID, '_company_user_id', true );
        $state  = zaito_direct_job_state( $p );
        $review = zaito_direct_review( $p->ID );
        echo '<div class="postbox" style="padding:12px 16px;max-width:900px' . ( 'pending' === $review ? ';border-left:4px solid #d63638' : '' ) . '">';
        echo '<p style="margin:0 0 4px;color:#646970">' . esc_html( zaito_company_name( $owner ) ) . '（企業: ' . esc_html( array( 'pending' => '承認待ち', 'approved' => '承認済み', 'suspended' => '停止中' )[ zaito_company_status( $owner ) ] ) . '）・状態: <b>' . esc_html( $state[1] ) . '</b></p>';
        echo '<h2 style="margin:0 0 8px">' . esc_html( $p->post_title ) . '</h2>';
        echo '<p><b>' . esc_html( zaito_direct_pay_text( $p->ID ) ) . '</b>　' . esc_html( get_post_meta( $p->ID, '_job_summary', true ) ) . '</p>';
        // 審査待ち以外は、中身をたたんでおく。
        echo 'pending' === $review ? '<div>' : '<details><summary style="cursor:pointer;margin-bottom:8px">求人の内容を見る</summary>';
        echo '<table class="widefat" style="margin-bottom:8px"><tbody>';
        foreach ( $fields as $k => $label ) {
            echo '<tr><th style="width:140px">' . esc_html( $label ) . '</th><td>' . esc_html( get_post_meta( $p->ID, $k, true ) ) . '</td></tr>';
        }
        $conds = zaito_direct_job_conditions( $p->ID );
        echo '<tr><th>労働条件</th><td>' . ( $conds ? implode( '<br>', array_map( function ( $k, $v ) { return '<b>' . esc_html( $k ) . '</b>：' . esc_html( $v ); }, array_keys( $conds ), $conds ) ) : '<b style="color:#d63638">未入力</b>' ) . '</td></tr>';
        // 動画で答える質問。採用で聞いてはいけないこと（家族・出身地・宗教など）が入っていないかを、審査で見る。
        $vq = zaito_video_job_questions( $p->ID );
        $vs = zaito_video_job_seconds( $p->ID );
        foreach ( $vq as $zaito_i => $zaito_q ) {
            $vq[ $zaito_i ] = $zaito_q . '（' . $vs[ $zaito_i ] . '秒）';
        }
        if ( zaito_video_enabled() ) echo '<tr><th>動画で答える質問</th><td>' . ( $vq ? '<ol style="margin:0 0 0 18px">' . implode( '', array_map( function ( $q ) { return '<li>' . esc_html( $q ) . '</li>'; }, $vq ) ) . '</ol><span style="color:#646970">家族・出身地・宗教・支持政党など、採用で聞いてはいけないことがないか確かめる</span>' : 'なし' ) . '</td></tr>';
        echo '<tr><th>出社なしの確認</th><td>' . ( get_post_meta( $p->ID, '_job_confirm_remote', true ) ? '企業が確認済み' : '<b style="color:#d63638">未確認</b>' ) . '</td></tr>';
        echo '<tr><th>仕事内容</th><td>' . nl2br( esc_html( $p->post_content ) ) . '</td></tr>';
        echo '</tbody></table>';
        echo 'pending' === $review ? '</div>' : '</details>';
        if ( 'returned' === $review ) {
            echo '<p>差し戻しの理由: ' . esc_html( get_post_meta( $p->ID, '_zaito_review_note', true ) ) . '</p>';
        }
        echo '<p><a class="button" href="' . esc_url( home_url( '/company-jobs/?edit=' . $p->ID ) ) . '">内容を直す（運営として）</a>';
        if ( 'publish' === $p->post_status && ! get_post_meta( $p->ID, '_zaito_closed', true ) ) {
            echo '　<a href="' . esc_url( home_url( '/remote/' . zaito_direct_slug( $p->ID ) . '/' ) ) . '" target="_blank">公開ページを見る</a>';
        }
        echo '</p>';
        if ( 'pending' === $review || 'publish' === $p->post_status ) {
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
            wp_nonce_field( 'zaito_direct_admin_job_' . $p->ID );
            echo '<input type="hidden" name="action" value="zaito_direct_admin_job"><input type="hidden" name="job_id" value="' . (int) $p->ID . '">';
            if ( 'pending' === $review ) {
                echo '<button class="button button-primary" name="to" value="approve">承認して公開する</button> ';
            }
            echo '<input type="text" name="note" placeholder="差し戻し・非公開の理由（企業に送ります）" style="width:340px"> <button class="button" name="to" value="return">' . ( 'publish' === $p->post_status ? '非公開にして差し戻す' : '差し戻す' ) . '</button>';
            echo '</form>';
        }
        // トップページの一番上に固定する（公開中の求人だけ）。最後の日を空にして保存すると、固定をやめる。
        if ( 'publish' === $p->post_status && ! get_post_meta( $p->ID, '_zaito_closed', true ) ) {
            $until = (string) get_post_meta( $p->ID, '_zaito_top_until', true );
            $live  = $until && $until >= current_time( 'Y-m-d' );
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:8px">';
            wp_nonce_field( 'zaito_direct_admin_job_' . $p->ID );
            echo '<input type="hidden" name="action" value="zaito_direct_admin_job"><input type="hidden" name="job_id" value="' . (int) $p->ID . '">';
            echo 'トップページの一番上に固定：<input type="date" name="top_until" value="' . esc_attr( $until ? $until : gmdate( 'Y-m-d', current_time( 'timestamp' ) + 30 * DAY_IN_SECONDS ) ) . '"> まで ';
            echo '<button class="button" name="to" value="pin">' . ( $live ? '固定の期間を変える' : '固定する' ) . '</button>';
            if ( $until ) {
                echo ' <button class="button-link" name="to" value="unpin">固定をやめる</button>';
            }
            echo ' <span style="color:#646970">' . esc_html( $live ? '固定中（' . $until . 'まで）' : ( $until ? '固定は' . $until . 'で終わりました' : '固定していません' ) ) . '</span>';
            echo '</form>';
        }
        echo '</div>';
    }
}

function zaito_handle_direct_admin_job() {
    $job_id = isset( $_POST['job_id'] ) ? (int) $_POST['job_id'] : 0;
    check_admin_referer( 'zaito_direct_admin_job_' . $job_id );
    if ( ! current_user_can( 'manage_options' ) || ! get_post_meta( $job_id, '_zaito_direct', true ) ) {
        wp_die( '権限がありません' );
    }
    $to    = isset( $_POST['to'] ) ? sanitize_key( $_POST['to'] ) : '';
    $note  = isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '';
    $owner = get_userdata( (int) get_post_meta( $job_id, '_company_user_id', true ) );
    $title = get_the_title( $job_id );
    if ( 'approve' === $to ) {
        wp_update_post( array( 'ID' => $job_id, 'post_status' => 'publish' ) );
        update_post_meta( $job_id, '_zaito_review', 'approved' );
        update_post_meta( $job_id, '_zaito_approved_at', current_time( 'mysql' ) );
        if ( $owner ) {
            $live = 'approved' === zaito_company_status( $owner->ID );
            zaito_mail_button( $owner->user_email, '【zaito】求人を公開しました', '求人を公開しました', '「' . $title . '」の審査が終わり、' . ( $live ? 'zaitoに公開しました。' : '求人の確認が終わりました。企業アカウントの審査が終わると公開されます。' ), '公開中の求人を見る', home_url( '/company-jobs/' ), '', '応募があると、メールでお知らせします。', zaito_direct_from() );
        }
    } elseif ( 'pin' === $to ) {
        $until = isset( $_POST['top_until'] ) ? sanitize_text_field( wp_unslash( $_POST['top_until'] ) ) : '';
        if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $until ) && $until >= current_time( 'Y-m-d' ) ) {
            update_post_meta( $job_id, '_zaito_top_until', $until );
        }
    } elseif ( 'unpin' === $to ) {
        delete_post_meta( $job_id, '_zaito_top_until' );
    } elseif ( 'return' === $to ) {
        wp_update_post( array( 'ID' => $job_id, 'post_status' => 'draft' ) );
        update_post_meta( $job_id, '_zaito_review', 'returned' );
        update_post_meta( $job_id, '_zaito_review_note', $note );
        if ( $owner ) {
            zaito_mail_button( $owner->user_email, '【zaito】求人の内容をご確認ください', '求人の内容をご確認ください', '「' . $title . '」は、次の理由でまだ公開できません。内容を直して、もう一度審査に出してください。' . "\n\n" . ( $note ? $note : '（理由はメッセージでお送りします）' ), '求人を直す', home_url( '/company-jobs/?edit=' . $job_id ), '', 'zaitoは、面接・初日・研修・会議も含めて出社のない求人だけを掲載しています。', zaito_direct_from() );
        }
    }
    wp_safe_redirect( zaito_direct_admin_url( 'jobs', array( 'done' => 1 ) ) );
    exit;
}
add_action( 'admin_post_zaito_direct_admin_job', 'zaito_handle_direct_admin_job' );

function zaito_direct_admin_tab_apps() {
    $apps   = zaito_direct_applications( 'all' );
    $labels = zaito_direct_app_statuses();
    echo '<p>やりとりの中身は「開く」から読めます（運営は読むだけで、送ることはできません）。赤い行は、応募から3日以上たっても企業が返信していない応募です。</p>';
    echo '<table class="widefat striped"><thead><tr><th>応募日</th><th>応募者</th><th>企業・求人</th><th>状態</th><th>最初の返信</th><th>最後のメッセージ</th><th></th></tr></thead><tbody>';
    if ( ! $apps ) {
        echo '<tr><td colspan="7">まだ応募はありません。</td></tr>';
    }
    foreach ( $apps as $a ) {
        $job   = get_post( (int) get_post_meta( $a->ID, 'job_id', true ) );
        $stale = zaito_direct_is_stale( $a );
        $first = (string) get_post_meta( $a->ID, 'first_reply_at', true );
        $last  = (string) get_post_meta( $a->ID, 'last_message_at', true );
        echo '<tr' . ( $stale ? ' style="background:#fcf0f1"' : '' ) . '>';
        echo '<td>' . esc_html( get_the_date( 'Y/n/j H:i', $a ) ) . '</td>';
        echo '<td>' . esc_html( get_post_meta( $a->ID, 'applicant_name', true ) ) . '<br><small>' . esc_html( zaito_direct_applicant_line( $a->ID ) ) . '</small></td>';
        echo '<td>' . esc_html( zaito_company_name( (int) get_post_meta( $a->ID, 'company_id', true ) ) ) . '<br><small>' . esc_html( $job ? $job->post_title : '' ) . '</small></td>';
        echo '<td>' . esc_html( $labels[ zaito_direct_app_status( $a->ID ) ] ) . '</td>';
        echo '<td>' . ( $first ? esc_html( mysql2date( 'n/j H:i', $first ) ) : '<b>' . ( $stale ? '返信なし' : 'まだ' ) . '</b>' ) . '</td>';
        echo '<td>' . ( $last ? esc_html( mysql2date( 'n/j H:i', $last ) ) . '（' . ( 'company' === get_post_meta( $a->ID, 'last_sender', true ) ? '企業' : '応募者' ) . '）' : '' ) . '</td>';
        echo '<td><a href="' . esc_url( zaito_direct_chat_url( $a->ID ) ) . '" target="_blank">開く</a></td></tr>';
    }
    echo '</tbody></table>';
}

function zaito_direct_admin_tab_offers() {
    $apps = array_filter( zaito_direct_applications( 'all' ), function ( $a ) {
        return (bool) get_post_meta( $a->ID, 'offer_at', true );
    } );
    $fee_labels = zaito_direct_fee_statuses();
    $default    = (string) get_option( 'zaito_direct_fee_default', '' );
    echo '<p>企業が応募を「内定」にした時点で、ここに記録されます。金額の初期値は「設定」タブで決められます' . ( '' === $default ? '（<b>まだ決まっていません</b>）' : '（今は ' . esc_html( $default ) . '）' ) . '。</p>';
    echo '<table class="widefat striped"><thead><tr><th>内定日</th><th>企業・求人</th><th>応募者</th><th>今の状態</th><th>金額・請求</th></tr></thead><tbody>';
    if ( ! $apps ) {
        echo '<tr><td colspan="5">まだ内定はありません。</td></tr>';
    }
    foreach ( $apps as $a ) {
        $job = get_post( (int) get_post_meta( $a->ID, 'job_id', true ) );
        $fs  = (string) get_post_meta( $a->ID, 'fee_status', true );
        echo '<tr><td>' . esc_html( mysql2date( 'Y/n/j', get_post_meta( $a->ID, 'offer_at', true ) ) ) . '</td>';
        echo '<td>' . esc_html( zaito_company_name( (int) get_post_meta( $a->ID, 'company_id', true ) ) ) . '<br><small>' . esc_html( $job ? $job->post_title : '' ) . '</small></td>';
        echo '<td>' . esc_html( get_post_meta( $a->ID, 'applicant_name', true ) ) . ( get_post_meta( $a->ID, 'start_date', true ) ? '<br><small>働き始める日 ' . esc_html( get_post_meta( $a->ID, 'start_date', true ) ) . '</small>' : '' ) . '</td>';
        echo '<td>' . esc_html( zaito_direct_app_statuses()[ zaito_direct_app_status( $a->ID ) ] ) . ( 'offer' !== zaito_direct_app_status( $a->ID ) ? '<br><small>内定のあとに状態が変わっています</small>' : '' ) . '</td><td>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'zaito_direct_admin_fee_' . $a->ID );
        echo '<input type="hidden" name="action" value="zaito_direct_admin_fee"><input type="hidden" name="app_id" value="' . (int) $a->ID . '">';
        echo '<input type="text" name="amount" value="' . esc_attr( get_post_meta( $a->ID, 'fee_amount', true ) ) . '" placeholder="金額（例: 50,000円）" style="width:150px"> ';
        echo '<select name="fee_status">';
        foreach ( $fee_labels as $k => $l ) {
            echo '<option value="' . esc_attr( $k ) . '"' . selected( $fs, $k, false ) . '>' . esc_html( $l ) . '</option>';
        }
        echo '</select> <input type="text" name="fee_note" value="' . esc_attr( get_post_meta( $a->ID, 'fee_note', true ) ) . '" placeholder="メモ" style="width:160px"> <button class="button">保存</button></form></td></tr>';
    }
    echo '</tbody></table>';
}

function zaito_handle_direct_admin_fee() {
    $app_id = isset( $_POST['app_id'] ) ? (int) $_POST['app_id'] : 0;
    check_admin_referer( 'zaito_direct_admin_fee_' . $app_id );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( '権限がありません' );
    }
    $fs = isset( $_POST['fee_status'] ) ? sanitize_key( $_POST['fee_status'] ) : '';
    if ( array_key_exists( $fs, zaito_direct_fee_statuses() ) ) {
        update_post_meta( $app_id, 'fee_status', $fs );
    }
    update_post_meta( $app_id, 'fee_amount', isset( $_POST['amount'] ) ? sanitize_text_field( wp_unslash( $_POST['amount'] ) ) : '' );
    update_post_meta( $app_id, 'fee_note', isset( $_POST['fee_note'] ) ? sanitize_text_field( wp_unslash( $_POST['fee_note'] ) ) : '' );
    wp_safe_redirect( zaito_direct_admin_url( 'offers', array( 'done' => 1 ) ) );
    exit;
}
add_action( 'admin_post_zaito_direct_admin_fee', 'zaito_handle_direct_admin_fee' );

/* ---------- 働き始めたかの確認（運営が応募者に手でメールを送る） ---------- */

/**
 * 応募者に「働き始めましたか」と聞く相手。企業が「採用する」を押し忘れていても、成果報酬をつかめるようにする。
 * - 面接・面談のまま14日たった応募
 * - やりとり中のまま21日たった応募
 * - 採用（内定）から14日たった、または働き始める日を過ぎた応募
 * 運営が「送った」か「働き始めた」「働いていない」を記録したものは出さない。
 */
function zaito_direct_start_check_apps() {
    static $cache = null;
    if ( null !== $cache ) {
        return $cache;
    }
    $now   = current_time( 'timestamp' );
    $cache = array_values( array_filter( zaito_direct_applications( 'all' ), function ( $a ) use ( $now ) {
        if ( get_post_meta( $a->ID, 'start_check', true ) ) {
            return false;
        }
        $st  = zaito_direct_app_status( $a->ID );
        $at  = strtotime( (string) get_post_meta( $a->ID, 'status_at', true ) );
        $age = $at ? ( $now - $at ) / DAY_IN_SECONDS : 0;
        if ( 'interview' === $st ) {
            return $age >= 14;
        }
        if ( 'talking' === $st ) {
            return $age >= 21;
        }
        if ( 'offer' === $st ) {
            $start = (string) get_post_meta( $a->ID, 'start_date', true );
            return $start ? $start <= current_time( 'Y-m-d' ) : $age >= 14;
        }
        return false;
    } ) );
    return $cache;
}

/** 応募者に送るメールの下書き（運営が自分のメールソフトで直してから送る）。 */
function zaito_direct_start_check_mail( $a ) {
    $job     = get_post( (int) get_post_meta( $a->ID, 'job_id', true ) );
    $company = zaito_company_name( (int) get_post_meta( $a->ID, 'company_id', true ) );
    $name    = (string) get_post_meta( $a->ID, 'applicant_name', true );
    $subject = '【zaito】「' . ( $job ? $job->post_title : '' ) . '」のその後について';
    $body    = $name . " 様\n\nzaito運営です。\n" . get_the_date( 'n月j日', $a ) . 'に、zaitoから「' . ( $job ? $job->post_title : '' ) . '」（' . $company . "）にご応募いただき、ありがとうございました。\n\n"
        . "その後、お仕事は始まりましたか。お手数ですが、次のどれに当てはまるか、このメールへの返信で教えてください。\n\n"
        . "1. 働き始めた（始めた日も教えてください）\n2. まだ選考中\n3. 見送りになった・辞退した\n\n"
        . "いただいた内容は、企業とのやりとりが止まっていないかの確認と、サービスの改善に使います。\n\nzaito運営\ninfo@zaito-work.com\n";
    return array( $subject, $body );
}

function zaito_direct_admin_tab_starts() {
    $apps   = zaito_direct_start_check_apps();
    $labels = zaito_direct_app_statuses();
    echo '<p>応募者に「働き始めましたか」とメールで聞く相手です。面接・面談のまま14日、やりとり中のまま21日、採用から14日（働き始める日があればその日）たった応募が出ます。「メールを作る」で下書きが開くので、直してから送ってください。送ったら「送った」、返事が来たら結果を押すと、この一覧から消えます。</p>';
    echo '<table class="widefat striped"><thead><tr><th>応募者</th><th>企業・求人</th><th>今の状態</th><th>メール</th><th>記録</th></tr></thead><tbody>';
    if ( ! $apps ) {
        echo '<tr><td colspan="5">いま確認する応募はありません。</td></tr>';
    }
    foreach ( $apps as $a ) {
        $job   = get_post( (int) get_post_meta( $a->ID, 'job_id', true ) );
        $email = (string) get_post_meta( (int) get_post_meta( $a->ID, 'interest_id', true ), 'email', true );
        list( $subj, $body ) = zaito_direct_start_check_mail( $a );
        $mailto = 'mailto:' . rawurlencode( $email ) . '?subject=' . rawurlencode( $subj ) . '&body=' . rawurlencode( $body );
        $st     = zaito_direct_app_status( $a->ID );
        $start  = (string) get_post_meta( $a->ID, 'start_date', true );
        echo '<tr><td>' . esc_html( get_post_meta( $a->ID, 'applicant_name', true ) ) . '<br><small>' . esc_html( $email ) . '</small></td>';
        echo '<td>' . esc_html( zaito_company_name( (int) get_post_meta( $a->ID, 'company_id', true ) ) ) . '<br><small>' . esc_html( $job ? $job->post_title : '' ) . '</small></td>';
        echo '<td>' . esc_html( $labels[ $st ] ) . '<br><small>' . esc_html( mysql2date( 'Y/n/j', get_post_meta( $a->ID, 'status_at', true ) ) ) . 'から' . ( $start ? '・働き始める日 ' . esc_html( $start ) : '' ) . '</small></td>';
        echo '<td><a class="button" href="' . esc_attr( $mailto ) . '">メールを作る</a> <a href="' . esc_url( zaito_direct_chat_url( $a->ID ) ) . '" target="_blank">やりとりを見る</a></td><td>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:flex;gap:4px;flex-wrap:wrap">';
        wp_nonce_field( 'zaito_direct_start_check_' . $a->ID );
        echo '<input type="hidden" name="action" value="zaito_direct_start_check"><input type="hidden" name="app_id" value="' . (int) $a->ID . '">';
        echo '<input type="date" name="started_on" title="働き始めた日"> <button class="button button-primary" name="to" value="started">働き始めた</button> <button class="button" name="to" value="not">働いていない</button> <button class="button" name="to" value="sent">送った</button></form></td></tr>';
    }
    echo '</tbody></table>';
}

function zaito_handle_direct_start_check() {
    $app_id = isset( $_POST['app_id'] ) ? (int) $_POST['app_id'] : 0;
    check_admin_referer( 'zaito_direct_start_check_' . $app_id );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( '権限がありません' );
    }
    $to = isset( $_POST['to'] ) ? sanitize_key( $_POST['to'] ) : '';
    if ( in_array( $to, array( 'started', 'not', 'sent' ), true ) && 'zaito_application' === get_post_type( $app_id ) ) {
        update_post_meta( $app_id, 'start_check', $to . ' ' . current_time( 'mysql' ) );
        if ( 'started' === $to ) {
            $on = isset( $_POST['started_on'] ) ? sanitize_text_field( wp_unslash( $_POST['started_on'] ) ) : '';
            if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $on ) ) {
                update_post_meta( $app_id, 'start_date', $on );
            }
            // 企業が「採用する」を押していなくても、成果報酬の一覧に載せる。
            if ( ! get_post_meta( $app_id, 'offer_at', true ) ) {
                update_post_meta( $app_id, 'offer_at', current_time( 'mysql' ) );
                update_post_meta( $app_id, 'fee_status', 'unbilled' );
                update_post_meta( $app_id, 'fee_note', '応募者への確認で、働き始めたと分かった（企業の採用の記録なし）' );
                $default = (string) get_option( 'zaito_direct_fee_default', '' );
                if ( '' !== $default ) {
                    update_post_meta( $app_id, 'fee_amount', $default );
                }
            }
        }
    }
    wp_safe_redirect( add_query_arg( 'done', '1', zaito_direct_admin_url( 'starts' ) ) );
    exit;
}
add_action( 'admin_post_zaito_direct_start_check', 'zaito_handle_direct_start_check' );

function zaito_direct_admin_tab_settings() {
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
    wp_nonce_field( 'zaito_direct_admin_settings' );
    echo '<input type="hidden" name="action" value="zaito_direct_admin_settings"><table class="form-table"><tbody>';
    echo '<tr><th>成果報酬の金額（初期値）</th><td><input type="text" name="fee_default" value="' . esc_attr( get_option( 'zaito_direct_fee_default', '' ) ) . '" placeholder="例: 50,000円" class="regular-text"><p class="description">内定が出たときの記録に、この金額が入ります（記録ごとにあとから変えられます）。空欄なら「未定」のまま記録します。企業の画面には表示しません。</p></td></tr>';
    echo '<tr><th>運営へのお知らせ先</th><td><input type="email" name="ops_email" value="' . esc_attr( zaito_direct_ops_email() ) . '" class="regular-text"><p class="description">企業の登録・求人の審査依頼・応募・内定をこのアドレスに知らせます。</p></td></tr>';
    echo '</tbody></table><p><button class="button button-primary">保存</button></p></form>';
}

function zaito_handle_direct_admin_settings() {
    check_admin_referer( 'zaito_direct_admin_settings' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( '権限がありません' );
    }
    update_option( 'zaito_direct_fee_default', isset( $_POST['fee_default'] ) ? sanitize_text_field( wp_unslash( $_POST['fee_default'] ) ) : '', false );
    $mail = isset( $_POST['ops_email'] ) ? sanitize_email( wp_unslash( $_POST['ops_email'] ) ) : '';
    if ( $mail && is_email( $mail ) ) {
        update_option( 'zaito_direct_ops_email', $mail, false );
    }
    wp_safe_redirect( zaito_direct_admin_url( 'settings', array( 'done' => 1 ) ) );
    exit;
}
add_action( 'admin_post_zaito_direct_admin_settings', 'zaito_handle_direct_admin_settings' );
