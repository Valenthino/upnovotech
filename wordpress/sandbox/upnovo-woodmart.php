<?php
/**
 * UpNovo Tech - WoodMart storefront layer.
 *
 * Replaces the retired Divi-era presentation layers. WooCommerce stays the
 * source of truth for products, prices, stock, variations and orders; WoodMart
 * owns the visual system; this file carries UpNovo business behaviour only:
 * product availability status, WhatsApp actions, French storefront wording,
 * the Burkina Faso checkout, WhatsApp-verified reviews and legacy redirects.
 *
 * WhatsApp OTP login itself lives in upnovo-openwa.php and is untouched.
 */

defined( 'ABSPATH' ) || exit;

define( 'UPNOVO_WM_VERSION', '1.0.0' );
define( 'UPNOVO_WM_WHATSAPP', '22662377559' );
define( 'UPNOVO_WM_PHONE_DISPLAY', '+226 62 37 75 59' );

/* -------------------------------------------------------------------------
 * Assets
 * ---------------------------------------------------------------------- */

function upnovo_wm_asset_url( string $file ): string {
	return content_url( '/novamira-sandbox/assets/' . $file );
}

function upnovo_wm_asset_ver( string $file ): string {
	$path = WP_CONTENT_DIR . '/novamira-sandbox/assets/' . $file;
	return file_exists( $path ) ? (string) filemtime( $path ) : UPNOVO_WM_VERSION;
}

function upnovo_wm_enqueue(): void {
	wp_enqueue_style(
		'upnovo-woodmart',
		upnovo_wm_asset_url( 'upnovo-woodmart.css' ),
		array( 'child-style' ),
		upnovo_wm_asset_ver( 'upnovo-woodmart.css' )
	);
}
add_action( 'wp_enqueue_scripts', 'upnovo_wm_enqueue', 10020 );

/* -------------------------------------------------------------------------
 * WhatsApp helpers
 * ---------------------------------------------------------------------- */

function upnovo_wm_wa_url( string $message = '' ): string {
	$base = 'https://wa.me/' . UPNOVO_WM_WHATSAPP;
	if ( '' === $message ) {
		$message = 'Bonjour UpNovo Tech, je souhaite un renseignement.';
	}
	return $base . '?text=' . rawurlencode( $message );
}

function upnovo_wm_product_wa_url( WC_Product $product, string $intent = 'question' ): string {
	$name = $product->get_name();
	$link = get_permalink( $product->get_id() );

	if ( 'notify' === $intent ) {
		$message = sprintf(
			'Bonjour UpNovo Tech, je souhaite etre prevenu(e) du prochain arrivage de : %1$s. %2$s',
			$name,
			$link
		);
	} else {
		$message = sprintf(
			'Bonjour UpNovo Tech, j\'ai une question concernant : %1$s. %2$s',
			$name,
			$link
		);
	}

	return upnovo_wm_wa_url( $message );
}

function upnovo_wm_whatsapp_shortcode( $atts ): string {
	$atts = shortcode_atts(
		array(
			'label' => 'Ecrire sur WhatsApp',
			'text'  => '',
			'class' => '',
		),
		$atts,
		'upnovo_whatsapp'
	);

	return sprintf(
		'<a class="upnovo-wa-btn %1$s" href="%2$s" target="_blank" rel="noopener nofollow"><span class="upnovo-wa-btn__icon" aria-hidden="true"></span>%3$s</a>',
		esc_attr( $atts['class'] ),
		esc_url( upnovo_wm_wa_url( $atts['text'] ) ),
		esc_html( $atts['label'] )
	);
}
add_shortcode( 'upnovo_whatsapp', 'upnovo_wm_whatsapp_shortcode' );

/**
 * Floating WhatsApp helper. Sits above the WoodMart sticky toolbar on mobile.
 */
function upnovo_wm_floating_whatsapp(): void {
	if ( is_admin() || is_checkout() ) {
		return;
	}

	$message = 'Bonjour UpNovo Tech, je souhaite un renseignement.';

	if ( is_product() ) {
		global $product;
		if ( $product instanceof WC_Product ) {
			$message = sprintf(
				'Bonjour UpNovo Tech, j\'ai une question concernant : %1$s. %2$s',
				$product->get_name(),
				get_permalink( $product->get_id() )
			);
		}
	}

	printf(
		'<a class="upnovo-wa-float" href="%1$s" target="_blank" rel="noopener nofollow" aria-label="Contacter UpNovo Tech sur WhatsApp"><span class="upnovo-wa-float__icon" aria-hidden="true"></span><span class="upnovo-wa-float__label">WhatsApp</span></a>',
		esc_url( upnovo_wm_wa_url( $message ) )
	);
}
add_action( 'wp_footer', 'upnovo_wm_floating_whatsapp', 260 );

/* -------------------------------------------------------------------------
 * Product availability status (_upnovo_availability: ready | coming-soon)
 * ---------------------------------------------------------------------- */

function upnovo_wm_availability( $product ): string {
	if ( is_numeric( $product ) ) {
		$product = wc_get_product( $product );
	}
	if ( ! $product instanceof WC_Product ) {
		return 'ready';
	}

	$value = $product->get_meta( '_upnovo_availability', true );

	if ( ! $value && $product->get_parent_id() ) {
		$value = get_post_meta( $product->get_parent_id(), '_upnovo_availability', true );
	}

	// A product without a price cannot be ordered, whatever the meta says.
	if ( '' === (string) $product->get_price() && ! $product->is_type( 'variable' ) ) {
		return 'coming-soon';
	}
	if ( $product->is_type( 'variable' ) && '' === (string) $product->get_variation_price( 'min', true ) ) {
		return 'coming-soon';
	}

	if ( in_array( $value, array( 'ready', 'coming-soon' ), true ) ) {
		return $value;
	}

	return $product->is_in_stock() ? 'ready' : 'coming-soon';
}

function upnovo_wm_is_orderable( $product ): bool {
	if ( is_numeric( $product ) ) {
		$product = wc_get_product( $product );
	}
	if ( ! $product instanceof WC_Product ) {
		return false;
	}

	return 'ready' === upnovo_wm_availability( $product )
		&& $product->is_in_stock()
		&& $product->is_purchasable();
}

/**
 * A product with no price cannot be sold, so it must not read as in stock
 * anywhere: the theme's own stock line, the badge and the action all follow
 * this one rule.
 */
function upnovo_wm_stock_status( $status, $product ) {
	if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! $product instanceof WC_Product ) {
		return $status;
	}
	if ( 'outofstock' === $status ) {
		return $status;
	}

	if ( 'coming-soon' === $product->get_meta( '_upnovo_availability', true ) ) {
		return 'outofstock';
	}

	// Price is read directly, never through is_in_stock(), to avoid recursion.
	$priceless = $product->is_type( 'variable' )
		? '' === (string) $product->get_variation_price( 'min', true )
		: '' === (string) $product->get_price();

	return $priceless ? 'outofstock' : $status;
}
add_filter( 'woocommerce_product_get_stock_status', 'upnovo_wm_stock_status', 20, 2 );
add_filter( 'woocommerce_product_variation_get_stock_status', 'upnovo_wm_stock_status', 20, 2 );

function upnovo_wm_status_label( string $status ): string {
	return 'coming-soon' === $status ? 'Bientot disponible' : 'Pret a commander';
}

/**
 * Admin control so availability is editable without touching code.
 */
function upnovo_wm_admin_field(): void {
	global $post;

	woocommerce_wp_select(
		array(
			'id'          => '_upnovo_availability',
			'label'       => 'Statut UpNovo',
			'description' => 'Determine le badge affiche et l\'action proposee au client. Un produit « Bientot disponible » n\'affiche jamais le bouton d\'ajout au panier.',
			'desc_tip'    => true,
			'value'       => get_post_meta( $post->ID, '_upnovo_availability', true ) ?: 'ready',
			'options'     => array(
				'ready'       => 'Pret a commander',
				'coming-soon' => 'Bientot disponible',
			),
		)
	);
}
add_action( 'woocommerce_product_options_inventory_product_data', 'upnovo_wm_admin_field' );

function upnovo_wm_admin_save( $product ): void {
	if ( ! isset( $_POST['_upnovo_availability'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		return;
	}
	$value = sanitize_key( wp_unslash( $_POST['_upnovo_availability'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	if ( ! in_array( $value, array( 'ready', 'coming-soon' ), true ) ) {
		$value = 'ready';
	}
	$product->update_meta_data( '_upnovo_availability', $value );
}
add_action( 'woocommerce_admin_process_product_object', 'upnovo_wm_admin_save' );

/**
 * Badge in the product card image area. Only "coming soon" needs a badge:
 * a green badge on every in-stock card is noise.
 */
function upnovo_wm_loop_badge(): void {
	global $product;
	if ( ! $product instanceof WC_Product ) {
		return;
	}
	if ( 'coming-soon' !== upnovo_wm_availability( $product ) ) {
		return;
	}
	echo '<span class="upnovo-badge upnovo-badge--soon">Bient&ocirc;t disponible</span>';
}
add_action( 'woocommerce_before_shop_loop_item_title', 'upnovo_wm_loop_badge', 11 );

function upnovo_wm_single_badge(): void {
	global $product;
	if ( ! $product instanceof WC_Product ) {
		return;
	}
	$status = upnovo_wm_availability( $product );
	printf(
		'<p class="upnovo-status upnovo-status--%1$s"><span class="upnovo-status__dot" aria-hidden="true"></span>%2$s</p>',
		esc_attr( $status ),
		'coming-soon' === $status ? 'Bient&ocirc;t disponible' : 'Pr&ecirc;t &agrave; commander'
	);
}
add_action( 'woocommerce_before_single_product_summary', 'upnovo_wm_single_badge', 6 );

/**
 * The WoodMart product layout renders description, specification and reviews as
 * its own blocks, so WooCommerce's tab block would duplicate all three. Drop it
 * and keep only the related-products output on that hook.
 */
function upnovo_wm_drop_duplicate_tabs(): void {
	remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_product_data_tabs', 10 );
}
add_action( 'wp', 'upnovo_wm_drop_duplicate_tabs', 20 );

/**
 * Related products, rendered from the product's own categories rather than a
 * hard-coded list, so the block stays correct as the catalogue grows.
 */
function upnovo_wm_related_products(): void {
	if ( ! function_exists( 'woocommerce_output_related_products' ) ) {
		return;
	}
	woocommerce_upsell_display();
	woocommerce_output_related_products();
}
add_action( 'upnovo_related_products', 'upnovo_wm_related_products' );

function upnovo_wm_related_args( array $args ): array {
	$args['posts_per_page'] = 5;
	$args['columns']        = 5;
	return $args;
}
add_filter( 'woocommerce_output_related_products_args', 'upnovo_wm_related_args', 20 );

/**
 * French, business-accurate stock wording.
 */
function upnovo_wm_availability_text( $text, $product ) {
	if ( ! $product instanceof WC_Product ) {
		return $text;
	}
	return 'coming-soon' === upnovo_wm_availability( $product )
		? 'Bient&ocirc;t disponible'
		: 'Pr&ecirc;t &agrave; commander';
}
add_filter( 'woocommerce_get_availability_text', 'upnovo_wm_availability_text', 20, 2 );

function upnovo_wm_availability_class( $class, $product ) {
	if ( ! $product instanceof WC_Product ) {
		return $class;
	}
	return 'coming-soon' === upnovo_wm_availability( $product )
		? 'upnovo-stock upnovo-stock--soon'
		: 'upnovo-stock upnovo-stock--ready';
}
add_filter( 'woocommerce_get_availability_class', 'upnovo_wm_availability_class', 20, 2 );

/**
 * Product cards: never offer "add to cart" on something we cannot sell today.
 */
function upnovo_wm_loop_action( $html, $product ) {
	if ( ! $product instanceof WC_Product || upnovo_wm_is_orderable( $product ) ) {
		return $html;
	}

	// "Demander sur" est enveloppe : sur une carte de 143 px le mobile n'en
	// garde que "WhatsApp", qui suffit a cote de l'icone.
	return sprintf(
		'<a href="%1$s" target="_blank" rel="noopener nofollow" class="button upnovo-wa-btn upnovo-wa-btn--loop" data-upnovo-wa="notify"><span class="upnovo-wa-btn__icon" aria-hidden="true"></span><span class="upnovo-wa-btn__long">Demander sur </span>WhatsApp</a>',
		esc_url( upnovo_wm_product_wa_url( $product, 'notify' ) )
	);
}
add_filter( 'woocommerce_loop_add_to_cart_link', 'upnovo_wm_loop_action', 30, 2 );

function upnovo_wm_loop_button_text( $text, $product = null ) {
	if ( $product instanceof WC_Product && $product->is_type( 'variable' ) && upnovo_wm_is_orderable( $product ) ) {
		return 'Voir les options';
	}
	return $text;
}
add_filter( 'woocommerce_product_add_to_cart_text', 'upnovo_wm_loop_button_text', 20, 2 );

/**
 * Product page: WhatsApp beside the purchase action, or instead of it.
 */
function upnovo_wm_single_wa_button(): void {
	global $product;
	if ( ! $product instanceof WC_Product ) {
		return;
	}
	printf(
		'<a class="upnovo-wa-btn upnovo-wa-btn--single" href="%1$s" target="_blank" rel="noopener nofollow"><span class="upnovo-wa-btn__icon" aria-hidden="true"></span>Poser une question sur WhatsApp</a>',
		esc_url( upnovo_wm_product_wa_url( $product, 'question' ) )
	);
}
add_action( 'woocommerce_after_add_to_cart_form', 'upnovo_wm_single_wa_button', 5 );

function upnovo_wm_single_soon_cta(): void {
	global $product;
	if ( ! $product instanceof WC_Product || upnovo_wm_is_orderable( $product ) ) {
		return;
	}

	printf(
		'<div class="upnovo-soon-panel"><p class="upnovo-soon-panel__title">Ce produit n\'est pas encore commandable</p><p class="upnovo-soon-panel__text">Nous publions le prix et le stock apr&egrave;s contr&ocirc;le de l\'arrivage. Aucune avance n\'est demand&eacute;e.</p><a class="upnovo-wa-btn upnovo-wa-btn--block" href="%1$s" target="_blank" rel="noopener nofollow"><span class="upnovo-wa-btn__icon" aria-hidden="true"></span>Me pr&eacute;venir sur WhatsApp</a></div>',
		esc_url( upnovo_wm_product_wa_url( $product, 'notify' ) )
	);
}
add_action( 'woocommerce_single_product_summary', 'upnovo_wm_single_soon_cta', 31 );

/**
 * Reassurance block under the purchase area, driven by the real policy.
 */
function upnovo_wm_single_trust(): void {
	global $product;
	if ( ! $product instanceof WC_Product ) {
		return;
	}

	$rows = array(
		array( 'call', 'Commande confirm&eacute;e par appel', 'Nous validons le mod&egrave;le, le montant, le lieu et l\'heure avant la livraison.' ),
		array( 'check', 'V&eacute;rifiez avant de payer', 'Vous contr&ocirc;lez le produit lors de la remise, puis vous payez.' ),
		array( 'truck', 'Livraison gratuite &agrave; Ouagadougou', 'Hors Ouagadougou, les frais sont confirm&eacute;s par appel avant l\'exp&eacute;dition.' ),
		array( 'wallet', 'Esp&egrave;ces, Orange Money ou Moov Money', 'Le paiement se fait au rendez-vous, apr&egrave;s v&eacute;rification.' ),
	);

	echo '<ul class="upnovo-trust">';
	foreach ( $rows as $row ) {
		printf(
			'<li class="upnovo-trust__item upnovo-trust__item--%1$s"><strong>%2$s</strong><span>%3$s</span></li>',
			esc_attr( $row[0] ),
			$row[1], // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$row[2]  // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		);
	}
	echo '</ul>';
}
add_action( 'woocommerce_single_product_summary', 'upnovo_wm_single_trust', 45 );

/**
 * Keep a product tag in sync with the availability meta so any WooCommerce or
 * WoodMart query (homepage rails, archives, widgets) can target upcoming
 * arrivals without hard-coded product IDs.
 */
function upnovo_wm_soon_tag_id(): int {
	$term = get_term_by( 'slug', 'bientot-disponible', 'product_tag' );
	if ( $term instanceof WP_Term ) {
		return (int) $term->term_id;
	}

	$created = wp_insert_term( 'Bientôt disponible', 'product_tag', array( 'slug' => 'bientot-disponible' ) );
	return is_wp_error( $created ) ? 0 : (int) $created['term_id'];
}

function upnovo_wm_sync_soon_tag( $product ): void {
	if ( is_numeric( $product ) ) {
		$product = wc_get_product( $product );
	}
	if ( ! $product instanceof WC_Product || $product->get_parent_id() ) {
		return;
	}

	$tag_id = upnovo_wm_soon_tag_id();
	if ( ! $tag_id ) {
		return;
	}

	$product_id = $product->get_id();
	$current    = wp_get_object_terms( $product_id, 'product_tag', array( 'fields' => 'ids' ) );
	$current    = is_wp_error( $current ) ? array() : array_map( 'intval', $current );
	$has        = in_array( $tag_id, $current, true );
	$should     = 'coming-soon' === upnovo_wm_availability( $product );

	if ( $should === $has ) {
		return;
	}

	$next = $should
		? array_merge( $current, array( $tag_id ) )
		: array_values( array_diff( $current, array( $tag_id ) ) );

	wp_set_object_terms( $product_id, $next, 'product_tag' );
}
add_action( 'woocommerce_update_product', 'upnovo_wm_sync_soon_tag', 30 );
add_action( 'woocommerce_new_product', 'upnovo_wm_sync_soon_tag', 30 );

/* -------------------------------------------------------------------------
 * WoodMart behaviour
 * ---------------------------------------------------------------------- */

add_filter( 'woodmart_toolbar_search', '__return_true' );

/**
 * Never show an empty five-star row. A rating appears only once a real review
 * exists.
 */
function upnovo_wm_rating_html( $html, $rating = null, $count = 0 ) {
	global $product;
	if ( $product instanceof WC_Product && $product->get_review_count() < 1 ) {
		return '';
	}
	return $html;
}
add_filter( 'woocommerce_product_get_rating_html', 'upnovo_wm_rating_html', 20, 3 );

/**
 * "CFA" alone is ambiguous locally. The store speaks in F CFA.
 */
function upnovo_wm_currency_symbol( $symbol, $currency ) {
	return 'XOF' === $currency ? 'F&nbsp;CFA' : $symbol;
}
add_filter( 'woocommerce_currency_symbol', 'upnovo_wm_currency_symbol', 20, 2 );

/**
 * The variable-product hint WooCommerce prints under the card duplicates what
 * the "Voir les options" button already says.
 */


/* -------------------------------------------------------------------------
 * Legacy URLs retired during the WoodMart migration
 * ---------------------------------------------------------------------- */

function upnovo_wm_legacy_redirects(): void {
	if ( is_admin() || wp_doing_ajax() ) {
		return;
	}

	$path = trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( '' === $path ) {
		return;
	}

	$map = array(
		'accueil'              => '/',
		'ordinateurs'          => '/product-category/ordinateurs-reconditionnes/',
		'iphone-reconditionnes' => '/product-category/iphone-reconditionnes/',
		'lunettes-connectees'  => '/product-category/lunettes-connectees/',
		'gadgets-intelligents' => '/product-category/gadgets-intelligents/',
		'maison-cuisine'       => '/product-category/maison-cuisine/',
		'mobilite-connectee'   => '/product-category/mobilite-connectee/',
		'apple-shopping-event' => '/boutique/',
		'outlet'               => '/boutique/',
		'promotions'           => '/boutique/',
		'stores'               => '/contact/',
		'our-contacts'         => '/contact/',
		'broadway-store'       => '/contact/',
		'valencia-store'       => '/contact/',
		'emeryville-store'     => '/contact/',
		'alameda-store'        => '/contact/',
		'delivery-return'      => '/livraison-paiement/',
		'blog-2'               => '/blog/',
		'home-mega-electronics' => '/',
	);

	if ( isset( $map[ $path ] ) ) {
		wp_safe_redirect( home_url( $map[ $path ] ), 301 );
		exit;
	}
}
add_action( 'template_redirect', 'upnovo_wm_legacy_redirects', 1 );
