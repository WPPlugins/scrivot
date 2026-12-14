<?php
/**
 * Prueba de que este sitio es el que pidió conectarse. Al confirmar en el panel, Scrivot llama a
 * /?rest_route=/scrivot/v1/prueba&intencion=<id> y espera el HMAC del id con el hash de la clave.
 * Sin la clave nadie puede producir la respuesta, así que nadie conecta este dominio por su cuenta.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Scrivot_Rest {

	public static function iniciar() {
		add_action( 'rest_api_init', array( __CLASS__, 'rutas' ) );
	}

	public static function rutas() {
		register_rest_route(
			'scrivot/v1',
			'/prueba',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'prueba' ),
				// Pública a propósito: la llama Scrivot, sin sesión. No revela la clave ni nada del sitio.
				'permission_callback' => '__return_true',
				'args'                => array(
					'intencion' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	public static function prueba( WP_REST_Request $peticion ) {
		$intencion = (string) $peticion->get_param( 'intencion' );
		$clave     = get_option( Scrivot_Opciones::CLAVE );
		if ( ! preg_match( '/^[A-Za-z0-9_-]{16,64}$/', $intencion ) || ! is_string( $clave ) || '' === $clave ) {
			return new WP_REST_Response( array( 'error' => 'sin_conexion_pendiente' ), 404 );
		}
		return new WP_REST_Response(
			array( 'prueba' => hash_hmac( 'sha256', $intencion, hash( 'sha256', $clave ) ) ),
			200
		);
	}
}
