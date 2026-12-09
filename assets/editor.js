/**
 * Validated NDC Lookup — Block-editor sidebar panel.
 *
 * Plain script using WordPress's built-in globals (no build step required).
 * Calls GET /validated-ndc/v1/lookup via wp.apiFetch (which automatically
 * sends the REST nonce) and displays openFDA's NDC Directory record so an
 * editor can compare it against page copy. Writes nothing to the post.
 */
( () => {
	const config = window.validatedNdcLookup;
	if ( ! config || ! window.wp ) {
		return;
	}

	const {
		apiFetch,
		components,
		editor,
		editPost,
		element,
		i18n,
		plugins,
		url,
	} = window.wp;

	const Panel =
		( editor && editor.PluginDocumentSettingPanel ) ||
		( editPost && editPost.PluginDocumentSettingPanel );

	if ( ! Panel || ! plugins || ! element || ! components || ! apiFetch ) {
		return;
	}

	const { createElement: el, useState } = element;
	const { Button, ExternalLink, Notice, Spinner, TextControl } = components;
	const { __ } = i18n;

	function renderField( label, value ) {
		if ( value === null || value === undefined || value === '' ) {
			return null;
		}
		return el(
			'div',
			{ className: 'validated-ndc-row', key: label },
			el( 'dt', null, label ),
			el( 'dd', null, String( value ) )
		);
	}

	function ValidatedNdcPanel() {
		const [ ndc, setNdc ] = useState( '' );
		const [ loading, setLoading ] = useState( false );
		const [ result, setResult ] = useState( null );
		const [ error, setError ] = useState( null );

		function handleLookup( event ) {
			if ( event && typeof event.preventDefault === 'function' ) {
				event.preventDefault();
			}

			const trimmed = ndc.trim();
			if ( ! trimmed ) {
				setResult( null );
				setError( {
					status: 'warning',
					message: __(
						'Enter an NDC to look up (for example, 0069-3150-83 or 70069-161).',
						'validated-ndc-lookup'
					),
					sourceUrl: null,
				} );
				return;
			}

			setLoading( true );
			setError( null );

			const path = url.addQueryArgs( config.restPath, { ndc: trimmed } );

			apiFetch( { path } )
				.then( ( response ) => {
					setResult( response );
					setError( null );
				} )
				.catch( ( err ) => {
					setResult( null );
					const paramDetails =
						err && err.data && err.data.details && err.data.details.ndc
							? err.data.details.ndc
							: null;
					const paramMessage =
						err && err.data && err.data.params && err.data.params.ndc
							? err.data.params.ndc
							: null;
					const code =
						( paramDetails && paramDetails.code ) ||
						( err && err.code ) ||
						'validated_ndc_upstream_error';
					const isWarning =
						code === 'validated_ndc_not_found' ||
						code === 'validated_ndc_invalid' ||
						code === 'validated_ndc_ambiguous';

					setError( {
						status: isWarning ? 'warning' : 'error',
						code,
						message:
							paramMessage ||
							( err && err.message ) ||
							__( 'Lookup failed. Please try again.', 'validated-ndc-lookup' ),
						sourceUrl:
							err && err.data && err.data.meta && err.data.meta.source_url
								? err.data.meta.source_url
								: null,
					} );
				} )
				.finally( () => {
					setLoading( false );
				} );
		}

		const data = result && result.data ? result.data : null;
		const meta = result && result.meta ? result.meta : null;

		return el(
			Panel,
			{
				name: 'validated-ndc-lookup-panel',
				title: __( 'FDA NDC Lookup', 'validated-ndc-lookup' ),
				className: 'validated-ndc-panel',
			},
			el(
				'form',
				{ className: 'validated-ndc-form', onSubmit: handleLookup },
				el( TextControl, {
					label: __( 'National Drug Code (NDC)', 'validated-ndc-lookup' ),
					value: ndc,
					onChange: setNdc,
					placeholder: '0069-3150-83',
					help: __(
						'Accepts 4-4-2, 5-3-2, 5-4-1, 11-digit 5-4-2, or hyphenated product NDCs.',
						'validated-ndc-lookup'
					),
					autoComplete: 'off',
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} ),
				el(
					'div',
					{ className: 'validated-ndc-actions' },
					el(
						Button,
						{
							type: 'submit',
							variant: 'primary',
							disabled: loading,
							isBusy: loading,
						},
						loading
							? __( 'Looking up…', 'validated-ndc-lookup' )
							: __( 'Look up', 'validated-ndc-lookup' )
					)
				)
			),
			loading &&
				el(
					'div',
					{ className: 'validated-ndc-loading', role: 'status' },
					el( Spinner ),
					el( 'span', null, __( 'Querying openFDA…', 'validated-ndc-lookup' ) )
				),
			error &&
				el(
					Notice,
					{
						status: error.status,
						isDismissible: false,
						className: 'validated-ndc-notice',
					},
					el( 'p', null, error.message ),
					error.sourceUrl &&
						el(
							'p',
							{ className: 'validated-ndc-source-inline' },
							el(
								ExternalLink,
								{ href: error.sourceUrl },
								__( 'Inspect openFDA query', 'validated-ndc-lookup' )
							)
						)
				),
			data &&
				el(
					'div',
					{ className: 'validated-ndc-results' },
					el(
						'div',
						{ className: 'validated-ndc-header' },
						el(
							'strong',
							{ className: 'validated-ndc-brand' },
							data.brand_name || data.generic_name || data.product_ndc
						),
						data.generic_name &&
							data.brand_name &&
							data.generic_name.toLowerCase() !== data.brand_name.toLowerCase() &&
							el( 'div', { className: 'validated-ndc-generic' }, data.generic_name )
					),
					el(
						'dl',
						{ className: 'validated-ndc-dl' },
						renderField( __( 'Product NDC', 'validated-ndc-lookup' ), data.product_ndc ),
						renderField( __( 'Labeler', 'validated-ndc-lookup' ), data.labeler_name ),
						renderField( __( 'Dosage form', 'validated-ndc-lookup' ), data.dosage_form ),
						data.route &&
							data.route.length > 0 &&
							renderField( __( 'Route', 'validated-ndc-lookup' ), data.route.join( ', ' ) ),
						renderField( __( 'Product type', 'validated-ndc-lookup' ), data.product_type ),
						renderField(
							__( 'Marketing category', 'validated-ndc-lookup' ),
							data.application_number
								? `${ data.marketing_category || '' } (${ data.application_number })`.trim()
								: data.marketing_category
						),
						renderField(
							__( 'Marketing start', 'validated-ndc-lookup' ),
							data.marketing_start_date
						),
						renderField(
							__( 'Marketing end', 'validated-ndc-lookup' ),
							data.marketing_end_date
						),
						renderField(
							__( 'Listing expiration', 'validated-ndc-lookup' ),
							data.listing_expiration_date
						)
					),
					data.active_ingredients &&
						data.active_ingredients.length > 0 &&
						el(
							'div',
							{ className: 'validated-ndc-section' },
							el(
								'h4',
								{ className: 'validated-ndc-subheading' },
								__( 'Active ingredients', 'validated-ndc-lookup' )
							),
							el(
								'ul',
								{ className: 'validated-ndc-list' },
								data.active_ingredients.map( ( ing, idx ) =>
									el(
										'li',
										{ key: `${ ing.name || 'ing' }-${ idx }` },
										`${ ing.name || '' }${ ing.strength ? ' — ' + ing.strength : '' }`
									)
								)
							)
						),
					data.packaging &&
						data.packaging.length > 0 &&
						el(
							'div',
							{ className: 'validated-ndc-section' },
							el(
								'h4',
								{ className: 'validated-ndc-subheading' },
								__( 'Packaging', 'validated-ndc-lookup' )
							),
							el(
								'ul',
								{ className: 'validated-ndc-packages' },
								[ ...data.packaging ]
									.sort( ( a, b ) => {
										const aMatch = data.matched_package_ndc && a.package_ndc === data.matched_package_ndc ? -1 : 0;
										const bMatch = data.matched_package_ndc && b.package_ndc === data.matched_package_ndc ? -1 : 0;
										return aMatch - bMatch;
									} )
									.map( ( pkg, idx ) => {
									const isMatched =
										data.matched_package_ndc &&
										pkg.package_ndc === data.matched_package_ndc;
									return el(
										'li',
										{
											key: `${ pkg.package_ndc || 'pkg' }-${ idx }`,
											className: isMatched
												? 'validated-ndc-pkg is-matched'
												: 'validated-ndc-pkg',
										},
										el(
											'div',
											{ className: 'validated-ndc-pkg-code' },
											el( 'code', null, pkg.package_ndc || '' ),
											isMatched &&
												el(
													'span',
													{ className: 'validated-ndc-badge' },
													__( 'Matched', 'validated-ndc-lookup' )
												)
										),
										pkg.description &&
											el( 'div', { className: 'validated-ndc-pkg-desc' }, pkg.description ),
										( pkg.marketing_start_date || pkg.marketing_end_date ) &&
											el(
												'div',
												{ className: 'validated-ndc-pkg-dates' },
												[
													pkg.marketing_start_date
														? `Start: ${ pkg.marketing_start_date }`
														: null,
													pkg.marketing_end_date
														? `End: ${ pkg.marketing_end_date }`
														: null,
												]
													.filter( Boolean )
													.join( ' · ' )
											)
									);
								} )
							)
						),
					meta &&
						el(
							'div',
							{ className: 'validated-ndc-source' },
							el(
								'div',
								null,
								meta.last_updated
									? `Source: openFDA, last updated ${ meta.last_updated }`
									: __( 'Source: openFDA', 'validated-ndc-lookup' )
							),
							meta.source_url &&
								el(
									ExternalLink,
									{ href: meta.source_url },
									__( 'View openFDA JSON', 'validated-ndc-lookup' )
								),
							meta.fetched_at &&
								el(
									'div',
									{ className: 'validated-ndc-fetched' },
									`Fetched ${ meta.fetched_at }${ meta.cached ? ' (cached)' : '' }`
								)
						)
				),
			el(
				'p',
				{ className: 'validated-ndc-disclaimer' },
				__(
					'Not affiliated with or endorsed by the FDA. openFDA data may lag or be incomplete; not for clinical decisions. Nothing here is written to this page.',
					'validated-ndc-lookup'
				)
			)
		);
	}

	plugins.registerPlugin( 'validated-ndc-lookup', {
		render: ValidatedNdcPanel,
	} );
} )();
