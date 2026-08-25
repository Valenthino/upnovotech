<?php
/**
 * UpNovo Tech - WoodMart commerce behaviour.
 *
 * Burkina Faso checkout, WhatsApp-verified product reviews and French
 * storefront wording. Ported from the retired Divi-era layers so that no
 * business rule was lost in the WoodMart migration.
 *
 * Checkout order, by design:
 *   1. Nom complet
 *   2. E-mail (facultatif)
 *   3. Pays (verrouille sur le Burkina Faso, masque)
 *   4. Ville (Ouagadougou par defaut)
 *   5. Detecter ma position (geolocalisation du navigateur, sans Google Maps)
 *   6. Ou habitez-vous exactement (quartier et repere)
 *   7. Verification WhatsApp + code
 *   8. Confirmer ma commande
 *
 * The phone number is never asked twice: it comes from the verified WhatsApp
 * number, which upnovo-openwa.php writes into billing_phone.
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * Cities
 * ---------------------------------------------------------------------- */

/**
 * Ouagadougou first, then the four towns the shop delivers to most, then the
 * rest alphabetically. "Autre ville" reveals a free-text field.
 */
function upnovo_wc_cities(): array {
	$priority = array(
		'Ouagadougou',
		'Bobo-Dioulasso',
		'Fada N\'Gourma',
		'Koudougou',
		'Kaya',
	);

	$rest = array(
		'Banfora', 'Barsalogho', 'Batié', 'Bogandé', 'Boromo', 'Boulsa', 'Boussé',
		'Dano', 'Dédougou', 'Diapaga', 'Diébougou', 'Djibo', 'Dori',
		'Garango', 'Gaoua', 'Gorom-Gorom', 'Gourcy',
		'Houndé', 'Kombissiri', 'Kongoussi', 'Koupéla',
		'Léo', 'Manga', 'Nanoro', 'Niangoloko', 'Nouna',
		'Orodara', 'Ouahigouya', 'Ouargaye', 'Pama', 'Pô', 'Pouytenga',
		'Réo', 'Sapouy', 'Sebba', 'Sindou', 'Solenzo',
		'Tenkodogo', 'Titao', 'Toma', 'Tougan',
		'Yako', 'Zabré', 'Ziniaré', 'Zorgho',
	);

	if ( function_exists( 'collator_create' ) ) {
		$collator = collator_create( 'fr_FR' );
		if ( $collator ) {
			collator_sort( $collator, $rest );
		}
	} else {
		usort(
			$rest,
			static function ( $a, $b ) {
				return strcmp( remove_accents( $a ), remove_accents( $b ) );
			}
		);
	}

	$options = array();
	foreach ( array_merge( $priority, $rest ) as $city ) {
		$options[ $city ] = $city;
	}
	$options['__other__'] = 'Autre ville…';

	return apply_filters( 'upnovo_wc_cities', $options );
}

/* -------------------------------------------------------------------------
 * Full name field (one field instead of first name + last name)
 * ---------------------------------------------------------------------- */

function upnovo_wc_split_name( string $full_name ): array {
	$full_name = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $full_name ) ) ?: '' );
	$parts     = preg_split( '/\s+/u', $full_name, -1, PREG_SPLIT_NO_EMPTY ) ?: array();

	if ( count( $parts ) < 2 ) {
		return array( $full_name, '' );
	}

	$first = (string) array_shift( $parts );
	return array( $first, implode( ' ', $parts ) );
}

/* -------------------------------------------------------------------------
 * Checkout tailored to how UpNovo actually sells
 * ---------------------------------------------------------------------- */

function upnovo_wc_checkout_fields( array $fields ): array {
	$billing = $fields['billing'] ?? array();

	// The WhatsApp step owns the phone number, so it is never asked here.
	unset(
		$billing['billing_first_name'],
		$billing['billing_last_name'],
		$billing['billing_company'],
		$billing['billing_address_2'],
		$billing['billing_postcode'],
		$billing['billing_state'],
		$billing['billing_phone']
	);

	// 1. Nom complet
	$billing['billing_full_name'] = array(
		'type'              => 'text',
		'label'             => 'Nom complet',
		'placeholder'       => 'Prénom et nom',
		'required'          => true,
		'class'             => array( 'form-row-wide', 'upnovo-full-name-field' ),
		'input_class'       => array( 'upnovo-full-name-input' ),
		'priority'          => 10,
		'autocomplete'      => 'name',
		'custom_attributes' => array(
			'minlength' => '3',
			'maxlength' => '120',
		),
	);

	// 2. E-mail (facultatif)
	if ( isset( $billing['billing_email'] ) ) {
		$billing['billing_email'] = array_merge(
			$billing['billing_email'],
			array(
				'label'       => 'E-mail',
				'placeholder' => 'Pour recevoir la confirmation écrite',
				'required'    => false,
				'priority'    => 20,
				'class'       => array( 'form-row-wide' ),
			)
		);
	}

	// 3. Pays - locked to Burkina Faso and hidden by CSS, still posted.
	$billing['billing_country'] = array_merge(
		$billing['billing_country'] ?? array(),
		array(
			'type'     => 'country',
			'label'    => 'Pays',
			'required' => true,
			'priority' => 30,
			'default'  => 'BF',
			'class'    => array( 'form-row-wide', 'upnovo-country-field' ),
		)
	);

	// 4. Ville
	$billing['billing_city'] = array_merge(
		$billing['billing_city'] ?? array(),
		array(
			'type'        => 'select',
			'label'       => 'Ville',
			'required'    => true,
			'priority'    => 40,
			'options'     => upnovo_wc_cities(),
			'default'     => 'Ouagadougou',
			'class'       => array( 'form-row-wide', 'upnovo-city-field' ),
			'input_class' => array( 'upnovo-city-select' ),
		)
	);

	$billing['billing_city_other'] = array(
		'type'        => 'text',
		'label'       => 'Précisez votre ville',
		'placeholder' => 'Nom de la ville',
		'required'    => false,
		'priority'    => 45,
		'class'       => array( 'form-row-wide', 'upnovo-city-other-field' ),
	);

	// 5. Position - a custom field type so WooCommerce places it between the
	//    city (40) and the address (60) instead of after the whole form.
	$billing['billing_upnovo_geo'] = array(
		'type'     => 'upnovo_geo',
		'label'    => '',
		'required' => false,
		'priority' => 50,
		'class'    => array( 'form-row-wide', 'upnovo-geo-row' ),
	);

	// 6. Ou habitez-vous exactement
	$billing['billing_address_1'] = array_merge(
		$billing['billing_address_1'] ?? array(),
		array(
			'label'       => 'Où habitez-vous exactement ?',
			'placeholder' => 'Quartier, rue ou repère connu. Ex. Somgandé, non loin de la clinique Jean Baptiste',
			'required'    => true,
			'priority'    => 60,
			'class'       => array( 'form-row-wide' ),
		)
	);

	$fields['billing'] = $billing;

	if ( isset( $fields['order']['order_comments'] ) ) {
		$fields['order']['order_comments']['label']       = 'Précisions pour la livraison';
		$fields['order']['order_comments']['placeholder'] = 'Heure qui vous arrange, autre numéro, indications pour trouver le lieu…';
	}

	return $fields;
}
add_filter( 'woocommerce_checkout_fields', 'upnovo_wc_checkout_fields', 20 );

function upnovo_wc_default_country( $country ) {
	return $country ?: 'BF';
}
add_filter( 'default_checkout_billing_country', 'upnovo_wc_default_country', 20 );

function upnovo_wc_default_city( $city ) {
	return $city ?: 'Ouagadougou';
}
add_filter( 'default_checkout_billing_city', 'upnovo_wc_default_city', 20 );

/**
 * Burkina Faso has no postcode or state in practice. Keep the locale honest so
 * WooCommerce never validates a field the customer cannot fill, and so the
 * address-i18n script does not reorder or relabel the rows client-side.
 */
function upnovo_wc_country_locale( array $locale ): array {
	$locale['BF'] = array_merge(
		$locale['BF'] ?? array(),
		array(
			'postcode'  => array(
				'required' => false,
				'hidden'   => true,
			),
			'state'     => array(
				'required' => false,
				'hidden'   => true,
			),
			'city'      => array(
				'required' => true,
				'label'    => 'Ville',
				'priority' => 40,
				'class'    => array( 'form-row-wide' ),
			),
			'address_1' => array(
				'required'    => true,
				'label'       => 'Où habitez-vous exactement ?',
				'placeholder' => 'Quartier, rue ou repère connu',
				'priority'    => 60,
				'class'       => array( 'form-row-wide' ),
			),
			'address_2' => array(
				'required' => false,
				'hidden'   => true,
			),
			'company'   => array(
				'required' => false,
				'hidden'   => true,
			),
			'email'     => array(
				'required'    => false,
				'label'       => 'E-mail',
				'placeholder' => 'Pour recevoir la confirmation écrite',
				'priority'    => 20,
				'class'       => array( 'form-row-wide' ),
			),
		)
	);

	return $locale;
}
add_filter( 'woocommerce_get_country_locale', 'upnovo_wc_country_locale', 20 );

/* -------------------------------------------------------------------------
 * Step 5 - Detecter ma position
 *
 * Uses the browser Geolocation API only. No Google Maps key, no map tile, no
 * third-party request. A reading coarser than UPNOVO_GEO_MAX_ACCURACY is a
 * city-or-region-level guess, so it is rejected rather than stored: a pin on
 * the middle of Ouagadougou helps nobody deliver.
 * ---------------------------------------------------------------------- */

const UPNOVO_GEO_MAX_ACCURACY = 1000;
const UPNOVO_GEO_GOOD_ACCURACY = 120;

function upnovo_wc_geo_field( $field, $key = '', $args = array(), $value = null ): string {
	$lat = isset( $_POST['upnovo_geo_lat'] ) ? sanitize_text_field( wp_unslash( $_POST['upnovo_geo_lat'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$lng = isset( $_POST['upnovo_geo_lng'] ) ? sanitize_text_field( wp_unslash( $_POST['upnovo_geo_lng'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$acc = isset( $_POST['upnovo_geo_accuracy'] ) ? sanitize_text_field( wp_unslash( $_POST['upnovo_geo_accuracy'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

	// WooCommerce does not wrap custom field types, and the address-i18n script
	// sorts .form-row siblings by data-priority. Owning the row keeps the block
	// between the city and the address instead of jumping to the top.
	return sprintf(
		'<p class="form-row form-row-wide upnovo-geo-row" id="billing_upnovo_geo_field" data-priority="50">'
			. '<span class="upnovo-geo" data-upnovo-geo data-max-accuracy="%1$s" data-good-accuracy="%2$s">'
			. '<span class="upnovo-geo__label">Votre position (facultatif)</span>'
			. '<span class="upnovo-geo__intro">Partagez votre position pour aider le livreur &agrave; vous trouver. Rien n&rsquo;est publi&eacute;&nbsp;: elle est jointe uniquement &agrave; votre commande.</span>'
			. '<button type="button" class="upnovo-geo__btn" data-upnovo-geo-btn>'
			. '<span class="upnovo-geo__pin" aria-hidden="true"></span>D&eacute;tecter ma position</button>'
			. '<span class="upnovo-geo__status" data-upnovo-geo-status role="status" aria-live="polite"></span>'
			. '<input type="hidden" name="upnovo_geo_lat" value="%3$s" data-upnovo-geo-lat />'
			. '<input type="hidden" name="upnovo_geo_lng" value="%4$s" data-upnovo-geo-lng />'
			. '<input type="hidden" name="upnovo_geo_accuracy" value="%5$s" data-upnovo-geo-accuracy />'
			. '</span></p>',
		esc_attr( (string) UPNOVO_GEO_MAX_ACCURACY ),
		esc_attr( (string) UPNOVO_GEO_GOOD_ACCURACY ),
		esc_attr( $lat ),
		esc_attr( $lng ),
		esc_attr( $acc )
	);
}
add_filter( 'woocommerce_form_field_upnovo_geo', 'upnovo_wc_geo_field', 10, 4 );

function upnovo_wc_store_geo( WC_Order $order, array $data ): void {
	$lat = isset( $_POST['upnovo_geo_lat'] ) ? (float) wp_unslash( $_POST['upnovo_geo_lat'] ) : 0.0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$lng = isset( $_POST['upnovo_geo_lng'] ) ? (float) wp_unslash( $_POST['upnovo_geo_lng'] ) : 0.0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$acc = isset( $_POST['upnovo_geo_accuracy'] ) ? (float) wp_unslash( $_POST['upnovo_geo_accuracy'] ) : 0.0; // phpcs:ignore WordPress.Security.NonceVerification.Missing

	if ( 0.0 === $lat || 0.0 === $lng ) {
		return;
	}
	if ( abs( $lat ) > 90 || abs( $lng ) > 180 ) {
		return;
	}
	// Reject anything too coarse to be a doorstep.
	if ( $acc > 0 && $acc > UPNOVO_GEO_MAX_ACCURACY ) {
		return;
	}

	$order->update_meta_data( '_upnovo_geo_lat', number_format( $lat, 6, '.', '' ) );
	$order->update_meta_data( '_upnovo_geo_lng', number_format( $lng, 6, '.', '' ) );
	$order->update_meta_data( '_upnovo_geo_accuracy', (int) round( $acc ) );
}
add_action( 'woocommerce_checkout_create_order', 'upnovo_wc_store_geo', 25, 2 );

function upnovo_wc_geo_map_link( WC_Order $order ): string {
	$lat = $order->get_meta( '_upnovo_geo_lat' );
	$lng = $order->get_meta( '_upnovo_geo_lng' );
	if ( ! $lat || ! $lng ) {
		return '';
	}
	return 'https://maps.google.com/?q=' . rawurlencode( $lat . ',' . $lng );
}

/**
 * Show the captured position on the admin order screen.
 */
function upnovo_wc_admin_geo( WC_Order $order ): void {
	$link = upnovo_wc_geo_map_link( $order );
	if ( ! $link ) {
		return;
	}
	$acc = (int) $order->get_meta( '_upnovo_geo_accuracy' );
	printf(
		'<p><strong>Position du client&nbsp;:</strong> <a href="%1$s" target="_blank" rel="noopener">%2$s, %3$s</a>%4$s</p>',
		esc_url( $link ),
		esc_html( $order->get_meta( '_upnovo_geo_lat' ) ),
		esc_html( $order->get_meta( '_upnovo_geo_lng' ) ),
		$acc ? esc_html( sprintf( ' (précision ±%d m)', $acc ) ) : ''
	);
}
add_action( 'woocommerce_admin_order_data_after_shipping_address', 'upnovo_wc_admin_geo', 20 );

/* -------------------------------------------------------------------------
 * Posted data, validation and persistence
 * ---------------------------------------------------------------------- */

function upnovo_wc_checkout_posted_data( array $data ): array {
	$full_name = sanitize_text_field( wp_unslash( $data['billing_full_name'] ?? '' ) );
	list( $first, $last ) = upnovo_wc_split_name( $full_name );

	$data['billing_full_name']  = trim( $first . ' ' . $last );
	$data['billing_first_name'] = $first;
	$data['billing_last_name']  = $last;

	// "Autre ville" replaces the select value with what the customer typed.
	if ( '__other__' === ( $data['billing_city'] ?? '' ) ) {
		$other = sanitize_text_field( wp_unslash( $data['billing_city_other'] ?? '' ) );
		$data['billing_city'] = $other;
	}

	return $data;
}
add_filter( 'woocommerce_checkout_posted_data', 'upnovo_wc_checkout_posted_data', 20 );

function upnovo_wc_checkout_value( $value, string $input ) {
	if ( 'billing_full_name' !== $input || ! empty( $value ) || ! function_exists( 'WC' ) || ! WC()->customer ) {
		return $value;
	}
	return trim( WC()->customer->get_billing_first_name() . ' ' . WC()->customer->get_billing_last_name() );
}
add_filter( 'woocommerce_checkout_get_value', 'upnovo_wc_checkout_value', 20, 2 );

function upnovo_wc_validate_checkout( array $data, WP_Error $errors ): void {
	if ( mb_strlen( trim( (string) ( $data['billing_full_name'] ?? '' ) ) ) < 3 ) {
		$errors->add( 'billing_full_name', 'Veuillez saisir votre nom complet.' );
	}

	if ( '' === trim( (string) ( $data['billing_city'] ?? '' ) ) ) {
		$errors->add( 'billing_city', 'Veuillez indiquer votre ville.' );
	}

	// The phone comes from the verified WhatsApp number, never from a form field.
	// When the WhatsApp gateway is active it owns that message, so this only
	// speaks up if the gateway is absent and nothing else would catch it.
	if ( function_exists( 'upnovo_openwa_is_configured' ) ) {
		return;
	}

	$phone = preg_replace( '/\D+/', '', (string) ( $data['billing_phone'] ?? '' ) );
	if ( strlen( (string) $phone ) < 8 ) {
		$errors->add( 'billing_phone', 'Vérifiez votre numéro WhatsApp&nbsp;: c’est ce numéro que nous appelons pour confirmer la commande.' );
	}
}
add_action( 'woocommerce_after_checkout_validation', 'upnovo_wc_validate_checkout', 20, 2 );

function upnovo_wc_store_full_name( WC_Order $order, array $data ): void {
	$full_name = trim( (string) ( $data['billing_full_name'] ?? '' ) );
	if ( '' === $full_name ) {
		return;
	}
	list( $first, $last ) = upnovo_wc_split_name( $full_name );
	$order->set_billing_first_name( $first );
	$order->set_billing_last_name( $last );
	$order->update_meta_data( '_billing_full_name', $full_name );
}
add_action( 'woocommerce_checkout_create_order', 'upnovo_wc_store_full_name', 20, 2 );

function upnovo_wc_store_customer_full_name( int $customer_id, array $data ): void {
	if ( $customer_id < 1 ) {
		return;
	}
	$full_name = trim( (string) ( $data['billing_full_name'] ?? '' ) );
	if ( '' === $full_name ) {
		return;
	}
	list( $first, $last ) = upnovo_wc_split_name( $full_name );
	update_user_meta( $customer_id, 'first_name', $first );
	update_user_meta( $customer_id, 'last_name', $last );
	update_user_meta( $customer_id, 'billing_first_name', $first );
	update_user_meta( $customer_id, 'billing_last_name', $last );
	update_user_meta( $customer_id, '_billing_full_name', $full_name );
}
add_action( 'woocommerce_checkout_update_user_meta', 'upnovo_wc_store_customer_full_name', 20, 2 );

/**
 * Explain the process where the customer is deciding.
 */
function upnovo_wc_checkout_notice(): void {
	echo '<div class="upnovo-process">'
		. '<p class="upnovo-process__title">Comment se passe la suite</p>'
		. '<ol class="upnovo-process__steps">'
		. '<li>Nous vous appelons pour confirmer le produit, le montant, le lieu et l\'heure.</li>'
		. '<li>Vous v&eacute;rifiez le produit lors de la remise.</li>'
		. '<li>Vous payez ensuite en esp&egrave;ces, par Orange Money ou par Moov Money.</li>'
		. '</ol>'
		. '<p class="upnovo-process__note">Livraison gratuite &agrave; Ouagadougou. Pour une autre ville, les frais sont confirm&eacute;s avec vous par appel avant l\'exp&eacute;dition.</p>'
		. '</div>';
}
add_action( 'woocommerce_before_checkout_form', 'upnovo_wc_checkout_notice', 8 );
add_action( 'woocommerce_before_cart_totals', 'upnovo_wc_checkout_notice', 8 );

function upnovo_wc_order_button_text(): string {
	return 'Confirmer ma commande';
}
add_filter( 'woocommerce_order_button_text', 'upnovo_wc_order_button_text', 20 );

/* -------------------------------------------------------------------------
 * Checkout assets
 * ---------------------------------------------------------------------- */

function upnovo_wc_checkout_assets(): void {
	if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() ) {
		return;
	}
	$js  = WP_CONTENT_DIR . '/novamira-sandbox/assets/upnovo-checkout.js';
	$css = WP_CONTENT_DIR . '/novamira-sandbox/assets/upnovo-checkout.css';

	wp_enqueue_style(
		'upnovo-checkout',
		content_url( '/novamira-sandbox/assets/upnovo-checkout.css' ),
		array( 'upnovo-woodmart' ),
		file_exists( $css ) ? (string) filemtime( $css ) : '1.0.0'
	);

	wp_enqueue_script(
		'upnovo-checkout',
		content_url( '/novamira-sandbox/assets/upnovo-checkout.js' ),
		array(),
		file_exists( $js ) ? (string) filemtime( $js ) : '1.0.0',
		true
	);
}
add_action( 'wp_enqueue_scripts', 'upnovo_wc_checkout_assets', 10030 );

/**
 * The checkout location picker requests the Google Maps API with
 * `loading=async`, but its own script still calls `new google.maps.Map()`
 * synchronously, which throws. Dropping the async flag restores the classic
 * loader the plugin was written against.
 */
function upnovo_wc_fix_gmaps_loader( $src, $handle ) {
	if ( false !== strpos( (string) $src, 'maps.googleapis.com/maps/api/js' ) ) {
		$src = str_replace( array( '&loading=async', '?loading=async&', 'loading=async&' ), array( '', '?', '' ), $src );
	}
	return $src;
}
add_filter( 'script_loader_src', 'upnovo_wc_fix_gmaps_loader', 20, 2 );

/* -------------------------------------------------------------------------
 * WhatsApp-verified product reviews
 * ---------------------------------------------------------------------- */

function upnovo_wc_reviews_tab( array $tabs ): array {
	global $product;
	if ( $product instanceof WC_Product && comments_open( $product->get_id() ) ) {
		$tabs['reviews'] = array(
			'title'    => 'Avis clients',
			'priority' => 40,
			'callback' => 'upnovo_wc_reviews_tab_content',
		);
	}
	return $tabs;
}
add_filter( 'woocommerce_product_tabs', 'upnovo_wc_reviews_tab', 30 );

/**
 * La session WhatsApp verifiee, ou l'equivalent accorde par un autre canal.
 * Le filtre laisse passer l'invitation d'avis envoyee par WhatsApp apres une
 * livraison : le lien est arrive sur le numero du client, la preuve est la.
 */
function upnovo_wc_whatsapp_verified(): array {
	$session = function_exists( 'upnovo_openwa_verified_session' ) ? (array) upnovo_openwa_verified_session() : array();

	return (array) apply_filters( 'upnovo_whatsapp_verified_session', $session );
}

function upnovo_wc_reviews_tab_content(): void {
	if ( ! upnovo_wc_whatsapp_verified() ) {
		printf(
			'<div class="upnovo-review-gate"><strong>Avis v&eacute;rifi&eacute;s par WhatsApp</strong><span>Connectez-vous avec le code re&ccedil;u sur WhatsApp. Apr&egrave;s un achat, vous pourrez publier votre avis sans saisir d\'adresse e-mail.</span><a class="button" href="%s">Continuer avec WhatsApp</a></div>',
			esc_url( wc_get_page_permalink( 'myaccount' ) )
		);
	}
	comments_template();
}

function upnovo_wc_require_login_for_reviews( $pre ) {
	return function_exists( 'is_product' ) && is_product() ? '1' : $pre;
}
add_filter( 'pre_option_comment_registration', 'upnovo_wc_require_login_for_reviews', 20 );

function upnovo_wc_review_form_args( array $args ): array {
	if ( ! is_user_logged_in() || ! upnovo_wc_whatsapp_verified() ) {
		$gate = sprintf(
			'<p class="must-log-in upnovo-review-gate">V&eacute;rifiez votre num&eacute;ro WhatsApp avant de laisser un avis. <a class="button" href="%s">Continuer avec WhatsApp</a></p>',
			esc_url( wc_get_page_permalink( 'myaccount' ) )
		);

		if ( ! is_user_logged_in() ) {
			$args['must_log_in'] = $gate;
		} else {
			$args['comment_field'] = $gate;
			$args['submit_button'] = '';
			$args['submit_field']  = '%1$s%2$s';
		}
	}

	$args['title_reply']  = 'Partagez votre expérience';
	$args['label_submit'] = 'Publier mon avis';

	return $args;
}
add_filter( 'woocommerce_product_review_comment_form_args', 'upnovo_wc_review_form_args', 20 );

function upnovo_wc_guard_review( array $commentdata ): array {
	$post_id = absint( $commentdata['comment_post_ID'] ?? 0 );
	if ( $post_id && 'product' === get_post_type( $post_id ) && ! upnovo_wc_whatsapp_verified() ) {
		wp_die(
			'Vérifiez votre numéro WhatsApp avant de publier un avis.',
			'Avis WhatsApp',
			array( 'response' => 403 )
		);
	}
	return $commentdata;
}
add_filter( 'preprocess_comment', 'upnovo_wc_guard_review', 20 );

/* -------------------------------------------------------------------------
 * French wording for the strings WooCommerce and WoodMart leave in English
 * or phrase awkwardly for this store
 * ---------------------------------------------------------------------- */

function upnovo_wc_strings( $translated, $text, $domain ) {
	if ( is_admin() ) {
		return $translated;
	}

	if ( 'sg-checkout-location-picker' === $domain ) {
		if ( str_contains( $text, 'Detect Current Location' ) ) {
			return 'Autorisez la localisation, puis déplacez le repère si nécessaire.';
		}
		if ( 'Set your billing location in map' === $text ) {
			return 'Où livrer votre commande ?';
		}
		return $translated;
	}

	if ( 'woocommerce' !== $domain && 'woodmart' !== $domain ) {
		return $translated;
	}

	$map = array(
		'Select options'          => 'Voir les options',
		'Choix des options'       => 'Voir les options',
		'Sélectionner les options' => 'Voir les options',
		'Read more'               => 'Voir le produit',
		'Lire la suite'           => 'Voir le produit',
		'Billing details'         => 'Vos coordonnées',
		'Country / Region'        => 'Pays',
		'Pays/région'             => 'Pays',
		'Détails de facturation'  => 'Vos coordonnées',
		'Your order'              => 'Récapitulatif',
		'Votre commande'          => 'Récapitulatif',
		'Shipping'                => 'Livraison',
		'Cart totals'             => 'Total du panier',
		'Cart'                    => 'Panier',
		'Shopping cart'           => 'Votre panier',
		'View cart'               => 'Voir le panier',
		'Checkout'                => 'Commander',
		'Subtotal'                => 'Sous-total',
		'Sous-total'              => 'Sous-total',
		'Related products'        => 'Produits similaires',
		'Produits similaires'     => 'Produits similaires',
		'Additional information'  => 'Caractéristiques',
		'Informations complémentaires' => 'Caractéristiques',
		'Reviews'                 => 'Avis clients',
		'Search for products'     => 'Rechercher un ordinateur, un téléphone ou un gadget…',
		'Search products'         => 'Rechercher un ordinateur, un téléphone ou un gadget…',
		'Recherche de produits'   => 'Rechercher un ordinateur, un téléphone ou un gadget…',
		'No products in the cart.' => 'Votre panier est vide.',
		'Aucun produit dans le panier.' => 'Votre panier est vide.',
		'Continue shopping'       => 'Continuer mes achats',
		'Return to shop'          => 'Retour à la boutique',
		'Retour à la boutique'    => 'Retour à la boutique',
		'Place order'             => 'Confirmer ma commande',
		'Apply coupon'            => 'Appliquer',
		'Coupon code'             => 'Code promo',
		'Order received'          => 'Commande enregistrée',
		'Thank you. Your order has been received.' => 'Merci. Votre commande est enregistrée. Nous vous appelons pour la confirmer.',
		'Merci. Votre commande a été reçue.' => 'Merci. Votre commande est enregistrée. Nous vous appelons pour la confirmer.',
		'My account'              => 'Mon compte',
		'Wishlist'                => 'Favoris',
		'Liste de souhaits'       => 'Favoris',
		'Compare'                 => 'Comparer',
		'Quick view'              => 'Aperçu rapide',
		'Add to cart'             => 'Ajouter au panier',
		'In stock'                => 'Prêt à commander',
		'En stock'                => 'Prêt à commander',
		'Out of stock'            => 'Bientôt disponible',
		'Rupture de stock'        => 'Bientôt disponible',
		'Home'                    => 'Accueil',
		'Shop'                    => 'Boutique',
		'Account'                 => 'Compte',
		'Search'                  => 'Recherche',
	);

	return $map[ $text ] ?? $translated;
}
add_filter( 'gettext', 'upnovo_wc_strings', 30, 3 );
