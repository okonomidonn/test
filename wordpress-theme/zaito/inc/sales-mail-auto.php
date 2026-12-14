<?php
/**
 * 掲載営業のメールを、サーバーが毎日少しずつ自動で送る（2026-12-12 運営者「掲載営業を自動化したい」）。
 *
 * - 送るのは、営業先リストで「送信OK」になっていて、メールアドレスが分かっている会社だけ（連絡先がメール、または会社のサイトで見つけたアドレス）。
 *   「送信OK」にするのは運営者（管理画面「求人 > 営業先リスト」のボタン）。自動で送信OKにはしない。
 * - 平日10時の Cron（cron/sales-mail.php）から zaito_lm_run() を呼ぶ。1日に送るのは ZAITO_LM_DAILY 社まで。土日は送らない。
 * - 差出人は info@zaito-work.com。控えとして info@ にも BCC で送る。返信は info@ に届き、毎朝のメール確認で拾う。
 * - 本文の「〇〇」は、管理画面で入れた運営者の名前に置き換える（リポジトリに名前を残さないため）。名前が空なら送らない。
 * - 文面は sales/営業文_2026-12_v5_成果報酬3万円.md の B'（sales/leads/make_send_files.py と同じ）。12/12 から金額は1名5万円（運営者の判断）。
 * - 送ったら、その会社を「送った」にして、メモに日付を残す。送れなかったらメモに残し、次の日にもう一度は送らない。
 * - 本番（zaito-work.com）だけで動く。試験環境では送らない。
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'ZAITO_LM_DAILY', 20 );
/**
 * 件名。相手の求人名を入れて、自分の会社あての連絡だとすぐ分かるようにする（12/12 運営者「求人名を入れる件名で」）。
 * 例：「完全在宅のカスタマーサポート」の募集について（大学生の在宅求人サイト zaito）
 */
function zaito_lm_subject( $id ) {
    // 【〇〇】や「｜本社勤務」のような付け足しを外して、職種の名前だけにする
    $title = preg_replace( '/【[^】]*】|\[[^\]]*\]/u', '', (string) zaito_lead_get( $id, 'job_title' ) );
    $title = preg_split( '/[｜|]/u', $title )[0];
    $title = preg_replace( '/^[\s\/／・]+|[\s\/／・]+$/u', '', preg_replace( '/[\s　]+/u', ' ', $title ) );
    if ( mb_strlen( $title ) > 30 ) {
        $title = mb_substr( $title, 0, 30 ) . '…';
    }
    $tpl = zaito_lm_template( 'subject' );
    if ( '' === $title ) {
        // 求人名が分からないときは「在宅の募集について」の形にする
        $tpl = str_replace( array( '「{求人名（短く）}」', '{求人名（短く）}' ), '在宅', $tpl );
    }
    return zaito_lm_fill( $tpl, $id, '', $title );
}

/**
 * 営業メールの文面のひな形（営業ダッシュボードの「文面」で編集できる。2026-12-14 運営者「文面を編集できるように」）。
 * 使える差し込み：{会社名} {求人名} {求人名（短く）} {名前} {紹介中の一文} {掲載のしかた}
 */
function zaito_lm_default_template( $part ) {
    if ( 'subject' === $part ) {
        return '「{求人名（短く）}」の募集について（大学生の在宅求人サイト zaito）';
    }
    return "{会社名}\n採用ご担当者様\n\n"
        . "突然のご連絡にて失礼いたします。\n"
        . "大学生向けの在宅求人サイト「zaito」を運営しております、{名前}と申します。\n\n"
        . "御社の「{求人名}」の募集を拝見し、ご連絡を差し上げました。\n"
        . "{紹介中の一文}"
        . "zaitoは、研修も含めて完全在宅で働ける求人に絞った、大学生向けの求人サイトです。在宅で長く続けられる仕事を探している大学生に、全国からご利用いただいております。\n\n"
        . "zaitoの特長は、応募と同時に「録画面接」を行える点です。学生は応募したその場で、御社が設定した質問に動画で回答します。御社には、応募の内容と回答の動画がそろった状態で届きますので、書類だけでは分からない話し方や人柄を、すぐにご確認いただけます。\n"
        . "録画面接は最初の選考として行うもので、その後の面接は、これまでどおり御社の進め方で行っていただけます。回答をご覧になって、お話ししてみたいと思った方とだけ面接を設定できますので、日程調整の手間が減り、採用までをスピーディーに進めていただけます。\n\n"
        . "つきましては、この募集を{掲載のしかた}掲載していただけないでしょうか。\n"
        . "求人の原稿は、御社の募集ページをもとに弊社で作成いたしますので、御社には内容をご確認いただくだけで結構です。\n\n"
        . "掲載は無料で、費用は、採用された方が実際に勤務を開始された時点で、1名あたり5万円のみ頂戴しております。万一、勤務開始から2週間以内に、採用された方がご自身の都合で退職された場合は、全額を返金いたします。なお、現在は先着10社様に限り、最初に採用された1名分の費用はいただいておりません。\n\n"
        . "ご興味をお持ちいただけましたら、本メールにご返信いただけますと幸いです。原稿の案をお送りいたします。\n"
        . "ご多忙のところ恐縮ですが、ご検討のほど、何卒よろしくお願い申し上げます。\n\n"
        . "zaito 運営　{名前}\ninfo@zaito-work.com\nhttps://zaito-work.com/\n"
        . "\n本メールは、御社ウェブサイトに掲載のアドレス宛にお送りしております。今後のご案内が不要の場合は、お手数ですがその旨をご返信ください。\n";
}

/** いま使うひな形（編集されていればそれ、なければ最初の文面）。 */
function zaito_lm_template( $part ) {
    $saved = (string) get_option( 'subject' === $part ? 'zaito_lm_tpl_subject' : 'zaito_lm_tpl_body', '' );
    return '' !== trim( $saved ) ? $saved : zaito_lm_default_template( $part );
}

/** ひな形に、その会社の会社名・求人名などを差し込む。 */
function zaito_lm_fill( $tpl, $id, $name, $short = null ) {
    $title = trim( (string) zaito_lead_get( $id, 'job_title' ) );
    if ( '' === $title ) {
        $title = '在宅の求人';
    }
    if ( mb_strlen( $title ) > 60 ) {
        $title = mb_substr( $title, 0, 60 ) . '…';
    }
    $listed = false !== strpos( (string) zaito_lead_get( $id, 'note' ), '掲載中' );
    return strtr( $tpl, array(
        '{会社名}'         => get_the_title( $id ),
        '{求人名}'         => $title,
        '{求人名（短く）}' => null === $short ? $title : $short,
        '{名前}'           => $name,
        '{紹介中の一文}'   => $listed ? "現在、御社の募集をzaitoで紹介しております（応募は御社の募集ページへご案内しております）。\n" : '',
        '{掲載のしかた}'   => $listed ? 'zaitoで直接' : 'zaitoに',
    ) );
}

/**
 * その会社に送るメールアドレス。会社のサイトで見つけたアドレス（_zl_mail。inc/lead-collect.php）か、
 * 連絡先そのものがメールアドレスならそれ。なければ空。
 */
function zaito_lm_address( $id ) {
    $mail = trim( (string) get_post_meta( $id, '_zl_mail', true ) );
    if ( '' !== $mail && zaito_lm_is_mail( $mail ) ) {
        return strtolower( $mail );
    }
    $contact = trim( (string) zaito_lead_get( $id, 'contact' ) );
    return zaito_lm_is_mail( $contact ) ? strtolower( $contact ) : '';
}

/** 連絡先がメールアドレスか（フォームのURLではないか）。 */
function zaito_lm_is_mail( $contact ) {
    $contact = trim( (string) $contact );
    return false !== strpos( $contact, '@' ) && false === strpos( $contact, '/' ) && is_email( $contact );
}

/** メールで送る会社の本文（ひな形に差し込んだもの）。 */
function zaito_lm_body( $id, $name ) {
    return zaito_lm_fill( zaito_lm_template( 'body' ), $id, $name );
}

/** 送信OKで、連絡先がメールで、まだ自動で送っていない会社の ID（古い順）。 */
function zaito_lm_queue( $limit = -1 ) {
    $ids = get_posts( array(
        'post_type'        => 'zaito_lead',
        'post_status'      => 'any',
        'posts_per_page'   => -1,
        'fields'           => 'ids',
        'orderby'          => 'date',
        'order'            => 'ASC',
        'suppress_filters' => true,
        'meta_query'       => array( array( 'key' => '_zl_status', 'value' => 'approved' ) ),
    ) );
    $out = array();
    foreach ( $ids as $id ) {
        if ( get_post_meta( $id, '_zl_mail_tried', true ) || '' === zaito_lm_address( $id ) ) {
            continue;
        }
        $out[] = (int) $id;
        if ( $limit > 0 && count( $out ) >= $limit ) {
            break;
        }
    }
    return $out;
}

/** 候補のうち、メールアドレスが分かる会社の ID。 */
function zaito_lm_candidates() {
    $ids = get_posts( array(
        'post_type'        => 'zaito_lead',
        'post_status'      => 'any',
        'posts_per_page'   => -1,
        'fields'           => 'ids',
        'suppress_filters' => true,
        'meta_query'       => array( array( 'key' => '_zl_status', 'value' => 'candidate' ) ),
    ) );
    return array_values( array_filter( array_map( 'intval', $ids ), function ( $id ) {
        return '' !== zaito_lm_address( $id );
    } ) );
}

/**
 * 1社にメールを送る（自動送信と、営業ダッシュボードの「送る」の両方から使う）。送れたら「送った」にして、送った記録を残す。
 * 同じ会社に二度送らないよう、送る前に印を付ける（途中で止まっても、もう一度は送らない）。
 */
function zaito_lm_send_one( $id, $name, $channel ) {
    $to = zaito_lm_address( $id );
    if ( '' === $to || '' === trim( (string) $name ) ) {
        return false;
    }
    $today = current_time( 'Y-m-d' );
    update_post_meta( $id, '_zl_mail_tried', $today );
    $headers = array(
        // 名前の欄で何の会社か分かるように（12/12 運営者が共有した X の投稿「営業メールは名前欄で読まれている」）
        'From: zaito 大学生の在宅求人サイト <info@zaito-work.com>',
        'Reply-To: info@zaito-work.com',
        'Bcc: info@zaito-work.com',
        'Content-Type: text/plain; charset=UTF-8',
    );
    $subj = zaito_lm_subject( $id );
    $body = zaito_lm_body( $id, $name );
    $note = (string) zaito_lead_get( $id, 'note' );
    if ( ! wp_mail( $to, $subj, $body, $headers ) ) {
        update_post_meta( $id, '_zl_note', trim( $note . "\n" . $today . ' メールの送信に失敗（送信OKのまま。手で確かめる）' ) );
        return false;
    }
    zaito_lead_set_status( $id, 'sent' );
    update_post_meta( $id, '_zl_note', trim( $note . "\n" . $today . ' ' . $channel . 'で送信' ) );
    if ( function_exists( 'zaito_sales_log_add' ) ) { // 営業ダッシュボードの「送った記録」
        zaito_sales_log_add( array( 'company' => get_the_title( $id ), 'to' => $to, 'subject' => $subj, 'body' => $body, 'channel' => $channel, 'lead_id' => $id ) );
    }
    return true;
}

/** 毎日の Cron から呼ぶ。送った数などを1行で返す。 */
function zaito_lm_run() {
    $msg = function ( $m ) {
        update_option( 'zaito_lm_last', array( 'at' => wp_date( 'Y-m-d H:i' ), 'msg' => $m ), false );
        return 'sales mail: ' . $m;
    };
    if ( 'zaito-work.com' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ( defined( 'ZAITO_STAGING' ) && ZAITO_STAGING ) ) {
        return 'sales mail: 本番ではないので送らない';
    }
    if ( (int) wp_date( 'N' ) >= 6 ) {
        return $msg( '土日なので送らなかった' );
    }
    if ( get_option( 'zaito_lm_paused' ) ) {
        return $msg( '止めているので送らなかった' );
    }
    $name = trim( (string) get_option( 'zaito_lm_sender', '' ) );
    if ( '' === $name ) {
        return $msg( '差出人の名前が空なので送らなかった' );
    }
    $queue = zaito_lm_queue( ZAITO_LM_DAILY );
    if ( ! $queue ) {
        return $msg( '送信OKでメールの会社がないので、送らなかった' );
    }
    $sent  = 0;
    $fail  = 0;
    foreach ( $queue as $id ) {
        if ( zaito_lm_send_one( $id, $name, 'メール（自動）' ) ) {
            $sent++;
        } else {
            $fail++;
        }
        sleep( 3 );
    }
    $left = count( zaito_lm_queue() );
    return $msg( "送った {$sent}社・送れなかった {$fail}社・残り {$left}社" );
}

/** 管理画面のボタン。戻り値はお知らせの文（何もしなければ空）。 */
function zaito_lm_handle_post() {
    if ( ! current_user_can( 'manage_options' ) || empty( $_POST['zl_lm_action'] ) ) {
        return '';
    }
    check_admin_referer( 'zaito_lm' );
    $action = sanitize_key( wp_unslash( $_POST['zl_lm_action'] ) );
    if ( 'save' === $action ) {
        $name = isset( $_POST['zl_lm_sender'] ) ? sanitize_text_field( wp_unslash( $_POST['zl_lm_sender'] ) ) : '';
        update_option( 'zaito_lm_sender', mb_substr( $name, 0, 30 ), false );
        update_option( 'zaito_lm_paused', empty( $_POST['zl_lm_paused'] ) ? 0 : 1, false );
        return 'メールの自動送信の設定を保存しました。';
    }
    if ( 'approve' === $action ) {
        $n = 0;
        foreach ( zaito_lm_candidates() as $id ) {
            zaito_lead_set_status( $id, 'approved' );
            $n++;
        }
        return "候補のうち、アドレスが分かる {$n}社を「送信OK」にしました。平日の10時に " . ZAITO_LM_DAILY . '社ずつ自動で送ります。';
    }
    return '';
}

/** 営業先リストの画面の上に出す「メールの自動送信」の欄。 */
function zaito_lm_render_box() {
    $name   = (string) get_option( 'zaito_lm_sender', '' );
    $paused = (bool) get_option( 'zaito_lm_paused' );
    $queue  = count( zaito_lm_queue() );
    $cands  = count( zaito_lm_candidates() );
    $last   = get_option( 'zaito_lm_last' );
    ?>
    <div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:12px 16px;margin:16px 0;max-width:900px">
      <h2 style="margin:0 0 6px">メールの自動送信</h2>
      <p style="margin:0 0 8px">「送信OK」で、メールアドレスが分かっている会社（連絡先がフォームでも、サイトにアドレスが載っていれば対象）に、平日の10時に <?php echo (int) ZAITO_LM_DAILY; ?>社ずつ info@zaito-work.com から掲載のお願いを送ります。送った会社は自動で「送った」になります。アドレスが分からないフォームだけの会社には送りません（週に1回、Chrome でまとめて送ります）。</p>
      <p style="margin:0 0 8px"><b>送る予定：<?php echo (int) $queue; ?>社</b>（送信OK・アドレスあり）　／　候補のうちアドレスが分かる会社：<?php echo (int) $cands; ?>社　／
        <?php echo is_array( $last ) ? esc_html( '前回：' . $last['at'] . '（' . $last['msg'] . '）' ) : 'まだ一度も動いていません。'; ?>
        <?php echo $paused ? '<b style="color:#b32d2e">　いまは止めています。</b>' : ''; ?></p>
      <form method="post" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:0 0 8px">
        <?php wp_nonce_field( 'zaito_lm' ); ?>
        <input type="hidden" name="zl_lm_action" value="save">
        <label>本文の差出人の名前 <input type="text" name="zl_lm_sender" value="<?php echo esc_attr( $name ); ?>" placeholder="例：山田 太郎" style="width:160px"></label>
        <label><input type="checkbox" name="zl_lm_paused" value="1" <?php checked( $paused ); ?>> 自動送信を止める</label>
        <button class="button">保存</button>
      </form>
      <?php if ( $cands ) : ?>
      <form method="post" onsubmit="return confirm('候補のうち、アドレスが分かる <?php echo (int) $cands; ?>社を「送信OK」にします。次の平日の10時から、 <?php echo (int) ZAITO_LM_DAILY; ?>社ずつ自動で送ります。よろしいですか？');" style="margin:0">
        <?php wp_nonce_field( 'zaito_lm' ); ?>
        <input type="hidden" name="zl_lm_action" value="approve">
        <button class="button button-primary">候補のうちアドレスが分かる<?php echo (int) $cands; ?>社を「送信OK」にする</button>
        <span class="description">1社ずつ選びたいときは、下の一覧でチェックを入れて「送信OK」にしてください。</span>
      </form>
      <?php endif; ?>
      <?php if ( '' === trim( $name ) ) : ?>
        <p style="color:#b32d2e;margin:8px 0 0">差出人の名前が空のあいだは、送りません。</p>
      <?php endif; ?>
    </div>
    <?php
}
