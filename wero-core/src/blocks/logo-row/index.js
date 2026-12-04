import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { PanelBody, RangeControl, ToggleControl, SelectControl, CheckboxControl, TextControl, Button, Spinner, Disabled } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';
import { useState } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import ServerSideRender from '@wordpress/server-side-render';
import { __ } from '@wordpress/i18n';
import metadata from './block.json';
import './style.css';

const TYPE_LABEL = { business: __( 'Business', 'wero-core' ), ricerca: __( 'Ricerca', 'wero-core' ) };

/** Nome leggibile di un Partner con tipo e "founder". */
const describe = ( p ) => {
	const acf = p.acf || {};
	const bits = [ TYPE_LABEL[ acf.tipo ] || TYPE_LABEL.business ];
	if ( acf.founder ) {
		bits.push( __( 'founder', 'wero-core' ) );
	}
	if ( ! acf.logo ) {
		bits.push( __( 'senza logo', 'wero-core' ) );
	}
	return `${ decodeEntities( p.title?.rendered || __( '(senza titolo)', 'wero-core' ) ) } · ${ bits.join( ', ' ) }`;
};

/** Scelta dei loghi: elenco dei scelti (con ordine) + tutti gli altri da spuntare. */
function PartnerPicker( { value, onChange } ) {
	const [ search, setSearch ] = useState( '' );
	const partners = useSelect(
		( select ) => select( coreStore ).getEntityRecords( 'postType', 'partner', { per_page: 100, status: 'publish', orderby: 'menu_order', order: 'asc', context: 'view' } ),
		[]
	);
	if ( ! partners ) {
		return <Spinner />;
	}
	if ( ! partners.length ) {
		return <p className="description">{ __( 'Non ci sono ancora Partner pubblicati.', 'wero-core' ) }</p>;
	}
	const byId = Object.fromEntries( partners.map( ( p ) => [ p.id, p ] ) );
	const chosen = value.filter( ( id ) => byId[ id ] );
	const q = search.trim().toLowerCase();
	const others = partners.filter( ( p ) => ! chosen.includes( p.id ) && ( ! q || describe( p ).toLowerCase().includes( q ) ) );
	const move = ( i, d ) => {
		const next = [ ...chosen ];
		[ next[ i ], next[ i + d ] ] = [ next[ i + d ], next[ i ] ];
		onChange( next );
	};

	return (
		<div className="wero-logo-picker">
			<p><strong>{ __( 'Loghi scelti', 'wero-core' ) }</strong> ({ chosen.length })</p>
			{ ! chosen.length && <p className="description">{ __( 'Nessuno: spunta i loghi qui sotto.', 'wero-core' ) }</p> }
			<ol style={ { margin: '0 0 16px', paddingLeft: 20 } }>
				{ chosen.map( ( id, i ) => (
					<li key={ id } style={ { display: 'flex', alignItems: 'center', gap: 4, marginBottom: 4 } }>
						<span style={ { flex: 1, fontSize: 12 } }>{ describe( byId[ id ] ) }</span>
						<Button size="small" icon="arrow-up-alt2" label={ __( 'Sposta su', 'wero-core' ) } disabled={ i === 0 } onClick={ () => move( i, -1 ) } />
						<Button size="small" icon="arrow-down-alt2" label={ __( 'Sposta giù', 'wero-core' ) } disabled={ i === chosen.length - 1 } onClick={ () => move( i, 1 ) } />
						<Button size="small" icon="no-alt" label={ __( 'Togli', 'wero-core' ) } onClick={ () => onChange( chosen.filter( ( x ) => x !== id ) ) } />
					</li>
				) ) }
			</ol>
			<p><strong>{ __( 'Aggiungi loghi', 'wero-core' ) }</strong></p>
			{ partners.length > 8 && (
				<TextControl __nextHasNoMarginBottom __next40pxDefaultSize label={ __( 'Cerca', 'wero-core' ) } value={ search } onChange={ setSearch } />
			) }
			<div style={ { maxHeight: 260, overflow: 'auto', marginTop: 8 } }>
				{ others.map( ( p ) => (
					<CheckboxControl __nextHasNoMarginBottom key={ p.id } label={ describe( p ) } checked={ false } onChange={ () => onChange( [ ...chosen, p.id ] ) } />
				) ) }
				{ ! others.length && <p className="description">{ __( 'Nessun altro logo.', 'wero-core' ) }</p> }
			</div>
			<Button variant="link" onClick={ () => onChange( partners.filter( ( p ) => ! ( p.acf || {} ).founder ).map( ( p ) => p.id ) ) }>
				{ __( 'Scegli tutti tranne i founder', 'wero-core' ) }
			</Button>
			{ chosen.length > 0 && (
				<Button variant="link" isDestructive style={ { marginLeft: 12 } } onClick={ () => onChange( [] ) }>{ __( 'Togli tutti', 'wero-core' ) }</Button>
			) }
		</div>
	);
}

registerBlockType( metadata.name, {
	edit: ( { attributes, setAttributes } ) => (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'Quali loghi', 'wero-core' ) }>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Mostra', 'wero-core' ) }
						value={ attributes.show }
						options={ [
							{ value: 'all', label: __( 'Tutti i Partner', 'wero-core' ) },
							{ value: 'business', label: __( 'Solo Business', 'wero-core' ) },
							{ value: 'ricerca', label: __( 'Solo Ricerca', 'wero-core' ) },
							{ value: 'selected', label: __( 'Solo quelli che scelgo', 'wero-core' ) },
						] }
						onChange={ ( show ) => setAttributes( { show } ) }
					/>
					<div style={ { height: 16 } } />
					{ 'selected' === attributes.show ? (
						<PartnerPicker value={ attributes.partners } onChange={ ( partners ) => setAttributes( { partners } ) } />
					) : (
						<ToggleControl __nextHasNoMarginBottom label={ __( 'Includi anche i founder', 'wero-core' ) } checked={ attributes.includeFounders } onChange={ ( includeFounders ) => setAttributes( { includeFounders } ) } />
					) }
					<p className="description">{ __( 'I loghi si aggiungono e si ordinano nel menu Partner. Compaiono solo i Partner con un logo.', 'wero-core' ) }</p>
				</PanelBody>
				<PanelBody title={ __( 'Filtri e legenda', 'wero-core' ) }>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Pulsanti di filtro per i visitatori', 'wero-core' ) }
						help={ __( 'Tutti / Business / Ricerca sopra la riga. Compaiono solo se ci sono loghi di entrambi i tipi.', 'wero-core' ) }
						checked={ attributes.showFilters }
						onChange={ ( showFilters ) => setAttributes( { showFilters } ) }
					/>
					{ ! attributes.showFilters && (
						<ToggleControl __nextHasNoMarginBottom label={ __( 'Mostra la legenda Business / Ricerca', 'wero-core' ) } checked={ attributes.showLegend } onChange={ ( showLegend ) => setAttributes( { showLegend } ) } />
					) }
				</PanelBody>
				<PanelBody title={ __( 'Movimento', 'wero-core' ) } initialOpen={ false }>
					<RangeControl __nextHasNoMarginBottom label={ __( 'Lentezza (secondi per logo)', 'wero-core' ) } min={ 1 } max={ 10 } step={ 0.2 } value={ attributes.speed } onChange={ ( speed ) => setAttributes( { speed } ) } />
					<RangeControl __nextHasNoMarginBottom label={ __( 'Curvatura', 'wero-core' ) } min={ 10 } max={ 85 } value={ attributes.curve } onChange={ ( curve ) => setAttributes( { curve } ) } />
					<RangeControl __nextHasNoMarginBottom label={ __( 'Altezza dei loghi (%)', 'wero-core' ) } min={ 15 } max={ 60 } value={ attributes.tileHeight } onChange={ ( tileHeight ) => setAttributes( { tileHeight } ) } />
				</PanelBody>
			</InspectorControls>
			<Disabled><ServerSideRender block={ metadata.name } attributes={ attributes } /></Disabled>
		</div>
	),
	save: () => null,
} );
