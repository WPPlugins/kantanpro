<?php
/**
 * KantanPro エディション（無料版の機能制限・EX 移行案内）
 *
 * @package KantanPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * エディション別の制限を管理するクラス
 */
class KTPWP_Edition {

	/**
	 * 無効な機能キー（この配布版では常に空）
	 *
	 * @return string[]
	 */
	public static function get_free_disabled_features() {
		// WordPress.org 配布版にはロックされた機能は無い（ガイドライン5）。
		// 「隠しているが実装はある」機能を配列に残すこと自体がトライアルウェアの形になる。
		// 2026-09-18 のレビュー指摘を受けて、無効機能のキーが読み手ごと残る状態をやめた。
		// 同梱していない機能はコードを物理削除し、それを読む側も
		// ビルド時に取り除いている。よってここは常に空で正しい。
		return array();
	}

	/**
	 * エディション定義（無料版 KantanPro WP 用）
	 *
	 * @return array<string, array{slug: string, plugin_name: string, staff_limit: int, label: string}>
	 */
	public static function get_definitions() {
		return array(
			'free' => array(
				'slug'        => 'free',
				'plugin_name' => 'KantanPro(WP)',
				'staff_limit' => 0, // 0 = 無制限。
				'label'       => __( '無料版', 'kantanpro' ),
			),
		);
	}

	/**
	 * 有効なエディション slug 一覧
	 *
	 * @return string[]
	 */
	public static function get_valid_slugs() {
		return array_keys( self::get_definitions() );
	}

	/**
	 * 現在有効なエディション slug
	 *
	 * @return string
	 */
	public static function get_active_edition() {
		$edition = defined( 'KTPWP_EDITION' ) ? (string) KTPWP_EDITION : 'free';

		if ( self::is_developer_override_enabled() ) {
			$override = get_option( 'ktpwp_developer_edition_override', '' );
			if ( is_string( $override ) && $override !== '' && isset( self::get_definitions()[ $override ] ) ) {
				$edition = $override;
			}
		}

		if ( ! isset( self::get_definitions()[ $edition ] ) ) {
			return 'free';
		}

		return $edition;
	}

	/**
	 * 開発環境でエディション上書きが有効か
	 *
	 * @return bool
	 */
	public static function is_developer_override_enabled() {
		if ( defined( 'KTPWP_DEVELOPMENT_MODE' ) && KTPWP_DEVELOPMENT_MODE ) {
			return true;
		}
		if ( defined( 'KANTANPRO_DEV_MODE' ) && KANTANPRO_DEV_MODE ) {
			return true;
		}

		// Host 名の部分一致では判定しない（本番サイトのドメインに .dev などが含まれても開発環境扱いにしない）。
		return function_exists( 'wp_get_environment_type' )
			&& in_array( wp_get_environment_type(), array( 'local', 'development' ), true );
	}

	/**
	 * エディション表示名
	 *
	 * @param string|null $edition 省略時は現在有効なエディション
	 * @return string
	 */
	public static function get_edition_label( $edition = null ) {
		$edition     = $edition ?? self::get_active_edition();
		$definitions = self::get_definitions();

		return isset( $definitions[ $edition ] ) ? $definitions[ $edition ]['label'] : $edition;
	}

	/**
	 * プラグイン表示名
	 *
	 * @return string
	 */
	public static function get_plugin_name() {
		if ( defined( 'KANTANPRO_PLUGIN_NAME' ) && KANTANPRO_PLUGIN_NAME !== '' ) {
			return (string) KANTANPRO_PLUGIN_NAME;
		}

		return 'KantanPro(WP)';
	}

	/**
	 * GitHub 更新チェック用リポジトリ（owner/repo）
	 *
	 * @return string
	 */
	public static function get_github_repo() {
		return 'KantanPro/KantanPro';
	}

	/**
	 * プラグインディレクトリの正規名
	 *
	 * @return string
	 */
	public static function get_canonical_plugin_dir() {
		return 'KantanPro(WP)';
	}

	/**
	 * スタッフ上限（0 = 無制限）
	 *
	 * @return int
	 */
	public static function get_staff_limit() {
		if ( defined( 'KTPWP_STAFF_LIMIT' ) ) {
			return max( 0, (int) KTPWP_STAFF_LIMIT );
		}

		$edition     = self::get_active_edition();
		$definitions = self::get_definitions();

		if ( ! isset( $definitions[ $edition ] ) ) {
			return 0;
		}

		return max( 0, (int) $definitions[ $edition ]['staff_limit'] );
	}

	/**
	 * KantanProEX 有料 EX 系エディションか
	 *
	 * @return bool
	 */
	public static function is_ex_edition() {
		return false;
	}

	/**
	 * 有料エディションか
	 *
	 * @return bool
	 */
	public static function is_paid_edition() {
		return false;
	}

	/**
	 * 販売ページ URL
	 *
	 * @return string
	 */
	public static function get_store_url() {
		// WordPress.org 配布版では販売ページへ誘導しない。
		return '';
	}

	/**
	 * エディション別機能フラグ
	 *
	 * @param string $feature 機能キー
	 * @return bool
	 */
	public static function is_feature_enabled( $feature ) {
		$feature = sanitize_key( (string) $feature );
		if ( $feature === '' ) {
			return true;
		}

		return ! in_array( $feature, self::get_free_disabled_features(), true );
	}

	/**
	 * バナー（ktp-banner）を隠すか
	 *
	 * @return bool
	 */
	public static function should_hide_banner() {
		return self::is_paid_edition();
	}

	/**
	 * 機能無効時のメッセージ（販売リンク付き）
	 *
	 * @param string $feature_name 機能名
	 * @return string
	 */
	public static function get_upgrade_message_html( $feature_name ) {
		// WordPress.org 配布版ではアップグレード誘導を出さない（ガイドライン11）。
		// ロック対象が無いのでこの分岐には到達しないが、
		// 誘導の文言とリンクをパッケージに含めないために空を返す。
		unset( $feature_name );
		return '';
	}

	/**
	 * 無料版向け EX 移行メッセージ（管理画面）
	 *
	 * @param string $feature_name 機能名
	 * @return string
	 */
	public static function get_admin_moved_to_ex_message_html( $feature_name ) {
		// WordPress.org 配布版ではアップグレード誘導を出さない（ガイドライン11）。
		// ロック対象が無いのでこの分岐には到達しないが、
		// 誘導の文言とリンクをパッケージに含めないために空を返す。
		unset( $feature_name );
		return '';
	}

	/**
	 * ktpwp_access 権限を持つスタッフ数（管理者は含めない）
	 *
	 * @return int
	 */
	public static function count_staff_users() {
		$users = get_users(
			array(
				'role__not_in' => array( 'administrator' ),
				'fields'       => 'ID',
			)
		);

		$count = 0;
		foreach ( $users as $user_id ) {
			if ( user_can( (int) $user_id, 'ktpwp_access' ) ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * スタッフを追加できるか
	 *
	 * @return bool
	 */
	public static function can_add_staff() {
		return true;
	}

	/**
	 * スタッフ上限の表示用文字列
	 *
	 * @return string
	 */
	public static function format_staff_limit_display() {
		return __( '無制限', 'kantanpro' );
	}

	/**
	 * スタッフ上限到達時のメッセージ
	 *
	 * @return string
	 */
	public static function get_staff_limit_reached_message() {
		// スタッフ管理を同梱していないため、この文言は使わない。
		return '';
	}
}

if ( ! function_exists( 'ktpwp_is_ex_edition' ) ) {
	/**
	 * KantanPro 有料 EX 系エディションか
	 *
	 * @return bool
	 */
	function ktpwp_is_ex_edition() {
		return class_exists( 'KTPWP_Edition' ) && KTPWP_Edition::is_ex_edition();
	}
}

if ( ! function_exists( 'ktpwp_should_hide_ktp_banner' ) ) {
	/**
	 * KTP バナーを隠すか
	 *
	 * @return bool
	 */
	function ktpwp_should_hide_ktp_banner() {
		return class_exists( 'KTPWP_Edition' ) && KTPWP_Edition::should_hide_banner();
	}
}

if ( ! function_exists( 'ktpwp_is_feature_enabled' ) ) {
	/**
	 * エディションごとの機能フラグ
	 *
	 * @param string $feature 機能キー
	 * @return bool
	 */
	function ktpwp_is_feature_enabled( $feature ) {
		if ( ! class_exists( 'KTPWP_Edition' ) ) {
			return true;
		}

		return KTPWP_Edition::is_feature_enabled( $feature );
	}
}

if ( ! function_exists( 'ktpwp_contracts_feature_enabled' ) ) {
	/**
	 * 定期契約機能が利用可能か
	 *
	 * @return bool
	 */
	function ktpwp_contracts_feature_enabled() {
		return ktpwp_is_feature_enabled( 'contracts' );
	}
}

if ( ! function_exists( 'ktpwp_require_contracts_feature_or_ajax_error' ) ) {
	/**
	 * 定期契約 AJAX: 無料版では JSON エラーで終了
	 *
	 * @return void
	 */
	function ktpwp_require_contracts_feature_or_ajax_error() {
		if ( ! ktpwp_contracts_feature_enabled() ) {
			wp_send_json_error(
				class_exists( 'KTPWP_Edition' )
					? wp_strip_all_tags( KTPWP_Edition::get_upgrade_message_html( __( '定期契約', 'kantanpro' ) ) )
					: ''
			);
		}
	}
}
