<?php
/**
 * Pantalla «Scrivot» en el escritorio de WordPress. Una cosa importante por pantalla: sin conexión,
 * el botón para conectar; conectado, el estado del chat y de los productos.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Scrivot_Admin {

	public static function iniciar() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'estilos' ) );
		add_action( 'admin_post_scrivot_mostrar_chat', array( __CLASS__, 'guardar_mostrar_chat' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SCRIVOT_ARCHIVO ), array( __CLASS__, 'enlace_ajustes' ) );
		add_action( 'admin_notices', array( __CLASS__, 'aviso_sin_conectar' ) );
		add_action( 'wp_ajax_scrivot_descartar_aviso', array( __CLASS__, 'descartar_aviso' ) );
	}

	public static function menu() {
		add_menu_page(
			'Scrivot',
			'Scrivot',
			'manage_options',
			'scrivot',
			array( __CLASS__, 'pagina' ),
			'dashicons-format-chat',
			58
		);
	}

	public static function estilos( $pantalla ) {
		if ( 'toplevel_page_scrivot' === $pantalla ) {
			wp_enqueue_style( 'scrivot-admin', SCRIVOT_URL . 'assets/admin.css', array(), SCRIVOT_VERSION );
		}
	}

	public static function enlace_ajustes( $enlaces ) {
		array_unshift( $enlaces, '<a href="' . esc_url( admin_url( 'admin.php?page=scrivot' ) ) . '">' . esc_html__( 'Settings', 'scrivot' ) . '</a>' );
		return $enlaces;
	}

	/**
	 * Recién activado y sin conectar: un solo aviso, solo en la pantalla de plugins y descartable
	 * (directrices de WordPress.org: nada de avisos permanentes en todo el escritorio).
	 */
	public static function aviso_sin_conectar() {
		$pantalla = get_current_screen();
		if ( ! $pantalla || 'plugins' !== $pantalla->id || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( Scrivot_Opciones::conectado() || get_user_meta( get_current_user_id(), 'scrivot_aviso_descartado', true ) ) {
			return;
		}
		$nonce = wp_create_nonce( 'scrivot_descartar_aviso' );
		echo '<div class="notice notice-info is-dismissible" id="scrivot-aviso"><p>' .
			esc_html__( 'Scrivot is installed. Connect it so the chat shows up on your site.', 'scrivot' ) .
			' <a href="' . esc_url( admin_url( 'admin.php?page=scrivot' ) ) . '">' . esc_html__( 'Connect with Scrivot', 'scrivot' ) . '</a></p></div>';
		wp_print_inline_script_tag(
			'document.addEventListener("click",function(e){if(e.target.closest("#scrivot-aviso .notice-dismiss")){' .
			'fetch(' . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ',{method:"POST",credentials:"same-origin",' .
			'headers:{"Content-Type":"application/x-www-form-urlencoded"},body:"action=scrivot_descartar_aviso&_ajax_nonce=' . esc_js( $nonce ) . '"});}});'
		);
	}

	public static function descartar_aviso() {
		check_ajax_referer( 'scrivot_descartar_aviso' );
		if ( current_user_can( 'manage_options' ) ) {
			update_user_meta( get_current_user_id(), 'scrivot_aviso_descartado', 1 );
		}
		wp_send_json_success();
	}

	public static function guardar_mostrar_chat() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'scrivot' ), 403 );
		}
		check_admin_referer( 'scrivot_mostrar_chat' );
		update_option( Scrivot_Opciones::MOSTRAR_CHAT, isset( $_POST['mostrar_chat'] ) ? '1' : '0' );
		wp_safe_redirect( add_query_arg( array( 'page' => 'scrivot', 'scrivot_aviso' => 'guardado' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function pagina() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// De vuelta del panel de Scrivot, o al abrir la página: se pregunta el estado real.
		$error = null;
		if ( '' !== Scrivot_Opciones::sitio() ) {
			$estado = Scrivot_Conexion::refrescar();
			if ( is_wp_error( $estado ) && 'scrivot_no_conectado' !== $estado->get_error_code() ) {
				$error = $estado->get_error_message();
			}
		}
		if ( Scrivot_Opciones::conectado() && Scrivot_Conexion::hay_woocommerce() ) {
			Scrivot_WooCommerce::empujar_si_atascada();
		}
		$conectado = Scrivot_Opciones::conectado();
		$estado    = Scrivot_Opciones::estado();
		// Solo deciden qué aviso mostrar tras una redirección propia; no cambian nada, no llevan nonce.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$aviso   = isset( $_GET['scrivot_aviso'] ) ? sanitize_key( wp_unslash( $_GET['scrivot_aviso'] ) ) : '';
		$detalle = isset( $_GET['scrivot_detalle'] ) ? sanitize_text_field( wp_unslash( $_GET['scrivot_detalle'] ) ) : '';
		$volvio  = isset( $_GET['conectado'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$detalle = sanitize_text_field( rawurldecode( $detalle ) );
		// Una tienda chica termina dentro de la misma petición: no decir «puede tardar» si ya terminó.
		if ( 'sincronizando' === $aviso && empty( Scrivot_Opciones::sync()['en_curso'] ) ) {
			$aviso = 'sincronizado';
		}
		?>
		<div class="wrap scrivot">
			<div class="scrivot-marca">
				<span class="scrivot-orb" aria-hidden="true"></span>
				<h1>Scrivot</h1>
			</div>
			<hr class="wp-header-end" />

			<?php self::avisos( $aviso, $detalle, $error, $volvio, $conectado ); ?>

			<?php if ( ! $conectado ) : ?>
				<div class="scrivot-tarjeta">
					<h2><?php esc_html_e( 'Connect your site with Scrivot', 'scrivot' ); ?></h2>
					<p><?php esc_html_e( 'Your AI agent answers your customers at any time, from the chat on your site.', 'scrivot' ); ?>
					<?php if ( Scrivot_Conexion::hay_woocommerce() ) : ?>
						<?php esc_html_e( 'Since you use WooCommerce, it will also know your products, prices and stock.', 'scrivot' ); ?>
					<?php endif; ?></p>
					<ol class="scrivot-pasos">
						<li><?php esc_html_e( 'Click “Connect with Scrivot”.', 'scrivot' ); ?></li>
						<li><?php esc_html_e( 'Sign in to your Scrivot account (or create one, free for a month) and confirm.', 'scrivot' ); ?></li>
						<li><?php esc_html_e( 'You come back here and the chat is already live on your site.', 'scrivot' ); ?></li>
					</ol>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="scrivot_conectar" />
						<?php wp_nonce_field( 'scrivot_conectar' ); ?>
						<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Connect with Scrivot', 'scrivot' ); ?></button>
					</form>
				</div>
			<?php else : ?>
				<div class="scrivot-tarjeta">
					<p class="scrivot-estado"><span class="scrivot-punto" aria-hidden="true"></span>
						<?php
						printf(
							/* translators: %s: nombre del espacio de trabajo en Scrivot */
							esc_html__( 'Connected to “%s”', 'scrivot' ),
							esc_html( $estado['workspace_name'] ?? '' )
						);
						?>
					</p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="scrivot_mostrar_chat" />
						<?php wp_nonce_field( 'scrivot_mostrar_chat' ); ?>
						<label class="scrivot-interruptor">
							<input type="checkbox" name="mostrar_chat" value="1" <?php checked( Scrivot_Opciones::mostrar_chat() ); ?> onchange="this.form.submit()" />
							<?php esc_html_e( 'Show the chat on my site', 'scrivot' ); ?>
						</label>
						<noscript><button type="submit" class="button"><?php esc_html_e( 'Save', 'scrivot' ); ?></button></noscript>
					</form>
					<?php if ( empty( $estado['widget_token'] ) ) : ?>
						<p class="scrivot-alerta"><?php esc_html_e( 'Your Scrivot account does not have a chat yet. Finish the setup in the Scrivot dashboard and come back to this page.', 'scrivot' ); ?></p>
					<?php endif; ?>
					<p>
						<a class="button button-primary" href="<?php echo esc_url( trailingslashit( $estado['panel_url'] ?? 'https://app.scrivot.cl' ) . 'overview' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the Scrivot dashboard', 'scrivot' ); ?></a>
					</p>
				</div>

				<?php if ( Scrivot_Conexion::hay_woocommerce() ) : ?>
					<?php self::tarjeta_productos(); ?>
				<?php endif; ?>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="scrivot-desconectar" onsubmit="return confirm('<?php echo esc_js( __( 'Disconnect this site from Scrivot? The chat will stop showing.', 'scrivot' ) ); ?>');">
					<input type="hidden" name="action" value="scrivot_desconectar" />
					<?php wp_nonce_field( 'scrivot_desconectar' ); ?>
					<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Disconnect this site', 'scrivot' ); ?></button>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function tarjeta_productos() {
		$sync = Scrivot_Opciones::sync();
		?>
		<div class="scrivot-tarjeta">
			<h2><?php esc_html_e( 'WooCommerce products', 'scrivot' ); ?></h2>
			<p><?php esc_html_e( 'Your agent knows your products, prices and stock, and shares the link to buy. Changes you make in WooCommerce are sent automatically.', 'scrivot' ); ?></p>
			<?php if ( ! empty( $sync['en_curso'] ) ) : ?>
				<p class="scrivot-progreso">
					<?php
					printf(
						/* translators: %d: productos enviados */
						esc_html__( 'Syncing… %d products sent. Reload the page to see the progress.', 'scrivot' ),
						(int) ( $sync['enviados'] ?? 0 )
					);
					?>
				</p>
			<?php elseif ( ! empty( $sync['fin'] ) ) : ?>
				<p>
					<?php
					printf(
						/* translators: 1: productos enviados, 2: fecha */
						esc_html__( 'Last sync: %1$d products, %2$s.', 'scrivot' ),
						(int) ( $sync['enviados'] ?? 0 ),
						esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $sync['fin'] ) )
					);
					?>
				</p>
			<?php endif; ?>
			<?php if ( ! empty( $sync['limitado_por_plan'] ) ) : ?>
				<p class="scrivot-alerta"><?php esc_html_e( 'Your Scrivot plan reached its product limit: some products were not loaded.', 'scrivot' ); ?></p>
			<?php endif; ?>
			<?php if ( ! empty( $sync['mensaje'] ) ) : ?>
				<p class="scrivot-alerta"><?php echo esc_html( $sync['mensaje'] ); ?></p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="scrivot_sincronizar" />
				<?php wp_nonce_field( 'scrivot_sincronizar' ); ?>
				<button type="submit" class="button"><?php esc_html_e( 'Sync products now', 'scrivot' ); ?></button>
			</form>
		</div>
		<?php
	}

	private static function avisos( $aviso, $detalle, $error, $volvio, $conectado ) {
		$mensajes = array(
			'error'        => array( 'error', $detalle ? $detalle : __( 'We could not start the connection. Please try again.', 'scrivot' ) ),
			'desconectado' => array( 'success', __( 'You disconnected this site from Scrivot. The chat no longer shows.', 'scrivot' ) ),
			'guardado'     => array( 'success', __( 'Done, change saved.', 'scrivot' ) ),
			'sincronizando' => array( 'info', __( 'We are sending your products to Scrivot. It may take a few minutes.', 'scrivot' ) ),
			'sincronizado' => array( 'success', __( 'Done: your products are up to date in Scrivot.', 'scrivot' ) ),
		);
		if ( $volvio && $conectado ) {
			$mensajes['volvio'] = array( 'success', __( 'Done! Your site is connected and the chat is now live on your site.', 'scrivot' ) );
			$aviso              = 'volvio';
		} elseif ( $volvio ) {
			$mensajes['volvio'] = array( 'warning', __( 'We cannot see the connection yet. If you confirmed in Scrivot, reload this page in a few seconds.', 'scrivot' ) );
			$aviso              = 'volvio';
		}
		if ( isset( $mensajes[ $aviso ] ) ) {
			printf( '<div class="notice notice-%1$s"><p>%2$s</p></div>', esc_attr( $mensajes[ $aviso ][0] ), esc_html( $mensajes[ $aviso ][1] ) );
		}
		if ( $error ) {
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $error ) );
		}
	}
}
