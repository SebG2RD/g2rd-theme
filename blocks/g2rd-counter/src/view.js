/**
 * Frontend JavaScript for G2RD Counter Block
 * Handles animations and interactions
 */

/**
 * Nombre de décimales d'un nombre (5.5 → 1, 100 → 0, 5.55 → 2).
 *
 * @param {number} n
 * @return {number}
 */
function countDecimals( n ) {
	if ( ! Number.isFinite( n ) ) return 0;
	const s = String( n );
	const dot = s.indexOf( "." );
	return dot === -1 ? 0 : s.length - dot - 1;
}

/**
 * Counter Animation Class
 */
class CounterAnimation {
	constructor( element ) {
		this.element = element;
		this.numberElement = element.querySelector( ".counter-number" );
		this.circleProgress = element.querySelector( ".counter-circle-progress" );
		this.barFill = element.querySelector( ".counter-bar-fill" );

		if ( ! this.numberElement ) return;

		// Get data attributes
		this.startValue = parseFloat( this.element.dataset.start ) || 0;
		this.endValue = parseFloat( this.element.dataset.end ) || 100;
		// Décimales : la valeur explicite (> 0) l'emporte ; sinon on infère depuis les
		// nombres saisis pour ne pas arrondir (ex. 5.5 → 1 décimale → « 5.5 », pas « 6 »).
		const explicitDecimals = parseInt( this.element.dataset.decimals ) || 0;
		this.decimals =
			explicitDecimals > 0
				? explicitDecimals
				: Math.max(
						countDecimals( this.startValue ),
						countDecimals( this.endValue )
				  );
		this.duration = parseInt( this.element.dataset.duration ) || 2000;
		this.prefix = this.element.dataset.prefix || "";
		this.suffix = this.element.dataset.suffix || "";
		this.thousands = this.element.dataset.thousands || "none";

		this.hasAnimated = false;
		this.setupIntersectionObserver();
	}

	/**
	 * Setup Intersection Observer for scroll-triggered animation
	 */
	setupIntersectionObserver() {
		const prefersReducedMotion = window.matchMedia(
			"(prefers-reduced-motion: reduce)"
		).matches;

		if ( prefersReducedMotion ) {
			this.showFinalValue();
			return;
		}

		const observer = new IntersectionObserver(
			( entries ) => {
				entries.forEach( ( entry ) => {
					if ( entry.isIntersecting && ! this.hasAnimated ) {
						this.startAnimation();
						this.hasAnimated = true;
					}
				} );
			},
			{
				threshold: 0.5,
				rootMargin: "0px 0px -10% 0px",
			}
		);

		observer.observe( this.element );
	}

	/**
	 * Show final value without animation
	 */
	showFinalValue() {
		const formattedValue = this.formatNumber( this.endValue );
		this.numberElement.textContent = formattedValue;

		if ( this.circleProgress ) {
			const circumference = 2 * Math.PI * 50;
			const progress = ( this.endValue / 100 ) * circumference;
			this.circleProgress.style.strokeDasharray = `${ progress } ${ circumference }`;
		}

		if ( this.barFill ) {
			this.barFill.style.width = `${ this.endValue }%`;
		}
	}

	/**
	 * Start the counter animation
	 */
	startAnimation() {
		const range = this.endValue - this.startValue;
		// L'origine du temps est le premier horodatage requestAnimationFrame, pas
		// performance.now() : certains moteurs de rendu (Googlebot, navigateurs sans
		// tête à temps virtuel) livrent un horodatage antérieur, ce qui rendait la
		// progression négative et affichait des valeurs comme « -2 386 974 € ».
		let startTime = null;

		const animate = ( currentTime ) => {
			if ( startTime === null ) {
				startTime = currentTime;
			}
			const elapsed = currentTime - startTime;
			// Bornage strict 0..1 : jamais de valeur hors de l'intervalle début/fin.
			const progress = Math.min( Math.max( elapsed / this.duration, 0 ), 1 );
			const easedProgress = this.easeOutQuart( progress );
			const currentValue = this.startValue + range * easedProgress;

			this.numberElement.textContent = this.formatNumber( currentValue );

			if ( this.circleProgress ) {
				this.animateCircle( currentValue );
			}

			if ( this.barFill ) {
				this.animateBar( currentValue );
			}

			if ( progress < 1 ) {
				requestAnimationFrame( animate );
			} else {
				this.showFinalValue();
			}
		};

		requestAnimationFrame( animate );
	}

	animateCircle( currentValue ) {
		if ( ! this.circleProgress ) return;
		const circumference = 2 * Math.PI * 50;
		const progress = ( currentValue / 100 ) * circumference;
		this.circleProgress.style.strokeDasharray = `${ progress } ${ circumference }`;
	}

	animateBar( currentValue ) {
		if ( ! this.barFill ) return;
		this.barFill.style.width = `${ currentValue }%`;
	}

	formatNumber( value ) {
		let formatted = value.toFixed( this.decimals );

		if ( this.thousands === "comma" ) {
			formatted = formatted.replace( /\B(?=(\d{3})+(?!\d))/g, "," );
		} else if ( this.thousands === "space" ) {
			formatted = formatted.replace( /\B(?=(\d{3})+(?!\d))/g, " " );
		}

		return formatted;
	}

	easeOutQuart( t ) {
		return 1 - Math.pow( 1 - t, 4 );
	}
}

/**
 * Initialise un seul bloc compteur.
 *
 * @param {HTMLElement} block
 */
function initCounter( block ) {
	if ( block.dataset.g2rdInit ) return;
	block.dataset.g2rdInit = "1";
	new CounterAnimation( block );
}

/**
 * Initialise tous les blocs compteurs non encore initialisés.
 *
 * @param {Document|HTMLElement} [root]
 */
function initAllCounters( root ) {
	( root || document )
		.querySelectorAll( ".wp-block-g2rd-counter:not([data-g2rd-init])" )
		.forEach( ( el ) => initCounter( /** @type {HTMLElement} */ ( el ) ) );
}

/**
 * Ajustement responsive des cercles SVG sur mobile.
 */
function handleResize() {
	document.querySelectorAll( ".wp-block-g2rd-counter" ).forEach( ( block ) => {
		const circle = block.querySelector( ".counter-circle" );
		if ( circle && window.innerWidth < 480 ) {
			const svg = circle.querySelector( "svg" );
			if ( svg ) {
				svg.setAttribute( "width", "80" );
				svg.setAttribute( "height", "80" );
				svg.querySelectorAll( "circle" ).forEach( ( c ) => {
					c.setAttribute( "cx", "40" );
					c.setAttribute( "cy", "40" );
					c.setAttribute( "r", "30" );
				} );
			}
		}
	} );
}

// Frontend : init au chargement du DOM
document.addEventListener( "DOMContentLoaded", function () {
	initAllCounters();
	handleResize();
	window.addEventListener( "resize", handleResize );
} );

// Éditeur Gutenberg (canvas iframe) : MutationObserver pour les blocs rendus par React.
// Les rappels sont regroupés sur une frame : sans cela, chaque mutation du DOM
// (animations, carte, lazy load) relançait une recherche dans toute la page.
if ( typeof MutationObserver !== "undefined" ) {
	let _counterScheduled = false;
	var _counterObserver = new MutationObserver( function () {
		if ( _counterScheduled ) return;
		_counterScheduled = true;
		requestAnimationFrame( function () {
			_counterScheduled = false;
			initAllCounters();
		} );
	} );

	if ( document.body ) {
		_counterObserver.observe( document.body, { childList: true, subtree: true } );
	} else {
		document.addEventListener( "DOMContentLoaded", function () {
			_counterObserver.observe( document.body, { childList: true, subtree: true } );
		} );
	}
}

/**
 * Expose animation trigger for manual use
 */
window.G2RDCounter = {
	triggerAnimation: function ( selector ) {
		document
			.querySelectorAll( selector || ".wp-block-g2rd-counter" )
			.forEach( ( el ) => {
				const animation = new CounterAnimation( /** @type {HTMLElement} */ ( el ) );
				animation.startAnimation();
			} );
	},
};
