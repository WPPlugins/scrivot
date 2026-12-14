<?php
/**
 * Conectar, refrescar y desconectar el sitio.
 *
 * 1. «Conectar con Scrivot» crea una clave nueva y le pide a Scrivot un enlace de conexión.
 * 2. La persona confirma en el panel de Scrivot (con su sesión) y vuelve aquí con ?conectado=1.
 * 3. El plugin le pregunta a Scrivot su estado: si quedó conectado, guarda el token del chat y, con
 *    WooCommerce, carga los productos.
 * Una vez al día se refresca el estado, por si cambió el token del chat.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Scrivot_Conexion {

	const EVENTO_DIARIO = 'scrivot_refrescar_estado';

	public static function iniciar() {
		add_action( 'admin_post_scrivot_conectar', array( __CLASS__, 'conectar' ) );
		add_action( 'admin_post_scrivot_desconectar', array( __CLASS__, 'desconectar' ) );
		add_action( self::EVENTO_DIARIO, array( __CLASS__, 'refrescar' ) );
		add_action(
			'init',
			function () {
				if ( Scrivot_Opciones::conectado() && ! wp_next_scheduled( self::EVENTO_DIARIO ) ) {
					wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::EVENTO_DIARIO );
				}
			}
		);
	}

	public static function conectar() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'scrivot' ), 403 );
		}
		check_admin_referer( 'scrivot_conectar' );

		$respuesta = Scrivot_Api::pedir(
			'POST',
			'/integrations/wordpress/intenciones',
			array(
				'url'         => home_url(),
				'nombre'      => get_bloginfo( 'name' ),
				'woocommerce' => self::hay_woocommerce(),
				'moneda'      => self::hay_woocommerce() ? get_woocommerce_currency() : null,
				'clave'       => Scrivot_Opciones::nueva_clave(),
				'version'     => SCRIVOT_VERSION,
			),
			false
		);
		if ( is_wp_error( $respuesta ) || empty( $respuesta['url'] ) || empty( $respuesta['sitio'] ) ) {
			self::volver( 'error', is_wp_error( $respuesta ) ? $respuesta->get_error_message() : '' );
		}

		update_option( Scrivot_Opciones::SITIO, sanitize_text_field( $respuesta['sitio'] ), false );
		update_option( Scrivot_Opciones::CONECTADO, false, false );
		// Al panel de Scrivot: es otro dominio, por eso wp_redirect y no wp_safe_redirect.
		wp_redirect( esc_url_raw( $respuesta['url'] ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}

	/**
	 * Le pregunta a Scrivot si el sitio está conectado y guarda el token del chat.
	 *
	 * @return array|WP_Error
	 */
	public static function refrescar() {
		if ( '' === Scrivot_Opciones::sitio() ) {
			return new WP_Error( 'scrivot_sin_sitio', __( 'This site is not connected to Scrivot yet.', 'scrivot' ) );
		}
		$estado = Scrivot_Api::pedir( 'GET', '/integrations/wordpress/sitio' );
		if ( is_wp_error( $estado ) ) {
			if ( 'scrivot_no_conectado' === $estado->get_error_code() ) {
				update_option( Scrivot_Opciones::CONECTADO, false, false );
			}
			return $estado;
		}
		$era = Scrivot_Opciones::conectado();
		update_option( Scrivot_Opciones::ESTADO, $estado, false );
		update_option( Scrivot_Opciones::CONECTADO, ! empty( $estado['vinculada'] ), false );

		// Recién conectado con WooCommerce: se cargan los productos.
		if ( ! $era && ! empty( $estado['vinculada'] ) && self::hay_woocommerce() ) {
			// En línea si es una persona mirando la pantalla; desde el cron, a la cola.
			Scrivot_WooCommerce::sincronizar_todo( is_admin() && ! wp_doing_cron() );
		}
		return $estado;
	}

	public static function desconectar() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'scrivot' ), 403 );
		}
		check_admin_referer( 'scrivot_desconectar' );
		if ( Scrivot_Opciones::conectado() ) {
			Scrivot_Api::pedir( 'POST', '/integrations/wordpress/desconectar', array() );
		}
		self::olvidar();
		self::volver( 'desconectado' );
	}

	/** Se apaga el plugin: deja de mostrar el chat, pero el sitio sigue conectado si lo reactivan. */
	public static function al_desactivar() {
		wp_clear_scheduled_hook( self::EVENTO_DIARIO );
	}

	public static function olvidar() {
		wp_clear_scheduled_hook( self::EVENTO_DIARIO );
		Scrivot_Opciones::borrar_todo();
	}

	public static function hay_woocommerce() {
		return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_products' );
	}

	private static function volver( $aviso, $mensaje = '' ) {
		$url = add_query_arg(
			array_filter(
				array(
					'page'           => 'scrivot',
					'scrivot_aviso'  => $aviso,
					'scrivot_detalle' => $mensaje ? rawurlencode( mb_substr( $mensaje, 0, 200 ) ) : null,
				)
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}
}
