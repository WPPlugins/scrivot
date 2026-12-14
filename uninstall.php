<?php
/**
 * Al borrar el plugin: se avisa a Scrivot que el sitio se desconecta (el chat deja de aparecer y
 * los productos quedan guardados en Scrivot) y se borra todo lo que el plugin guardó aquí.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$scrivot_sitio = get_option( 'scrivot_sitio' );
$scrivot_clave = get_option( 'scrivot_clave' );
if ( $scrivot_sitio && $scrivot_clave ) {
	$scrivot_api = defined( 'SCRIVOT_API_URL' ) ? SCRIVOT_API_URL : 'https://api.scrivot.cl';
	wp_remote_post(
		untrailingslashit( $scrivot_api ) . '/integrations/wordpress/desconectar',
		array(
			'timeout'  => 10,
			'blocking' => false,
			'headers'  => array(
				'X-Scrivot-Sitio' => $scrivot_sitio,
				'Authorization'   => 'Bearer ' . $scrivot_clave,
				'Content-Type'    => 'application/json',
			),
			'body'     => '{}',
		)
	);
}

foreach ( array( 'scrivot_clave', 'scrivot_sitio', 'scrivot_conectado', 'scrivot_estado', 'scrivot_mostrar_chat', 'scrivot_sync', 'scrivot_sync_vistos' ) as $scrivot_opcion ) {
	delete_option( $scrivot_opcion );
}
wp_clear_scheduled_hook( 'scrivot_refrescar_estado' );
delete_metadata( 'user', 0, 'scrivot_aviso_descartado', '', true );
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( '', array(), 'scrivot' );
}
