<?php
/**
 * Mondi (Robotics Intelligence, Conversation & Events, Language & Design).
 *
 * Dalla 0.3.0 i mondi sono le sottocategorie della categoria "Progetto" (vedi Projects).
 * La vecchia tassonomia "mondo" resta registrata, nascosta, solo per la migrazione
 * e come copia dei dati di prima.
 *
 * @package WeroCore
 */

namespace Wero\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Tassonomie.
 */
final class Taxonomies {

	/**
	 * Hook.
	 */
	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'register_taxonomies' ) );
	}

	/**
	 * Registrazione.
	 */
	public static function register_taxonomies(): void {
		register_taxonomy(
			Projects::LEGACY_TAX,
			array( 'post', Projects::LEGACY_TYPE, 'report' ),
			array(
				'labels'             => array(
					'name'          => __( 'Mondi', 'wero-core' ),
					'singular_name' => __( 'Mondo', 'wero-core' ),
					'menu_name'     => __( 'Mondi', 'wero-core' ),
					'all_items'     => __( 'Tutti i mondi', 'wero-core' ),
					'edit_item'     => __( 'Modifica mondo', 'wero-core' ),
					'add_new_item'  => __( 'Nuovo mondo', 'wero-core' ),
					'search_items'  => __( 'Cerca mondi', 'wero-core' ),
					'not_found'     => __( 'Nessun mondo', 'wero-core' ),
				),
				'description'        => __( 'Vecchi mondi (prima della 0.3.0). Ora i mondi sono le sottocategorie di “Progetto”.', 'wero-core' ),
				'public'             => false,
				'publicly_queryable' => false,
				'show_ui'            => false,
				'show_in_rest'       => false,
				'show_admin_column'  => false,
				'hierarchical'       => true,
				'rewrite'            => false,
			)
		);
	}

	/**
	 * Mondi ordinati per il campo "ordine" (poi per nome).
	 *
	 * @return \WP_Term[]
	 */
	public static function worlds(): array {
		$terms = Projects::world_terms();
		usort(
			$terms,
			static function ( \WP_Term $a, \WP_Term $b ): int {
				$oa = (int) Fields::term( $a, 'ordine', 0 );
				$ob = (int) Fields::term( $b, 'ordine', 0 );
				return 0 !== ( $oa <=> $ob ) ? ( $oa <=> $ob ) : strcmp( $a->name, $b->name );
			}
		);
		return $terms;
	}

	/**
	 * Mondo di un contenuto (progetto o report): la sua prima sottocategoria di "Progetto".
	 * Se c'è una categoria principale di Yoast tra i mondi, vale quella.
	 *
	 * @param int $post_id Contenuto.
	 */
	public static function world_of( int $post_id ): ?\WP_Term {
		$terms = get_the_terms( $post_id, 'category' );
		if ( ! is_array( $terms ) ) {
			return null;
		}
		$root    = Projects::root();
		$primary = (int) get_post_meta( $post_id, '_yoast_wpseo_primary_category', true );
		$worlds  = array_values( array_filter( $terms, static fn( \WP_Term $t ): bool => $root && (int) $t->parent === $root->term_id ) );
		foreach ( $worlds as $w ) {
			if ( $w->term_id === $primary ) {
				return $w;
			}
		}
		return $worlds[0] ?? null;
	}
}
