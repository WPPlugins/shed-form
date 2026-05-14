<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Shedform_Session' ) ) {

	/**
	 * フォームデータのセッション管理（transient + トークン方式）
	 *
	 * PHPセッションを使わず、WordPress transient でデータを保持する。
	 * - ページキャッシュと完全に共存
	 * - セッション固定攻撃が成立しない
	 * - フォームIDごとにトークンが分離（複数タブ対応）
	 */
	class Shedform_Session {

		private const PREFIX = 'shedform_token_';
		private const TTL    = HOUR_IN_SECONDS;

		/**
		 * 新しいトークンを生成する
		 */
		public static function generate_token(): string {
			return wp_generate_password( 32, false );
		}

		/**
		 * フォームデータを transient に保存する
		 *
		 * @param string $token トークン
		 * @param array  $data  サニタイズ済みフォームデータ
		 */
		public static function set( string $token, array $data ): void {
			set_transient( self::PREFIX . $token, $data, self::TTL );
		}

		/**
		 * transient からフォームデータを取得する
		 *
		 * @param string $token トークン
		 * @return array フォームデータ（存在しない場合は空配列）
		 */
		public static function get( string $token ): array {
			if ( empty( $token ) ) return [];
			$data = get_transient( self::PREFIX . $token );
			return is_array( $data ) ? $data : [];
		}

		/**
		 * transient のフォームデータを破棄する
		 *
		 * @param string $token トークン
		 */
		public static function destroy( string $token ): void {
			if ( ! empty( $token ) ) {
				delete_transient( self::PREFIX . $token );
			}
		}
	}
}
