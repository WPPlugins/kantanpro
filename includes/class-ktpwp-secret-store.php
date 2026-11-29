<?php
/**
 * 設定に保存する秘密値（SMTP パスワード・Stripe のキー・日本郵便 API のシークレットなど）の
 * 暗号化・復号と、エクスポート／リストア時の扱いをまとめたクラス。
 *
 * - 暗号化: AES-256-GCM。鍵は wp_salt('auth') から派生。IV は毎回ランダム（12 バイト）。
 * - 保存形式: 接頭辞 `ktpwpenc:v1:` + base64( IV . タグ . 暗号文 )。
 *   接頭辞が無い値は、以前の平文の保存値としてそのまま読める（互換）。
 * - サイトの salt（wp-config.php の AUTH_SALT など）を変えると復号できなくなる。その場合は設定画面で入れ直す。
 *
 * @package KantanPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'KTPWP_Secret_Store' ) ) {

	class KTPWP_Secret_Store {

		const PREFIX      = 'ktpwpenc:v1:';
		const CIPHER      = 'aes-256-gcm';
		const IV_LENGTH   = 12;
		const TAG_LENGTH  = 16;
		const MIGRATED_FLAG = 'ktpwp_secrets_encrypted_v1';

		/**
		 * 暗号化して保存する秘密値（接頭辞を除いたオプション名 => 配列内のキー）。
		 *
		 * @return array<string,string[]>
		 */
		public static function get_encrypted_fields() {
			return array(
				'smtp_settings'           => array( 'smtp_pass' ),
				'general_settings'        => array(
					'stripe_secret_key_test',
					'stripe_secret_key_live',
					'stripe_webhook_secret_test',
					'stripe_webhook_secret_live',
				),
				'japanpost_api_settings'  => array( 'secret_key' ),
				'update_notification_settings' => array( 'github_token' ),
			);
		}

		/**
		 * エクスポートから外し、リストアでも上書きしない配列内のキー（暗号化しないものを含む）。
		 *
		 * @return array<string,string[]>
		 */
		public static function get_protected_fields() {
			return array_merge(
				self::get_encrypted_fields(),
				array()
			);
		}

		/**
		 * エクスポートから外し、リストアでも上書きしないオプション（値そのものが秘密）。
		 *
		 * @return string[]
		 */
		public static function get_protected_options() {
			return array(
				'admin_basic_auth_pass',
				'fm_import_openai_key_enc',
				'license_key',
				'ex_license_key',
			);
		}

		/**
		 * オプション名から ktp_ / ktpwp_ の接頭辞を除く。
		 *
		 * @param string $option_name オプション名。
		 * @return string
		 */
		public static function base_name( $option_name ) {
			return (string) preg_replace( '/^ktp(?:wp)?_/', '', (string) $option_name );
		}

		/**
		 * 暗号化できる環境か。
		 *
		 * @return bool
		 */
		public static function is_available() {
			return function_exists( 'openssl_encrypt' ) && in_array( self::CIPHER, openssl_get_cipher_methods(), true );
		}

		/**
		 * 暗号化済みの形式か。
		 *
		 * @param mixed $value 値。
		 * @return bool
		 */
		public static function is_encrypted( $value ) {
			return is_string( $value ) && 0 === strpos( $value, self::PREFIX );
		}

		/**
		 * 鍵（wp_salt から派生）。
		 *
		 * @return string バイナリ 32 バイト。
		 */
		private static function key() {
			return hash( 'sha256', wp_salt( 'auth' ) . '|ktpwp-secret-store|v1', true );
		}

		/**
		 * 暗号化する。空文字・暗号化済みはそのまま返す。openssl が使えないときは平文のまま返す。
		 *
		 * @param string $plain 平文。
		 * @return string
		 */
		public static function encrypt( $plain ) {
			$plain = (string) $plain;
			if ( '' === $plain || self::is_encrypted( $plain ) || ! self::is_available() ) {
				return $plain;
			}
			try {
				$iv = random_bytes( self::IV_LENGTH );
			} catch ( \Exception $e ) {
				return $plain;
			}
			$tag    = '';
			$cipher = openssl_encrypt( $plain, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv, $tag, '', self::TAG_LENGTH );
			if ( false === $cipher || strlen( $tag ) !== self::TAG_LENGTH ) {
				return $plain;
			}
			return self::PREFIX . base64_encode( $iv . $tag . $cipher );
		}

		/**
		 * 復号する。接頭辞が無ければ平文の既存値としてそのまま返す。復号できなければ空文字。
		 *
		 * @param mixed $stored 保存値。
		 * @return string
		 */
		public static function decrypt( $stored ) {
			$stored = is_string( $stored ) ? $stored : '';
			if ( '' === $stored || ! self::is_encrypted( $stored ) ) {
				return $stored;
			}
			if ( ! self::is_available() ) {
				return '';
			}
			$bin = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true );
			if ( ! is_string( $bin ) || strlen( $bin ) <= self::IV_LENGTH + self::TAG_LENGTH ) {
				return '';
			}
			$iv     = substr( $bin, 0, self::IV_LENGTH );
			$tag    = substr( $bin, self::IV_LENGTH, self::TAG_LENGTH );
			$cipher = substr( $bin, self::IV_LENGTH + self::TAG_LENGTH );
			$plain  = openssl_decrypt( $cipher, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv, $tag );
			return is_string( $plain ) ? $plain : '';
		}

		/**
		 * 設定画面の送信値から、保存する値を決める。
		 * 「削除」にチェック → 空。入力あり → 暗号化。空欄 → 既存の値を据え置き。
		 *
		 * @param string $new_value 入力値（生のまま）。
		 * @param string $existing  現在の保存値（暗号化済み・平文どちらでも可）。
		 * @param bool   $clear     「削除」チェックの有無。
		 * @return string
		 */
		public static function resolve_submitted( $new_value, $existing, $clear = false ) {
			if ( $clear ) {
				return '';
			}
			$new_value = (string) $new_value;
			if ( '' !== $new_value ) {
				return self::encrypt( $new_value );
			}
			return self::encrypt( (string) $existing );
		}

		/**
		 * 設定画面に出す「保存済み」の表示と「削除」チェックボックス。
		 *
		 * @param bool   $has_value  保存済みか。
		 * @param string $clear_name 「削除」チェックの name 属性（例: ktpwp_smtp_settings[smtp_pass_clear]）。
		 * @return string HTML（エスケープ済み）。
		 */
		public static function render_saved_notice( $has_value, $clear_name ) {
			if ( ! $has_value ) {
				return '';
			}
			return '<span class="description" style="margin-left:8px;">' . esc_html__( '保存済み（空欄のまま保存すると変更しません）', 'kantanpro' ) . '</span>'
				. '<br><label><input type="checkbox" name="' . esc_attr( $clear_name ) . '" value="1" /> ' . esc_html__( '保存済みの値を削除する', 'kantanpro' ) . '</label>';
		}

		/**
		 * エクスポート用に秘密値を外す。
		 *
		 * @param string $option_name オプション名。
		 * @param mixed  $value       値。
		 * @return array{0:bool,1:mixed} [含めるか, 値]
		 */
		public static function filter_for_export( $option_name, $value ) {
			$base = self::base_name( $option_name );
			if ( in_array( $base, self::get_protected_options(), true ) ) {
				return array( false, null );
			}
			$fields = self::get_protected_fields();
			if ( isset( $fields[ $base ] ) && is_array( $value ) ) {
				foreach ( $fields[ $base ] as $key ) {
					unset( $value[ $key ] );
				}
			}
			return array( true, $value );
		}

		/**
		 * リストア時、バックアップ内の値に現在の秘密値を戻す（消さない・バックアップ側の値で上書きしない）。
		 *
		 * @param string $option_name オプション名。
		 * @param mixed  $incoming    バックアップ内の値。
		 * @return array{0:bool,1:mixed} [更新するか, 値]
		 */
		public static function filter_for_restore( $option_name, $incoming ) {
			$base = self::base_name( $option_name );
			if ( in_array( $base, self::get_protected_options(), true ) ) {
				return array( false, null );
			}
			$fields = self::get_protected_fields();
			if ( isset( $fields[ $base ] ) && is_array( $incoming ) ) {
				$current = get_option( $option_name, array() );
				$current = is_array( $current ) ? $current : array();
				foreach ( $fields[ $base ] as $key ) {
					if ( isset( $current[ $key ] ) ) {
						$incoming[ $key ] = $current[ $key ];
					} else {
						unset( $incoming[ $key ] );
					}
				}
			}
			return array( true, $incoming );
		}

		/**
		 * 既存の平文の秘密値を、一度だけ暗号化し直す。
		 */
		public static function migrate_existing() {
			if ( get_option( self::MIGRATED_FLAG, false ) || ! self::is_available() ) {
				return;
			}
			foreach ( self::get_encrypted_fields() as $base => $keys ) {
				foreach ( array( 'ktpwp_' . $base, 'ktp_' . $base ) as $option_name ) {
					$value = get_option( $option_name, null );
					if ( ! is_array( $value ) ) {
						continue;
					}
					$changed = false;
					foreach ( $keys as $key ) {
						if ( isset( $value[ $key ] ) && is_string( $value[ $key ] ) && '' !== $value[ $key ] && ! self::is_encrypted( $value[ $key ] ) ) {
							$encrypted = self::encrypt( $value[ $key ] );
							if ( $encrypted !== $value[ $key ] ) {
								$value[ $key ] = $encrypted;
								$changed       = true;
							}
						}
					}
					if ( $changed ) {
						// 設定画面用の sanitize コールバックを通さずに保存する
						remove_all_filters( 'sanitize_option_' . $option_name );
						update_option( $option_name, $value );
					}
				}
			}
			update_option( self::MIGRATED_FLAG, current_time( 'mysql' ), false );
		}
	}

	add_action( 'init', array( 'KTPWP_Secret_Store', 'migrate_existing' ), 25 );
}
