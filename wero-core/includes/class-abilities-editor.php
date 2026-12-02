<?php
/**
 * Abilities di redazione per i progetti (Abilities API, WordPress 6.9+).
 *
 * wero/read-project      lettura completa di un progetto (contenuto raw, campi, categorie, SEO).
 * wero/update-project    aggiornamento di titolo, contenuto, campi della scheda, mondi
 *                        e frase chiave Yoast. Non tocca mai stato, slug, data o autore.
 * wero/migrate-projects  migrazione dal vecchio tipo "progetto" ad articoli con categoria
 *                        (simulazione con dry_run: true). Solo amministratori.
 *
 * Solo per utenti che possono modificare quel progetto (edit_post).
 * Titolo SEO, meta description, Open Graph e X si scrivono con le abilities di Yoast.
 *
 * @package WeroCore
 */

namespace Wero\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Abilities_Editor.
 */
final class Abilities_Editor {

	/** Campi ACF della scheda che si possono scrivere. */
	private const FIELDS = array( 'tipo', 'anno', 'descrizione_breve', 'con' );

	/** Meta Yoast letti (per backup e verifica). */
	private const YOAST_META = array(
		'focuskw'              => '_yoast_wpseo_focuskw',
		'title'                => '_yoast_wpseo_title',
		'metadesc'             => '_yoast_wpseo_metadesc',
		'opengraph_title'      => '_yoast_wpseo_opengraph-title',
		'opengraph_description' => '_yoast_wpseo_opengraph-description',
		'twitter_title'        => '_yoast_wpseo_twitter-title',
		'twitter_description'  => '_yoast_wpseo_twitter-description',
		'focuskeywords'        => '_yoast_wpseo_focuskeywords',
	);

	/**
	 * Hook.
	 */
	public static function register(): void {
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'abilities' ) );
	}

	/**
	 * Il progetto esiste e l'utente può modificarlo.
	 *
	 * @param mixed $input Input dell'ability.
	 */
	public static function can_edit( $input = array() ): bool {
		$id   = is_array( $input ) ? (int) ( $input['id'] ?? 0 ) : 0;
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || ! current_user_can( 'edit_post', $id ) ) {
			return false;
		}
		// Anche i vecchi progetti non ancora migrati (per il backup).
		return Projects::LEGACY_TYPE === $post->post_type || Projects::is_project( $post );
	}

	/**
	 * Yoast SEO Premium attivo (serve per le frasi chiave correlate).
	 */
	private static function yoast_premium(): bool {
		return defined( 'WPSEO_PREMIUM_FILE' ) || class_exists( 'WPSEO_Premium' );
	}

	/**
	 * Dati completi di un progetto.
	 *
	 * @param int $id ID del progetto.
	 * @return array<string, mixed>
	 */
	public static function read( int $id ): array {
		$post   = get_post( $id );
		$fields = array();
		foreach ( self::FIELDS as $name ) {
			$fields[ $name ] = get_post_meta( $id, $name, true );
		}
		$yoast = array();
		foreach ( self::YOAST_META as $key => $meta ) {
			$yoast[ $key ] = (string) get_post_meta( $id, $meta, true );
		}
		$legacy = taxonomy_exists( Projects::LEGACY_TAX ) ? wp_get_object_terms( $id, Projects::LEGACY_TAX, array( 'fields' => 'ids' ) ) : array();
		$cats   = get_the_terms( $id, 'category' );
		$world  = Taxonomies::world_of( $id );

		return array(
			'id'            => $id,
			'post_type'     => $post->post_type,
			'title'         => $post->post_title,
			'status'        => $post->post_status,
			'slug'          => $post->post_name,
			'modified'      => $post->post_modified,
			'content'       => $post->post_content,
			'template'      => (string) get_page_template_slug( $id ),
			'menu_order'    => (int) $post->menu_order,
			'fields'        => $fields,
			'categories'    => is_array( $cats ) ? array_map( static fn( \WP_Term $t ) => array( 'id' => $t->term_id, 'slug' => $t->slug, 'parent' => $t->parent ), $cats ) : array(),
			'world'         => $world ? $world->slug : '',
			'legacy_mondo'  => is_wp_error( $legacy ) ? array() : array_map( 'intval', $legacy ),
			'yoast'         => $yoast,
			'yoast_premium' => self::yoast_premium(),
		);
	}

	/**
	 * Aggiorna un progetto. Solo le chiavi presenti nell'input vengono cambiate.
	 *
	 * @param array<string, mixed> $input Input dell'ability.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function update( array $input ) {
		$id      = (int) $input['id'];
		$changed = array();
		$notes   = array();
		if ( ! Projects::is_project( $id ) ) {
			return new \WP_Error( 'wero_not_migrated', 'Il contenuto non è un articolo della categoria Progetto: esegui prima wero/migrate-projects.' );
		}

		// Campi della scheda (ACF se c'è, altrimenti meta semplici con lo stesso nome).
		foreach ( self::FIELDS as $name ) {
			if ( ! array_key_exists( $name, $input ) ) {
				continue;
			}
			$value = 'anno' === $name ? (int) $input[ $name ] : (string) $input[ $name ];
			if ( function_exists( 'update_field' ) ) {
				update_field( $name, $value, $id );
			} else {
				update_post_meta( $id, $name, $value );
			}
			$changed[] = $name;
		}

		// Mondi (slug delle sottocategorie di Progetto): sostituiscono i mondi attuali.
		// Le altre categorie dell'articolo restano; "Progetto" resta sempre.
		if ( array_key_exists( 'worlds', $input ) ) {
			$root  = Projects::root();
			$valid = array();
			foreach ( Projects::world_terms() as $w ) {
				$valid[ $w->slug ] = $w->term_id;
			}
			$ids = array();
			foreach ( (array) $input['worlds'] as $slug ) {
				if ( ! isset( $valid[ $slug ] ) ) {
					return new \WP_Error( 'wero_bad_world', sprintf( 'Il mondo "%s" non esiste.', $slug ) );
				}
				$ids[] = $valid[ $slug ];
			}
			$keep = array();
			foreach ( (array) get_the_terms( $id, 'category' ) as $t ) {
				if ( $t instanceof \WP_Term && ! Projects::is_project_term( $t ) ) {
					$keep[] = $t->term_id;
				}
			}
			$result = wp_set_object_terms( $id, array_values( array_unique( array_merge( $keep, array( $root->term_id ), $ids ) ) ), 'category', false );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			if ( $ids ) {
				update_post_meta( $id, '_yoast_wpseo_primary_category', $ids[0] );
			}
			$changed[] = 'worlds';
		}

		// Frase chiave Yoast (prima del salvataggio, così Yoast la legge nell'indexable).
		if ( array_key_exists( 'yoast_focuskw', $input ) ) {
			update_post_meta( $id, '_yoast_wpseo_focuskw', wp_slash( (string) $input['yoast_focuskw'] ) );
			$changed[] = 'yoast_focuskw';
		}
		if ( array_key_exists( 'yoast_related', $input ) ) {
			if ( self::yoast_premium() ) {
				$list = array();
				foreach ( (array) $input['yoast_related'] as $kw ) {
					$list[] = array(
						'keyword' => (string) $kw,
						'score'   => 0,
					);
				}
				update_post_meta( $id, '_yoast_wpseo_focuskeywords', wp_slash( wp_json_encode( $list ) ) );
				$changed[] = 'yoast_related';
			} else {
				$notes[] = 'Frasi chiave correlate non salvate: richiedono Yoast SEO Premium.';
			}
		}

		// Titolo e contenuto. Il salvataggio parte comunque, per aggiornare cache e indexable di Yoast.
		$postarr = array( 'ID' => $id );
		if ( array_key_exists( 'title', $input ) ) {
			$postarr['post_title'] = (string) $input['title'];
			$changed[]             = 'title';
		}
		if ( array_key_exists( 'content', $input ) ) {
			$postarr['post_content'] = (string) $input['content'];
			$changed[]               = 'content';
		}
		$saved = wp_update_post( wp_slash( $postarr ), true );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		$out            = self::read( $id );
		$out['changed'] = $changed;
		$out['notes']   = $notes;
		return $out;
	}

	/**
	 * Registrazione.
	 */
	public static function abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		$id_prop = array(
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => 'ID del progetto (post type progetto).',
		);

		wp_register_ability(
			'wero/read-project',
			array(
				'label'               => __( 'Leggi un progetto (redazione)', 'wero-core' ),
				'description'         => __( 'Dati completi di un progetto, anche in bozza o non ancora migrato: titolo, stato, slug, template, contenuto a blocchi (raw), campi della scheda, categorie e mondo, vecchi mondi e meta SEO di Yoast. Per backup e verifiche.', 'wero-core' ),
				'category'            => 'wero',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array( 'id' => $id_prop ),
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => static fn( $input ): array => self::read( (int) $input['id'] ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'meta'                => array(
					'show_in_rest' => true,
					'mcp'          => array( 'public' => true ),
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'wero/update-project',
			array(
				'label'               => __( 'Aggiorna un progetto', 'wero-core' ),
				'description'         => __( 'Aggiorna titolo, contenuto a blocchi, campi della scheda (tipo, anno, descrizione_breve, con), mondi (slug delle sottocategorie di Progetto, sostituiscono quelli attuali) e frase chiave Yoast di un progetto. Cambia solo le chiavi passate; non tocca stato, slug, data o autore. Restituisce i dati aggiornati.', 'wero-core' ),
				'category'            => 'wero',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'id'                => $id_prop,
						'title'             => array( 'type' => 'string' ),
						'content'           => array(
							'type'        => 'string',
							'description' => 'Markup dei blocchi (sostituisce tutto il contenuto).',
						),
						'tipo'              => array( 'type' => 'string' ),
						'anno'              => array(
							'type'    => 'integer',
							'minimum' => 1990,
							'maximum' => 2100,
						),
						'descrizione_breve' => array(
							'type'      => 'string',
							'maxLength' => 400,
						),
						'con'               => array( 'type' => 'string' ),
						'worlds'            => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'Slug dei mondi (es. robotics-intelligence): sostituiscono quelli attuali.',
						),
						'yoast_focuskw'     => array( 'type' => 'string' ),
						'yoast_related'     => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'Frasi chiave correlate (solo con Yoast SEO Premium).',
						),
					),
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => static fn( $input ) => self::update( (array) $input ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'meta'                => array(
					'show_in_rest' => true,
					'mcp'          => array( 'public' => true ),
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => true,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'wero/migrate-projects',
			array(
				'label'               => __( 'Migra i progetti ad articoli', 'wero-core' ),
				'description'         => __( 'Trasforma i vecchi contenuti di tipo "progetto" in articoli nella categoria "Progetto", con i mondi come sottocategorie (copiando stile e ordine); assegna le stesse categorie ai report. Slug, stato, date, campi, template e SEO restano. Con dry_run: true (predefinito) mostra solo cosa farebbe.', 'wero-core' ),
				'category'            => 'wero',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'dry_run' => array(
							'type'    => 'boolean',
							'default' => true,
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => static function ( $input = array() ): array {
					$input = is_array( $input ) ? $input : array();
					return Projects::migrate( false !== ( $input['dry_run'] ?? true ) );
				},
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				'meta'                => array(
					'show_in_rest' => true,
					'mcp'          => array( 'public' => true ),
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => true,
						'idempotent'  => true,
					),
				),
			)
		);
	}
}
