<?php
/**
 * UI Generator class for KTPWP plugin
 *
 * Handles the generation of UI components like controller and workflow sections.
 *
 * @package KTPWP
 * @subpackage Includes
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'KTPWP_Ui_Generator' ) ) {

	class KTPWP_Ui_Generator {


		/**
		 * Generate workflow section
		 *
		 * @since 1.0.0
		 * @return string HTML content for the workflow section
		 */
		public function generate_workflow() {
			return '<div class="workflow"></div>';
		}

		/**
		 * 検索が複数件ヒットしたときの結果ポップアップ（顧客・サービス・協力会社で共通）。
		 *
		 * 結果の HTML は非表示の div に入れて本文へ返し、ポップアップを開く JavaScript は
		 * スクリプトキューに載せる。本文に生の <script> を出すと、ショートコード出力の
		 * 許可リスト（KTPWP_Kses）で落ちてしまうため。
		 *
		 * @param string $multi_results_id   非表示コンテナの id。
		 * @param string $close_redirect_url 「閉じる」を押したときの遷移先。
		 * @param string $results_html       検索結果の HTML。
		 * @return string 非表示コンテナの HTML。
		 */
		public static function render_multi_results_popup( $multi_results_id, $close_redirect_url, $results_html ) {
			// $close_redirect_url は esc_url() 済みで & が &#038; になっている。esc_js() も & を &amp; にするので、
			// JS の location.href に使うと URL が壊れる（?page_id=5#038;tab_name=…）。実体参照を戻し、
			// JS リテラルは wp_json_encode() で作る。
			// 呼び出し元で複数回エスケープされていることがあるので、変化しなくなるまで戻す（最大3回）。
			$close_redirect_url = (string) $close_redirect_url;
			for ( $i = 0; $i < 3; $i++ ) {
				$decoded = html_entity_decode( $close_redirect_url, ENT_QUOTES, 'UTF-8' );
				if ( $decoded === $close_redirect_url ) {
					break;
				}
				$close_redirect_url = $decoded;
			}

			$js = '(function() {
	var run = function() {
		var el = document.getElementById(' . wp_json_encode( (string) $multi_results_id ) . ');
		if (!el) return;
		var searchResultsHtml = el.innerHTML;
		var popup = document.createElement("div");
		popup.innerHTML = searchResultsHtml;
		popup.style.cssText = "position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);background:#fff;padding:20px;z-index:10001;width:80%;max-width:600px;border:1px solid #ccc;border-radius:5px;box-shadow:0 4px 6px rgba(0,0,0,0.1)";
		document.body.appendChild(popup);
		var closeBtn = document.createElement("button");
		closeBtn.textContent = ' . wp_json_encode( __( '閉じる', 'kantanpro' ) ) . ';
		closeBtn.style.cssText = "font-size:0.8em;color:#000;display:block;margin:10px auto 0;padding:10px;background:#cdcccc;border-radius:5px;border-color:#999;cursor:pointer";
		closeBtn.onclick = function() { document.body.removeChild(popup); location.href = ' . wp_json_encode( $close_redirect_url ) . '; };
		popup.appendChild(closeBtn);
	};
	if (document.readyState === "loading") {
		document.addEventListener("DOMContentLoaded", run);
	} else {
		run();
	}
})();';

			ktpwp_add_inline_script( $js );

			return '<div id="' . esc_attr( $multi_results_id ) . '" style="display:none;">' . $results_html . '</div>';
		}

		/**
		 * KantanBiz 相当のタブ印刷ボタン HTML を生成する。
		 *
		 * @since 1.0.0
		 * @param array<string, mixed> $args ボタン設定。
		 * @return string
		 */
		public static function render_tab_print_button( $args = array() ) {
			$args = wp_parse_args(
				$args,
				array(
					'id'       => '',
					'label'    => __( '印刷', 'kantanpro' ),
					'title'    => __( '印刷（ブラウザの印刷／PDFに保存）', 'kantanpro' ),
					'action'   => '',
					'class'    => '',
					'attrs'    => array(),
					'disabled' => false,
				)
			);

			$classes = trim( 'ktp-tab-print-btn js-tab-print-btn ' . (string) $args['class'] );
			$attrs   = '';

			foreach ( (array) $args['attrs'] as $key => $value ) {
				if ( ! is_string( $key ) || $key === '' ) {
					continue;
				}
				if ( $key === 'data-status-label-map' && is_array( $value ) ) {
					$value = wp_json_encode( $value, JSON_UNESCAPED_UNICODE );
				}
				$attrs .= ' ' . esc_attr( $key ) . '="' . esc_attr( (string) $value ) . '"';
			}

			$id_attr      = $args['id'] !== '' ? ' id="' . esc_attr( (string) $args['id'] ) . '"' : '';
			// クリック時の動作は js/ktp-delegated-actions.js が data-ktp-action を見て行う。
			$action_attr  = $args['action'] !== '' ? ' data-ktp-action="' . esc_attr( (string) $args['action'] ) . '"' : '';
			$disabled     = ! empty( $args['disabled'] ) ? ' disabled' : '';

			return '<button type="button"'
				. $id_attr
				. ' class="' . esc_attr( $classes ) . '"'
				. ' title="' . esc_attr( (string) $args['title'] ) . '"'
				. $action_attr
				. $disabled
				. $attrs
				. '>'
				. esc_html( (string) $args['label'] )
				. '</button>';
		}
	}

}
