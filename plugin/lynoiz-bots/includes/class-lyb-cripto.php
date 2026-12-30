<?php
defined('ABSPATH') || exit;

/** Cifra las claves guardadas, para que no queden legibles en la base de datos ni en un respaldo. */
class LYB_Cripto {
    private static function llave() {
        return hash('sha256', wp_salt('auth') . '|lynoiz-bots', true);
    }

    public static function cifrar($texto) {
        $texto = (string) $texto;
        if ($texto === '') {
            return '';
        }
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return 'c1:' . base64_encode($nonce . sodium_crypto_secretbox($texto, $nonce, self::llave()));
    }

    /** Devuelve '' si no se puede abrir (por ejemplo, si el sitio cambió sus llaves): habrá que reingresar la clave. */
    public static function abrir($guardado) {
        if (!is_string($guardado) || strpos($guardado, 'c1:') !== 0) {
            return '';
        }
        $crudo = base64_decode(substr($guardado, 3), true);
        if ($crudo === false || strlen($crudo) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return '';
        }
        $largo = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        $texto = sodium_crypto_secretbox_open(substr($crudo, $largo), substr($crudo, 0, $largo), self::llave());
        return $texto === false ? '' : $texto;
    }
}
