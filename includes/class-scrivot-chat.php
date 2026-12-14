<?php
/**
 * El chat de Scrivot en el sitio: el mismo script que se pega a mano en cualquier web
 * (widget.js?jwt=…), puesto solo. El token del chat es público por diseño: va en el HTML.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Scrivot_Chat {

	public static function iniciar() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'cargar' ) );
	}

	public static function cargar() {
		if ( ! Scrivot_Opciones::conectado() || ! Scrivot_Opciones::mostrar_chat() ) {
			return;
		}
		$estado = Scrivot_Opciones::estado();
		$token  = isset( $estado['widget_token'] ) ? (string) $estado['widget_token'] : '';
		$base   = isset( $estado['widget_url'] ) ? (string) $estado['widget_url'] : '';
		if ( '' === $token || ! self::url_segura( $base ) ) {
			return;
		}
		$src = add_query_arg( 'jwt', rawurlencode( $token ), untrailingslashit( $base ) . '/widget.js' );
		wp_enqueue_script(
			'scrivot-chat',
			$src,
			array(),
			SCRIVOT_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'async',
			)
		);
	}

	/**
	 * El script del chat solo se carga por HTTPS: por HTTP alguien en la red podría cambiarlo.
	 * Para probar contra un servidor local sin TLS, define SCRIVOT_PERMITIR_HTTP en wp-config.php.
	 *
	 * @param string $url URL base del chat que entrega Scrivot.
	 * @return bool
	 */
	private static function url_segura( $url ) {
		if ( 'https' === wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			return true;
		}
		return defined( 'SCRIVOT_PERMITIR_HTTP' ) && SCRIVOT_PERMITIR_HTTP && 'http' === wp_parse_url( $url, PHP_URL_SCHEME );
	}
}
