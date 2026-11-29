<?php
defined( 'ABSPATH' ) || exit;

/**
 * Encrypts provider credentials at rest. Define WOO_AI_VISION_ENCRYPTION_KEY
 * in wp-config.php for a stable dedicated key; otherwise WordPress AUTH salt is used.
 */
class Woo_AI_Vision_Secrets {
    const PREFIX = 'v1:';

    private static function key() {
        $source = defined( 'WOO_AI_VISION_ENCRYPTION_KEY' ) && WOO_AI_VISION_ENCRYPTION_KEY
            ? (string) WOO_AI_VISION_ENCRYPTION_KEY
            : ( function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : '' );
        if ( $source === '' ) {
            return false;
        }
        return hash( 'sha256', 'woo-ai-vision-publisher|' . $source, true );
    }

    public static function encrypt( $plain ) {
        if ( ! function_exists( 'openssl_encrypt' ) || ! function_exists( 'random_bytes' ) ) {
            return new WP_Error( 'woo_ai_crypto_unavailable', 'تعذر تشفير مفاتيح API: امتداد OpenSSL أو random_bytes غير متاح.' );
        }
        $key = self::key();
        if ( $key === false ) {
            return new WP_Error( 'woo_ai_crypto_key_missing', 'مفتاح تشفير الإضافة غير متاح. تحقق من WordPress salts أو WOO_AI_VISION_ENCRYPTION_KEY.' );
        }
        try {
            $nonce = random_bytes( 12 );
        } catch ( Throwable $e ) {
            return new WP_Error( 'woo_ai_crypto_random_failed', 'تعذر إنشاء قيمة آمنة لتشفير المفتاح.' );
        }
        $tag = '';
        $ciphertext = openssl_encrypt( (string) $plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag );
        if ( $ciphertext === false || strlen( $tag ) !== 16 ) {
            return new WP_Error( 'woo_ai_crypto_encrypt_failed', 'فشل تشفير مفتاح API.' );
        }
        return self::PREFIX . base64_encode( $nonce . $tag . $ciphertext );
    }

    public static function decrypt( $stored, $option_name = '' ) {
        $stored = (string) $stored;
        if ( strpos( $stored, self::PREFIX ) !== 0 ) {
            // Legacy plaintext: return it and migrate it to encrypted storage.
            if ( $stored !== '' ) {
                $encrypted = self::encrypt( $stored );
                if ( ! is_wp_error( $encrypted ) ) {
                    if ( $option_name !== '' ) { update_option( $option_name, $encrypted, false ); }
                }
            }
            return $stored;
        }
        if ( ! function_exists( 'openssl_decrypt' ) ) {
            return '';
        }
        $key = self::key();
        $raw = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true );
        if ( $key === false || $raw === false || strlen( $raw ) < 29 ) {
            return '';
        }
        $nonce = substr( $raw, 0, 12 );
        $tag = substr( $raw, 12, 16 );
        $ciphertext = substr( $raw, 28 );
        $plain = openssl_decrypt( $ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag );
        return is_string( $plain ) ? $plain : '';
    }

    public static function get( $option_name ) {
        return self::decrypt( get_option( $option_name, '' ), $option_name );
    }

    public static function set( $option_name, $plain ) {
        $plain = trim( (string) $plain );
        if ( $plain === '' ) {
            return true;
        }
        $encrypted = self::encrypt( $plain );
        if ( is_wp_error( $encrypted ) ) {
            return $encrypted;
        }
        update_option( $option_name, $encrypted, false );
        return true;
    }
}
