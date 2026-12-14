<?php
/**
 * 営業先リスト（管理画面「求人 > 営業先リスト」）。2026-12-08 運営者の依頼（営業を自動化し、営業先を1か所にまとめる）。
 *
 * 営業先（掲載をお願いする会社）を1社1件で持ち、集めた候補から、送信・追いかけ・返事・掲載OKまでの状況を管理する。
 * - 会社はドメイン（例 example.co.jp）で見分ける。同じドメインは2件にしない（2回送らないため）。
 * - 自動で集めた候補（cron/collect-leads.php など）も、手で足した会社も、ここに入る。
 * - 送ってよいかは運営者が決める：「候補」→ 運営者がチェックして「送信OK」→ 自動送信（別の仕組み）が「送信済み」にする。
 * - 「送らない」「見送り」「掲載OK」の会社には、自動では二度と送らない。
 *
 * 保存先は投稿タイプ zaito_lead（一般には公開しない）。項目は post meta（_zl_ で始まる）。
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** 営業の状況。[表示名, 文字の色, 背景の色] */
function zaito_lead_statuses() {
    return array(
        'candidate' => array( '候補', '#3B4256', '#F2F4F8' ),
        'approved'  => array( '送信OK', '#1F4FD6', '#EAF0FF' ),
        'sent'      => array( '送信済み', '#9A5B00', '#FFF4E0' ),
        'followed'  => array( '追いかけ済み', '#9A5B00', '#FFF4E0' ),
        'replied'   => array( '返事あり', '#6B3FB5', '#F3EDFF' ),
        'won'       => array( '掲載OK', '#1A7F55', '#E6F6EE' ),
        'lost'      => array( '見送り', '#C8313B', '#FDF0F1' ),
        'skip'      => array( '送らない', '#6B7590', '#F2F4F8' ),
        'bounced'   => array( '届かない', '#6B7590', '#F2F4F8' ),
    );
}

/** 会社の大きさの目安（小さな会社・個人事業主を優先するため）。 */
function zaito_lead_sizes() {
    return array(
        ''      => '不明',
        'solo'  => '個人事業主',
        'small' => '小さな会社（〜30人）',
        'mid'   => '中くらい（〜300人）',
        'large' => '大きな会社',
    );
}

/** 項目（post meta のキー => 表示名）。 */
function zaito_lead_fields() {
    return array(
        'company'      => '会社名',
        'domain'       => 'ドメイン',
        'site_url'     => '会社のサイト',
        'contact'      => '連絡先（メールアドレスかフォームのURL）',
        'source'       => '見つけた場所',
        'source_url'   => '見つけた求人のURL',
        'job_title'    => '求人の名前',
        'size'         => '大きさ',
        'status'       => '状況',
        'sent_at'      => '送った日',
        'followup_at'  => '追いかけた日',
        'replied_at'   => '返事の日',
        'note'         => 'メモ',
    );
}

function zaito_lead_register_type() {
    register_post_type( 'zaito_lead', array(
        'label'               => '営業先',
        'public'              => false,
        'show_ui'             => false,
        'exclude_from_search' => true,
        'publicly_queryable'  => false,
        'show_in_rest'        => false,
        'supports'            => array( 'title' ),
    ) );
}
add_action( 'init', 'zaito_lead_register_type' );

/* ---------- 読み書き ---------- */

/**
 * URL かメールアドレスから、会社を見分けるドメインを取り出す（www. は外す。小文字）。
 * gmail.com などのフリーメールは、会社を見分けられないので、アドレス全体を返す。
 */
function zaito_lead_domain( $s ) {
    $s = strtolower( trim( (string) $s ) );
    if ( '' === $s ) {
        return '';
    }
    if ( false !== strpos( $s, '@' ) && false === strpos( $s, '/' ) ) {
        $domain = substr( strrchr( $s, '@' ), 1 );
        $free   = array( 'gmail.com', 'yahoo.co.jp', 'icloud.com', 'outlook.com', 'outlook.jp', 'hotmail.com', 'me.com', 'ymail.ne.jp', 'docomo.ne.jp', 'ezweb.ne.jp', 'softbank.ne.jp' );
        return in_array( $domain, $free, true ) ? $s : $domain;
    }
    if ( ! preg_match( '#^https?://#', $s ) ) {
        $s = 'https://' . $s;
    }
    $host = (string) wp_parse_url( $s, PHP_URL_HOST );
    return preg_replace( '/^www\./', '', $host );
}

function zaito_lead_get( $id, $key ) {
    return (string) get_post_meta( $id, '_zl_' . $key, true );
}

/** 会社名を見比べやすい形にする（株式会社などと空白を外し、小文字に）。 */
function zaito_lead_name_key( $name ) {
    $name = preg_replace( '/[（(].*?[）)]/u', '', (string) $name );
    $name = str_replace( array( '株式会社', '合同会社', '有限会社', '一般社団法人', '(株)', '（株）' ), '', $name );
    return mb_strtolower( preg_replace( '/[\s　・.,]+/u', '', $name ) );
}

function zaito_lead_find( $domain, $company = '' ) {
    foreach ( array( '_zl_domain' => $domain, '_zl_name_key' => zaito_lead_name_key( $company ) ) as $key => $value ) {
        if ( '' === $value ) {
            continue;
        }
        $ids = get_posts( array(
            'post_type'        => 'zaito_lead',
            'post_status'      => 'any',
            'posts_per_page'   => 1,
            'fields'           => 'ids',
            'suppress_filters' => true,
            'meta_query'       => array( array( 'key' => $key, 'value' => $value ) ),
        ) );
        if ( $ids ) {
            return (int) $ids[0];
        }
    }
    return 0;
}

/**
 * 営業先を足す。同じドメインがすでにあれば、空いている項目だけ埋める（状況や送った日は変えない）。
 * $d のキーは zaito_lead_fields()。domain がなければ site_url → contact → source_url から作る。
 * 戻り値：array( 営業先のID, 新しく作ったか )。会社を見分けられないときは array( 0, false )。
 */
function zaito_lead_upsert( array $d ) {
    $fields = zaito_lead_fields();
    $clean  = array();
    foreach ( $fields as $k => $label ) {
        if ( ! isset( $d[ $k ] ) ) {
            continue;
        }
        $v = trim( (string) $d[ $k ] );
        if ( in_array( $k, array( 'site_url', 'source_url' ), true ) ) {
            $v = esc_url_raw( $v );
        } elseif ( 'contact' === $k ) {
            $v = is_email( $v ) ? sanitize_email( $v ) : esc_url_raw( $v );
        } elseif ( 'note' === $k ) {
            $v = sanitize_textarea_field( $v );
        } else {
            $v = sanitize_text_field( $v );
        }
        $clean[ $k ] = $v;
    }
    if ( empty( $clean['domain'] ) ) {
        foreach ( array( 'site_url', 'contact', 'source_url' ) as $k ) {
            if ( ! empty( $clean[ $k ] ) ) {
                $clean['domain'] = zaito_lead_domain( $clean[ $k ] );
                // 求人サイトのURLしかないときは、会社を見分けられない（求人サイトのドメインになってしまう）。
                if ( 'source_url' === $k ) {
                    $clean['domain'] = '';
                }
                break;
            }
        }
    } else {
        $clean['domain'] = zaito_lead_domain( $clean['domain'] );
    }
    if ( empty( $clean['domain'] ) && empty( $clean['company'] ) ) {
        return array( 0, false );
    }
    // ドメインがわからないときは、会社名で見分ける（「name:会社名」をドメインの代わりにする）。
    if ( empty( $clean['domain'] ) ) {
        $clean['domain'] = 'name:' . preg_replace( '/\s+/u', '', mb_strtolower( $clean['company'] ) );
    }
    if ( isset( $clean['status'] ) && ! isset( zaito_lead_statuses()[ $clean['status'] ] ) ) {
        unset( $clean['status'] );
    }
    if ( isset( $clean['size'] ) && ! isset( zaito_lead_sizes()[ $clean['size'] ] ) ) {
        unset( $clean['size'] );
    }

    // ドメインか会社名のどちらかが同じなら、同じ会社とみなす（過去の記録にはドメインがない会社もあるため）。
    $id = zaito_lead_find( 0 === strpos( $clean['domain'], 'name:' ) ? '' : $clean['domain'], isset( $clean['company'] ) ? $clean['company'] : '' );
    if ( ! $id && 0 === strpos( $clean['domain'], 'name:' ) ) {
        $id = zaito_lead_find( $clean['domain'] );
    }
    if ( $id ) {
        foreach ( $clean as $k => $v ) {
            if ( '' !== $v && '' === zaito_lead_get( $id, $k ) ) {
                update_post_meta( $id, '_zl_' . $k, $v );
            }
        }
        return array( $id, false );
    }
    $id = wp_insert_post( array(
        'post_type'   => 'zaito_lead',
        'post_status' => 'publish',
        'post_title'  => ! empty( $clean['company'] ) ? $clean['company'] : $clean['domain'],
    ) );
    if ( ! $id || is_wp_error( $id ) ) {
        return array( 0, false );
    }
    if ( empty( $clean['status'] ) ) {
        $clean['status'] = 'candidate';
    }
    foreach ( $clean as $k => $v ) {
        update_post_meta( $id, '_zl_' . $k, $v );
    }
    if ( ! empty( $clean['company'] ) ) {
        update_post_meta( $id, '_zl_name_key', zaito_lead_name_key( $clean['company'] ) );
    }
    return array( (int) $id, true );
}

/** 状況を変える。送信済み・追いかけ済み・返事ありにしたときは、その日付も入れる（空のときだけ）。 */
function zaito_lead_set_status( $id, $status ) {
    if ( 'zaito_lead' !== get_post_type( $id ) || ! isset( zaito_lead_statuses()[ $status ] ) ) {
        return false;
    }
    update_post_meta( $id, '_zl_status', $status );
    $dates = array( 'sent' => 'sent_at', 'followed' => 'followup_at', 'replied' => 'replied_at' );
    if ( isset( $dates[ $status ] ) && '' === zaito_lead_get( $id, $dates[ $status ] ) ) {
        update_post_meta( $id, '_zl_' . $dates[ $status ], current_time( 'Y-m-d' ) );
    }
    return true;
}

/** 状況ごとの件数。 */
function zaito_lead_counts() {
    global $wpdb;
    $rows   = $wpdb->get_results( "SELECT m.meta_value AS s, COUNT(*) AS n FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type = 'zaito_lead' AND m.meta_key = '_zl_status' GROUP BY m.meta_value" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    $counts = array_fill_keys( array_keys( zaito_lead_statuses() ), 0 );
    foreach ( (array) $rows as $r ) {
        if ( isset( $counts[ $r->s ] ) ) {
            $counts[ $r->s ] = (int) $r->n;
        }
    }
    return $counts;
}

/* ---------- 管理画面 ---------- */

function zaito_lead_menu() {
    add_submenu_page(
        'edit.php?post_type=job_listing',
        '営業先リスト',
        '営業先リスト',
        'manage_options',
        'zaito-leads',
        'zaito_lead_render_page'
    );
}
add_action( 'admin_menu', 'zaito_lead_menu' );

/** CSV の1行を読む（会社名,会社のサイト,連絡先,見つけた場所,見つけた求人のURL,状況,送った日,大きさ,メモ）。 */
function zaito_lead_import_csv( $text ) {
    $statuses = zaito_lead_statuses();
    $names    = array();
    foreach ( $statuses as $k => $st ) {
        $names[ $st[0] ] = $k;
    }
    $sizes = array_flip( zaito_lead_sizes() );
    $added = 0;
    $known = 0;
    foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
        if ( '' === trim( $line ) ) {
            continue;
        }
        $c = str_getcsv( $line );
        if ( isset( $c[0] ) && '会社名' === trim( $c[0] ) ) {
            continue; // 見出しの行
        }
        $status = isset( $c[5] ) ? trim( $c[5] ) : '';
        $size   = isset( $c[7] ) ? trim( $c[7] ) : '';
        list( $id, $created ) = zaito_lead_upsert( array(
            'company'    => isset( $c[0] ) ? $c[0] : '',
            'site_url'   => isset( $c[1] ) ? $c[1] : '',
            'contact'    => isset( $c[2] ) ? $c[2] : '',
            'source'     => isset( $c[3] ) ? $c[3] : '',
            'source_url' => isset( $c[4] ) ? $c[4] : '',
            'status'     => isset( $names[ $status ] ) ? $names[ $status ] : ( isset( $statuses[ $status ] ) ? $status : '' ),
            'sent_at'    => isset( $c[6] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', trim( $c[6] ) ) ? trim( $c[6] ) : '',
            'size'       => isset( $sizes[ $size ] ) ? $sizes[ $size ] : $size,
            'note'       => isset( $c[8] ) ? $c[8] : '',
        ) );
        if ( $created ) {
            $added++;
        } elseif ( $id ) {
            $known++;
        }
    }
    return array( $added, $known );
}

function zaito_lead_handle_post() {
    $statuses = zaito_lead_statuses();
    // 1件足す
    if ( isset( $_POST['zl_add'] ) ) {
        check_admin_referer( 'zaito_lead_add' );
        list( $id, $created ) = zaito_lead_upsert( array(
            'company'    => isset( $_POST['company'] ) ? wp_unslash( $_POST['company'] ) : '',
            'site_url'   => isset( $_POST['site_url'] ) ? wp_unslash( $_POST['site_url'] ) : '',
            'contact'    => isset( $_POST['contact'] ) ? wp_unslash( $_POST['contact'] ) : '',
            'source'     => isset( $_POST['source'] ) ? wp_unslash( $_POST['source'] ) : '手で追加',
            'source_url' => isset( $_POST['source_url'] ) ? wp_unslash( $_POST['source_url'] ) : '',
            'size'       => isset( $_POST['size'] ) ? wp_unslash( $_POST['size'] ) : '',
            'note'       => isset( $_POST['note'] ) ? wp_unslash( $_POST['note'] ) : '',
        ) );
        if ( ! $id ) {
            return '会社名か、会社のサイト・連絡先を入れてください。';
        }
        return $created ? '営業先を追加しました。' : 'この会社はすでにリストにあります（空いていた項目だけ埋めました）。';
    }
    // CSV でまとめて足す
    if ( isset( $_POST['zl_import'] ) ) {
        check_admin_referer( 'zaito_lead_import' );
        list( $added, $known ) = zaito_lead_import_csv( isset( $_POST['csv'] ) ? wp_unslash( $_POST['csv'] ) : '' );
        return '取り込みました：新しく ' . $added . '件、すでにあった会社 ' . $known . '件。';
    }
    // 一覧の保存（チェックした会社の状況をまとめて変える ＋ 各行の状況・メモ）
    if ( isset( $_POST['zl_save'] ) ) {
        check_admin_referer( 'zaito_lead_save' );
        $rows = isset( $_POST['rows'] ) && is_array( $_POST['rows'] ) ? wp_unslash( $_POST['rows'] ) : array();
        $bulk = isset( $_POST['bulk'] ) ? sanitize_key( wp_unslash( $_POST['bulk'] ) ) : '';
        $pick = isset( $_POST['pick'] ) && is_array( $_POST['pick'] ) ? array_map( 'intval', wp_unslash( $_POST['pick'] ) ) : array();
        $n    = 0;
        foreach ( $rows as $id => $row ) {
            $id = (int) $id;
            if ( 'zaito_lead' !== get_post_type( $id ) ) {
                continue;
            }
            $st = isset( $row['status'] ) ? sanitize_key( $row['status'] ) : '';
            if ( $bulk && isset( $statuses[ $bulk ] ) && in_array( $id, $pick, true ) ) {
                $st = $bulk;
            }
            if ( $st && $st !== zaito_lead_get( $id, 'status' ) ) {
                zaito_lead_set_status( $id, $st );
                $n++;
            }
            if ( isset( $row['note'] ) ) {
                update_post_meta( $id, '_zl_note', sanitize_textarea_field( $row['note'] ) );
            }
            if ( isset( $row['contact'] ) ) {
                $c = trim( $row['contact'] );
                update_post_meta( $id, '_zl_contact', is_email( $c ) ? sanitize_email( $c ) : esc_url_raw( $c ) );
            }
        }
        return '保存しました（状況を変えた会社 ' . $n . '件）。';
    }
    return '';
}

function zaito_lead_render_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'この画面を表示する権限がありません。' );
    }
    $notice   = function_exists( 'zaito_lm_handle_post' ) ? zaito_lm_handle_post() : '';
    $notice   = $notice ? $notice : zaito_lead_handle_post();
    $statuses = zaito_lead_statuses();
    $sizes    = zaito_lead_sizes();
    $counts   = zaito_lead_counts();
    $filter   = isset( $_GET['st'] ) && isset( $statuses[ $_GET['st'] ] ) ? sanitize_key( $_GET['st'] ) : 'candidate';
    $q        = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
    $paged    = max( 1, isset( $_GET['paged'] ) ? (int) $_GET['paged'] : 1 );
    $per      = 50;

    $args = array(
        'post_type'        => 'zaito_lead',
        'post_status'      => 'any',
        'posts_per_page'   => $per,
        'paged'            => $paged,
        'orderby'          => 'date',
        'order'            => 'DESC',
        'suppress_filters' => true,
        'meta_query'       => array( array( 'key' => '_zl_status', 'value' => $filter ) ),
    );
    if ( '' !== $q ) {
        $args['s'] = $q;
    }
    $query = new WP_Query( $args );
    $base  = admin_url( 'edit.php?post_type=job_listing&page=zaito-leads' );
    ?>
    <div class="wrap">
      <h1>営業先リスト</h1>
      <p>掲載をお願いする会社を、1社1件でまとめています。同じ会社（ドメイン）は2件になりません。<br>
      「候補」から送ってよい会社にチェックを入れ、「送信OK」にしてください。自動送信を始めると、送信OKの会社にだけ送ります。「送らない」「見送り」「掲載OK」の会社には、自動では送りません。</p>
      <?php if ( $notice ) : ?>
        <div class="notice notice-success"><p><?php echo esc_html( $notice ); ?></p></div>
      <?php endif; ?>
      <?php if ( function_exists( 'zaito_lm_render_box' ) ) { zaito_lm_render_box(); } ?>
      <?php $zl_last = get_option( 'zaito_lc_last' ); ?>
      <p class="description">候補は毎朝、求人サイト（HERP のフルリモート求人と、Infra・ゼロワンインターンの在宅可の長期インターン）から自動で集めています。<?php echo is_array( $zl_last ) ? esc_html( '前回：' . $zl_last['at'] . '（' . $zl_last['msg'] . '）' ) : 'まだ一度も動いていません。'; ?></p>

      <p style="display:flex;flex-wrap:wrap;gap:6px;margin:16px 0">
        <?php foreach ( $statuses as $key => $st ) : ?>
          <a href="<?php echo esc_url( add_query_arg( 'st', $key, $base ) ); ?>" style="text-decoration:none;display:inline-flex;gap:6px;padding:5px 12px;border-radius:999px;background:<?php echo esc_attr( $st[2] ); ?>;color:<?php echo esc_attr( $st[1] ); ?>;font-weight:600;<?php echo $key === $filter ? 'box-shadow:inset 0 0 0 2px ' . esc_attr( $st[1] ) : ''; ?>">
            <?php echo esc_html( $st[0] ); ?> <span><?php echo (int) $counts[ $key ]; ?></span>
          </a>
        <?php endforeach; ?>
      </p>

      <form method="get" style="margin:0 0 12px">
        <input type="hidden" name="post_type" value="job_listing">
        <input type="hidden" name="page" value="zaito-leads">
        <input type="hidden" name="st" value="<?php echo esc_attr( $filter ); ?>">
        <input type="search" name="q" value="<?php echo esc_attr( $q ); ?>" placeholder="会社名で探す">
        <button class="button">探す</button>
      </form>

      <form method="post">
        <?php wp_nonce_field( 'zaito_lead_save' ); ?>
        <p>
          チェックした会社を
          <select name="bulk">
            <option value="">（変えない）</option>
            <?php foreach ( $statuses as $key => $st ) : ?>
              <option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $st[0] ); ?></option>
            <?php endforeach; ?>
          </select>
          にする
          <button type="submit" name="zl_save" value="1" class="button button-primary">保存</button>
        </p>
        <table class="widefat striped">
          <thead><tr>
            <th style="width:24px"><input type="checkbox" onclick="document.querySelectorAll('.zl-pick').forEach(function(c){c.checked=this.checked}.bind(this))"></th>
            <th>会社</th>
            <th style="width:16%">見つけた求人</th>
            <th style="width:18%">連絡先</th>
            <th style="width:9%">大きさ</th>
            <th style="width:10%">状況</th>
            <th style="width:9%">日付</th>
            <th style="width:18%">メモ</th>
          </tr></thead>
          <tbody>
          <?php if ( ! $query->posts ) : ?>
            <tr><td colspan="8">この状況の会社はありません。</td></tr>
          <?php endif; ?>
          <?php foreach ( $query->posts as $p ) :
              $id   = $p->ID;
              $site = zaito_lead_get( $id, 'site_url' );
              $src  = zaito_lead_get( $id, 'source_url' );
              $st   = zaito_lead_get( $id, 'status' );
              $sz   = zaito_lead_get( $id, 'size' );
              $date = zaito_lead_get( $id, 'replied_at' ) ?: ( zaito_lead_get( $id, 'followup_at' ) ?: zaito_lead_get( $id, 'sent_at' ) );
              ?>
            <tr>
              <td><input type="checkbox" class="zl-pick" name="pick[]" value="<?php echo (int) $id; ?>"></td>
              <td>
                <b><?php echo esc_html( get_the_title( $p ) ); ?></b><br>
                <?php if ( $site ) : ?><a href="<?php echo esc_url( $site ); ?>" target="_blank" rel="noopener"><?php echo esc_html( zaito_lead_get( $id, 'domain' ) ); ?></a><?php else : ?><span class="description"><?php echo esc_html( zaito_lead_get( $id, 'domain' ) ); ?></span><?php endif; ?>
              </td>
              <td>
                <span class="description"><?php echo esc_html( zaito_lead_get( $id, 'source' ) ); ?></span><br>
                <?php if ( $src ) : ?><a href="<?php echo esc_url( $src ); ?>" target="_blank" rel="noopener"><?php echo esc_html( zaito_lead_get( $id, 'job_title' ) ?: '求人を開く' ); ?></a><?php endif; ?>
              </td>
              <td><input type="text" name="rows[<?php echo (int) $id; ?>][contact]" value="<?php echo esc_attr( zaito_lead_get( $id, 'contact' ) ); ?>" style="width:100%" placeholder="メールかフォームのURL"></td>
              <td><?php echo esc_html( isset( $sizes[ $sz ] ) ? $sizes[ $sz ] : '不明' ); ?></td>
              <td>
                <select name="rows[<?php echo (int) $id; ?>][status]">
                  <?php foreach ( $statuses as $key => $s ) : ?>
                    <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $st, $key ); ?>><?php echo esc_html( $s[0] ); ?></option>
                  <?php endforeach; ?>
                </select>
              </td>
              <td><?php echo esc_html( $date ); ?></td>
              <td><textarea name="rows[<?php echo (int) $id; ?>][note]" rows="2" style="width:100%"><?php echo esc_textarea( zaito_lead_get( $id, 'note' ) ); ?></textarea></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <p><button type="submit" name="zl_save" value="1" class="button button-primary">保存</button></p>
      </form>

      <?php if ( $query->max_num_pages > 1 ) : ?>
        <p>
          <?php for ( $i = 1; $i <= $query->max_num_pages; $i++ ) : ?>
            <?php if ( $i === $paged ) : ?><b><?php echo (int) $i; ?></b><?php else : ?><a href="<?php echo esc_url( add_query_arg( array( 'st' => $filter, 'q' => $q, 'paged' => $i ), $base ) ); ?>"><?php echo (int) $i; ?></a><?php endif; ?>
          <?php endfor; ?>
        </p>
      <?php endif; ?>

      <h2 style="margin-top:32px">1社ずつ足す</h2>
      <form method="post">
        <?php wp_nonce_field( 'zaito_lead_add' ); ?>
        <table class="form-table">
          <tr><th>会社名</th><td><input type="text" name="company" class="regular-text"></td></tr>
          <tr><th>会社のサイト</th><td><input type="url" name="site_url" class="regular-text" placeholder="https://"></td></tr>
          <tr><th>連絡先</th><td><input type="text" name="contact" class="regular-text" placeholder="メールアドレスか、問い合わせフォームのURL"></td></tr>
          <tr><th>見つけた求人のURL</th><td><input type="url" name="source_url" class="regular-text"></td></tr>
          <tr><th>見つけた場所</th><td><input type="text" name="source" class="regular-text" value="手で追加"></td></tr>
          <tr><th>大きさ</th><td><select name="size"><?php foreach ( $sizes as $k => $label ) : ?><option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></td></tr>
          <tr><th>メモ</th><td><textarea name="note" rows="2" class="large-text"></textarea></td></tr>
        </table>
        <button type="submit" name="zl_add" value="1" class="button">足す</button>
      </form>

      <h2 style="margin-top:32px">まとめて足す（CSV）</h2>
      <p class="description">1行に1社。列は「会社名,会社のサイト,連絡先,見つけた場所,見つけた求人のURL,状況,送った日,大きさ,メモ」。状況は「候補」「送信済み」などの表示名、送った日は 2026-12-08 の形。すでにある会社は、空いている項目だけ埋めます。</p>
      <form method="post">
        <?php wp_nonce_field( 'zaito_lead_import' ); ?>
        <textarea name="csv" rows="6" class="large-text code"></textarea>
        <p><button type="submit" name="zl_import" value="1" class="button">取り込む</button></p>
      </form>
    </div>
    <?php
}
