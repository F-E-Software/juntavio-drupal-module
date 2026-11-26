/**
 * Measures a page's design and the Juntavio Events element on it.
 *
 * Evaluate the whole file in the page (devtools console or a JavaScript
 * evaluation tool); the last expression is the result, a plain object that
 * serialises to JSON. Nothing on the page is changed.
 *
 * Result:
 *   stack   front-end theme, Layout Builder, body classes
 *   page    computed styles of body text, headings, a link, a button, the
 *           most common card looks and the large section backgrounds (all
 *           outside .jv-events)
 *   tokens  design-system custom properties resolved on <body>
 *   events  what the first .jv-events element renders, plus warnings
 */
( () => {
	const TEXT = [
		'font-family',
		'font-size',
		'font-weight',
		'line-height',
		'letter-spacing',
		'text-transform',
		'color',
	];
	const BOX = [
		'background-color',
		'background-image',
		'border-top-width',
		'border-top-style',
		'border-top-color',
		'border-top-left-radius',
		'box-shadow',
		'padding-top',
		'padding-left',
	];
	const TOKEN_PREFIXES = [
		'--color--',
		'--color-',
		'--font-',
		'--bs-',
		'--gin-',
		'--theme-',
		'--jv-',
	];

	const visible = ( el ) => el.getClientRects().length > 0;
	// Page content only: skip the events element itself and the admin bar.
	const outsideEvents = ( el ) => ! el.closest( '.jv-events, #toolbar-administration, .contextual' );

	const pick = ( el, props ) => {
		if ( ! el ) {
			return null;
		}
		const style = window.getComputedStyle( el );
		const out = { selector: describe( el ) };
		props.forEach( ( prop ) => {
			out[ prop ] = style.getPropertyValue( prop );
		} );
		return out;
	};

	function describe( el ) {
		const cls = [ ...el.classList ].slice( 0, 3 ).join( '.' );
		return el.tagName.toLowerCase() + ( cls ? '.' + cls : '' );
	}

	const firstOnPage = ( selectors ) => {
		for ( const selector of selectors ) {
			for ( const el of document.querySelectorAll( selector ) ) {
				if ( outsideEvents( el ) && visible( el ) ) {
					return el;
				}
			}
		}
		return null;
	};

	// Relative luminance contrast between two rgb()/rgba() colours.
	const parseRgb = ( value ) => {
		const m = String( value ).match( /rgba?\(([^)]+)\)/ );
		if ( ! m ) {
			return null;
		}
		const parts = m[ 1 ]
			.split( /[\s,/]+/ )
			.filter( Boolean )
			.map( Number );
		return {
			r: parts[ 0 ],
			g: parts[ 1 ],
			b: parts[ 2 ],
			a: parts[ 3 ] ?? 1,
		};
	};
	const luminance = ( { r, g, b } ) => {
		const ch = [ r, g, b ].map( ( v ) => {
			const c = v / 255;
			return c <= 0.03928
				? c / 12.92
				: Math.pow( ( c + 0.055 ) / 1.055, 2.4 );
		} );
		return 0.2126 * ch[ 0 ] + 0.7152 * ch[ 1 ] + 0.0722 * ch[ 2 ];
	};
	const contrast = ( fg, bg ) => {
		const a = parseRgb( fg );
		const b = parseRgb( bg );
		if ( ! a || ! b || b.a === 0 ) {
			return null;
		}
		const la = luminance( a );
		const lb = luminance( b );
		return (
			Math.round(
				( ( Math.max( la, lb ) + 0.05 ) /
					( Math.min( la, lb ) + 0.05 ) ) *
					100
			) / 100
		);
	};

	// --- Stack ---------------------------------------------------------
	const themeLink = [
		...document.querySelectorAll( 'link[rel="stylesheet"]' ),
	]
		.map( ( l ) => l.href.match( /\/themes\/(?:contrib\/|custom\/)?([^/]+)\// ) )
		.find( Boolean );
	const stack = {
		theme: themeLink ? themeLink[ 1 ] : null,
		layoutBuilder: !! document.querySelector( '.layout-builder, .layout--onecol, .layout--twocol-section' ),
		bodyClasses: [ ...document.body.classList ].slice( 0, 25 ),
	};

	// --- Page design ---------------------------------------------------
	const sections = new Map();
	document.querySelectorAll( 'body *' ).forEach( ( el ) => {
		if ( ! outsideEvents( el ) ) {
			return;
		}
		const rect = el.getBoundingClientRect();
		if ( rect.width < window.innerWidth * 0.6 || rect.height < 120 ) {
			return;
		}
		const bg = window.getComputedStyle( el ).backgroundColor;
		if ( bg && bg !== 'rgba(0, 0, 0, 0)' && bg !== 'transparent' ) {
			sections.set( bg, ( sections.get( bg ) || 0 ) + 1 );
		}
	} );

	// Card-like boxes: elements that visibly stand out from what is behind
	// them (a different background with rounded corners, a shadow, or a
	// rounded border). Full-bleed sections are skipped. Grouped by look, most
	// common first, so the site's usual card style surfaces on top. Works at
	// any viewport width, including phones where cards stack full width.
	const transparent = ( c ) =>
		c === 'rgba(0, 0, 0, 0)' || c === 'transparent';
	const backdrop = ( el ) => {
		for ( let p = el.parentElement; p; p = p.parentElement ) {
			const bg = window.getComputedStyle( p ).backgroundColor;
			if ( ! transparent( bg ) ) {
				return bg;
			}
		}
		return 'rgb(255, 255, 255)';
	};
	const pageWidth = document.documentElement.clientWidth;
	const cardLooks = new Map();
	document.querySelectorAll( 'body *' ).forEach( ( el ) => {
		if ( ! outsideEvents( el ) || ! el.parentElement ) {
			return;
		}
		const rect = el.getBoundingClientRect();
		if (
			rect.width < 140 ||
			rect.width >= pageWidth - 8 ||
			rect.height < 80
		) {
			return;
		}
		const s = window.getComputedStyle( el );
		const rounded = parseFloat( s.borderTopLeftRadius ) > 0;
		const ownBg =
			! transparent( s.backgroundColor ) &&
			s.backgroundColor !== backdrop( el ) &&
			( rounded || rect.width < el.parentElement.clientWidth * 0.75 );
		const shadow = s.boxShadow !== 'none';
		const border =
			s.borderTopStyle !== 'none' &&
			parseFloat( s.borderTopWidth ) > 0 &&
			rounded;
		if ( ! ownBg && ! shadow && ! border ) {
			return;
		}
		const key = [
			s.backgroundColor,
			s.borderTopLeftRadius,
			s.boxShadow,
			s.borderTopWidth + ' ' + s.borderTopStyle + ' ' + s.borderTopColor,
		].join( '|' );
		const entry = cardLooks.get( key ) || { count: 0, el };
		entry.count++;
		cardLooks.set( key, entry );
	} );
	const cards = [ ...cardLooks.values() ]
		.sort( ( a, b ) => b.count - a.count )
		.slice( 0, 3 )
		.map( ( { count, el } ) => ( { count, ...pick( el, BOX ) } ) );

	const page = {
		body: pick( document.body, [ ...TEXT, 'background-color' ] ),
		h1: pick( firstOnPage( [ 'h1' ] ), TEXT ),
		h2: pick( firstOnPage( [ 'h2' ] ), TEXT ),
		h3: pick( firstOnPage( [ 'h3' ] ), TEXT ),
		// A link inside body copy (not navigation, header or footer).
		link: pick(
			( () => {
				for ( const el of document.querySelectorAll( 'p a, li a' ) ) {
					if (
						outsideEvents( el ) &&
						visible( el ) &&
						! el.closest( 'nav, header, footer, .menu' )
					) {
						return el;
					}
				}
				return null;
			} )(),
			[ 'color', 'text-decoration-line' ]
		),
		button: pick(
			firstOnPage( [
				'.button--primary',
				'.form-submit',
				'button[type="submit"]',
				'input[type="submit"]',
				'.button',
				'.btn',
			] ),
			[ ...TEXT, ...BOX ]
		),
		cards,
		sectionBackgrounds: [ ...sections.entries() ]
			.sort( ( a, b ) => b[ 1 ] - a[ 1 ] )
			.slice( 0, 6 )
			.map( ( [ color, count ] ) => ( { color, count } ) ),
	};

	// --- Design tokens -------------------------------------------------
	const names = new Set();
	for ( const sheet of document.styleSheets ) {
		let rules;
		try {
			rules = sheet.cssRules;
		} catch {
			continue; // Cross-origin stylesheet.
		}
		for ( const rule of rules ) {
			if ( ! rule.style ) {
				continue;
			}
			for ( const prop of rule.style ) {
				if ( TOKEN_PREFIXES.some( ( p ) => prop.startsWith( p ) ) ) {
					names.add( prop );
				}
			}
		}
	}
	const bodyStyle = window.getComputedStyle( document.body );
	const tokens = {};
	[ ...names ]
		.sort()
		.slice( 0, 120 )
		.forEach( ( name ) => {
			const value = bodyStyle.getPropertyValue( name ).trim();
			if ( value ) {
				tokens[ name ] = value;
			}
		} );

	// --- The events element --------------------------------------------
	const root = document.querySelector( '.jv-events' );
	let events = null;
	if ( root ) {
		const q = ( selector ) => root.querySelector( selector );
		const rootStyle = window.getComputedStyle( root );
		const button = q( '.jv-events__button' );
		const buttonStyle = button ? window.getComputedStyle( button ) : null;
		const warnings = [];

		const buttonContrast = buttonStyle
			? contrast( buttonStyle.color, buttonStyle.backgroundColor )
			: null;
		if ( buttonContrast !== null && buttonContrast < 4.5 ) {
			warnings.push(
				`Button text contrast is ${ buttonContrast }:1 (below 4.5:1). Adjust --jv-button-bg / --jv-button-text.`
			);
		}
		if ( root.scrollWidth > root.clientWidth + 1 ) {
			warnings.push(
				'The events element overflows horizontally. Check --jv-card-min-width and container padding.'
			);
		}
		if ( document.documentElement.scrollWidth > window.innerWidth + 1 ) {
			warnings.push( 'The page scrolls horizontally at this width.' );
		}

		const tokenValue = ( name ) =>
			rootStyle.getPropertyValue( name ).trim() || null;

		events = {
			wrapper: describe( root ),
			variant: root.closest( '.is-style-plain' ) ? 'plain' : 'cards',
			resolved: {
				accent: tokenValue( '--_jv-accent' ),
				buttonBg: tokenValue( '--_jv-button-bg' ),
				radius: tokenValue( '--_jv-radius' ),
				cardSurface: tokenValue( '--_jv-surface' ),
				border: tokenValue( '--_jv-border' ),
			},
			setTokens: Object.fromEntries(
				[
					'--jv-accent',
					'--jv-button-bg',
					'--jv-button-text',
					'--jv-button-radius',
					'--jv-radius',
					'--jv-card-bg',
					'--jv-border-color',
					'--jv-card-padding',
					'--jv-gap',
					'--jv-image-ratio',
					'--jv-title-size',
					'--jv-title-font',
				]
					.map( ( n ) => [ n, tokenValue( n ) ] )
					.filter( ( [ , v ] ) => v )
			),
			title: pick( q( '.jv-events__title' ), TEXT ),
			card: pick( q( '.jv-events__card' ), BOX ),
			date: pick( q( '.jv-events__date' ), TEXT ),
			pill: pick( q( '.jv-events__category' ), [ ...TEXT, ...BOX ] ),
			button: pick( button, [ ...TEXT, ...BOX ] ),
			buttonContrast,
			columns: ( () => {
				const grid = q( '.jv-events__grid' );
				return grid
					? window
							.getComputedStyle( grid )
							.gridTemplateColumns.split( ' ' )
							.filter( Boolean ).length
					: null;
			} )(),
			warnings,
		};
	}

	return {
		url: window.location.href,
		viewport: window.innerWidth,
		stack,
		page,
		tokens,
		events,
	};
} )();
