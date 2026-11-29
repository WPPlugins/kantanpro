<?php
/**
 * 「情報」タブ。
 *
 * レポートタブの代わりに置く、プラグイン自身の情報を表示する画面。
 * タブは6つある前提でレイアウトが組まれているため、枠を空けずにここを使う。
 *
 * **有料版（KantanProEX）の案内は GitHub 配布版だけに出す。**
 * wp.org 版ではガイドライン11（宣伝で画面を占有しない）に触れる余地を残さないよう、
 * tools/strip-wporg-features.py が upgrade_notice() の中身ごと空に差し替える。
 * フラグで隠すだけではコードが ZIP に残り、指摘の対象になる（Phase 1 の教訓）。
 *
 * @package KTPWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

if ( ! class_exists( 'KTPWP_Tab_Info' ) ) {

	class KTPWP_Tab_Info {

		/**
		 * 情報タブの内容を返す。
		 *
		 * @return string HTML
		 */
		public function render() {
			if ( ! ktpwp_current_user_can_access() ) {
				return '<div class="error-message">'
					. esc_html__( 'このページにアクセスする権限がありません。', 'kantanpro' )
					. '</div>';
			}

			$name    = defined( 'KANTANPRO_PLUGIN_NAME' ) ? KANTANPRO_PLUGIN_NAME : 'KantanPro(WP)';
			$version = defined( 'KANTANPRO_PLUGIN_VERSION' ) ? KANTANPRO_PLUGIN_VERSION : '';

			// 他タブと同じコントローラーバー。
			// 検索対象が無いタブなので、左に見出し・右によく使うリンクを置いて
			// 帯の高さと配置だけ他タブに合わせる（レイアウトが揃わないと浮いて見える）。
			$html  = '<div class="controller ktp-info-controller">';
			$html .= '<div class="ktp-info-controller__title">'
				. esc_html__( '情報', 'kantanpro' )
				. self::distribution_badge()
				. '</div>';
			$html .= '<div class="ktp-info-controller__bar">';
			$html .= '<a class="ktp-info-controller__link" href="' . esc_url( 'https://www.kantanpro.com/docs' ) . '" target="_blank" rel="noopener noreferrer">'
				. esc_html__( 'ヘルプ・使い方', 'kantanpro' ) . '</a>';
			$html .= '<a class="ktp-info-controller__link" href="' . esc_url( admin_url( 'admin.php?page=ktpwp-general' ) ) . '">'
				. esc_html__( '設定画面を開く', 'kantanpro' ) . '</a>';
			$html .= '</div></div>';

			$html .= '<div class="ktpwp_data_contents ktp-info-tab">';
			$html .= '<div class="ktpwp_data_list_box">';

			// 概要
			$html .= '<div class="ktp-info-section">';
			$html .= '<h3>' . esc_html( $name );
			if ( $version !== '' ) {
				$html .= ' <span class="ktp-info-version">v' . esc_html( $version ) . '</span>';
			}
			$html .= '</h3>';
			$html .= '<p>' . esc_html__( '受注案件・顧客・サービス・協力会社を WordPress 上で一元管理するためのプラグインです。', 'kantanpro' ) . '</p>';
			$html .= '</div>';

			// 公開範囲。ショートコードの設置手順は書かない
			// （この画面を見ている時点で設置は済んでいる）。
			$html .= '<div class="ktp-info-section">';
			$html .= '<h4>' . esc_html__( '公開範囲', 'kantanpro' ) . '</h4>';
			$html .= '<p>'
				. esc_html__( 'この画面が見えるのは、ログイン済みで編集権限のある利用者だけです。未ログインの訪問者にはログイン画面が表示され、業務データは一切出ません。', 'kantanpro' )
				. '</p>';
			$html .= '</div>';

			// 現在の状態（サポート問い合わせ時に役立つ情報）
			$html .= '<div class="ktp-info-section">';
			$html .= '<h4>' . esc_html__( '動作環境', 'kantanpro' ) . '</h4>';
			$html .= '<table class="ktp-info-table"><tbody>';
			$html .= self::row( __( 'プラグイン', 'kantanpro' ), $name . ( $version !== '' ? ' v' . $version : '' ) );
			$html .= self::row( __( 'WordPress', 'kantanpro' ), get_bloginfo( 'version' ) );
			$html .= self::row( __( 'PHP', 'kantanpro' ), PHP_VERSION );
			$html .= self::row( __( 'サイトの言語', 'kantanpro' ), get_locale() );
			$html .= self::row( __( 'タイムゾーン', 'kantanpro' ), wp_timezone_string() );
			$html .= '</tbody></table>';
			$html .= '</div>';

			// 登録件数
			$counts = self::counts();
			if ( ! empty( $counts ) ) {
				$html .= '<div class="ktp-info-section">';
				$html .= '<h4>' . esc_html__( '登録件数', 'kantanpro' ) . '</h4>';
				$html .= '<table class="ktp-info-table"><tbody>';
				foreach ( $counts as $label => $count ) {
					$html .= self::row( $label, number_format_i18n( $count ) );
				}
				$html .= '</tbody></table>';
				$html .= '</div>';
			}

			// 有料版の案内（GitHub 配布版のみ。wp.org 版ではビルド時に空になる）
			$html .= self::upgrade_notice();

			// リンクはコントローラーバーに移したのでここには置かない。

			$html .= '</div></div>';

			return $html;
		}

		/**
		 * KantanProEX（WP）の案内。
		 *
		 * 自社配布（GitHub）版でのみ表示する。WordPress.org 版では
		 * ビルド時にこのメソッドの中身が空に差し替えられる。
		 *
		 * @return string
		 */
		private static function upgrade_notice() {
			$html  = '<div class="ktp-info-section ktp-info-related">';
			$html .= '<h4>' . esc_html__( '関連製品', 'kantanpro' ) . '</h4>';
			$html .= '<p>' . esc_html__( '同じ開発元から、KantanProEX（WP）という別のプラグインも提供しています。売上レポート、自社商品の公開と申し込み受付、Stripe による決済、複数人での利用に対応しています。', 'kantanpro' ) . '</p>';
			$html .= '<p><a href="' . esc_url( 'https://www.kantanpro.com/product/kantanpro-ex' )
				. '" target="_blank" rel="noopener noreferrer">'
				. esc_html__( 'KantanProEX（WP）について', 'kantanpro' )
				. '</a></p>';
			$html .= '</div>';

			return $html;
		}

		/**
		 * どの配布版が動いているかのバッジ。
		 *
		 * wp.org 版と自社配布（GitHub）版は見た目がほぼ同じで、
		 * どちらを見ているのか画面から判断できないため常に出す。
		 * 更新の受け取り方が変わるので、利用者にとっても意味のある情報。
		 *
		 * @return string
		 */
		private static function distribution_badge() {
			$is_wporg = defined( 'KTPWP_DISTRIBUTION' ) && KTPWP_DISTRIBUTION === 'wporg';

			$label = $is_wporg
				? __( 'WordPress.org 版', 'kantanpro' )
				: __( 'GitHub 版', 'kantanpro' );

			$title = $is_wporg
				? __( 'WordPress.org から配布されている版です。更新は WordPress 本体が行います。', 'kantanpro' )
				: __( '開発元（GitHub）から配布されている版です。更新はプラグインが自身で確認します。', 'kantanpro' );

			$modifier = $is_wporg ? 'is-wporg' : 'is-github';

			return ' <span class="ktp-info-dist-badge ' . esc_attr( $modifier ) . '" title="' . esc_attr( $title ) . '">'
				. esc_html( $label )
				. '</span>';
		}

		/**
		 * 表の1行。
		 *
		 * @param string $label 見出し。
		 * @param string $value 値。
		 * @return string
		 */
		private static function row( $label, $value ) {
			return '<tr><th>' . esc_html( $label ) . '</th><td>' . esc_html( (string) $value ) . '</td></tr>';
		}

		/**
		 * 主要テーブルの件数。テーブルが無い場合はその行を出さない。
		 *
		 * @return array<string,int>
		 */
		private static function counts() {
			global $wpdb;

			$targets = array(
				__( '顧客', 'kantanpro' )     => 'ktpwp_client',
				__( '受注書', 'kantanpro' )   => 'ktpwp_order',
				__( 'サービス', 'kantanpro' ) => 'ktpwp_service',
				__( '協力会社', 'kantanpro' ) => 'ktpwp_supplier',
			);

			$out = array();
			foreach ( $targets as $label => $suffix ) {
				$table = $wpdb->prefix . $suffix;
				// テーブル名は $wpdb->prefix と固定文字列のみで組み立てているため
				// プレースホルダは使えない（識別子は prepare の対象外）。
				$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
				if ( $exists !== $table ) {
					continue;
				}
				$out[ $label ] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );
			}

			return $out;
		}
	}
}
