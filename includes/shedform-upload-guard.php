<?php
/**
 * 添付ファイルの受け入れの制限（受け付けない拡張子・ファイル名の判定・ZIP の中身の検査）
 *
 * @package Shed_Form
 */

defined( 'ABSPATH' ) || exit;

/**
 * 実行形式・スクリプトの拡張子（ZIP の中のファイルとしても受け付けない）
 *
 * @return string[]
 */
function shedform_blocked_zip_entry_extensions(): array {
	return array(
		'php', 'php2', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'php9', 'phps', 'pht', 'phtml', 'phar', 'pgif', 'shtml', 'cgi', 'pl', 'py', 'rb', 'sh', 'bash',
		'asp', 'aspx', 'asa', 'ashx', 'asmx', 'jsp', 'jspx', 'war', 'class', 'htaccess', 'htpasswd',
		'exe', 'msi', 'dll', 'com', 'scr', 'pif', 'bat', 'cmd', 'vbs', 'vbe', 'js', 'jse', 'wsf', 'wsh', 'ps1', 'psm1', 'ps1xml', 'psc1', 'psd1',
		'msh', 'msh1', 'msh2', 'mshxml', 'jar', 'lnk', 'url', 'scf', 'desktop', 'hta', 'cpl', 'reg', 'apk',
	);
}

/**
 * 管理者の設定にかかわらず、受け付けないファイルの拡張子（実行形式・スクリプト・マクロ付き文書・ブラウザで実行される形式）
 *
 * フィルター shedform_blocked_upload_extensions で、拡張子を追加できる（既定の一覧から減らすことはできない）。
 *
 * @return string[] 小文字の拡張子（ドットなし）
 */
function shedform_blocked_upload_extensions(): array {
	$core = array_merge(
		shedform_blocked_zip_entry_extensions(),
		array(
			'dmg', 'iso',
			'html', 'htm', 'xhtml', 'svg', 'swf',
			'docm', 'dotm', 'xlsm', 'xltm', 'xlam', 'xlsb', 'pptm', 'potm', 'ppam', 'sldm', 'dot', 'xlt',
		)
	);
	$extra = apply_filters( 'shedform_blocked_upload_extensions', array() );
	if ( is_array( $extra ) ) {
		foreach ( $extra as $e ) {
			$e = strtolower( ltrim( trim( (string) $e ), '.' ) );
			if ( '' !== $e && preg_match( '/^[a-z0-9]{1,10}$/', $e ) ) {
				$core[] = $e;
			}
		}
	}
	return array_values( array_unique( $core ) );
}

/**
 * ZIP の中に入っていても受け付けない、アーカイブ形式（入れ子の圧縮ファイル。中身を検査できないため）
 *
 * @return string[]
 */
function shedform_nested_archive_extensions(): array {
	return array( 'zip', 'rar', '7z', 'tar', 'gz', 'tgz', 'bz2', 'xz', 'cab', 'z', 'lzh', 'arj' );
}

/**
 * 許可する拡張子の一覧（カンマ区切り）から、受け付けない拡張子を取り除く
 */
function shedform_filter_allowed_upload_extensions( string $csv ): string {
	$blocked = shedform_blocked_upload_extensions();
	$out     = array();
	foreach ( explode( ',', $csv ) as $e ) {
		$e = trim( $e );
		if ( '' === $e || in_array( strtolower( ltrim( $e, '.' ) ), $blocked, true ) ) {
			continue;
		}
		$out[] = $e;
	}
	return implode( ',', $out );
}

/**
 * ファイル名が危険かを判定する（最後の拡張子が受け付けない形式、または名前の途中に実行形式・スクリプトの拡張子がある）
 */
function shedform_upload_name_is_dangerous( string $name ): bool {
	$parts = explode( '.', strtolower( $name ) );
	array_shift( $parts );
	if ( empty( $parts ) ) {
		return false;
	}
	$last = array_pop( $parts );
	if ( in_array( $last, shedform_blocked_upload_extensions(), true ) ) {
		return true;
	}
	$middle_blocked = array( 'bat', 'cmd', 'vbs', 'vbe', 'wsf', 'wsh', 'ps1', 'jar', 'lnk', 'hta', 'scr', 'pif', 'msi', 'dll' );
	foreach ( $parts as $seg ) {
		if ( in_array( $seg, $middle_blocked, true ) ) {
			return true;
		}
	}
	return false;
}

/**
 * 受け取ったファイル名を、受け付けないか判定する（元の名前と、sanitize_file_name 後の名前の、両方を調べる）。
 *
 * sanitize_file_name() は、名前の途中の拡張子（invoice.bat.pdf の bat）に「_」を足して、名前を書き換える（invoice.bat_.pdf）。
 * 書き換えたあとの名前だけを調べると、途中の実行形式・スクリプトを見逃すので、元の名前も調べる。
 *
 * @param string $raw_name  利用者が送ってきた名前（ディレクトリ部分を除いたもの）
 * @param string $safe_name sanitize_file_name() 後の名前
 */
function shedform_upload_name_rejected( string $raw_name, string $safe_name ): bool {
	foreach ( array( $raw_name, $safe_name ) as $n ) {
		if ( shedform_upload_name_is_dangerous( $n ) ) {
			return true;
		}
		// 二重拡張子でスクリプトが隠蔽されていないか（例: shell.php.jpg）
		if ( preg_match( '/\.(php\d?|phtml|phar|shtml|cgi|pl|py|rb|exe|sh)\b/i', $n ) ) {
			return true;
		}
	}
	return false;
}

/**
 * ZIP の中身を検査する。問題があれば理由（文字列）、なければ null を返す。
 *
 * 見るもの: ZipArchive が使えない（検査できないので拒否）・開けない・ファイル数・展開後の合計サイズ・圧縮率（ZIP 爆弾）・
 * 個々のエントリのサイズと圧縮率・パスの不正（..・絶対パス）・シンボリックリンクなどの特殊なエントリ・
 * 実行形式／スクリプトの有無・入れ子のアーカイブ・パスワード付き（$allow_encrypted が false のとき）。
 *
 * @param string    $path          ZIP のパス
 * @param bool|null $zip_available テスト用。null なら、ZipArchive の有無を調べる
	 * @param bool      $allow_encrypted パスワード付き（暗号化されたエントリ）を受け付けるか。既定は受け付ける
 * @return string|null 拒否の理由。問題なしは null
 */
function shedform_inspect_zip( string $path, ?bool $zip_available = null, bool $allow_encrypted = true ): ?string {
	if ( null === $zip_available ) {
		$zip_available = class_exists( 'ZipArchive' );
	}
	if ( ! $zip_available ) {
		return 'ziparchive_unavailable';
	}
	$zip = new ZipArchive();
	if ( true !== $zip->open( $path ) ) {
		return 'unreadable';
	}
	$max_entries = 2000;
	$max_total   = 500 * 1024 * 1024;
	$max_entry   = 50 * 1024 * 1024;
	$count       = (int) $zip->numFiles;
	if ( $count > $max_entries ) {
		$zip->close();
		return 'too_many_entries';
	}
	$blocked = shedform_blocked_zip_entry_extensions();
	$nested  = shedform_nested_archive_extensions();
	$total   = 0;
	$comp    = 0;
	for ( $i = 0; $i < $count; $i++ ) {
		$st = $zip->statIndex( $i );
		if ( ! is_array( $st ) ) {
			$zip->close();
			return 'unreadable';
		}
		if ( ! $allow_encrypted && ! empty( $st['encryption_method'] ) ) {
			$zip->close();
			return 'encrypted_entry';
		}
		$name = str_replace( '\\', '/', (string) $st['name'] );
		if ( false !== strpos( $name, "\0" ) || '/' === substr( $name, 0, 1 ) || preg_match( '#(^|/)\.\.(/|$)#', $name ) || preg_match( '#^[A-Za-z]:#', $name ) ) {
			$zip->close();
			return 'bad_path';
		}

		// シンボリックリンク・デバイスなどの特殊なエントリ（Unix の属性）
		$opsys = null;
		$attr  = null;
		if ( $zip->getExternalAttributesIndex( $i, $opsys, $attr ) && ZipArchive::OPSYS_UNIX === $opsys ) {
			$mode = ( $attr >> 16 ) & 0170000;
			if ( 0 !== $mode && 0100000 !== $mode && 0040000 !== $mode ) {
				$zip->close();
				return 'special_entry';
			}
		}

		if ( '/' !== substr( $name, -1 ) ) {
			$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
			if ( in_array( $ext, $blocked, true ) ) {
				$zip->close();
				return 'executable_entry';
			}
			if ( in_array( $ext, $nested, true ) ) {
				$zip->close();
				return 'nested_archive';
			}
		}

		$entry_size = (int) $st['size'];
		$entry_comp = (int) $st['comp_size'];
		if ( $entry_size > $max_entry ) {
			$zip->close();
			return 'entry_too_large';
		}
		if ( $entry_size > 10 * 1024 * 1024 && ( 0 === $entry_comp || ( $entry_size / $entry_comp ) > 200 ) ) {
			$zip->close();
			return 'entry_suspicious_ratio';
		}
		$total += $entry_size;
		$comp  += $entry_comp;
		if ( $total > $max_total ) {
			$zip->close();
			return 'too_large_uncompressed';
		}
	}
	$zip->close();
	if ( $total > 50 * 1024 * 1024 && $comp > 0 && ( $total / $comp ) > 200 ) {
		return 'suspicious_ratio';
	}
	return null;
}
