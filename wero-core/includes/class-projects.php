<?php
/**
 * Progetti come articoli normali (dalla 0.3.0).
 *
 * Un progetto è un articolo (post) nella categoria "Progetto". I tre mondi
 * (Robotics Intelligence, Conversation & Events, Language & Design) sono le
 * sottocategorie di "Progetto"; anche i report usano le stesse categorie.
 *
 * Qui stanno:
 * - le funzioni comuni (is_project, query, mondi, link all'archivio);
 * - i template: single-progetto per gli articoli-progetto, category-progetto
 *   per l'archivio dei progetti e dei mondi;
 * - i filtri per mondo nell'archivio (gruppo con classe wero-project-filters nel template);
 * - i redirect 301 dai vecchi indirizzi /progetti/ e /progetti/{slug}/;
 * - la migrazione dal vecchio tipo di contenuto "progetto" e dalla tassonomia "mondo".
 *
 * @package WeroCore
 */

namespace Wero\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Projects.
 */
final class Projects {

	/** Slug della categoria radice. */
	public const CATEGORY = 'progetto';

	/** Vecchio tipo di contenuto e vecchia tassonomia (solo per la migrazione). */
	public const LEGACY_TYPE = 'progetto';
	public const LEGACY_TAX  = 'mondo';

	/** Opzione: ID della categoria radice (resta valido se il nome o lo slug della categoria cambiano). */
	public const ROOT_OPTION = 'wero_projects_root';

	/** Slug dei mondi (sottocategorie della radice), per ritrovare la radice se lo slug è cambiato. */
	private const WORLD_SLUGS = array( 'robotics-intelligence', 'conversation-events', 'language-design' );

	/** Opzione: data della migrazione. */
	public const MIGRATED = 'wero_projects_migrated';

	/**
	 * Hook.
	 */
	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'report_categories' ), 11 );
		add_action( 'init', array( __CLASS__, 'post_supports' ), 11 );
		add_filter( 'single_template_hierarchy', array( __CLASS__, 'single_templates' ) );
		add_filter( 'category_template_hierarchy', array( __CLASS__, 'category_templates' ) );
		add_action( 'template_redirect', array( __CLASS__, 'legacy_redirect' ), 1 );
		add_action( 'init', array( __CLASS__, 'maybe_flush' ), 99 );
		add_filter( 'render_block_core/group', array( __CLASS__, 'filters' ), 10, 2 );
		add_filter( 'render_block_core/query', array( __CLASS__, 'filters_fallback' ), 10, 3 );
		add_action( 'delete_category', array( __CLASS__, 'forget_root' ) );
		add_filter( 'acf/load_field/key=field_2a282c3e70b29', array( __CLASS__, 'report_relation_field' ) );
		add_filter( 'render_block_core/post-excerpt', array( __CLASS__, 'maybe_hide_excerpt' ), 10, 3 );
	}

	/**
	 * Riassunto sotto il titolo: non compare se nell'articolo è attivo "Nascondi il riassunto".
	 *
	 * @param string                $content  Markup del riassunto.
	 * @param array<string, mixed>  $block    Blocco.
	 * @param \WP_Block|null        $instance Istanza (contesto postId).
	 */
	public static function maybe_hide_excerpt( string $content, array $block, $instance = null ): string {
		$id = (int) ( $instance->context['postId'] ?? get_the_ID() );
		if ( ! $id || ! is_singular() || get_queried_object_id() !== $id ) {
			return $content;
		}
		return Fields::post( $id, 'nascondi_riassunto', false ) ? '' : $content;
	}

	/** @var bool Filtri già stampati nella pagina. */
	private static bool $filters_done = false;

	/**
	 * Se il template dell'archivio non ha il gruppo dei filtri (tema non aggiornato o template
	 * modificato nell'editor del sito), stampa i filtri sopra il loop principale dei progetti.
	 *
	 * @param string               $content Markup del loop.
	 * @param array<string, mixed> $block   Blocco.
	 */
	public static function filters_fallback( string $content, array $block, $instance = null ): string {
		if ( self::$filters_done || ! self::is_project_archive() || empty( $block['attrs']['query']['inherit'] ) ) {
			return $content;
		}
		$css = '<style id="wero-project-filters-css">.wero-project-filters{display:flex;flex-wrap:wrap;gap:10px;margin:0 0 32px}'
			. '.wero-chip{display:inline-flex;align-items:center;border:1.5px solid var(--wp--preset--color--ink,#15121a);background:transparent;color:var(--wp--preset--color--ink,#15121a);border-radius:999px;padding:9px 18px;text-decoration:none;font-size:14px;font-weight:600;transition:background .2s,color .2s,border-color .2s}'
			. '.wero-chip:hover,.wero-chip:focus-visible{border-color:var(--wp--preset--color--magenta,#ff00c7);color:var(--wp--preset--color--magenta,#ff00c7);background:rgba(255,0,199,.07)}'
			. '.wero-chip.is-on,.wero-chip.is-on:hover{background:var(--wp--preset--gradient--wero,linear-gradient(90deg,#ff3f7a,#ff00c7));border-color:transparent;color:#fff}</style>';
		return $css . self::filters( '', array( 'attrs' => array( 'className' => 'wero-project-filters' ) ) ) . $content;
	}

	/**
	 * Filtri per mondo: il gruppo con classe "wero-project-filters" (template dell'archivio)
	 * diventa una fila di pulsanti "Tutti" + un pulsante per mondo, con quello attivo acceso.
	 * Sono link agli archivi delle categorie: funzionano senza JavaScript e si possono condividere.
	 *
	 * @param string               $content Markup del gruppo.
	 * @param array<string, mixed> $block   Blocco.
	 */
	public static function filters( string $content, array $block ): string {
		if ( ! str_contains( (string) ( $block['attrs']['className'] ?? '' ), 'wero-project-filters' ) ) {
			return $content;
		}
		$root = self::root();
		if ( ! $root ) {
			return '';
		}
		$current = is_category() ? get_queried_object_id() : 0;
		$items   = array( array( __( 'Tutti', 'wero-core' ), get_category_link( $root ), $current === $root->term_id || ! $current ) );
		foreach ( Taxonomies::worlds() as $w ) {
			if ( $w->count < 1 && $current !== $w->term_id ) {
				continue;
			}
			$items[] = array( $w->name, get_category_link( $w ), $current === $w->term_id );
		}
		$html = '';
		foreach ( $items as $it ) {
			$html .= sprintf(
				'<a class="wero-chip%1$s" href="%2$s"%3$s>%4$s</a>',
				$it[2] ? ' is-on' : '',
				esc_url( (string) $it[1] ),
				$it[2] ? ' aria-current="page"' : '',
				esc_html( wp_specialchars_decode( $it[0] ) )
			);
		}
		self::$filters_done = true;
		return '<nav class="wero-project-filters" aria-label="' . esc_attr__( 'Filtra i progetti per mondo', 'wero-core' ) . '">' . $html . '</nav>';
	}

	/* ---------- categorie ---------- */

	/** @var \WP_Term|null|false Radice già cercata in questa richiesta (false = non ancora). */
	private static $root = false;

	/**
	 * Categoria radice dei progetti ("Progetto", anche se rinominata o con slug diverso).
	 * La cerca per ID salvato, poi per slug "progetto", poi come genitore dei mondi; quando
	 * la trova ne salva l'ID, così rinominarla dalla bacheca non rompe archivio, sfera e link.
	 */
	public static function root(): ?\WP_Term {
		if ( false !== self::$root ) {
			return self::$root;
		}
		$found = null;
		$id    = (int) get_option( self::ROOT_OPTION, 0 );
		if ( $id ) {
			$t     = get_term( $id, 'category' );
			$found = $t instanceof \WP_Term ? $t : null;
		}
		if ( ! $found ) {
			$t     = get_term_by( 'slug', self::CATEGORY, 'category' );
			$found = $t instanceof \WP_Term ? $t : null;
		}
		if ( ! $found ) {
			foreach ( self::WORLD_SLUGS as $slug ) {
				$w = get_term_by( 'slug', $slug, 'category' );
				if ( $w instanceof \WP_Term && $w->parent ) {
					$t = get_term( (int) $w->parent, 'category' );
					if ( $t instanceof \WP_Term ) {
						$found = $t;
						break;
					}
				}
			}
		}
		if ( $found && (int) $found->term_id !== $id ) {
			update_option( self::ROOT_OPTION, (int) $found->term_id, false );
		}
		self::$root = $found;
		return $found;
	}

	/**
	 * Dimentica la radice letta in questa richiesta (dopo averla creata o modificata).
	 */
	public static function reset_root(): void {
		self::$root = false;
	}

	/**
	 * La radice è stata eliminata: si cercherà di nuovo.
	 *
	 * @param int $term_id Categoria eliminata.
	 */
	public static function forget_root( int $term_id ): void {
		if ( (int) get_option( self::ROOT_OPTION, 0 ) === $term_id ) {
			delete_option( self::ROOT_OPTION );
		}
		self::reset_root();
	}

	/**
	 * Campo "Progetto collegato" dei report: solo articoli della radice, qualunque sia il suo slug.
	 *
	 * @param array<string, mixed> $field Campo ACF.
	 * @return array<string, mixed>
	 */
	public static function report_relation_field( array $field ): array {
		$root = self::root();
		if ( $root ) {
			$field['taxonomy'] = array( 'category:' . $root->slug );
		}
		return $field;
	}

	/**
	 * Mondi = sottocategorie dirette di "Progetto".
	 *
	 * @return \WP_Term[]
	 */
	public static function world_terms(): array {
		$root = self::root();
		if ( ! $root ) {
			return array();
		}
		$terms = get_terms(
			array(
				'taxonomy'   => 'category',
				'parent'     => $root->term_id,
				'hide_empty' => false,
			)
		);
		return is_array( $terms ) ? $terms : array();
	}

	/**
	 * La categoria è "Progetto" o un mondo.
	 *
	 * @param mixed $term Termine.
	 */
	public static function is_project_term( $term ): bool {
		$root = self::root();
		return $root && $term instanceof \WP_Term && 'category' === $term->taxonomy
			&& ( $term->term_id === $root->term_id || (int) $term->parent === $root->term_id );
	}

	/**
	 * Il contenuto è un progetto (articolo nella categoria Progetto o in un mondo).
	 *
	 * @param int|\WP_Post|null $post Contenuto.
	 */
	public static function is_project( $post = null ): bool {
		$post = get_post( $post );
		if ( ! $post || 'post' !== $post->post_type ) {
			return false;
		}
		$terms = get_the_terms( $post, 'category' );
		if ( ! is_array( $terms ) ) {
			return false;
		}
		foreach ( $terms as $t ) {
			if ( self::is_project_term( $t ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Siamo nella pagina di un progetto.
	 */
	public static function is_project_view(): bool {
		return is_singular( 'post' ) && self::is_project( get_queried_object_id() );
	}

	/**
	 * Siamo nell'archivio dei progetti o di un mondo.
	 */
	public static function is_project_archive(): bool {
		return is_category() && self::is_project_term( get_queried_object() );
	}

	/**
	 * Argomenti di query per i progetti (category_name include le sottocategorie).
	 *
	 * @param array<string, mixed> $extra Altri argomenti.
	 * @return array<string, mixed>
	 */
	public static function query_args( array $extra = array() ): array {
		return array_merge(
			array(
				'post_type'     => 'post',
			) + ( self::root() ? array( 'cat' => (int) self::root()->term_id ) : array( 'category_name' => self::CATEGORY ) ),
			$extra
		);
	}

	/**
	 * Link all'archivio di tutti i progetti.
	 */
	public static function archive_url(): string {
		$root = self::root();
		$link = $root ? get_category_link( $root ) : '';
		return is_string( $link ) && '' !== $link ? $link : home_url( '/' );
	}

	/* ---------- supporto e template ---------- */

	/**
	 * I report usano le stesse categorie (mondo del report).
	 */
	public static function report_categories(): void {
		register_taxonomy_for_object_type( 'category', 'report' );
	}

	/**
	 * Campo "Ordine" (menu_order) anche sugli articoli: stesso ordine della sfera.
	 */
	public static function post_supports(): void {
		add_post_type_support( 'post', 'page-attributes' );
	}

	/**
	 * Articoli-progetto: template single-progetto prima di single-post/single.
	 *
	 * @param string[] $templates Gerarchia.
	 * @return string[]
	 */
	public static function single_templates( array $templates ): array {
		if ( self::is_project_view() ) {
			$i = array_search( 'single-post.php', $templates, true );
			array_splice( $templates, false === $i ? max( 0, count( $templates ) - 1 ) : (int) $i, 0, array( 'single-progetto.php' ) );
		}
		return $templates;
	}

	/**
	 * Archivi dei mondi: stesso template dell'archivio "Progetto".
	 *
	 * @param string[] $templates Gerarchia.
	 * @return string[]
	 */
	public static function category_templates( array $templates ): array {
		$own = 'category-progetto.php'; // Nome del template del tema, non lo slug della categoria.
		if ( self::is_project_archive() && ! in_array( $own, $templates, true ) ) {
			$i = array_search( 'category.php', $templates, true );
			array_splice( $templates, false === $i ? 0 : (int) $i, 0, array( $own ) );
		}
		return $templates;
	}

	/**
	 * 301 dai vecchi indirizzi: /progetti/ → archivio, /progetti/{slug}/ → articolo.
	 */
	public static function legacy_redirect(): void {
		if ( ! is_404() ) {
			return;
		}
		$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( '' !== $home && str_starts_with( $path, $home . '/' ) ) {
			$path = substr( $path, strlen( $home ) + 1 );
		}
		// Vecchio indirizzo dell'archivio se la categoria radice ha cambiato slug: /category/progetto/[mondo/].
		if ( preg_match( '#^category/' . self::CATEGORY . '(?:/([^/]+))?/?(?:page/\d+/?)?$#', $path, $c ) ) {
			$world = ! empty( $c[1] ) ? get_term_by( 'slug', sanitize_title( $c[1] ), 'category' ) : null;
			$link  = $world instanceof \WP_Term && self::is_project_term( $world ) ? get_category_link( $world ) : self::archive_url();
			if ( is_string( $link ) && '' !== $link ) {
				wp_safe_redirect( $link, 301 );
				exit;
			}
		}
		if ( ! preg_match( '#^progetti(?:/([^/]+))?(?:/page/\d+)?$#', $path, $m ) ) {
			return;
		}
		$target = self::archive_url();
		if ( ! empty( $m[1] ) ) {
			$found = get_posts(
				self::query_args(
					array(
						'name'           => sanitize_title( $m[1] ),
						'post_status'    => 'publish',
						'posts_per_page' => 1,
						'no_found_rows'  => true,
					)
				)
			);
			if ( $found ) {
				$target = (string) get_permalink( $found[0] );
			}
		}
		wp_safe_redirect( $target, 301 );
		exit;
	}

	/**
	 * Dopo un aggiornamento del plugin: aggiorna i permalink una volta.
	 */
	public static function maybe_flush(): void {
		if ( get_option( 'wero_core_version' ) !== VERSION ) {
			flush_rewrite_rules( false );
			update_option( 'wero_core_version', VERSION );
		}
	}

	/* ---------- migrazione ---------- */

	/**
	 * Vecchi progetti ancora da migrare (tutti gli stati tranne le bozze automatiche).
	 *
	 * @return int[]
	 */
	private static function legacy_ids(): array {
		global $wpdb;
		return array_map(
			'intval',
			$wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status <> 'auto-draft' ORDER BY ID", self::LEGACY_TYPE )
			)
		);
	}

	/**
	 * Vecchi mondi (tassonomia "mondo").
	 *
	 * @return \WP_Term[]
	 */
	private static function legacy_worlds(): array {
		if ( ! taxonomy_exists( self::LEGACY_TAX ) ) {
			return array();
		}
		$terms = get_terms(
			array(
				'taxonomy'   => self::LEGACY_TAX,
				'hide_empty' => false,
			)
		);
		return is_array( $terms ) ? $terms : array();
	}

	/**
	 * Crea (se mancano) la categoria "Progetto" e le sottocategorie dei mondi,
	 * copiando nome, slug, descrizione e campi (stile, ordine).
	 *
	 * @param bool $dry Solo simulazione.
	 * @return array{root:int, map:array<int,int>, log:string[]}
	 */
	private static function ensure_categories( bool $dry ): array {
		$log  = array();
		$root = self::root();
		if ( ! $root ) {
			$log[] = 'Crea la categoria "Progetto" (progetto).';
			if ( ! $dry ) {
				$r    = wp_insert_term( 'Progetto', 'category', array( 'slug' => self::CATEGORY ) );
				$root = is_wp_error( $r ) ? null : get_term( (int) $r['term_id'], 'category' );
				self::reset_root();
			}
		}
		$root_id = $root ? (int) $root->term_id : 0;
		$map     = array();
		foreach ( self::legacy_worlds() as $w ) {
			$cat = get_term_by( 'slug', $w->slug, 'category' );
			if ( $cat instanceof \WP_Term && (int) $cat->parent !== $root_id ) {
				$log[] = sprintf( 'ATTENZIONE: esiste già una categoria "%s" fuori da Progetto: la uso e la sposto sotto Progetto.', $w->slug );
			}
			if ( ! $cat ) {
				$log[] = sprintf( 'Crea la sottocategoria "%s" (%s) sotto Progetto.', $w->name, $w->slug );
			}
			if ( $dry ) {
				$map[ $w->term_id ] = $cat ? (int) $cat->term_id : 0;
				continue;
			}
			if ( ! $cat ) {
				$r = wp_insert_term(
					$w->name,
					'category',
					array(
						'slug'        => $w->slug,
						'parent'      => $root_id,
						'description' => $w->description,
					)
				);
				if ( is_wp_error( $r ) ) {
					$log[] = 'ERRORE: ' . $r->get_error_message();
					continue;
				}
				$cat = get_term( (int) $r['term_id'], 'category' );
			} elseif ( (int) $cat->parent !== $root_id ) {
				wp_update_term( $cat->term_id, 'category', array( 'parent' => $root_id ) );
			}
			// Campi del mondo (ACF salva in term meta con lo stesso nome, più la chiave _nome).
			foreach ( (array) get_term_meta( $w->term_id ) as $key => $values ) {
				if ( '' === get_term_meta( $cat->term_id, $key, true ) ) {
					update_term_meta( $cat->term_id, $key, maybe_unserialize( $values[0] ?? '' ) );
				}
			}
			$map[ $w->term_id ] = (int) $cat->term_id;
		}
		return array(
			'root' => $root_id,
			'map'  => $map,
			'log'  => $log,
		);
	}

	/**
	 * Migrazione: progetti → articoli con categoria, mondi → sottocategorie, report → categorie.
	 *
	 * @param bool $dry Solo simulazione (niente modifiche).
	 * @return array<string, mixed>
	 */
	public static function migrate( bool $dry = true ): array {
		global $wpdb;
		$cats  = self::ensure_categories( $dry );
		$log   = $cats['log'];
		$posts = array();

		foreach ( self::legacy_ids() as $id ) {
			$post   = get_post( $id );
			$worlds = wp_get_object_terms( $id, self::LEGACY_TAX, array( 'fields' => 'all' ) );
			$worlds = is_wp_error( $worlds ) ? array() : $worlds;
			// Conflitto di slug con un articolo o una pagina esistente.
			$clash = '' !== $post->post_name ? (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_type IN ('post','page') AND post_status NOT IN ('trash','auto-draft','inherit') AND ID <> %d LIMIT 1",
					$post->post_name,
					$id
				)
			) : 0;
			$row = array(
				'id'       => $id,
				'title'    => $post->post_title,
				'status'   => $post->post_status,
				'slug'     => $post->post_name,
				'template' => (string) get_page_template_slug( $id ),
				'worlds'   => wp_list_pluck( $worlds, 'slug' ),
				'clash'    => $clash,
				'done'     => false,
			);
			if ( $clash ) {
				$log[] = sprintf( 'SALTATO %d "%s": lo slug "%s" è già usato dal contenuto %d.', $id, $post->post_title, $post->post_name, $clash );
				$posts[] = $row;
				continue;
			}
			if ( ! $dry ) {
				$term_ids = array_filter( array_merge( array( $cats['root'] ), array_map( static fn( $w ) => $cats['map'][ $w->term_id ] ?? 0, $worlds ) ) );
				set_post_type( $id, 'post' );
				wp_set_object_terms( $id, array_values( array_map( 'intval', $term_ids ) ), 'category', false );
				$primary = $worlds ? ( $cats['map'][ $worlds[0]->term_id ] ?? 0 ) : $cats['root'];
				if ( $primary ) {
					update_post_meta( $id, '_yoast_wpseo_primary_category', $primary );
				}
				clean_post_cache( $id );
				// Salvataggio "vuoto": aggiorna cache, indexable di Yoast e sitemap. Lo slug non cambia (nessun conflitto).
				wp_update_post( array( 'ID' => $id ) );
				$row['done'] = true;
			}
			$posts[] = $row;
		}

		// Report: mondo → categoria.
		$reports = array();
		foreach ( get_posts(
			array(
				'post_type'      => 'report',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		) as $rid ) {
			$worlds = wp_get_object_terms( (int) $rid, self::LEGACY_TAX, array( 'fields' => 'ids' ) );
			if ( is_wp_error( $worlds ) || ! $worlds ) {
				continue;
			}
			$ids       = array_values( array_filter( array_map( static fn( $w ) => $cats['map'][ (int) $w ] ?? 0, $worlds ) ) );
			$reports[] = array(
				'id'     => (int) $rid,
				'title'  => get_the_title( (int) $rid ),
				'worlds' => array_map( 'intval', $worlds ),
			);
			if ( ! $dry && $ids ) {
				wp_set_object_terms( (int) $rid, $ids, 'category', false );
			}
		}

		if ( ! $dry ) {
			update_option( self::MIGRATED, gmdate( 'c' ) );
			flush_rewrite_rules( false );
		}

		return array(
			'dry_run'      => $dry,
			'root'         => $cats['root'],
			'world_map'    => $cats['map'],
			'worlds'       => array_map(
				static fn( \WP_Term $w ) => array(
					'id'   => $w->term_id,
					'slug' => $w->slug,
					'name' => $w->name,
				),
				self::legacy_worlds()
			),
			'projects'     => $posts,
			'reports'      => $reports,
			'log'          => $log,
			'migrated_at'  => (string) get_option( self::MIGRATED, '' ),
		);
	}
}
