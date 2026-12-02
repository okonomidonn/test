<?php
// .github/workflows/prod-slj-launch.yml から本番で動かす（このファイルはそのままでは動かさない）。
$mode    = '__MODE__';
$to      = '__TO__';
$subject = '__SUBJECT__';
$body    = '__BODY__';
$job_id  = 523;
$ng      = array();
$say     = function ( $ok, $label, $detail = '' ) use ( &$ng ) {
	echo ( $ok ? 'OK  ' : 'NG  ' ) . $label . ( '' !== $detail ? '：' . $detail : '' ) . "\n";
	if ( ! $ok ) {
		$ng[] = $label;
	}
};
$say( 'zaito-work.com' === wp_parse_url( home_url(), PHP_URL_HOST ) && ! ( defined( 'ZAITO_STAGING' ) && ZAITO_STAGING ), '本番のサイト' );
$u = get_user_by( 'email', $to );
$say( (bool) $u, '企業アカウントがある', $u ? (string) $u->ID : '' );
if ( $u ) {
	$say( in_array( 'zaito_company', (array) $u->roles, true ), '企業の権限' );
	$say( 'approved' === zaito_company_status( $u->ID ), '企業は承認済み' );
	$say( '1' === (string) get_user_meta( $u->ID, 'zaito_email_verified', true ), 'メールアドレスは確認済みの扱い' );
	$say( 'Sales Link Japan' === zaito_company_name( $u->ID ), '会社名', zaito_company_name( $u->ID ) );
}
$p = get_post( $job_id );
$say( $p && 'job_listing' === $p->post_type, '求人がある', $p ? $p->post_title : '' );
if ( $p && $u ) {
	$say( (int) get_post_meta( $job_id, '_company_user_id', true ) === (int) $u->ID, '求人の企業が合っている' );
	$say( '1' === (string) get_post_meta( $job_id, '_zaito_direct', true ), '直接掲載の求人' );
	$say( in_array( $p->post_status, array( 'draft', 'publish' ), true ), '求人の状態', $p->post_status . ' / 審査 ' . get_post_meta( $job_id, '_zaito_review', true ) );
	$say( '1' === (string) get_post_meta( $job_id, '_job_confirm_remote', true ) && '1' === (string) get_post_meta( $job_id, '_job_confirm_fee', true ), '出社なし・成果報酬の確認' );
	$say( '時給' === get_post_meta( $job_id, '_job_salary_type', true ) && 1450 === (int) get_post_meta( $job_id, '_job_salary', true ), '報酬', zaito_direct_pay_text( $job_id ) );
	$say( zaito_video_enabled(), '録画面接がオン' );
	$qs = zaito_video_job_questions( $job_id );
	$ss = zaito_video_job_seconds( $job_id );
	$say( 5 === count( $qs ), '録画面接の質問', count( $qs ) . '問・' . implode( '/', $ss ) . '秒・約' . zaito_video_total_minutes( $job_id ) . '分' );
	foreach ( $qs as $i => $q ) {
		$url = zaito_tts_url( zaito_video_spoken( $q ) );
		$say( false !== strpos( $url, '/assets/voice/' ), '質問' . ( $i + 1 ) . 'の音声は録音', zaito_video_spoken( $q ) );
	}
	$say( false !== strpos( zaito_tts_url( zaito_tts_practice()['speak'] ), '/assets/voice/' ), '練習の質問の音声は録音', zaito_tts_practice()['speak'] );
	$auto = (string) get_post_meta( $job_id, '_job_auto_reply_message', true );
	$say( false !== mb_strpos( $auto, '3営業日以内' ) && false !== mb_strpos( $body, mb_substr( $auto, 0, 30 ) ), '自動メッセージがメールの文と同じ', mb_substr( $auto, 0, 30 ) . '…' );
	$priv = (string) @file_get_contents( get_template_directory() . '/template-parts/legal-privacy.php' );
	$say( false !== mb_strpos( $priv, '応募の日から30日' ), 'プライバシーポリシーは30日の版' );
}
$say( false !== strpos( $body, 'https://zaito-work.com/remote/d523/' ) && false !== strpos( $body, '{{PASSWORD}}' ), 'メールの文（求人のURLとパスワードの場所）' );
if ( $ng ) {
	echo '確認：NG（' . implode( '、', $ng ) . "）\n";
	return;
}
echo "確認：すべてOK\n";
if ( 'send' !== $mode ) {
	echo "MODE=check なので、何も変えていない（公開・パスワード・メールはまだ）。\n";
	return;
}
// 公開して、トップに30日固定する。
wp_update_post( array( 'ID' => $job_id, 'post_status' => 'publish' ) );
update_post_meta( $job_id, '_zaito_review', 'approved' );
update_post_meta( $job_id, '_zaito_approved_at', current_time( 'mysql' ) );
update_post_meta( $job_id, '_zaito_top_until', gmdate( 'Y-m-d', current_time( 'timestamp' ) + 30 * DAY_IN_SECONDS ) );
echo '公開した：' . get_post_status( $job_id ) . '・トップに固定 ' . get_post_meta( $job_id, '_zaito_top_until', true ) . "まで\n";
// 初回用のパスワード（ログには出さない）。
$pw = wp_generate_password( 14, false );
wp_set_password( $pw, $u->ID );
echo "初回用のパスワードを設定した\n";
$ok = wp_mail( $to, $subject, str_replace( '{{PASSWORD}}', $pw, $body ), array(
	'From: zaito <info@zaito-work.com>',
	'Reply-To: info@zaito-work.com',
	'Bcc: info@zaito-work.com',
	'Content-Type: text/plain; charset=UTF-8',
) );
echo ( $ok ? '送信した：' : '送れなかった：' ) . $to . "\n";
