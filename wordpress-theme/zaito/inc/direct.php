<?php
/**
 * 直接掲載（企業がzaitoに求人を載せ、学生がzaitoの中で応募・やりとりする）。
 *
 * - 企業: WordPressのユーザー（ロール zaito_company）。登録すると「審査中」になり、運営が承認すると求人を公開できる。
 *   user meta: company_name, company_phone, company_url, first_name（担当者名）, zaito_company_status（pending / approved / suspended）
 * - 求人: job_listing の投稿（_zaito_direct=1）。企業が出すと「審査待ち」になり、運営が承認すると公開（post_status=publish）。
 *   公開中の求人は zaito_remote_jobs() に混ぜ、まとめ求人と同じ一覧・詳細（/remote/d{ID}/）に出す。
 * - 学生: まとめ求人と同じメールアドレスの登録（zaito_interest）。パスワードはなく、本人確認はマイページのCookie（zaito_my）。
 * - 応募: zaito_application の投稿。応募ごとにメッセージ（zaito_message）でやりとりする。
 * - 成果報酬: 企業が応募の状態を「内定」にすると記録され、その学生が働き始めた時点で発生する（月末締め・翌月末払い。
 *   働き始めてから2週間以内の自己都合の退職は全額返金）。金額は運営の管理画面で決める（決まっていなくても記録は残る）。
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* ---------- 選択肢 ---------- */

function zaito_direct_categories() {
    return array( '事務・アシスタント', 'カスタマーサポート', 'テレアポ・営業', 'マーケティング', 'SNS運用', 'ライティング', 'デザイン', '動画制作', 'エンジニア', '教育・学習サポート', '経営企画・事業開発', 'その他' );
}

function zaito_direct_contracts() {
    return array( 'アルバイト', '長期インターン', '業務委託', '契約社員', '正社員' );
}

function zaito_direct_pay_types() {
    return array( '時給', '日給', '月給', '1件あたり' );
}

/** 求人の特徴（一覧の絞り込みに使う remote-conditions.php のタグと同じ名前）。 */
function zaito_direct_tag_options() {
    return array(
        'gakusei'  => '学生OK',
        'mikeiken' => '未経験OK',
        'tanjikan' => '週1〜2日・短時間OK',
    );
}

function zaito_direct_app_statuses() {
    return array(
        'new'       => '新着',
        'talking'   => 'やりとり中',
        'interview' => '面接',
        'offer'     => '内定',
        'rejected'  => '不採用',
        'declined'  => '辞退',
    );
}

function zaito_direct_fee_statuses() {
    return array(
        'unbilled' => '未請求',
        'billed'   => '請求済み',
        'paid'     => '入金済み',
        'void'     => '対象外',
    );
}

/** 運営への知らせを送るアドレス。 */
function zaito_direct_ops_email() {
    $host = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
    return (string) get_option( 'zaito_direct_ops_email', 'info@' . $host );
}

/* ---------- 企業 ---------- */

function zaito_is_company( $user = null ) {
    $user = $user ? $user : wp_get_current_user();
    return $user && $user->ID && in_array( 'zaito_company', (array) $user->roles, true );
}

/** pending（審査中）/ approved（承認済み）/ suspended（停止）。記録がない古いアカウントは審査中として扱う。 */
function zaito_company_status( $user_id ) {
    $s = (string) get_user_meta( $user_id, 'zaito_company_status', true );
    return in_array( $s, array( 'pending', 'approved', 'suspended' ), true ) ? $s : 'pending';
}

function zaito_company_name( $user_id ) {
    $n = (string) get_user_meta( $user_id, 'company_name', true );
    return '' !== $n ? $n : '（企業名未設定）';
}

/**
 * 企業向けページの入口チェック。ログインしていない・企業でなければ、ログイン画面かトップへ移す。
 */
function zaito_require_company() {
    if ( ! is_user_logged_in() ) {
        wp_safe_redirect( add_query_arg( 'redirect_to', rawurlencode( home_url( add_query_arg( array() ) ) ), home_url( '/company-login/' ) ) );
        exit;
    }
    $user = wp_get_current_user();
    if ( ! zaito_is_company( $user ) ) {
        wp_safe_redirect( current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=zaito-direct' ) : home_url( '/' ) );
        exit;
    }
    nocache_headers();
    return $user;
}

/* ---------- 求人 ---------- */

function zaito_direct_slug( $post_id ) {
    return 'd' . (int) $post_id;
}

function zaito_direct_id_from_slug( $slug ) {
    return preg_match( '/^d(\d+)$/', (string) $slug, $m ) ? (int) $m[1] : 0;
}

/** 報酬の表示（「時給1,300〜1,800円」）。まとめ求人と同じ書き方にして、時給の絞り込みにもかかるようにする。 */
function zaito_direct_pay_text( $post_id ) {
    $type = (string) get_post_meta( $post_id, '_job_salary_type', true );
    $min  = (int) get_post_meta( $post_id, '_job_salary', true );
    $max  = (int) get_post_meta( $post_id, '_job_salary_max', true );
    if ( ! $type || ! $min ) {
        return '';
    }
    $range = number_format( $min ) . ( $max > $min ? '〜' . number_format( $max ) : '' );
    if ( '1件あたり' === $type ) {
        return '1件' . $range . '円';
    }
    return $type . $range . '円' . ( $max > $min ? '' : '〜' );
}

/** 審査の状態。pending（審査待ち）/ approved（承認済み）/ returned（差し戻し）/ draft（下書き）。 */
function zaito_direct_review( $post_id ) {
    $r = (string) get_post_meta( $post_id, '_zaito_review', true );
    return in_array( $r, array( 'pending', 'approved', 'returned', 'draft' ), true ) ? $r : 'draft';
}

/** 企業の画面に出す求人の状態。 */
function zaito_direct_job_state( $post ) {
    if ( get_post_meta( $post->ID, '_zaito_closed', true ) ) {
        return array( 'closed', '掲載終了' );
    }
    if ( 'publish' === $post->post_status ) {
        return array( 'open', '掲載中' );
    }
    $map = array(
        'pending'  => array( 'pending', '審査待ち' ),
        'returned' => array( 'returned', '差し戻し' ),
        'approved' => array( 'pending', '公開準備中' ),
        'draft'    => array( 'draft', '下書き' ),
    );
    return $map[ zaito_direct_review( $post->ID ) ];
}

/**
 * 公開中の直接掲載の求人を、まとめ求人（zaito_remote_jobs()）と同じ形に直す。
 * 企業が停止中のものは出さない。1回の表示で何度も呼ばれるので、結果を覚えておく。
 */
function zaito_direct_jobs() {
    static $cache = null;
    if ( null !== $cache ) {
        return $cache;
    }
    $cache = array();
    if ( ! did_action( 'init' ) ) {
        return array();
    }
    $posts = get_posts( array(
        'post_type'        => 'job_listing',
        'post_status'      => 'publish',
        'posts_per_page'   => 300,
        'orderby'          => 'date',
        'order'            => 'DESC',
        'suppress_filters' => true,
        'meta_query'       => array( array( 'key' => '_zaito_direct', 'value' => '1' ) ),
    ) );
    foreach ( $posts as $p ) {
        $owner = (int) get_post_meta( $p->ID, '_company_user_id', true );
        if ( ! $owner || 'approved' !== zaito_company_status( $owner ) || get_post_meta( $p->ID, '_zaito_closed', true ) ) {
            continue;
        }
        $cache[] = zaito_direct_job_array( $p );
    }
    return $cache;
}

function zaito_direct_job_array( $p ) {
    $owner    = (int) get_post_meta( $p->ID, '_company_user_id', true );
    $approved = (string) get_post_meta( $p->ID, '_zaito_approved_at', true );
    $tags     = get_post_meta( $p->ID, '_job_tags', true );
    return array(
        'slug'     => zaito_direct_slug( $p->ID ),
        'company'  => zaito_company_name( $owner ),
        'title'    => $p->post_title,
        'category' => (string) get_post_meta( $p->ID, '_job_category', true ),
        'summary'  => (string) get_post_meta( $p->ID, '_job_summary', true ),
        'remote'   => '完全在宅（面接・初日・研修・会議も含めて出社なし）',
        'pay'      => zaito_direct_pay_text( $p->ID ),
        // 時給に加えて出るもの（例：アポ1件ごとに2,000円）。運営が求人のメタ _job_pay_extra に入れる。
        'pay_extra' => (string) get_post_meta( $p->ID, '_job_pay_extra', true ),
        'hours'    => (string) get_post_meta( $p->ID, '_job_hours', true ),
        'target'   => (string) get_post_meta( $p->ID, '_job_target_text', true ),
        'contract' => (string) get_post_meta( $p->ID, '_job_employment_type', true ),
        'url'      => home_url( '/remote/' . zaito_direct_slug( $p->ID ) . '/apply/' ),
        'listed'   => get_the_date( 'Y-m-d', $p ),
        'checked'  => $approved ? substr( $approved, 0, 10 ) : get_the_date( 'Y-m-d', $p ),
        'direct'   => true,
        'post_id'  => $p->ID,
        'owner'    => $owner,
        'content'  => $p->post_content,
        'question' => (string) get_post_meta( $p->ID, '_job_screening_question', true ),
        'video_q'  => zaito_video_job_questions( $p->ID ),
        'tags'     => is_array( $tags ) ? array_values( $tags ) : array(),
        // 運営が決めた「トップページの一番上に固定する最後の日」（Y-m-d）。空なら固定しない。
        'top_until' => (string) get_post_meta( $p->ID, '_zaito_top_until', true ),
        'urgent_until' => (string) get_post_meta( $p->ID, '_zaito_urgent_until', true ),
        'conditions' => zaito_direct_job_conditions( $p->ID ),
        'conditions_more' => zaito_direct_job_conditions( $p->ID, true ),
    );
}

/**
 * 求人の詳細ページに出す労働条件（見出し => 内容。入力のあるものだけ）。
 * 学生がまず見たい「就業場所・契約期間・勤務時間」だけを表に出す（12/12 運営者「書かなくていいものもある」）。
 * - 雇用（アルバイトなど）：そのほかの条件（変更の範囲・更新の基準・試用期間・時間外労働・休日・保険・受動喫煙）は、
 *   職業安定法で示すことになっている項目なので消さずに、$more = true のときに返して「そのほかの労働条件」にたたんで出す。
 * - 業務委託・フリーランス：雇用ではなく、これらは労働者を募集するときの項目なので出さない。
 */
function zaito_direct_job_conditions( $job_id, $more = false ) {
    $out = array();
    if ( ! function_exists( 'zaito_direct_condition_fields' ) ) {
        return $out;
    }
    // 休日は表に出さない（12/12 運営者「休日の部分は書かなくていい」）。雇用の求人では「そのほかの労働条件」に入る。
    $main     = array( 'workplace', 'period', 'worktime' );
    $contract = (string) get_post_meta( $job_id, '_job_employment_type', true );
    $itaku    = (bool) preg_match( '/委託|フリーランス/u', $contract ) && ! preg_match( '/雇用|アルバイト|パート|社員/u', $contract );
    if ( $more && $itaku ) {
        return $out;
    }
    foreach ( zaito_direct_condition_fields() as $k => $f ) {
        if ( in_array( $k, $main, true ) === $more ) {
            continue;
        }
        $v = trim( (string) get_post_meta( $job_id, '_job_cond_' . $k, true ) );
        if ( '' !== $v ) {
            $out[ $f[0] ] = $v;
        }
    }
    return $out;
}

/** トップページの一番上に固定する求人か（固定の最後の日が今日以降）。 */
function zaito_direct_is_pinned( $job ) {
    return ! empty( $job['top_until'] ) && $job['top_until'] >= current_time( 'Y-m-d' );
}

/** 「急募」の札を出すか（運営が決めた日まで。企業が「すぐにでも採用したい」と言っている求人だけに付ける）。 */
function zaito_direct_is_urgent( $job ) {
    return ! empty( $job['urgent_until'] ) && $job['urgent_until'] >= current_time( 'Y-m-d' );
}

/** 直接掲載の求人を一覧の先頭に足す（inc/remote-jobs.php の zaito_remote_jobs フィルター）。 */
function zaito_direct_merge_jobs( $jobs ) {
    $direct = zaito_direct_jobs();
    return $direct ? array_merge( $direct, $jobs ) : $jobs;
}
add_filter( 'zaito_remote_jobs', 'zaito_direct_merge_jobs' );

/** 直接掲載の求人の古いURL（/job/{name}/）は、詳細ページ（/remote/d{ID}/）へ移す。 */
function zaito_direct_redirect_old_single() {
    if ( ! is_singular( 'job_listing' ) ) {
        return;
    }
    $id = get_queried_object_id();
    if ( $id && get_post_meta( $id, '_zaito_direct', true ) ) {
        wp_safe_redirect( home_url( '/remote/' . zaito_direct_slug( $id ) . '/' ), 301 );
        exit;
    }
}
add_action( 'template_redirect', 'zaito_direct_redirect_old_single', 5 );

/* ---------- 応募 ---------- */

function zaito_direct_find_application( $interest_id, $job_id ) {
    $ids = get_posts( array(
        'post_type'      => 'zaito_application',
        'post_status'    => 'any',
        'posts_per_page' => 1,
        'fields'         => 'ids',
        'meta_query'     => array(
            array( 'key' => 'interest_id', 'value' => (int) $interest_id ),
            array( 'key' => 'job_id', 'value' => (int) $job_id ),
        ),
    ) );
    return $ids ? (int) $ids[0] : 0;
}

/** 応募の一覧。$by は 'company'（企業のユーザーID）か 'interest'（学生の登録ID）か 'all'。 */
function zaito_direct_applications( $by, $id = 0, $status = '' ) {
    $mq = array( array( 'key' => 'interest_id', 'compare' => 'EXISTS' ) );
    if ( 'company' === $by ) {
        $mq[] = array( 'key' => 'company_id', 'value' => (int) $id );
        // 動画の回答がまだの応募は、企業には見せない（inc/video-interview.php）。
        $mq[] = array( 'key' => 'company_hidden', 'compare' => 'NOT EXISTS' );
    } elseif ( 'interest' === $by ) {
        $mq[] = array( 'key' => 'interest_id', 'value' => (int) $id );
    }
    if ( $status ) {
        $mq[] = array( 'key' => 'status', 'value' => $status );
    }
    return get_posts( array(
        'post_type'      => 'zaito_application',
        'post_status'    => 'any',
        'posts_per_page' => 500,
        'orderby'        => 'date',
        'order'          => 'DESC',
        'meta_query'     => $mq,
    ) );
}

function zaito_direct_app_status( $app_id ) {
    $s = (string) get_post_meta( $app_id, 'status', true );
    return array_key_exists( $s, zaito_direct_app_statuses() ) ? $s : 'new';
}

/** 応募者の表示名と、立場・学年・学校のひとこと。 */
/** 都道府県（直接掲載の応募フォームの選択肢）。 */
function zaito_direct_prefectures() {
    return array( '北海道', '青森県', '岩手県', '宮城県', '秋田県', '山形県', '福島県', '茨城県', '栃木県', '群馬県', '埼玉県', '千葉県', '東京都', '神奈川県', '新潟県', '富山県', '石川県', '福井県', '山梨県', '長野県', '岐阜県', '静岡県', '愛知県', '三重県', '滋賀県', '京都府', '大阪府', '兵庫県', '奈良県', '和歌山県', '鳥取県', '島根県', '岡山県', '広島県', '山口県', '徳島県', '香川県', '愛媛県', '高知県', '福岡県', '佐賀県', '長崎県', '熊本県', '大分県', '宮崎県', '鹿児島県', '沖縄県', '海外' );
}

/** 電話番号を数字だけにそろえる（全角・ハイフン・空白・+81 を直す）。日本の番号（0から始まる10〜11桁）でなければ ''。 */
function zaito_direct_normalize_tel( $tel ) {
    $t = preg_replace( '/[^0-9+]/', '', mb_convert_kana( (string) $tel, 'n' ) );
    if ( 0 === strpos( $t, '+81' ) ) {
        $t = '0' . substr( $t, 3 );
    }
    return preg_match( '/^0\d{9,10}$/', $t ) ? $t : '';
}

/**
 * 数字だけの電話番号を、ハイフン付きで見せる。携帯（070/080/090/050）は3-4-4、東京・大阪（03/06）は2-4-4。
 * ほかの固定電話は市外局番の長さが決まらないので、数字のまま見せる。応募フォームの自動のハイフンも同じ決まり（lp/direct-apply.php）。
 */
function zaito_direct_format_tel( $t ) {
    if ( preg_match( '/^(0[5789]0)(\d{4})(\d{4})$/', $t, $m ) || preg_match( '/^(0[36])(\d{4})(\d{4})$/', $t, $m ) ) {
        return $m[1] . '-' . $m[2] . '-' . $m[3];
    }
    return $t;
}

/**
 * 電話番号を、応募フォームの3つの欄に分ける。ハイフンがあればそこで分け、なければ桁数から分ける。
 */
function zaito_direct_split_tel( $t ) {
    $t = (string) $t;
    if ( false !== strpos( $t, '-' ) ) {
        return array_pad( array_slice( explode( '-', $t ), 0, 3 ), 3, '' );
    }
    if ( preg_match( '/^(0[5789]0|0[36])(\d{4})(\d{4})$/', $t, $m ) || preg_match( '/^(\d{3})(\d{3})(\d{4})$/', $t, $m ) ) {
        return array( $m[1], $m[2], $m[3] );
    }
    return array( $t, '', '' );
}

/** 生年月日（Y-m-d）から、今日の時点の年齢。正しくなければ -1。 */
function zaito_direct_age( $birth ) {
    if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $birth, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
        return -1;
    }
    $today = current_time( 'Y-m-d' );
    $age   = (int) substr( $today, 0, 4 ) - (int) $m[1];
    if ( substr( $today, 5 ) < $m[2] . '-' . $m[3] ) {
        $age--;
    }
    return $age;
}

/** 企業に見せる応募者の連絡先・年齢・住まい（応募時に入力したもの）。古い応募にはない。 */
/**
 * 応募フォームの「在学状況」。zaitoは大学生などの学生向けなので、学校の種類で聞く。
 */
function zaito_direct_roles() {
    return array( '大学生', '大学院生', '短大生', '専門学校生', '高専生', '学生ではない' );
}

/**
 * ふりがなをひらがなにそろえる（カタカナ・半角カナも受け付ける）。ひらがな以外が残れば空を返す。
 */
function zaito_direct_kana( $s ) {
    $s = preg_replace( '/[\s　]+/u', '', mb_convert_kana( (string) $s, 'HVcs' ) );
    return preg_match( '/^[ぁ-ゖー]+$/u', $s ) ? $s : '';
}

function zaito_direct_applicant_details( $app_id ) {
    $out  = array();
    $kana = (string) get_post_meta( $app_id, 'applicant_kana', true );
    if ( $kana ) {
        $out['ふりがな'] = $kana;
    }
    $birth = (string) get_post_meta( $app_id, 'applicant_birthdate', true );
    if ( $birth && zaito_direct_age( $birth ) >= 0 ) {
        $out['年齢'] = zaito_direct_age( $birth ) . '歳（' . (int) substr( $birth, 0, 4 ) . '年' . (int) substr( $birth, 5, 2 ) . '月' . (int) substr( $birth, 8, 2 ) . '日生まれ）';
    }
    $pref = (string) get_post_meta( $app_id, 'applicant_pref', true );
    if ( $pref ) {
        $out['住まい'] = $pref;
    }
    $tel = (string) get_post_meta( $app_id, 'applicant_tel', true );
    if ( $tel ) {
        $out['電話番号'] = zaito_direct_format_tel( $tel );
    }
    return $out;
}

function zaito_direct_applicant_line( $app_id ) {
    $parts = array_filter( array(
        get_post_meta( $app_id, 'applicant_school', true ),
        get_post_meta( $app_id, 'applicant_role', true ),
        get_post_meta( $app_id, 'applicant_grade', true ),
    ) );
    return implode( '・', $parts );
}

/**
 * 応募を受け付ける（lp/direct-apply.php のフォーム）。本人確認済み（zaito_my）の登録だけが応募できる。
 */
/** 応募フォームの入力を一時的に残すキー。まだ登録していない人は、IPとブラウザで分ける。 */
function zaito_direct_draft_key( $me ) {
    if ( $me ) {
        return 'zaito_apply_draft_' . (int) $me;
    }
    $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
    $ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
    return 'zaito_apply_draft_anon_' . md5( $ip . '|' . $ua );
}

/** 登録済みのアドレスに、応募フォームを開くリンクを送る（本人だけが開けるように）。1分に1回まで。 */
function zaito_direct_send_apply_link( $member, $job, $filled = false ) {
    $key = 'zaito_apply_link_' . (int) $member;
    if ( get_transient( $key ) || zaito_lp_rate_limited( 'apply_link', 5 ) ) {
        return;
    }
    set_transient( $key, 1, MINUTE_IN_SECONDS );
    zaito_mail_button(
        (string) get_post_meta( $member, 'email', true ),
        '【zaito】応募フォームを開くリンク',
        '応募フォームを開く',
        '下のボタンを押すと、「' . $job['title'] . '」（' . $job['company'] . '）の応募フォームが開きます。' . ( $filled ? '入力した内容が入っていますので、確かめて「応募する」を押すと応募が完了します。' : '' ),
        '応募フォームを開く',
        add_query_arg( 'next', rawurlencode( wp_make_link_relative( $job['url'] ) ), zaito_my_login_url( $member ) ),
        'ボタンは24時間有効です。',
        'お心当たりがない場合は、このメールを破棄してください。',
        zaito_direct_from()
    );
}

function zaito_handle_direct_apply() {
    $job_id = isset( $_POST['job_id'] ) ? (int) $_POST['job_id'] : 0;
    $back   = home_url( '/remote/' . zaito_direct_slug( $job_id ) . '/apply/' );
    if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'zaito_direct_apply_' . $job_id ) ) {
        zaito_store_form_errors_and_redirect( array( '時間がたったため送信できませんでした。もう一度送ってください。' ), $back );
    }
    $me = zaito_my_id();
    // まだ登録していない人は、この応募フォームで登録もする（直接掲載の求人だけ。2026-12-02 運営の判断）。
    // 登録済みのアドレスが入ったときは、入力内容を残して、本人だけが開けるリンクを送る（下の $known）。
    $new_email = '';
    $known     = 0;
    if ( ! $me ) {
        if ( ! empty( $_POST['website'] ) ) { // ボット向けの見えない欄
            wp_safe_redirect( $back );
            exit;
        }
        $new_email = isset( $_POST['email'] ) ? strtolower( trim( sanitize_email( wp_unslash( $_POST['email'] ) ) ) ) : '';
    }
    $job = zaito_remote_job( zaito_direct_slug( $job_id ) );
    if ( ! $job || empty( $job['direct'] ) ) {
        wp_safe_redirect( home_url( '/' ) );
        exit;
    }
    $existing = $me ? zaito_direct_find_application( $me, $job_id ) : 0;
    if ( $existing ) {
        wp_safe_redirect( zaito_direct_chat_url( $existing ) );
        exit;
    }
    if ( zaito_lp_rate_limited( 'direct_apply', 10 ) ) {
        zaito_store_form_errors_and_redirect( array( '送信回数が多すぎます。しばらくしてからお試しください。' ), $back );
    }

    $opts    = zaito_remote_profile_options();
    $field   = function ( $k, $len = 80 ) {
        return isset( $_POST[ $k ] ) ? mb_substr( trim( sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) ), 0, $len ) : '';
    };
    $name_last  = $field( 'name_last', 20 );
    $name_first = $field( 'name_first', 20 );
    $kana_l_in  = $field( 'kana_last', 30 );
    $kana_f_in  = $field( 'kana_first', 30 );
    $kana_last  = zaito_direct_kana( $kana_l_in );
    $kana_first = zaito_direct_kana( $kana_f_in );
    $name    = trim( $name_last . ' ' . $name_first );
    $kana    = trim( $kana_last . ' ' . $kana_first );
    $role    = $field( 'role' );
    $grade   = $field( 'grade' );
    $school  = $field( 'school', 80 );
    $message = isset( $_POST['message'] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $_POST['message'] ) ), 0, 2000 ) : '';
    $answer  = isset( $_POST['answer'] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $_POST['answer'] ) ), 0, 1000 ) : '';
    $birth_y = (int) $field( 'birth_y' );
    $birth_m = (int) $field( 'birth_m' );
    $birth_d = (int) $field( 'birth_d' );
    $birth   = ( $birth_y && $birth_m && $birth_d ) ? sprintf( '%04d-%02d-%02d', $birth_y, $birth_m, $birth_d ) : '';
    $pref    = $field( 'pref' );
    // 電話番号は3つの欄（tel1-tel2-tel3）で受け取る。
    $tel_in  = trim( implode( '-', array( $field( 'tel1', 8 ), $field( 'tel2', 8 ), $field( 'tel3', 8 ) ) ), '-' );
    $tel     = zaito_direct_normalize_tel( $tel_in );

    $errors = array();
    if ( '' === $name_last || '' === $name_first ) {
        $errors[] = '氏名を、姓と名に分けて入力してください';
    }
    if ( '' === $kana_last || '' === $kana_first ) {
        $errors[] = 'ふりがなを、ひらがなで入力してください';
    }
    if ( ! in_array( $role, zaito_direct_roles(), true ) ) {
        $errors[] = '在学状況を選んでください';
    }
    if ( '学生ではない' === $role || ! in_array( $grade, $opts['grade'], true ) ) {
        $grade = '';
    }
    $age = '' === $birth ? -1 : zaito_direct_age( $birth );
    if ( '' === $birth ) {
        $errors[] = '生年月日を選んでください';
    } elseif ( $age < 0 || ! checkdate( $birth_m, $birth_d, $birth_y ) || $age < 15 || $age > 100 ) {
        $errors[] = '生年月日を確かめてください';
    }
    if ( ! in_array( $pref, zaito_direct_prefectures(), true ) ) {
        $errors[] = 'お住まいの都道府県を選んでください';
    }
    if ( '' === $tel ) {
        $errors[] = '電話番号を正しく入力してください（例：090-1234-5678）';
    }
    if ( '学生ではない' === $role ) {
        $school = '';
    }
    // 学生は、学校名も必須。
    if ( '学生ではない' !== $role && '' === $school ) {
        $errors[] = '学校名を入力してください';
    }
    if ( $job['question'] && '' === trim( $answer ) ) {
        $errors[] = '企業からの質問に答えてください';
    }
    if ( ! $me ) {
        if ( ! $new_email || ! is_email( $new_email ) ) {
            $errors[] = 'メールアドレスを正しく入力してください';
        } else {
            $known = get_posts( array( 'post_type' => 'zaito_interest', 'post_status' => 'any', 'posts_per_page' => 1, 'fields' => 'ids', 'meta_query' => array( array( 'key' => 'email', 'value' => $new_email ) ) ) );
            // 他人のアドレスで応募できないよう、登録済みのアドレスには、本人だけが開けるリンクを送る（入力にほかの誤りがないときだけ）。
            $known = $known ? (int) $known[0] : 0;
        }
    }
    $email = $new_email;
    if ( ! $errors && $known ) {
        // 12/04 入力した内容をその登録に残し、リンクから開くと入力済みのフォームが出るようにする（打ち直さなくてよい）。
        $from_link = 1;
        set_transient( zaito_direct_draft_key( $known ), compact( 'name_last', 'name_first', 'kana_last', 'kana_first', 'role', 'grade', 'school', 'message', 'answer', 'birth_y', 'birth_m', 'birth_d', 'pref', 'tel', 'from_link' ), DAY_IN_SECONDS );
        zaito_direct_send_apply_link( $known, $job, true );
        wp_safe_redirect( add_query_arg( 'link', 'sent', $back ) );
        exit;
    }
    if ( $errors ) {
        $tel        = $tel_in;
        $kana_last  = $kana_l_in;
        $kana_first = $kana_f_in;
        $birth_y    = $birth_y ? (string) $birth_y : '';
        $birth_m    = $birth_m ? (string) $birth_m : '';
        $birth_d    = $birth_d ? (string) $birth_d : '';
        set_transient( zaito_direct_draft_key( $me ), compact( 'name_last', 'name_first', 'kana_last', 'kana_first', 'role', 'grade', 'school', 'message', 'answer', 'birth_y', 'birth_m', 'birth_d', 'pref', 'tel', 'email' ), 10 * MINUTE_IN_SECONDS );
        zaito_store_form_errors_and_redirect( $errors, $back );
    }

    // はじめての人は、ここでzaitoに登録する（求人詳細の登録フォームと同じ扱い。確認メールも送るが、押さなくても応募は進む）。
    if ( ! $me ) {
        $draft_key = zaito_direct_draft_key( 0 );
        $result    = zaito_lp_find_or_create_interest( $new_email, 'remote' );
        if ( ! $result || ! $result[1] ) {
            zaito_store_form_errors_and_redirect( array( '登録できませんでした。時間をおいてもう一度お試しください。' ), $back );
        }
        $me = (int) $result[0];
        update_post_meta( $me, 'last_name', $name_last );
        update_post_meta( $me, 'first_name', $name_first );
        if ( '学生ではない' === $role ) {
            update_post_meta( $me, 'not_student', '1' );
        }
        update_post_meta( $me, 'signup_via', 'direct_apply' );
        zaito_lp_send_waitlist_thanks( $new_email, 'remote', $me );
        zaito_remote_set_member_cookie( $me );
        do_action( 'zaito_remote_registered', $me, true ); // このブラウザを本人とみなす（inc/mypage.php）
        delete_transient( $draft_key );
    }

    // 次の応募で入力を省けるよう、登録にも残す。
    update_post_meta( $me, 'name', $name );
    update_post_meta( $me, 'name_last', $name_last );
    update_post_meta( $me, 'name_first', $name_first );
    update_post_meta( $me, 'kana_last', $kana_last );
    update_post_meta( $me, 'kana_first', $kana_first );
    update_post_meta( $me, 'role', $role );
    if ( $grade ) {
        update_post_meta( $me, 'grade', $grade );
    }
    if ( $school ) {
        update_post_meta( $me, 'school', $school );
    }
    update_post_meta( $me, 'birthdate', $birth );
    update_post_meta( $me, 'pref', $pref );
    update_post_meta( $me, 'tel', $tel );

    $app_id = wp_insert_post( array(
        'post_type'   => 'zaito_application',
        'post_title'  => $name . ' → ' . $job['company'] . '「' . $job['title'] . '」',
        'post_status' => 'publish',
    ) );
    if ( ! $app_id || is_wp_error( $app_id ) ) {
        zaito_store_form_errors_and_redirect( array( '応募を送れませんでした。時間をおいてもう一度お試しください。' ), $back );
    }
    $now = current_time( 'mysql' );
    foreach ( array(
        'interest_id'        => $me,
        'job_id'             => $job_id,
        'company_id'         => (int) $job['owner'],
        'status'             => 'new',
        'status_at'          => $now,
        'applicant_name'     => $name,
        'applicant_kana'     => $kana,
        'applicant_role'     => $role,
        'applicant_grade'    => $grade,
        'applicant_school'   => $school,
        'applicant_birthdate' => $birth,
        'applicant_pref'     => $pref,
        'applicant_tel'      => $tel,
        'message'            => $message,
        'screening_question' => $job['question'],
        'screening_answer'   => $answer,
    ) as $k => $v ) {
        update_post_meta( $app_id, $k, $v );
    }
    delete_transient( zaito_direct_draft_key( $me ) );

    // 応募の内容を、やりとりの最初のメッセージとして残す。
    // 学生のメッセージ（任意）と、企業からの質問への答えを、やりとりの最初に残す。どちらもなければ何も残さない。
    $first = trim( implode( "\n\n", array_filter( array(
        trim( $message ),
        $job['question'] ? '【' . $job['question'] . "】\n" . $answer : '',
    ) ) ) );
    if ( '' !== $first ) {
        zaito_direct_add_message( $app_id, 'student', $me, $first, false );
    } else {
        // メッセージがなくても、企業の一覧で新しい応募に「未読」の印が付くようにする。
        update_post_meta( $app_id, 'unread_company', 1 );
    }
    do_action( 'zaito_direct_applied', $app_id );

    // 動画で答える求人は、録画の画面へ。企業に知らせるのは、回答を送ったとき（inc/video-interview.php）。
    if ( zaito_video_start( $app_id, $job_id ) ) {
        wp_safe_redirect( zaito_video_interview_url( $app_id ) );
        exit;
    }
    zaito_direct_complete_application( $app_id );

    wp_safe_redirect( add_query_arg( 'applied', '1', zaito_direct_chat_url( $app_id ) ) );
    exit;
}

/** 応募がそろったとき（動画のない求人は応募した直後、動画で答える求人は回答を送ったとき）。自動メッセージを足し、企業に知らせる。 */
function zaito_direct_complete_application( $app_id ) {
    $job_id = (int) get_post_meta( $app_id, 'job_id', true );
    $owner  = (int) get_post_meta( $app_id, 'company_id', true );
    // 企業が決めた「応募直後の自動メッセージ」。
    $auto = trim( (string) get_post_meta( $job_id, '_job_auto_reply_message', true ) );
    if ( '' === $auto ) {
        $auto = trim( (string) get_user_meta( $owner, 'auto_reply_message', true ) );
    }
    if ( '' === $auto ) {
        // 企業が書いていなくても、応募が届いたことと、このあとの流れが学生に伝わるように、zaitoの既定の文を送る。
        $auto = zaito_direct_default_auto_reply( zaito_company_name( $owner ) );
    }
    zaito_direct_add_message( $app_id, 'company', $owner, $auto, false );
    zaito_direct_notify_company_new_application( $app_id );
}
add_action( 'admin_post_zaito_direct_apply', 'zaito_handle_direct_apply' );
add_action( 'admin_post_nopriv_zaito_direct_apply', 'zaito_handle_direct_apply' );

/* ---------- メッセージ ---------- */

function zaito_direct_chat_url( $app_id ) {
    return add_query_arg( 'c', (int) $app_id, home_url( '/chat/' ) );
}

/**
 * 今の閲覧者が、この応募のやりとりで誰にあたるか。'company' / 'student' / 'admin'（運営は読むだけ）/ ''。
 */
function zaito_direct_viewer_role( $app_id ) {
    if ( 'zaito_application' !== get_post_type( $app_id ) || ! get_post_meta( $app_id, 'interest_id', true ) ) {
        return '';
    }
    if ( is_user_logged_in() ) {
        $uid = get_current_user_id();
        if ( $uid === (int) get_post_meta( $app_id, 'company_id', true ) && ! get_post_meta( $app_id, 'company_hidden', true ) ) {
            return 'company';
        }
        if ( current_user_can( 'manage_options' ) ) {
            return 'admin';
        }
    }
    $me = function_exists( 'zaito_my_id' ) ? zaito_my_id() : 0;
    if ( $me && $me === (int) get_post_meta( $app_id, 'interest_id', true ) ) {
        return 'student';
    }
    return '';
}

function zaito_direct_add_message( $app_id, $role, $sender, $text, $notify = true ) {
    $msg_id = wp_insert_post( array(
        'post_type'    => 'zaito_message',
        'post_content' => $text,
        'post_status'  => 'publish',
        'post_title'   => 'Message ' . current_time( 'timestamp' ),
    ) );
    if ( ! $msg_id || is_wp_error( $msg_id ) ) {
        return 0;
    }
    update_post_meta( $msg_id, 'conversation_id', (int) $app_id );
    update_post_meta( $msg_id, 'sender_role', $role );
    update_post_meta( $msg_id, 'sender_id', (int) $sender );
    update_post_meta( $app_id, 'last_message_text', $text );
    update_post_meta( $app_id, 'last_message_at', current_time( 'mysql' ) );
    update_post_meta( $app_id, 'last_sender', $role );
    // 相手側の「未読」の印。開いたら消す。
    update_post_meta( $app_id, 'company' === $role ? 'unread_student' : 'unread_company', 1 );
    // 企業が最初に返事をした日（返信までの時間を運営が見るため）。
    if ( 'company' === $role && $notify && ! get_post_meta( $app_id, 'first_reply_at', true ) ) {
        update_post_meta( $app_id, 'first_reply_at', current_time( 'mysql' ) );
        if ( 'new' === zaito_direct_app_status( $app_id ) ) {
            update_post_meta( $app_id, 'status', 'talking' );
            update_post_meta( $app_id, 'status_at', current_time( 'mysql' ) );
        }
    }
    if ( $notify ) {
        zaito_direct_notify_message( $app_id, $role, $text );
    }
    return $msg_id;
}

function zaito_direct_messages( $app_id ) {
    return get_posts( array(
        'post_type'      => 'zaito_message',
        'posts_per_page' => 500,
        'orderby'        => 'ID',
        'order'          => 'ASC',
        'meta_query'     => array( array( 'key' => 'conversation_id', 'value' => (int) $app_id ) ),
    ) );
}

function zaito_direct_messages_payload( $app_id, $viewer ) {
    $out = array();
    foreach ( zaito_direct_messages( $app_id ) as $m ) {
        $role = (string) get_post_meta( $m->ID, 'sender_role', true );
        $out[] = array(
            'id'   => $m->ID,
            'from' => $role,
            'own'  => $role === $viewer,
            'text' => $m->post_content,
            'time' => get_the_date( 'n/j H:i', $m ),
        );
    }
    return $out;
}

/** やりとりの読み込み（/chat/ のJSが数秒ごとに呼ぶ）。 */
function zaito_handle_direct_messages() {
    $app_id = isset( $_POST['c'] ) ? (int) $_POST['c'] : 0;
    $viewer = zaito_direct_viewer_role( $app_id );
    if ( ! $viewer ) {
        wp_send_json_error( array( 'message' => 'このやりとりを見る権限がありません' ), 403 );
    }
    if ( 'company' === $viewer || 'student' === $viewer ) {
        delete_post_meta( $app_id, 'unread_' . $viewer );
    }
    wp_send_json_success( array(
        'messages' => zaito_direct_messages_payload( $app_id, $viewer ),
        'status'     => zaito_direct_app_statuses()[ zaito_direct_app_status( $app_id ) ],
        'status_key' => zaito_direct_app_status( $app_id ),
    ) );
}
add_action( 'wp_ajax_zaito_direct_messages', 'zaito_handle_direct_messages' );
add_action( 'wp_ajax_nopriv_zaito_direct_messages', 'zaito_handle_direct_messages' );

function zaito_handle_direct_send() {
    $app_id = isset( $_POST['c'] ) ? (int) $_POST['c'] : 0;
    if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'zaito_chat_' . $app_id ) ) {
        wp_send_json_error( array( 'message' => 'ページを読み込み直してから送ってください' ), 400 );
    }
    $viewer = zaito_direct_viewer_role( $app_id );
    if ( 'company' !== $viewer && 'student' !== $viewer ) {
        wp_send_json_error( array( 'message' => 'このやりとりに送る権限がありません' ), 403 );
    }
    if ( 'company' === $viewer && 'approved' !== zaito_company_status( get_current_user_id() ) ) {
        wp_send_json_error( array( 'message' => '企業アカウントが停止中のため送れません' ), 403 );
    }
    $text = isset( $_POST['text'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['text'] ) ) ) : '';
    if ( '' === $text ) {
        wp_send_json_error( array( 'message' => 'メッセージを入力してください' ), 400 );
    }
    if ( zaito_lp_rate_limited( 'direct_send', 30 ) ) {
        wp_send_json_error( array( 'message' => '送信回数が多すぎます。しばらくしてからお試しください' ), 400 );
    }
    $sender = 'company' === $viewer ? get_current_user_id() : (int) get_post_meta( $app_id, 'interest_id', true );
    zaito_direct_add_message( $app_id, $viewer, $sender, mb_substr( $text, 0, 4000 ) );
    delete_post_meta( $app_id, 'unread_' . $viewer );
    wp_send_json_success( array( 'messages' => zaito_direct_messages_payload( $app_id, $viewer ) ) );
}
add_action( 'wp_ajax_zaito_direct_send', 'zaito_handle_direct_send' );
add_action( 'wp_ajax_nopriv_zaito_direct_send', 'zaito_handle_direct_send' );

/* ---------- 応募の状態（企業が動かす） ---------- */

function zaito_handle_direct_set_status() {
    $user   = zaito_require_company();
    $app_id = isset( $_POST['application_id'] ) ? (int) $_POST['application_id'] : 0;
    check_admin_referer( 'zaito_direct_status_' . $app_id );
    $status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
    $back   = isset( $_POST['back'] ) ? esc_url_raw( wp_unslash( $_POST['back'] ) ) : home_url( '/company-applicants/' );
    if ( 0 !== strpos( $back, home_url() ) ) {
        $back = home_url( '/company-applicants/' );
    }
    // 企業が選べるのは「面接・面談」「採用（内定）」「見送り（不採用）」だけ。新着→やりとり中は自動、辞退は応募者か運営がつける。
    if ( (int) get_post_meta( $app_id, 'company_id', true ) !== $user->ID || ! in_array( $status, array( 'interview', 'offer', 'rejected' ), true ) ) {
        wp_safe_redirect( $back );
        exit;
    }
    $old = zaito_direct_app_status( $app_id );
    // 結果を伝えたあと（採用・見送り・辞退）は、状態を変えない（採用の「働き始める日」の保存だけ受け付ける）。
    if ( in_array( $old, array( 'offer', 'rejected', 'declined' ), true ) && ! ( 'offer' === $old && 'offer' === $status ) ) {
        wp_safe_redirect( $back );
        exit;
    }
    $start = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
    if ( 'offer' === $status && preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $start, $zaito_m ) && checkdate( (int) $zaito_m[2], (int) $zaito_m[3], (int) $zaito_m[1] ) ) {
        $had = (string) get_post_meta( $app_id, 'start_date', true );
        update_post_meta( $app_id, 'start_date', $start );
        if ( 'offer' === $old && $had !== $start ) {
            wp_mail( zaito_direct_ops_email(), '【zaito運営】働き始める日が入りました: ' . get_post_meta( $app_id, 'applicant_name', true ), zaito_company_name( $user->ID ) . "\n働き始める日: " . $start . "\n\n" . admin_url( 'admin.php?page=zaito-direct&tab=offers' ) );
        }
    }
    if ( $old !== $status ) {
        update_post_meta( $app_id, 'status', $status );
        update_post_meta( $app_id, 'status_at', current_time( 'mysql' ) );
        // 内定: 成果報酬の記録を作る（一度作ったら、状態を戻しても運営が見られるよう残す）。
        if ( 'offer' === $status && ! get_post_meta( $app_id, 'offer_at', true ) ) {
            update_post_meta( $app_id, 'offer_at', current_time( 'mysql' ) );
            update_post_meta( $app_id, 'fee_status', 'unbilled' );
            $default = (string) get_option( 'zaito_direct_fee_default', '' );
            if ( '' !== $default ) {
                update_post_meta( $app_id, 'fee_amount', $default );
            }
            zaito_direct_notify_ops_offer( $app_id );
        }
        zaito_direct_notify_status( $app_id, $status );
    }
    wp_safe_redirect( add_query_arg( 'saved', '1', $back ) );
    exit;
}
add_action( 'admin_post_zaito_direct_set_status', 'zaito_handle_direct_set_status' );

/* ---------- お知らせメール ---------- */

function zaito_direct_from() {
    $host = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
    return 'zaito <info@' . $host . '>';
}

/** 学生へのメール。ボタンは、そのやりとりを開くログインリンク（3日有効）。 */
function zaito_direct_mail_student( $app_id, $subject, $title, $lead, $button ) {
    $me    = (int) get_post_meta( $app_id, 'interest_id', true );
    $email = (string) get_post_meta( $me, 'email', true );
    if ( ! $email ) {
        return;
    }
    $url = add_query_arg( 'next', rawurlencode( '/chat/?c=' . (int) $app_id ), zaito_my_login_url( $me, 3 * DAY_IN_SECONDS ) );
    zaito_mail_button( $email, $subject, $title, $lead, $button, $url, 'ボタンは3日間有効です。期限が切れたら、zaitoのマイページからログインしてください。', 'このメールは、zaitoで応募した求人のやりとりについてお送りしています。', zaito_direct_from() );
}

function zaito_direct_mail_company( $app_id, $subject, $title, $lead, $button ) {
    $company = get_userdata( (int) get_post_meta( $app_id, 'company_id', true ) );
    if ( ! $company ) {
        return;
    }
    zaito_mail_button( $company->user_email, $subject, $title, $lead, $button, zaito_direct_chat_url( $app_id ), '', 'このメールは、zaitoに掲載中の求人への応募についてお送りしています。', zaito_direct_from() );
}

function zaito_direct_notify_company_new_application( $app_id ) {
    $job = get_post( (int) get_post_meta( $app_id, 'job_id', true ) );
    zaito_direct_mail_company(
        $app_id,
        '【zaito】新しい応募がありました',
        '新しい応募がありました',
        '「' . ( $job ? $job->post_title : '' ) . '」に、' . get_post_meta( $app_id, 'applicant_name', true ) . 'さんから応募がありました。応募の内容と連絡先は、下のボタンから確認できます。応募から1営業日以内に、電話かzaitoのメッセージで最初のご連絡をお願いします。',
        '応募を確認する'
    );
    wp_mail( zaito_direct_ops_email(), '【zaito運営】応募がありました（' . zaito_company_name( (int) get_post_meta( $app_id, 'company_id', true ) ) . '）', admin_url( 'admin.php?page=zaito-direct&tab=apps' ) );
}

/** 新しいメッセージ。同じやりとりで続けて送られたときにメールが重ならないよう、相手ごとに10分に1通まで。 */
function zaito_direct_notify_message( $app_id, $from, $text ) {
    $to  = 'company' === $from ? 'student' : 'company';
    $key = 'zaito_dm_' . $to . '_' . (int) $app_id;
    if ( get_transient( $key ) ) {
        return;
    }
    set_transient( $key, 1, 10 * MINUTE_IN_SECONDS );
    $preview = mb_strimwidth( preg_replace( '/\s+/u', ' ', $text ), 0, 120, '…' );
    if ( 'student' === $to ) {
        $job = get_post( (int) get_post_meta( $app_id, 'job_id', true ) );
        zaito_direct_mail_student( $app_id, '【zaito】' . zaito_company_name( (int) get_post_meta( $app_id, 'company_id', true ) ) . 'からメッセージが届きました', 'メッセージが届きました', '「' . ( $job ? $job->post_title : '' ) . '」の企業から：' . "\n" . $preview, 'メッセージを見る' );
    } else {
        zaito_direct_mail_company( $app_id, '【zaito】' . get_post_meta( $app_id, 'applicant_name', true ) . 'さんからメッセージが届きました', 'メッセージが届きました', $preview, 'メッセージを見る' );
    }
}

function zaito_direct_notify_status( $app_id, $status ) {
    $job     = get_post( (int) get_post_meta( $app_id, 'job_id', true ) );
    $company = zaito_company_name( (int) get_post_meta( $app_id, 'company_id', true ) );
    $title   = $job ? $job->post_title : '';
    if ( 'offer' === $status ) {
        zaito_direct_mail_student( $app_id, '【zaito】' . $company . 'から内定の連絡がありました', '内定の連絡がありました', '「' . $title . '」で、' . $company . 'から内定の連絡がありました。これからの流れは、zaitoのメッセージで企業と確認してください。', 'メッセージを見る' );
    } elseif ( 'rejected' === $status ) {
        zaito_direct_mail_student( $app_id, '【zaito】応募の結果のお知らせ', '応募の結果のお知らせ', '「' . $title . '」は、今回は見送りとなりました。ほかの出社なしの求人も、zaitoで探せます。', 'メッセージを見る' );
    }
}

function zaito_direct_notify_ops_offer( $app_id ) {
    $job = get_post( (int) get_post_meta( $app_id, 'job_id', true ) );
    wp_mail(
        zaito_direct_ops_email(),
        '【zaito運営】内定が出ました（成果報酬の対象）',
        zaito_company_name( (int) get_post_meta( $app_id, 'company_id', true ) ) . '「' . ( $job ? $job->post_title : '' ) . '」' . "\n"
        . '応募者: ' . get_post_meta( $app_id, 'applicant_name', true ) . "\n"
        . '働き始める日: ' . ( get_post_meta( $app_id, 'start_date', true ) ? get_post_meta( $app_id, 'start_date', true ) : '未定' ) . "\n\n"
        . admin_url( 'admin.php?page=zaito-direct&tab=offers' )
    );
}

/* ---------- マイページ（学生の応募一覧） ---------- */

/** マイページ（inc/mypage.php の zaito_my_data）に渡す、応募した求人の一覧。 */
function zaito_direct_my_apps( $interest_id ) {
    $out    = array();
    $labels = zaito_direct_app_statuses();
    foreach ( zaito_direct_applications( 'interest', $interest_id ) as $a ) {
        $job = get_post( (int) get_post_meta( $a->ID, 'job_id', true ) );
        $pending = 'pending' === zaito_video_status( $a->ID ) && 'declined' !== zaito_direct_app_status( $a->ID );
        $out[] = array(
            'title'   => $job ? $job->post_title : '（削除された求人）',
            'company' => zaito_company_name( (int) get_post_meta( $a->ID, 'company_id', true ) ),
            // 動画の回答がまだなら、それを伝えて録画の画面へ。
            'status'  => $pending ? '動画の回答がまだです' : $labels[ zaito_direct_app_status( $a->ID ) ],
            'unread'  => $pending || (bool) get_post_meta( $a->ID, 'unread_student', true ),
            'date'    => get_the_date( 'n月j日', $a ),
            'url'     => $pending ? zaito_video_interview_url( $a->ID ) : zaito_direct_chat_url( $a->ID ),
        );
    }
    return $out;
}

/* ---------- 運営の管理画面 ---------- */

require_once __DIR__ . '/video-interview.php';
require_once __DIR__ . '/tts.php';
require_once __DIR__ . '/direct-admin.php';
require_once __DIR__ . '/direct-company.php';
