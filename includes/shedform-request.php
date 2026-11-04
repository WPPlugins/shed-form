<?php
/**
 * 送信（POST）のとき、入力欄の名前が、WordPress の公開クエリ変数と同じでも、ページが見つからなくならないようにする
 *
 * WordPress は、POST の値も、公開クエリ変数（name・s・p・page など。カスタム投稿タイプ・タクソノミー・他のプラグインやテーマが
 * 足したものも含む）として、ページの検索に使う。入力欄の名前が同じだと、投稿が見つからず、404 になる。
 *
 * Shed Form の送信のときだけ、WordPress がクエリ変数を読む直前に、該当する $_POST の値を一時的に隠し、読んだ直後に戻す。
 * 名前の一覧には頼らず、一律に処理する。入力欄の名前・保存するキーは、変えない（戻した後は、$_POST の値をそのまま使える）。
 * URL（GET）にある変数は、対象外（従来どおり）。
 *
 * @package Shed_Form
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shed Form の送信（確認・完了・戻る）か。
 *
 * @param array $post $_POST
 */
function shedform_is_form_submission( array $post ): bool {
	return ! empty( $post['shedform_step'] ) && ! empty( $post['shedform_form_id'] );
}

/**
 * 公開クエリ変数のうち、POST にあり、URL（GET）にはないものの名前。
 *
 * @param array $public_vars 公開クエリ変数の名前の一覧
 * @param array $post        $_POST
 * @param array $get         $_GET
 * @return string[]
 */
function shedform_post_query_var_names( array $public_vars, array $post, array $get ): array {
	$names = array();
	foreach ( $public_vars as $var ) {
		if ( is_string( $var ) && '' !== $var && array_key_exists( $var, $post ) && ! array_key_exists( $var, $get ) ) {
			$names[] = $var;
		}
	}
	return $names;
}

/**
 * 隠した $_POST の値の置き場（リクエストの間だけ）。
 *
 * @param array|null $set 保存する値。null のときは、取り出して空にする
 * @return array
 */
function shedform_post_stash( ?array $set = null ): array {
	static $stash = array();
	if ( null !== $set ) {
		$stash = $set;
		return $stash;
	}
	$taken = $stash;
	$stash = array();
	return $taken;
}

/**
 * `query_vars` フィルター: WordPress が、公開クエリ変数を $_POST から読む直前に、該当する値を隠す。
 *
 * 書き換えルールから来た値（pagename・page など）は、公開クエリ変数の一覧に残すので、そのまま使われる。
 *
 * @param mixed $public_vars 公開クエリ変数の名前の一覧
 * @return mixed 一覧は、そのまま返す
 */
function shedform_hide_post_query_vars( $public_vars ) {
	$post = is_array( $_POST ) ? $_POST : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only checks whether the request is a form submission; values are never used here
	if ( ! is_array( $public_vars ) || ! shedform_is_form_submission( $post ) ) {
		return $public_vars;
	}

	/**
	 * 緊急用の無効化スイッチ: false を返すと、この処理を行わない（従来どおりの動き）。
	 *
	 * 例: add_filter( 'shedform_hide_post_query_vars_enabled', '__return_false' );
	 *
	 * @param bool $enabled 既定は true
	 */
	if ( ! apply_filters( 'shedform_hide_post_query_vars_enabled', true ) ) {
		return $public_vars;
	}
	$get = is_array( $_GET ) ? $_GET : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only checks which variables came from the URL; values are never used here

	$stash = array();
	foreach ( shedform_post_query_var_names( $public_vars, $post, $get ) as $name ) {
		$stash[ $name ] = $post[ $name ]; // 値は変えず、そのまま置き場に移す（読み取りの後に、元に戻す）
		unset( $_POST[ $name ] );
	}
	shedform_post_stash( $stash );

	return $public_vars;
}

/**
 * `request` フィルター: WordPress がクエリ変数を読み終えたら、隠した $_POST の値を、そのまま戻す。
 *
 * @param mixed $query_vars クエリ変数
 * @return mixed そのまま返す
 */
function shedform_restore_post_query_vars( $query_vars ) {
	foreach ( shedform_post_stash() as $name => $value ) {
		$_POST[ $name ] = $value;
	}
	return $query_vars;
}
