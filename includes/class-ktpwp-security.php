<?php
/**
 * セキュリティ管理クラス
 *
 * プラグインのセキュリティ機能を管理
 *
 * @package KTPWP
 * @since 1.0.0
 */

// セキュリティ: 直接アクセスを防止
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * セキュリティ管理クラス
 */
class KTPWP_Security {

    /** @var self|null */
    private static $instance = null;

    /**
     * @return self
     */
    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * 初期化
     */
    public function init() {
        $this->init_hooks();
    }

    /**
     * 管理画面アクセス保護のみ初期化（REST 制限等は ktpwp.php 側で管理）。
     */
    public function boot_admin_access_protection() {
        add_action( 'init', array( $this, 'enforce_admin_access' ), 0 );

        // ログイン試行制限（ユーザー名 + IP の組で数える）
        add_filter( 'authenticate', array( $this, 'maybe_block_login' ), 30, 3 );
        add_action( 'wp_login_failed', array( $this, 'on_login_failed' ), 10, 2 );
        add_action( 'wp_login', array( $this, 'on_login_success' ), 10, 1 );
    }

    /**
     * フック初期化
     */
    private function init_hooks() {
        // REST API制限
        add_filter( 'rest_authentication_errors', array( $this, 'restrict_rest_api' ) );

        // HTTPセキュリティヘッダー
        add_action( 'admin_init', array( $this, 'add_security_headers' ) );

        // ファイルアップロード制限
        add_filter( 'upload_mimes', array( $this, 'restrict_upload_types' ) );

        // セキュリティ関連のショートコード無効化
        add_action( 'init', array( $this, 'disable_dangerous_shortcodes' ) );
    }

    /**
     * REST API制限
     *
     * @param WP_Error|null|true $result Authentication result.
     * @return WP_Error|null|true
     */
    public function restrict_rest_api( $result ) {
        if ( ! empty( $result ) ) {
            return $result;
        }

        $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
        if ( strpos( $request_uri, '/wp-json/' ) !== false ) {
            return $result;
        }

        if ( ! is_user_logged_in() ) {
            return new WP_Error(
                'rest_forbidden',
                __( 'REST APIはログインユーザーのみ利用可能です。', 'kantanpro' ),
                array( 'status' => 403 )
            );
        }

        return $result;
    }

    /**
     * HTTPセキュリティヘッダー追加
     */
    public function add_security_headers() {
        if ( is_admin() && ! wp_doing_ajax() ) {
            if ( ! headers_sent() ) {
                // クリックジャッキング防止
                header( 'X-Frame-Options: SAMEORIGIN' );
                // XSS対策
                header( 'X-Content-Type-Options: nosniff' );
                // Referrer情報制御
                header( 'Referrer-Policy: no-referrer-when-downgrade' );
                // XSS Protection
                header( 'X-XSS-Protection: 1; mode=block' );
            }
        }
    }

    /**
     * ファイルアップロード制限
     *
     * @param array $mime_types 許可されるMIMEタイプ
     * @return array
     */
    public function restrict_upload_types( $mime_types ) {
        // 危険なファイルタイプを削除
        unset( $mime_types['exe'] );
        unset( $mime_types['bat'] );
        unset( $mime_types['cmd'] );
        unset( $mime_types['com'] );
        unset( $mime_types['pif'] );
        unset( $mime_types['scr'] );
        unset( $mime_types['vbs'] );
        unset( $mime_types['php'] );

        return $mime_types;
    }

    /**
     * 危険なショートコード無効化
     */
    public function disable_dangerous_shortcodes() {
        // 一般的に危険とされるショートコードを無効化
        remove_shortcode( 'php' );
        remove_shortcode( 'exec' );
        remove_shortcode( 'eval' );
    }

    /**
     * ユーザー入力のサニタイズ
     *
     * @param mixed  $input 入力値
     * @param string $type サニタイズタイプ
     * @return mixed サニタイズされた値
     */
    public function sanitize_input( $input, $type = 'text' ) {
        switch ( $type ) {
            case 'email':
                return sanitize_email( $input );
            case 'url':
                return esc_url_raw( $input );
            case 'textarea':
                return sanitize_textarea_field( $input );
            case 'html':
                return wp_kses_post( $input );
            case 'int':
                return intval( $input );
            case 'float':
                return floatval( $input );
            case 'key':
                return sanitize_key( $input );
            case 'title':
                return sanitize_title( $input );
            case 'text':
            default:
                return sanitize_text_field( $input );
        }
    }

    /**
     * nonceの生成
     *
     * @param string $action アクション名
     * @return string nonce値
     */
    public function create_nonce( $action ) {
        return wp_create_nonce( 'ktpwp_' . $action );
    }

    /**
     * nonceの検証
     *
     * @param string $nonce nonce値
     * @param string $action アクション名
     * @return bool 検証結果
     */
    public function verify_nonce( $nonce, $action ) {
        return wp_verify_nonce( $nonce, 'ktpwp_' . $action );
    }

    /**
     * 管理者権限チェック
     *
     * @return bool
     */
    public function check_admin_capability() {
        return current_user_can( 'manage_options' );
    }

    /**
     * 編集権限チェック
     *
     * @return bool
     */
    public function check_edit_capability() {
        return ktpwp_current_user_can_access();
    }

    /**
     * Cloudflare の中継サーバーの IP 範囲（https://www.cloudflare.com/ips/ で公開されているもの）。
     */
    const CLOUDFLARE_RANGES = array(
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
        '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
        '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
        '2a06:98c0::/29', '2c0f:f248::/32',
    );

    /**
     * IPアドレスの取得
     *
     * 転送ヘッダ（X-Forwarded-For・CF-Connecting-IP など）は誰でも付けられるので、
     * 接続元（REMOTE_ADDR）が信頼できる中継のときだけ使う。以前は無条件にヘッダを優先していたため、
     * 「X-Forwarded-For: 許可IP」を付けるだけで管理画面の IP 制限と Basic 認証を抜けられた（2026-11-22 のセキュリティ点検）。
     * 信頼する中継: Cloudflare・プライベート/ループバックのアドレス（同じサーバーや LAN のリバースプロキシ）・
     * wp-config.php の KTPWP_TRUSTED_PROXIES（カンマ区切りの IP / CIDR）・フィルター ktpwp_trusted_proxies。
     *
     * @return string
     */
    public function get_client_ip() {
        $remote = isset( $_SERVER['REMOTE_ADDR'] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) ) : '';
        if ( filter_var( $remote, FILTER_VALIDATE_IP ) === false ) {
            return '';
        }
        if ( ! $this->is_trusted_proxy( $remote ) ) {
            return $remote;
        }

        // Cloudflare 経由なら、Cloudflare が付ける CF-Connecting-IP が利用者の IP
        if ( $this->is_cloudflare_ip( $remote ) && ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
            $cf = trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) );
            if ( filter_var( $cf, FILTER_VALIDATE_IP ) !== false ) {
                return $cf;
            }
        }

        // X-Forwarded-For は右（自分に近い中継が足した側）から見て、信頼する中継でない最初の IP を使う（左側は偽装できる）
        if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
            $chain = array_reverse( array_map( 'trim', explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) ) ) );
            foreach ( $chain as $ip ) {
                if ( filter_var( $ip, FILTER_VALIDATE_IP ) === false ) {
                    break;
                }
                if ( ! $this->is_trusted_proxy( $ip ) ) {
                    return $ip;
                }
            }
        }

        if ( ! empty( $_SERVER['HTTP_X_REAL_IP'] ) ) {
            $real = trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_REAL_IP'] ) ) );
            if ( filter_var( $real, FILTER_VALIDATE_IP ) !== false ) {
                return $real;
            }
        }

        return $remote;
    }

    /**
     * 転送ヘッダを信じてよい中継か
     *
     * @param string $ip IP アドレス。
     * @return bool
     */
    private function is_trusted_proxy( $ip ) {
        if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) === false ) {
            return true;   // プライベート・ループバック（同じサーバーや LAN の中継）
        }
        if ( $this->is_cloudflare_ip( $ip ) ) {
            return true;
        }
        $extra = defined( 'KTPWP_TRUSTED_PROXIES' ) ? explode( ',', (string) KTPWP_TRUSTED_PROXIES ) : array();
        $extra = (array) apply_filters( 'ktpwp_trusted_proxies', $extra );
        foreach ( $extra as $pattern ) {
            if ( $this->ip_matches( $ip, (string) $pattern ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param string $ip IP アドレス。
     * @return bool
     */
    private function is_cloudflare_ip( $ip ) {
        foreach ( self::CLOUDFLARE_RANGES as $range ) {
            if ( $this->ip_matches( $ip, $range ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * ログイン試行の上限回数（既定 5 回）
     *
     * @return int
     */
    private function get_login_max_attempts() {
        $max = defined( 'KTPWP_LOGIN_MAX_ATTEMPTS' ) ? (int) KTPWP_LOGIN_MAX_ATTEMPTS : 5;
        $max = (int) apply_filters( 'ktpwp_login_max_attempts', $max );
        return $max > 0 ? $max : 5;
    }

    /**
     * ログイン試行の保持（ロック）時間・秒（既定 15 分）
     *
     * @return int
     */
    private function get_login_lockout_seconds() {
        $seconds = defined( 'KTPWP_LOGIN_LOCKOUT_SECONDS' ) ? (int) KTPWP_LOGIN_LOCKOUT_SECONDS : 15 * MINUTE_IN_SECONDS;
        $seconds = (int) apply_filters( 'ktpwp_login_lockout_seconds', $seconds );
        return $seconds > 0 ? $seconds : 15 * MINUTE_IN_SECONDS;
    }

    /**
     * ユーザー名と IP の組から試行回数のキーを作る（第三者がユーザー名だけで本人を締め出せないように）
     *
     * @param string      $username ユーザー名
     * @param string|null $ip       IP（省略時は接続元）
     * @return string
     */
    private function get_login_attempts_key( $username, $ip = null ) {
        if ( null === $ip ) {
            $ip = $this->get_client_ip();
        }
        return 'ktpwp_login_attempts_' . md5( strtolower( trim( (string) $username ) ) . '|' . $ip );
    }

    /**
     * ログイン試行制限チェック
     *
     * @param string $username ユーザー名
     * @return bool 制限に引っかかっているかどうか
     */
    public function is_login_blocked( $username ) {
        $attempts = (int) get_transient( $this->get_login_attempts_key( $username ) );

        return $attempts >= $this->get_login_max_attempts();
    }

    /**
     * ログイン試行回数を記録
     *
     * @param string $username ユーザー名
     * @return int 記録後の失敗回数
     */
    public function record_login_attempt( $username ) {
        $attempts_key = $this->get_login_attempts_key( $username );
        $attempts     = (int) get_transient( $attempts_key ) + 1;

        set_transient( $attempts_key, $attempts, $this->get_login_lockout_seconds() );

        return $attempts;
    }

    /**
     * ログイン試行回数をリセット
     *
     * @param string $username ユーザー名
     */
    public function reset_login_attempts( $username ) {
        delete_transient( $this->get_login_attempts_key( $username ) );
    }

    /**
     * authenticate フィルター: 失敗が続いている組み合わせはログインを拒否する
     *
     * @param WP_User|WP_Error|null $user     認証結果
     * @param string                $username ユーザー名
     * @param string                $password パスワード
     * @return WP_User|WP_Error|null
     */
    public function maybe_block_login( $user, $username = '', $password = '' ) {
        if ( '' === (string) $username || '' === (string) $password ) {
            return $user;
        }
        if ( $this->is_login_blocked( $username ) ) {
            error_log( sprintf( 'KTPWP security: login blocked (locked out) user=%s ip=%s', sanitize_user( (string) $username, true ), $this->get_client_ip() ) );
            return new WP_Error(
                'ktpwp_login_locked',
                __( 'ログインに続けて失敗したため、しばらくログインできません。時間をおいてもう一度お試しください。', 'kantanpro' )
            );
        }
        return $user;
    }

    /**
     * wp_login_failed: 失敗を記録（ロック中の拒否は数えない）
     *
     * @param string        $username ユーザー名
     * @param WP_Error|null $error    エラー
     */
    public function on_login_failed( $username, $error = null ) {
        if ( '' === (string) $username ) {
            return;
        }
        if ( $error instanceof WP_Error && $error->get_error_code() === 'ktpwp_login_locked' ) {
            return;
        }
        $attempts = $this->record_login_attempt( $username );
        $max      = $this->get_login_max_attempts();
        $line     = sprintf( 'KTPWP security: login failed user=%s ip=%s attempts=%d/%d', sanitize_user( (string) $username, true ), $this->get_client_ip(), $attempts, $max );
        if ( $attempts >= $max ) {
            $line .= sprintf( ' LOCKED for %d seconds', $this->get_login_lockout_seconds() );
        }
        error_log( $line );
    }

    /**
     * wp_login: 成功したら回数をリセット
     *
     * @param string $user_login ユーザー名
     */
    public function on_login_success( $user_login ) {
        $this->reset_login_attempts( $user_login );
    }

    /**
     * wp-admin / wp-login.php へのアクセスを IP 制限・Basic 認証で保護。
     */
    public function enforce_admin_access() {
        if ( ! $this->is_admin_access_protection_active() || ! $this->is_protected_admin_request() ) {
            return;
        }

        if ( $this->is_ip_restriction_enabled() && $this->is_client_ip_allowed() ) {
            return;
        }

        if ( $this->is_basic_auth_enabled() && $this->verify_basic_auth_credentials() ) {
            return;
        }

        if ( $this->is_basic_auth_enabled() ) {
            $this->send_basic_auth_challenge();
        }

        $this->deny_admin_access();
    }

    /**
     * @return bool
     */
    public function is_admin_access_protection_active() {
        return $this->is_ip_restriction_enabled() || $this->is_basic_auth_enabled();
    }

    /**
     * @return bool
     */
    public function is_ip_restriction_enabled() {
        return class_exists( 'KTPWP_Settings' )
            && KTPWP_Settings::get_setting( 'admin_ip_restriction_enabled', '0' ) === '1';
    }

    /**
     * @return bool
     */
    public function is_basic_auth_enabled() {
        return class_exists( 'KTPWP_Settings' )
            && KTPWP_Settings::get_setting( 'admin_basic_auth_enabled', '0' ) === '1'
            && $this->get_basic_auth_username() !== ''
            && $this->get_basic_auth_password_hash() !== '';
    }

    /**
     * @return bool
     */
    private function is_protected_admin_request() {
        if ( ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
            return false;
        }

        $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
        $path        = (string) wp_parse_url( $request_uri, PHP_URL_PATH );

        if ( $path === '' ) {
            return false;
        }

        if ( false !== strpos( $path, 'wp-login.php' ) ) {
            return true;
        }

        if ( false !== strpos( $path, '/wp-admin' ) && false === strpos( $path, 'admin-ajax.php' ) ) {
            return true;
        }

        return false;
    }

    /**
     * @return bool
     */
    public function is_client_ip_allowed() {
        $allowed_ips = $this->get_allowed_ips();
        if ( empty( $allowed_ips ) ) {
            return false;
        }

        $client_ip = $this->get_client_ip();
        if ( $client_ip === '' ) {
            return false;
        }

        foreach ( $allowed_ips as $allowed_ip ) {
            if ( $this->ip_matches( $client_ip, $allowed_ip ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, string>
     */
    public function get_allowed_ips() {
        if ( ! class_exists( 'KTPWP_Settings' ) ) {
            return array();
        }

        $raw = (string) KTPWP_Settings::get_setting( 'admin_allowed_ips', '' );
        $ips = preg_split( '/\r\n|\r|\n/', $raw );
        if ( ! is_array( $ips ) ) {
            return array();
        }

        $allowed = array();
        foreach ( $ips as $ip ) {
            $ip = trim( (string) $ip );
            if ( $ip === '' || ! $this->is_valid_ip_rule( $ip ) ) {
                continue;
            }
            $allowed[] = $ip;
        }

        return $allowed;
    }

    /**
     * @param string $rule IP または CIDR。
     * @return bool
     */
    private function is_valid_ip_rule( $rule ) {
        if ( false !== strpos( $rule, '/' ) ) {
            list( $subnet, $mask ) = array_pad( explode( '/', $rule, 2 ), 2, '' );
            if ( ! filter_var( trim( $subnet ), FILTER_VALIDATE_IP ) ) {
                return false;
            }

            $mask = (int) $mask;
            if ( false !== filter_var( trim( $subnet ), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
                return $mask >= 0 && $mask <= 32;
            }

            return $mask >= 0 && $mask <= 128;
        }

        return (bool) filter_var( $rule, FILTER_VALIDATE_IP );
    }

    /**
     * @param string $ip     クライアント IP。
     * @param string $pattern 許可 IP / CIDR。
     * @return bool
     */
    private function ip_matches( $ip, $pattern ) {
        $pattern = trim( $pattern );
        if ( $ip === '' || $pattern === '' ) {
            return false;
        }

        if ( false === strpos( $pattern, '/' ) ) {
            return $ip === $pattern;
        }

        list( $subnet, $mask ) = array_pad( explode( '/', $pattern, 2 ), 2, '' );
        $subnet = trim( $subnet );
        $mask   = (int) $mask;

        if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) || ! filter_var( $subnet, FILTER_VALIDATE_IP ) ) {
            return false;
        }

        if ( false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
            $ip_long      = ip2long( $ip );
            $subnet_long  = ip2long( $subnet );
            if ( false === $ip_long || false === $subnet_long || $mask < 0 || $mask > 32 ) {
                return false;
            }
            $wildcard = ( 0xFFFFFFFF << ( 32 - $mask ) ) & 0xFFFFFFFF;

            return ( $ip_long & $wildcard ) === ( $subnet_long & $wildcard );
        }

        if ( $mask < 0 || $mask > 128 || ! function_exists( 'inet_pton' ) ) {
            return false;
        }

        $ip_bin     = inet_pton( $ip );
        $subnet_bin = inet_pton( $subnet );
        if ( false === $ip_bin || false === $subnet_bin ) {
            return false;
        }

        $bytes = (int) floor( $mask / 8 );
        $bits  = $mask % 8;

        if ( $bytes > 0 && substr( $ip_bin, 0, $bytes ) !== substr( $subnet_bin, 0, $bytes ) ) {
            return false;
        }

        if ( $bits === 0 ) {
            return true;
        }

        $mask_byte = ( 0xFF << ( 8 - $bits ) ) & 0xFF;

        return ( ord( $ip_bin[ $bytes ] ) & $mask_byte ) === ( ord( $subnet_bin[ $bytes ] ) & $mask_byte );
    }

    /**
     * @return bool
     */
    private function verify_basic_auth_credentials() {
        $username = $this->get_basic_auth_request_username();
        $password = $this->get_basic_auth_request_password();
        if ( $username === '' || $password === '' ) {
            return false;
        }

        if ( $username !== $this->get_basic_auth_username() ) {
            return false;
        }

        $hash = $this->get_basic_auth_password_hash();
        if ( $hash === '' ) {
            return false;
        }

        return wp_check_password( $password, $hash );
    }

    /**
     * @return string
     */
    private function get_basic_auth_request_username() {
        if ( isset( $_SERVER['PHP_AUTH_USER'] ) ) {
            return sanitize_user( wp_unslash( (string) $_SERVER['PHP_AUTH_USER'] ), true );
        }

        $header = $this->get_authorization_header();
        if ( $header !== '' && 0 === stripos( $header, 'Basic ' ) ) {
            $decoded = base64_decode( substr( $header, 6 ), true );
            if ( is_string( $decoded ) && false !== strpos( $decoded, ':' ) ) {
                list( $user ) = explode( ':', $decoded, 2 );
                return sanitize_user( $user, true );
            }
        }

        return '';
    }

    /**
     * @return string
     */
    private function get_basic_auth_request_password() {
        if ( isset( $_SERVER['PHP_AUTH_PW'] ) ) {
            // 保存時（KTPWP_Settings::save_settings）と同じ sanitize_text_field() を通してから照合する。
            // 両側で同じ処理をするので、照合結果は変わらない。
            return substr( sanitize_text_field( wp_unslash( (string) $_SERVER['PHP_AUTH_PW'] ) ), 0, 4096 );
        }

        $header = $this->get_authorization_header();
        if ( $header !== '' && 0 === stripos( $header, 'Basic ' ) ) {
            $decoded = base64_decode( substr( $header, 6 ), true );
            if ( is_string( $decoded ) && false !== strpos( $decoded, ':' ) ) {
                $parts = explode( ':', $decoded, 2 );
                return isset( $parts[1] ) ? substr( sanitize_text_field( (string) $parts[1] ), 0, 4096 ) : '';
            }
        }

        return '';
    }

    /**
     * @return string
     */
    private function get_authorization_header() {
        $raw = '';
        if ( isset( $_SERVER['HTTP_AUTHORIZATION'] ) ) {
            // "Basic <base64>" は sanitize_text_field() で変化しない（Base64 の文字だけで構成される）。
            $raw = sanitize_text_field( wp_unslash( $_SERVER['HTTP_AUTHORIZATION'] ) );
        } elseif ( isset( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) {
            $raw = sanitize_text_field( wp_unslash( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) );
        }

        if ( ! is_string( $raw ) ) {
            return '';
        }

        // Validated against an allow-list instead of sanitize_text_field(), which would
        // corrupt the Base64 payload. Anything that is not "Basic <base64>" is rejected
        // outright, so no unvalidated input leaves this method.
        if ( ! preg_match( '#^\s*Basic\s+([A-Za-z0-9+/]{4,4096}={0,2})\s*$#i', $raw, $matches ) ) {
            return '';
        }

        return 'Basic ' . $matches[1];
    }

    /**
     * @return string
     */
    private function get_basic_auth_username() {
        if ( ! class_exists( 'KTPWP_Settings' ) ) {
            return '';
        }

        return sanitize_user( (string) KTPWP_Settings::get_setting( 'admin_basic_auth_user', '' ), true );
    }

    /**
     * @return string
     */
    private function get_basic_auth_password_hash() {
        if ( ! class_exists( 'KTPWP_Settings' ) ) {
            return '';
        }

        return (string) KTPWP_Settings::get_setting( 'admin_basic_auth_pass', '' );
    }

    /**
     * Basic 認証ダイアログを表示。
     */
    private function send_basic_auth_challenge() {
        if ( ! headers_sent() ) {
            status_header( 401 );
            header( 'WWW-Authenticate: Basic realm="' . esc_attr( defined( 'KANTANPRO_PLUGIN_NAME' ) ? KANTANPRO_PLUGIN_NAME : 'KantanPro' ) . '"' );
            header( 'Content-Type: text/plain; charset=UTF-8' );
        }

        echo esc_html__( '認証が必要です。', 'kantanpro' );
        exit;
    }

    /**
     * 管理画面アクセス拒否。
     */
    private function deny_admin_access() {
        if ( ! headers_sent() ) {
            status_header( 403 );
            header( 'Content-Type: text/plain; charset=UTF-8' );
        }

        echo esc_html__( 'この管理画面へのアクセスは許可されていません。', 'kantanpro' );
        exit;
    }
}
