<?php
/**
 * Blocco wero/logo-row: riga curva dei loghi dei collaboratori.
 * Le "tessere" (logo bianco + etichetta) le disegna il browser dal logo caricato.
 *
 * Quali loghi (attributo show):
 * - all       tutti i Partner (i founder solo con includeFounders);
 * - business  solo i Partner Business;
 * - ricerca   solo i Partner Ricerca;
 * - selected  solo i Partner scelti nell'editor (attributo partners), nell'ordine scelto.
 * Con showFilters i visitatori filtrano Tutti / Business / Ricerca con i pulsanti.
 *
 * @var array $attributes Attributi.
 *
 * @package WeroCore
 */

defined( 'ABSPATH' ) || exit;

use Wero\Core\Fields;

$wero_show     = in_array( $attributes['show'] ?? 'all', array( 'all', 'business', 'ricerca', 'selected' ), true ) ? $attributes['show'] : 'all';
$wero_selected = array_values( array_filter( array_map( 'absint', (array) ( $attributes['partners'] ?? array() ) ) ) );
$wero_founders = ! empty( $attributes['includeFounders'] );

if ( 'selected' === $wero_show && ! $wero_selected ) {
	// Nessun logo scelto: nell'editor un avviso, sul sito niente.
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		echo '<p class="wero-logo-row__empty">' . esc_html__( 'Scegli i loghi da mostrare nella barra laterale del blocco.', 'wero-core' ) . '</p>';
	}
	return;
}

$wero_query = array(
	'post_type'      => 'partner',
	'post_status'    => 'publish',
	'posts_per_page' => 100,
	'orderby'        => array(
		'menu_order' => 'ASC',
		'title'      => 'ASC',
	),
	'no_found_rows'  => true,
);
if ( 'selected' === $wero_show ) {
	$wero_query['post__in'] = $wero_selected;
	$wero_query['orderby']  = 'post__in';
}

$wero_tiles = array();
foreach ( get_posts( $wero_query ) as $wero_p ) {
	$wero_type = 'ricerca' === Fields::post( $wero_p->ID, 'tipo', 'business' ) ? 'ricerca' : 'business';
	if ( 'selected' !== $wero_show ) {
		if ( ! $wero_founders && Fields::post( $wero_p->ID, 'founder', false ) ) {
			continue;
		}
		if ( 'all' !== $wero_show && $wero_type !== $wero_show ) {
			continue;
		}
	}
	$wero_src = Fields::image_url( Fields::post( $wero_p->ID, 'logo', 0 ), 'medium_large' );
	if ( ! $wero_src ) {
		continue;
	}
	$wero_tiles[] = array(
		'src'  => $wero_src,
		'alt'  => get_the_title( $wero_p ),
		'type' => $wero_type,
	);
}
if ( ! $wero_tiles ) {
	return;
}

$wero_labels = array(
	'business' => __( 'Business', 'wero-core' ),
	'ricerca'  => __( 'Ricerca', 'wero-core' ),
);
// Tipi presenti davvero: legenda e filtri mostrano solo quelli.
$wero_types = array_values( array_intersect( array( 'business', 'ricerca' ), array_unique( wp_list_pluck( $wero_tiles, 'type' ) ) ) );
// I pulsanti servono solo se ci sono entrambi i tipi.
$wero_filters = ! empty( $attributes['showFilters'] ) && count( $wero_types ) > 1;

$wero_opts = array(
	'speed'       => (float) ( $attributes['speed'] ?? 3.2 ),
	'curve'       => (int) ( $attributes['curve'] ?? 72 ),
	'tileHeight'  => (int) ( $attributes['tileHeight'] ?? 34 ),
	'aspectRatio' => 1.6,
	'gap'         => 8,
	'axis'        => 52,
	'fade'        => 10,
	'labels'      => $wero_labels,
	'tiles'       => $wero_tiles,
);
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'wero-logo-row' . ( $wero_filters ? ' has-filters' : '' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php if ( $wero_filters ) : ?>
		<div class="wero-legend wero-logo-filters" role="group" aria-label="<?php esc_attr_e( 'Filtra i loghi', 'wero-core' ); ?>">
			<button type="button" class="wero-logo-filter" data-filter="all" aria-pressed="true"><?php esc_html_e( 'Tutti', 'wero-core' ); ?></button>
			<?php foreach ( $wero_types as $wero_t ) : ?>
				<button type="button" class="wero-logo-filter" data-filter="<?php echo esc_attr( $wero_t ); ?>" aria-pressed="false"><i class="wero-dot wero-dot--<?php echo esc_attr( $wero_t ); ?>"></i><?php echo esc_html( $wero_labels[ $wero_t ] ); ?></button>
			<?php endforeach; ?>
		</div>
	<?php elseif ( ! empty( $attributes['showLegend'] ) ) : ?>
		<ul class="wero-legend">
			<?php foreach ( $wero_types as $wero_t ) : ?>
				<li><i class="wero-dot wero-dot--<?php echo esc_attr( $wero_t ); ?>"></i><?php echo esc_html( $wero_labels[ $wero_t ] ); ?></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<div class="wero-tilted" data-options="<?php echo esc_attr( wp_json_encode( $wero_opts ) ); ?>"></div>
	<ul class="screen-reader-text wero-logo-row__list">
		<?php foreach ( $wero_tiles as $wero_t ) : ?>
			<li data-type="<?php echo esc_attr( $wero_t['type'] ); ?>"><?php echo esc_html( $wero_t['alt'] . ' (' . $wero_labels[ $wero_t['type'] ] . ')' ); ?></li>
		<?php endforeach; ?>
	</ul>
	<?php if ( $wero_filters ) : ?>
		<p class="screen-reader-text wero-logo-row__status" aria-live="polite"></p>
	<?php endif; ?>
</div>
