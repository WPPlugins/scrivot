<?php
/**
 * Productos de WooCommerce → catálogo del agente de Scrivot.
 *
 * - Carga completa (al conectar o con «Sincronizar ahora»): por páginas de 50 en segundo plano con
 *   Action Scheduler (viene con WooCommerce), y al final se le pasa a Scrivot la lista de ids para
 *   que oculte lo que ya no existe.
 * - Cambios sueltos: al crear, editar, mandar a la papelera o restaurar un producto se envía solo
 *   ese; al borrarlo para siempre se borra también en Scrivot.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Scrivot_WooCommerce {

	const POR_PAGINA        = 50;
	const ACCION_PAGINA     = 'scrivot_sync_pagina';
	const ACCION_PRODUCTO   = 'scrivot_sync_producto';
	const ACCION_BORRAR     = 'scrivot_borrar_producto';
	const GRUPO             = 'scrivot';
	const OPCION_VISTOS     = 'scrivot_sync_vistos';

	public static function iniciar() {
		add_action( self::ACCION_PAGINA, array( __CLASS__, 'sincronizar_pagina' ), 10, 1 );
		add_action( self::ACCION_PRODUCTO, array( __CLASS__, 'sincronizar_producto' ), 10, 1 );
		add_action( self::ACCION_BORRAR, array( __CLASS__, 'borrar_producto' ), 10, 1 );

		add_action( 'woocommerce_new_product', array( __CLASS__, 'encolar_producto' ), 20, 1 );
		add_action( 'woocommerce_update_product', array( __CLASS__, 'encolar_producto' ), 20, 1 );
		add_action( 'woocommerce_update_product_variation', array( __CLASS__, 'encolar_variacion' ), 20, 1 );
		add_action( 'woocommerce_product_set_stock_status', array( __CLASS__, 'encolar_producto' ), 20, 1 );
		add_action( 'trashed_post', array( __CLASS__, 'encolar_si_es_producto' ), 20, 1 );
		add_action( 'untrashed_post', array( __CLASS__, 'encolar_si_es_producto' ), 20, 1 );
		add_action( 'before_delete_post', array( __CLASS__, 'al_borrar_post' ), 20, 1 );
		add_action( 'admin_post_scrivot_sincronizar', array( __CLASS__, 'desde_el_boton' ) );
	}

	private static function activo() {
		return Scrivot_Conexion::hay_woocommerce() && Scrivot_Opciones::conectado() && function_exists( 'as_enqueue_async_action' );
	}

	// ── Carga completa ──────────────────────────────────────────────────────

	/**
	 * @param bool $en_linea Procesa ya la primera página (dentro de esta misma petición) y deja el
	 *                       resto a la cola. Así se ve avanzar aunque la cola del hosting esté lenta.
	 */
	public static function sincronizar_todo( $en_linea = false ) {
		if ( ! self::activo() ) {
			return;
		}
		as_unschedule_all_actions( self::ACCION_PAGINA, array(), self::GRUPO );
		update_option( self::OPCION_VISTOS, array(), false );
		Scrivot_Opciones::guardar_sync(
			array(
				'en_curso'   => true,
				'inicio'     => time(),
				'enviados'   => 0,
				'creados'    => 0,
				'actualizados' => 0,
				'errores'    => 0,
				'limitado_por_plan' => false,
				'mensaje'    => '',
				'pagina'     => 1,
				'actualizado' => time(),
			)
		);
		if ( $en_linea ) {
			self::sincronizar_pagina( 1 );
		} else {
			as_enqueue_async_action( self::ACCION_PAGINA, array( 'pagina' => 1 ), self::GRUPO );
		}
	}

	/**
	 * La cola de fondo depende de que WordPress pueda llamarse a sí mismo (WP-Cron), y en algunos
	 * hostings eso falla. Si la carga lleva más de un minuto sin avanzar, al abrir la pantalla de
	 * Scrivot se procesa la página pendiente aquí mismo.
	 */
	public static function empujar_si_atascada() {
		$sync = Scrivot_Opciones::sync();
		if ( empty( $sync['en_curso'] ) || ! self::activo() ) {
			return;
		}
		if ( time() - (int) ( $sync['actualizado'] ?? 0 ) < MINUTE_IN_SECONDS ) {
			return;
		}
		as_unschedule_all_actions( self::ACCION_PAGINA, array(), self::GRUPO );
		self::sincronizar_pagina( (int) ( $sync['pagina'] ?? 1 ) );
	}

	public static function desde_el_boton() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'scrivot' ), 403 );
		}
		check_admin_referer( 'scrivot_sincronizar' );
		self::sincronizar_todo( true );
		wp_safe_redirect( add_query_arg( array( 'page' => 'scrivot', 'scrivot_aviso' => 'sincronizando' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function sincronizar_pagina( $pagina ) {
		if ( ! self::activo() ) {
			return;
		}
		$pagina    = max( 1, (int) $pagina );
		$productos = wc_get_products(
			array(
				'status'  => array( 'publish', 'draft', 'pending', 'private' ),
				'limit'   => self::POR_PAGINA,
				'page'    => $pagina,
				'orderby' => 'ID',
				'order'   => 'ASC',
				'type'    => array( 'simple', 'variable', 'grouped', 'external' ),
			)
		);

		$lote = array();
		$ids  = array();
		foreach ( $productos as $producto ) {
			$lote[] = self::a_scrivot( $producto );
			$ids[]  = $producto->get_id();
		}

		if ( $lote ) {
			$resumen = Scrivot_Api::pedir( 'POST', '/integrations/wordpress/productos', array( 'productos' => $lote ) );
			if ( is_wp_error( $resumen ) ) {
				Scrivot_Opciones::guardar_sync( array( 'en_curso' => false, 'mensaje' => $resumen->get_error_message() ) );
				return;
			}
			$sync = Scrivot_Opciones::sync();
			Scrivot_Opciones::guardar_sync(
				array(
					'actualizado'       => time(),
					'enviados'          => (int) ( $sync['enviados'] ?? 0 ) + count( $lote ),
					'creados'           => (int) ( $sync['creados'] ?? 0 ) + (int) ( $resumen['creados'] ?? 0 ),
					'actualizados'      => (int) ( $sync['actualizados'] ?? 0 ) + (int) ( $resumen['actualizados'] ?? 0 ),
					'errores'           => (int) ( $sync['errores'] ?? 0 ) + (int) ( $resumen['errores'] ?? 0 ),
					'limitado_por_plan' => ! empty( $sync['limitado_por_plan'] ) || ! empty( $resumen['limitado_por_plan'] ),
				)
			);
			$vistos = get_option( self::OPCION_VISTOS, array() );
			update_option( self::OPCION_VISTOS, array_merge( is_array( $vistos ) ? $vistos : array(), $ids ), false );
		}

		if ( count( $productos ) === self::POR_PAGINA ) {
			Scrivot_Opciones::guardar_sync( array( 'pagina' => $pagina + 1, 'actualizado' => time() ) );
			as_enqueue_async_action( self::ACCION_PAGINA, array( 'pagina' => $pagina + 1 ), self::GRUPO );
			return;
		}

		// Última página: Scrivot oculta lo de este sitio que ya no está en la lista.
		$vistos = get_option( self::OPCION_VISTOS, array() );
		if ( is_array( $vistos ) && $vistos ) {
			Scrivot_Api::pedir( 'POST', '/integrations/wordpress/productos/conciliar', array( 'ids_presentes' => array_values( $vistos ) ) );
		}
		delete_option( self::OPCION_VISTOS );
		Scrivot_Opciones::guardar_sync( array( 'en_curso' => false, 'fin' => time(), 'mensaje' => '' ) );
	}

	// ── Cambios sueltos ────────────────────────────────────────────────────

	public static function encolar_producto( $producto_id ) {
		if ( ! self::activo() ) {
			return;
		}
		$id   = (int) ( is_object( $producto_id ) ? $producto_id->get_id() : $producto_id );
		$args = array( 'id' => $id );
		// Guardar un producto dispara varios hooks: se envía una sola vez.
		if ( $id && ! as_has_scheduled_action( self::ACCION_PRODUCTO, $args, self::GRUPO ) ) {
			as_enqueue_async_action( self::ACCION_PRODUCTO, $args, self::GRUPO );
		}
	}

	public static function encolar_variacion( $variacion_id ) {
		$padre = wp_get_post_parent_id( (int) $variacion_id );
		if ( $padre ) {
			self::encolar_producto( $padre );
		}
	}

	public static function encolar_si_es_producto( $post_id ) {
		if ( 'product' === get_post_type( $post_id ) ) {
			self::encolar_producto( $post_id );
		}
	}

	public static function sincronizar_producto( $id ) {
		if ( ! self::activo() ) {
			return;
		}
		$producto = wc_get_product( (int) $id );
		if ( ! $producto || $producto->is_type( 'variation' ) ) {
			return;
		}
		$dato = self::a_scrivot( $producto );
		if ( 'trash' === get_post_status( $producto->get_id() ) ) {
			$dato['estado'] = 'trash';
		}
		Scrivot_Api::pedir( 'POST', '/integrations/wordpress/productos', array( 'productos' => array( $dato ) ) );
	}

	public static function al_borrar_post( $post_id ) {
		if ( self::activo() && 'product' === get_post_type( $post_id ) ) {
			as_enqueue_async_action( self::ACCION_BORRAR, array( 'id' => (int) $post_id ), self::GRUPO );
		}
	}

	public static function borrar_producto( $id ) {
		if ( self::activo() ) {
			Scrivot_Api::pedir( 'DELETE', '/integrations/wordpress/productos/' . (int) $id );
		}
	}

	// ── Formato ─────────────────────────────────────────────────────────────

	/**
	 * Lo que Scrivot necesita de un producto. La descripción va en HTML (Scrivot la limpia) y
	 * recortada; las variantes con su nombre, precio y stock.
	 *
	 * @param WC_Product $producto
	 */
	public static function a_scrivot( $producto ) {
		$id      = $producto->get_id();
		$imagen  = $producto->get_image_id() ? wp_get_attachment_image_url( $producto->get_image_id(), 'medium' ) : '';
		// Sin la categoría por defecto («Sin categorizar»): no le dice nada al agente.
		$por_defecto = (int) get_option( 'default_product_cat', 0 );
		$cats        = array();
		$terminos    = get_the_terms( $id, 'product_cat' );
		if ( is_array( $terminos ) ) {
			foreach ( $terminos as $termino ) {
				if ( (int) $termino->term_id !== $por_defecto ) {
					$cats[] = $termino->name;
				}
			}
		}
		$dato    = array(
			'id'                => $id,
			'nombre'            => $producto->get_name(),
			'descripcion'       => self::recortar( $producto->get_description(), 4000 ),
			'descripcion_corta' => self::recortar( $producto->get_short_description(), 2000 ),
			'estado'            => $producto->get_status(),
			'visible'           => 'hidden' !== $producto->get_catalog_visibility(),
			'enlace'            => get_permalink( $id ),
			'precio'            => $producto->get_price(),
			'precio_normal'     => $producto->get_regular_price(),
			'en_stock'          => $producto->is_in_stock(),
			'sku'               => $producto->get_sku(),
			'categorias'        => $cats,
			'imagen'            => $imagen ? $imagen : '',
			'variantes'         => array(),
		);

		if ( $producto->is_type( 'variable' ) ) {
			foreach ( array_slice( $producto->get_children(), 0, 100 ) as $hijo_id ) {
				$variacion = wc_get_product( $hijo_id );
				if ( ! $variacion || 'publish' !== $variacion->get_status() ) {
					continue;
				}
				$dato['variantes'][] = array(
					'nombre'   => wc_get_formatted_variation( $variacion, true, false, false ),
					'precio'   => $variacion->get_price(),
					'en_stock' => $variacion->is_in_stock(),
				);
			}
		}
		return $dato;
	}

	private static function recortar( $html, $max ) {
		$html = (string) $html;
		return function_exists( 'mb_substr' ) ? mb_substr( $html, 0, $max ) : substr( $html, 0, $max );
	}
}
