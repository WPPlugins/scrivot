<?php
/**
 * Llamadas a la API de Scrivot. Las del sitio ya conectado van con su identificación
 * (X-Scrivot-Sitio) y su clave (Authorization: Bearer).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Scrivot_Api {

	/**
	 * @return array|WP_Error Cuerpo JSON decodificado, o el error con un mensaje para mostrar.
	 */
	public static function pedir( $metodo, $ruta, $cuerpo = null, $con_clave = true ) {
		$cabeceras = array(
			'Accept'            => 'application/json',
			'Content-Type'      => 'application/json',
			'X-Scrivot-Version' => SCRIVOT_VERSION,
		);
		if ( $con_clave ) {
			$cabeceras['X-Scrivot-Sitio'] = Scrivot_Opciones::sitio();
			$cabeceras['Authorization']   = 'Bearer ' . Scrivot_Opciones::clave();
		}

		$args = array(
			'method'  => $metodo,
			'timeout' => 30,
			'headers' => $cabeceras,
		);
		if ( null !== $cuerpo ) {
			$args['body'] = wp_json_encode( $cuerpo );
		}

		$respuesta = wp_remote_request( untrailingslashit( SCRIVOT_API_URL ) . $ruta, $args );
		if ( is_wp_error( $respuesta ) ) {
			return new WP_Error( 'scrivot_red', __( 'We could not reach Scrivot. Please try again in a few minutes.', 'scrivot' ) );
		}

		$codigo = wp_remote_retrieve_response_code( $respuesta );
		$datos  = json_decode( wp_remote_retrieve_body( $respuesta ), true );
		if ( $codigo >= 200 && $codigo < 300 ) {
			return is_array( $datos ) ? $datos : array();
		}

		$mensaje = is_array( $datos ) && isset( $datos['message'] ) ? $datos['message'] : '';
		if ( is_array( $mensaje ) ) {
			$mensaje = implode( ' ', $mensaje );
		}
		if ( 401 === $codigo ) {
			return new WP_Error( 'scrivot_no_conectado', __( 'This site is no longer connected to Scrivot. Please connect it again.', 'scrivot' ), array( 'status' => 401 ) );
		}
		return new WP_Error(
			'scrivot_api',
			$mensaje ? $mensaje : __( 'Scrivot returned an error. Please try again in a few minutes.', 'scrivot' ),
			array( 'status' => $codigo )
		);
	}
}
