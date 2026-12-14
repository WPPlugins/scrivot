<?php
/**
 * Lo que el plugin guarda en wp_options. La clave del sitio no se carga en cada página (autoload
 * apagado) y nunca se muestra: con ella el sitio se identifica ante Scrivot.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Scrivot_Opciones {

	const CLAVE        = 'scrivot_clave';
	const SITIO        = 'scrivot_sitio';
	const CONECTADO    = 'scrivot_conectado';
	const ESTADO       = 'scrivot_estado';
	const MOSTRAR_CHAT = 'scrivot_mostrar_chat';
	const SYNC         = 'scrivot_sync';

	/** Clave del sitio; la crea si no existe. 32 bytes aleatorios en base64url (43 caracteres). */
	public static function clave() {
		$clave = get_option( self::CLAVE );
		if ( ! is_string( $clave ) || strlen( $clave ) < 40 ) {
			$clave = rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
			update_option( self::CLAVE, $clave, false );
		}
		return $clave;
	}

	/** Una clave nueva (al reconectar): la anterior deja de valer cuando Scrivot confirme la nueva. */
	public static function nueva_clave() {
		delete_option( self::CLAVE );
		return self::clave();
	}

	public static function sitio() {
		return (string) get_option( self::SITIO, '' );
	}

	public static function conectado() {
		return (bool) get_option( self::CONECTADO, false ) && self::sitio() !== '';
	}

	/** Lo último que respondió Scrivot sobre este sitio (token del chat, workspace…). */
	public static function estado() {
		$estado = get_option( self::ESTADO, array() );
		return is_array( $estado ) ? $estado : array();
	}

	public static function mostrar_chat() {
		return get_option( self::MOSTRAR_CHAT, '1' ) === '1';
	}

	public static function sync() {
		$sync = get_option( self::SYNC, array() );
		return is_array( $sync ) ? $sync : array();
	}

	public static function guardar_sync( array $datos ) {
		update_option( self::SYNC, array_merge( self::sync(), $datos ), false );
	}

	public static function borrar_todo() {
		foreach ( array( self::CLAVE, self::SITIO, self::CONECTADO, self::ESTADO, self::MOSTRAR_CHAT, self::SYNC ) as $opcion ) {
			delete_option( $opcion );
		}
	}
}
