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
		 * @param int    $ttl   保持時間（秒）。0 のときは既定（フィルター shedform_session_ttl）
		 * @return bool 保存できたか
		 */
		public static function set( string $token, array $data, int $ttl = 0 ): bool {
			if ( $ttl <= 0 ) {
				// 確認画面の途中データの保持時間（秒）。既定は 1 時間。フィルターで、60 秒〜1 日の範囲で変えられる。
				$ttl = (int) apply_filters( 'shedform_session_ttl', self::TTL );
			}
			$ttl = max( 60, min( DAY_IN_SECONDS, $ttl ) );
			// 保存する形の差し替え（暗号化など）。戻り値が配列か文字列のときだけ、使う。
			$stored = apply_filters( 'shedform_session_data_store', $data, $token );
			if ( ! is_array( $stored ) && ! is_string( $stored ) ) {
				$stored = $data;
			}
			return (bool) set_transient( self::PREFIX . $token, $stored, $ttl );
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
			// 読み出した形の差し替え（復号など）。
			$data = apply_filters( 'shedform_session_data_read', $data, $token );
			return is_array( $data ) ? $data : [];
		}

		/**
		 * フォームデータを取り出して、同時に無効にする（1 回だけ使える）。
		 *
		 * 同じトークンで同時に呼ばれても、消せた 1 つだけがデータを受け取る（delete_transient の戻り）。
		 *
		 * @param string $token トークン
		 * @return array フォームデータ（無い・ほかが先に使った場合は空配列）
		 */
		public static function consume( string $token ): array {
			$data = self::get( $token );
			if ( empty( $data ) ) {
				return [];
			}
			if ( ! delete_transient( self::PREFIX . $token ) ) {
				return [];
			}
			return $data;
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
