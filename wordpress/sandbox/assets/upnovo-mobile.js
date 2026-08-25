/**
 * UpNovo Tech - comportements mobiles.
 *
 * Trois choses que le CSS ne peut pas faire seul : savoir quel onglet de la
 * barre basse correspond a la page ouverte, tenir le compteur du panier a jour
 * apres un ajout AJAX, et donner un retour visuel a la pastille d'ajout rapide.
 */
( function () {
	'use strict';

	function body() {
		return document.body;
	}

	function hasClass( name ) {
		return body().classList.contains( name );
	}

	function isHome() {
		return hasClass( 'home' );
	}

	function isShop() {
		return hasClass( 'post-type-archive-product' ) ||
			hasClass( 'tax-product_cat' ) ||
			hasClass( 'tax-product_tag' ) ||
			hasClass( 'single-product' );
	}

	function isAccount() {
		return hasClass( 'woocommerce-account' );
	}

	function isCart() {
		return hasClass( 'woocommerce-cart' ) || hasClass( 'woocommerce-checkout' );
	}

	var TABS = [
		{ selector: '.wd-toolbar-home', match: isHome },
		{ selector: '.wd-toolbar-shop', match: isShop },
		{ selector: '.wd-header-my-account', match: isAccount },
		{ selector: '.wd-header-cart', match: isCart }
	];

	/**
	 * L'onglet actif. Une page produit compte pour Boutique : c'est de la que
	 * le client vient et c'est la qu'il repart.
	 */
	function markCurrentTab() {
		var toolbar = document.querySelector( '.wd-toolbar' );
		if ( ! toolbar ) {
			return;
		}

		TABS.forEach( function ( tab ) {
			var el = toolbar.querySelector( tab.selector );
			if ( ! el ) {
				return;
			}
			el.classList.toggle( 'upn-tab-current', tab.match() );
		} );
	}

	/**
	 * WooCommerce remplace le fragment du panier apres chaque ajout. Le nombre
	 * y est ecrit en toutes lettres ("2 articles") : on n'en garde que le
	 * chiffre, et on cache la pastille quand le panier est vide.
	 */
	function syncCartBadge() {
		var cart = document.querySelector( '.wd-toolbar .wd-header-cart' );
		if ( ! cart ) {
			return;
		}

		var number = cart.querySelector( '.wd-cart-number' );
		if ( ! number ) {
			return;
		}

		var count = parseInt( ( number.textContent || '' ).replace( /[^0-9]/g, '' ), 10 );
		if ( isNaN( count ) ) {
			count = 0;
		}

		cart.classList.toggle( 'upn-cart-empty', count === 0 );
	}

	/**
	 * La pastille d'ajout rapide : occupee, puis validee, puis au repos. Sans
	 * cela le client tape deux fois parce que rien ne bouge.
	 */
	function watchQuickAdd() {
		document.addEventListener( 'click', function ( event ) {
			var target = event.target;
			if ( ! target || ! target.closest ) {
				return;
			}
			var btn = target.closest( '.upn-quick-add.ajax_add_to_cart' );
			if ( ! btn ) {
				return;
			}
			btn.classList.add( 'is-loading' );
		}, true );
	}

	function quickAddDone( button ) {
		if ( ! button || ! button.classList || ! button.classList.contains( 'upn-quick-add' ) ) {
			return;
		}
		button.classList.remove( 'is-loading' );
		button.classList.add( 'is-done' );
		window.setTimeout( function () {
			button.classList.remove( 'is-done' );
		}, 1600 );
	}

	/**
	 * Si un ajout echoue, la pastille ne doit pas rester grisee pour toujours.
	 */
	function clearStuckButtons() {
		var stuck = document.querySelectorAll( '.upn-quick-add.is-loading' );
		Array.prototype.forEach.call( stuck, function ( el ) {
			el.classList.remove( 'is-loading' );
		} );
	}

	function bindWooEvents() {
		if ( ! window.jQuery ) {
			return;
		}

		window.jQuery( document.body )
			.on( 'added_to_cart', function ( event, fragments, hash, button ) {
				syncCartBadge();
				markCurrentTab();
				quickAddDone( button && button.length ? button[ 0 ] : null );
				clearStuckButtons();
			} )
			.on( 'wc_fragments_refreshed wc_fragments_loaded removed_from_cart', function () {
				syncCartBadge();
			} );

		window.jQuery( document ).on( 'ajaxError', clearStuckButtons );
	}

	function init() {
		markCurrentTab();
		syncCartBadge();
		watchQuickAdd();
		bindWooEvents();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
