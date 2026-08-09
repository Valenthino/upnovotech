<?php
/**
 * Plugin Name: Up Novo Commerce
 * Description: Conversion-focused WooCommerce and Divi 5 configuration for Up Novo Tech.
 * Version: 1.0.0
 * Author: Up Novo Tech
 *
 * Deployment target: wp-content/novamira-sandbox/upnovo-commerce.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

const UPNOVO_SITE_VERSION = '2026.08.09.10';
const UPNOVO_WHATSAPP     = '22662377559';

add_action( 'init', 'upnovo_maybe_deploy_site', 25 );
add_action( 'wp_enqueue_scripts', 'upnovo_enqueue_styles', 30 );
add_filter( 'woocommerce_checkout_fields', 'upnovo_checkout_fields' );
add_filter( 'woocommerce_billing_fields', 'upnovo_billing_fields', 99 );
add_filter( 'woocommerce_default_address_fields', 'upnovo_default_address_fields', 99 );
add_filter( 'woocommerce_get_country_locale', 'upnovo_country_locale', 99 );
add_filter( 'default_checkout_billing_country', static fn() => 'BF' );
add_filter( 'default_checkout_billing_city', static fn() => 'Ouagadougou' );
add_action( 'woocommerce_checkout_order_created', 'upnovo_record_order_context' );
add_action( 'woocommerce_thankyou', 'upnovo_thankyou_whatsapp', 20 );
add_action( 'woocommerce_before_add_to_cart_button', 'upnovo_buy_now_field' );
add_filter( 'woocommerce_add_to_cart_redirect', 'upnovo_buy_now_redirect' );
add_filter( 'woocommerce_loop_add_to_cart_link', 'upnovo_catalog_action', 10, 3 );
add_action( 'wp_footer', 'upnovo_floating_whatsapp' );
add_filter( 'woocommerce_order_button_text', static fn() => 'Confirmer la commande' );
add_filter( 'woocommerce_product_add_to_cart_text', 'upnovo_loop_button_text', 10, 2 );
add_filter( 'woocommerce_product_single_add_to_cart_text', static fn() => 'Acheter maintenant' );

/**
 * One-time, versioned site deployment. It creates only Up Novo-owned pages,
 * menus, and Theme Builder layouts, then leaves visual editing to Divi.
 */
function upnovo_maybe_deploy_site(): void {
	if ( get_option( 'upnovo_site_version' ) === UPNOVO_SITE_VERSION ) {
		return;
	}

	if ( ! is_admin() && ! defined( 'REST_REQUEST' ) ) {
		return;
	}

	upnovo_configure_catalog();

	$pages  = upnovo_deploy_pages();
	$menu   = upnovo_deploy_menu( $pages );
	$footer = upnovo_deploy_footer_menu( $pages );

	if ( current_user_can( 'edit_theme_options' ) ) {
		upnovo_deploy_theme_builder( $menu, $footer );
	}

	update_option( 'woocommerce_price_num_decimals', 0 );
	update_option( 'woocommerce_checkout_privacy_policy_text', 'Vos informations servent uniquement à traiter votre commande, organiser la livraison et assurer le suivi. Consultez notre [privacy_policy].' );
	foreach ( [ 'UPN-T480S', 'UPN-T460S', 'UPN-T580' ] as $sku ) {
		$product_id = wc_get_product_id_by_sku( $sku );
		$product    = $product_id ? wc_get_product( $product_id ) : false;
		if ( $product ) {
			$product->set_featured( true );
			$product->save();
		}
	}

	update_option( 'upnovo_site_version', UPNOVO_SITE_VERSION );
}

/**
 * Configure the sellable laptop options and prepare future device ranges.
 */
function upnovo_configure_catalog(): void {
	$iphone_category = upnovo_ensure_product_category( 'iPhone reconditionnés', 'iphone-reconditionnes' );
	$gadgets_term    = get_term_by( 'slug', 'gadgets-intelligents', 'product_cat' );
	$glasses_category = upnovo_ensure_product_category(
		'Lunettes connectées',
		'lunettes-connectees',
		$gadgets_term ? (int) $gadgets_term->term_id : 0
	);

	$laptops = [
		'UPN-T480S' => [ 'base' => 160000, 'stock' => 3 ],
		'UPN-T460S' => [ 'base' => 140000, 'stock' => 2 ],
		'UPN-T580'  => [ 'base' => 200000, 'stock' => 2 ],
		'UPN-T470S' => [ 'base' => 150000, 'stock' => 0 ],
		'UPN-T570'  => [ 'base' => 180000, 'stock' => 0 ],
	];
	foreach ( $laptops as $sku => $config ) {
		upnovo_configure_variable_laptop( $sku, $config['base'], $config['stock'] );
	}

	if ( $iphone_category ) {
		foreach ( [ 13, 14, 15, 16, 17 ] as $generation ) {
			upnovo_prepare_iphone_draft( $generation, $iphone_category );
		}
	}
	if ( $glasses_category ) {
		upnovo_prepare_future_product(
			'UPN-SMART-GLASSES',
			'Lunettes connectées - modèle à renseigner',
			$glasses_category,
			[ 'Couleur' => [ 'Noir', 'Transparent' ], 'État' => [ 'Très bon', 'Excellent' ] ]
		);
	}
}

function upnovo_ensure_product_category( string $name, string $slug, int $parent = 0 ): int {
	$term = get_term_by( 'slug', $slug, 'product_cat' );
	if ( $term ) {
		return (int) $term->term_id;
	}
	$created = wp_insert_term( $name, 'product_cat', [ 'slug' => $slug, 'parent' => $parent ] );
	return is_wp_error( $created ) ? 0 : (int) $created['term_id'];
}

function upnovo_attribute( string $name, array $options, bool $variation, int $position ): WC_Product_Attribute {
	$attribute = new WC_Product_Attribute();
	$attribute->set_id( 0 );
	$attribute->set_name( $name );
	$attribute->set_options( $options );
	$attribute->set_position( $position );
	$attribute->set_visible( true );
	$attribute->set_variation( $variation );
	return $attribute;
}

function upnovo_configure_variable_laptop( string $sku, int $base_price, int $stock ): void {
	$product_id = wc_get_product_id_by_sku( $sku );
	if ( ! $product_id ) {
		return;
	}

	wp_set_object_terms( $product_id, 'variable', 'product_type' );
	$product = new WC_Product_Variable( $product_id );
	$product->set_attributes( [
		upnovo_attribute( 'Mémoire RAM', [ '8 Go', '16 Go' ], true, 0 ),
		upnovo_attribute( 'Stockage SSD', [ '256 Go', '512 Go' ], true, 1 ),
		upnovo_attribute( 'État', [ 'Reconditionné professionnel' ], false, 2 ),
		upnovo_attribute( 'Garantie', [ 'Échange 30 jours' ], false, 3 ),
		upnovo_attribute( 'Livraison', [ 'Ouagadougou' ], false, 4 ),
		upnovo_attribute( 'Paiement', [ 'À la livraison après vérification' ], false, 5 ),
	] );
	$product->set_default_attributes( [ 'memoire-ram' => '8 Go', 'stockage-ssd' => '256 Go' ] );
	$product->set_manage_stock( false );
	$product->set_stock_status( $stock > 0 ? 'instock' : 'outofstock' );
	$short_description = $product->get_short_description();
	if ( ! str_contains( $short_description, 'RAM et SSD au choix' ) ) {
		$product->set_short_description( $short_description . '<p><strong>RAM et SSD au choix :</strong> sélectionnez la configuration avant d\'acheter. Le prix final s\'affiche immédiatement.</p>' );
	}
	$product->set_regular_price( '' );
	$product->set_sale_price( '' );
	$product->set_price( '' );
	$product->save();

	foreach ( $product->get_children() as $variation_id ) {
		wp_delete_post( $variation_id, true );
	}

	$configurations = [
		[ '8 Go', '256 Go', 0 ],
		[ '16 Go', '256 Go', 25000 ],
		[ '8 Go', '512 Go', 30000 ],
		[ '16 Go', '512 Go', 55000 ],
	];
	foreach ( $configurations as [ $ram, $ssd, $supplement ] ) {
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $product_id );
		$variation->set_attributes( [ 'memoire-ram' => $ram, 'stockage-ssd' => $ssd ] );
		$variation->set_sku( $sku . '-' . sanitize_title( $ram ) . '-' . sanitize_title( $ssd ) );
		$variation->set_regular_price( (string) ( $base_price + $supplement ) );
		$variation->set_price( (string) ( $base_price + $supplement ) );
		$variation->set_manage_stock( true );
		$variation->set_stock_quantity( $stock );
		$variation->set_stock_status( $stock > 0 ? 'instock' : 'outofstock' );
		$variation->set_status( 'publish' );
		$variation->save();
	}

	WC_Product_Variable::sync( $product_id );
	wc_delete_product_transients( $product_id );
}

function upnovo_prepare_iphone_draft( int $generation, int $category_id ): void {
	upnovo_prepare_future_product(
		'UPN-IP' . $generation,
		'iPhone ' . $generation . ' reconditionné',
		$category_id,
		[ 'Capacité' => [ '128 Go', '256 Go', '512 Go' ], 'État' => [ 'Très bon', 'Excellent' ], 'Couleur' => [ 'À renseigner' ] ]
	);
}

function upnovo_prepare_future_product( string $sku, string $name, int $category_id, array $attribute_map ): void {
	$product_id = wc_get_product_id_by_sku( $sku );
	$product    = $product_id ? new WC_Product_Variable( $product_id ) : new WC_Product_Variable();
	$product->set_name( $name );
	$product->set_sku( $sku );
	$product->set_status( 'draft' );
	$product->set_category_ids( [ $category_id ] );
	$product->set_description( 'Modèle de catalogue prêt à recevoir les photos, prix, stocks et variations avant publication.' );
	$attributes = [];
	$position   = 0;
	foreach ( $attribute_map as $attribute_name => $options ) {
		$attributes[] = upnovo_attribute( $attribute_name, $options, true, $position++ );
	}
	$product->set_attributes( $attributes );
	$product->save();
}

function upnovo_page_layout( string $title, string $body, string $background = '#FFFFFF', string $max_width = '980px' ): string {
	return '[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="' . esc_attr( $background ) . '" custom_padding="70px||70px||true|false" global_colors_info="{}"]'
		. '[et_pb_row _builder_version="5.9.0" width="90%" max_width="' . esc_attr( $max_width ) . '" global_colors_info="{}"]'
		. '[et_pb_column type="4_4" _builder_version="5.9.0" global_colors_info="{}"]'
		. '[et_pb_text _builder_version="5.9.0" header_font="Manrope|800|||||||" header_font_size="46px" header_font_size_phone="34px" header_line_height="1.08em" header_text_color="#101828" header_2_font="Manrope|800|||||||" header_2_text_color="#101828" header_3_font="Manrope|800|||||||" header_3_text_color="#101828" text_font="DM Sans||||||||" text_font_size="17px" text_line_height="1.75em" text_text_color="#5D6B82" global_colors_info="{}"]'
		. '<h1>' . wp_kses_post( $title ) . '</h1>' . $body
		. '[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]';
}

function upnovo_catalog_preview_content( string $eyebrow, string $title, string $intro, array $features, string $whatsapp_message ): string {
	$columns = '';
	foreach ( array_slice( $features, 0, 3 ) as $feature ) {
		$heading = esc_html( (string) ( $feature[0] ?? '' ) );
		$copy    = esc_html( (string) ( $feature[1] ?? '' ) );
		$columns .= '[et_pb_column type="1_3" _builder_version="5.9.0" background_color="#FFFFFF" custom_padding="28px|28px|28px|28px|true|true" border_radii="on|18px|18px|18px|18px" border_width_all="1px" border_color_all="#DDE6F2" global_colors_info="{}"]'
			. '[et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_text_color="#101828" text_font="DM Sans||||||||" text_text_color="#5D6B82" global_colors_info="{}"]'
			. '<h3>' . $heading . '</h3><p>' . $copy . '</p>[/et_pb_text][/et_pb_column]';
	}
	$url = 'https://wa.me/22662377559?text=' . rawurlencode( $whatsapp_message );

	return '[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#071A3A" custom_padding="76px||76px||true|false" global_colors_info="{}"]'
		. '[et_pb_row column_structure="3_5,2_5" make_equal="on" _builder_version="5.9.0" width="94%" max_width="1260px" custom_padding="0px||0px||true|false" global_colors_info="{}"]'
		. '[et_pb_column type="3_5" _builder_version="5.9.0" custom_padding="0px|42px|0px|0px|false|false" global_colors_info="{}"]'
		. '[et_pb_text _builder_version="5.9.0" header_font="Manrope|800|||||||" header_font_size="52px" header_font_size_phone="36px" header_line_height="1.04em" header_text_color="#FFFFFF" text_font="DM Sans||||||||" text_font_size="18px" text_line_height="1.7em" text_text_color="#DCE9FF" global_colors_info="{}"]'
		. '<p class="upnovo-eyebrow upnovo-eyebrow-light">' . esc_html( $eyebrow ) . '</p><h1>' . esc_html( $title ) . '</h1><p>' . esc_html( $intro ) . '</p>[/et_pb_text]'
		. '[et_pb_button button_url="' . esc_url( $url ) . '" url_new_window="on" button_text="Demander la disponibilité" _builder_version="5.9.0" custom_button="on" button_text_color="#071A3A" button_bg_color="#FFFFFF" button_border_width="0px" button_border_radius="12px" button_font="Manrope|800|||||||" custom_padding="15px|22px|15px|22px|true|true" global_colors_info="{}"][/et_pb_button][/et_pb_column]'
		. '[et_pb_column type="2_5" _builder_version="5.9.0" background_color="#0B5CFF" custom_padding="32px|32px|32px|32px|true|true" border_radii="on|20px|20px|20px|20px" global_colors_info="{}"]'
		. '[et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_text_color="#FFFFFF" text_font="DM Sans||||||||" text_text_color="#EAF3FF" global_colors_info="{}"]<h3>Catalogue en préparation</h3><p>Nous publions uniquement les appareils dont les photos, l’état, la capacité, le prix et le stock ont été vérifiés.</p><p><strong>Aucune avance demandée.</strong> La commande sera confirmée par téléphone et réglée à la livraison.</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]'
		. '[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#F5F8FF" custom_padding="70px||74px||true|false" global_colors_info="{}"]'
		. '[et_pb_row _builder_version="5.9.0" width="94%" max_width="1260px" custom_padding="0px||20px||true|false" global_colors_info="{}"]'
		. '[et_pb_column type="4_4" _builder_version="5.9.0" global_colors_info="{}"]'
		. '[et_pb_text _builder_version="5.9.0" header_2_font="Manrope|800|||||||" header_2_font_size="38px" header_2_font_size_phone="30px" header_2_text_color="#101828" text_font="DM Sans||||||||" text_text_color="#5D6B82" global_colors_info="{}"]<h2>Chaque détail sera clairement indiqué.</h2><p>Une fiche complète, un prix transparent et un achat direct, sans panier compliqué.</p>[/et_pb_text][/et_pb_column][/et_pb_row]'
		. '[et_pb_row column_structure="1_3,1_3,1_3" use_custom_gutter="on" gutter_width="2" make_equal="on" _builder_version="5.9.0" width="94%" max_width="1260px" custom_padding="0px||0px||true|false" module_class="upnovo-preview-grid" global_colors_info="{}"]'
		. $columns . '[/et_pb_row][/et_pb_section]'
		. '[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#FFFFFF" custom_padding="54px||58px||true|false" global_colors_info="{}"]'
		. '[et_pb_row column_structure="3_4,1_4" _builder_version="5.9.0" width="94%" max_width="1260px" background_color="#EAF3FF" custom_padding="30px|30px|30px|30px|true|true" border_radii="on|18px|18px|18px|18px" global_colors_info="{}"]'
		. '[et_pb_column type="3_4" _builder_version="5.9.0" global_colors_info="{}"]'
		. '[et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_text_color="#101828" text_font="DM Sans||||||||" text_text_color="#5D6B82" global_colors_info="{}"]<h3>Vous recherchez déjà un modèle précis ?</h3><p>Envoyez-nous le modèle, la capacité souhaitée et votre budget. Nous vous prévenons dès qu’un appareil conforme est disponible.</p>[/et_pb_text][/et_pb_column]'
		. '[et_pb_column type="1_4" _builder_version="5.9.0" global_colors_info="{}"]'
		. '[et_pb_button button_url="' . esc_url( $url ) . '" url_new_window="on" button_text="Écrire sur WhatsApp" button_alignment="right" button_alignment_tablet="left" _builder_version="5.9.0" custom_button="on" button_text_color="#FFFFFF" button_bg_color="#0B5CFF" button_border_width="0px" button_border_radius="12px" button_font="Manrope|800|||||||" custom_padding="14px|20px|14px|20px|true|true" global_colors_info="{}"][/et_pb_button][/et_pb_column][/et_pb_row][/et_pb_section]';
}

function upnovo_home_content_legacy(): string {
	$hero = home_url( '/wp-content/uploads/upnovo-assets/our-laptops-ouagadougou.png' );

	return <<<DIVI
[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#F5F7FB" custom_padding="56px||48px||true|false" overflow-x="hidden" overflow-y="hidden" global_colors_info="{}"]
[et_pb_row column_structure="1_2,1_2" use_custom_gutter="on" gutter_width="2" make_equal="on" _builder_version="5.9.0" width="90%" max_width="1280px" custom_padding="0px||0px||true|false" global_colors_info="{}"]
[et_pb_column type="1_2" _builder_version="5.9.0" custom_padding="20px|34px|20px|0px|false|false" custom_padding_tablet="10px|0px|28px|0px|false|false" custom_padding_phone="0px|0px|24px|0px|false|false" global_colors_info="{}"]
[et_pb_text _builder_version="5.9.0" text_font="DM Sans||||||||" text_text_color="#5D6B82" text_font_size="18px" text_line_height="1.65em" header_font="Manrope|800|||||||" header_text_color="#101828" header_font_size="56px" header_font_size_tablet="44px" header_font_size_phone="36px" header_line_height="1.06em" custom_margin="||22px||false|false" global_colors_info="{}"]<p class="upnovo-eyebrow">Ordinateurs professionnels reconditionnés</p><h1>Le bon ordinateur pour travailler, étudier et avancer.</h1><p>Des Lenovo ThinkPad testés à Ouagadougou et livrés avec paiement après vérification.</p>[/et_pb_text]
[et_pb_button button_url="/ordinateurs/" button_text="Voir les ordinateurs" button_alignment="left" _builder_version="5.9.0" custom_button="on" button_text_size="16px" button_text_color="#FFFFFF" button_bg_color="#0B5CFF" button_border_width="0px" button_border_radius="10px" button_font="Manrope|700|||||||" custom_margin="0px|12px|10px|0px|false|false" custom_padding="15px|24px|15px|24px|true|true" global_colors_info="{}"][/et_pb_button]
[et_pb_button button_url="https://wa.me/22662377559?text=Bonjour%20Up%20Novo%20Tech%2C%20je%20souhaite%20un%20conseil%20pour%20choisir%20un%20ordinateur." url_new_window="on" button_text="Conseil sur WhatsApp" button_alignment="left" _builder_version="5.9.0" custom_button="on" button_text_size="16px" button_text_color="#0B5CFF" button_bg_color="#FFFFFF" button_border_width="1px" button_border_color="#0B5CFF" button_border_radius="10px" button_font="Manrope|700|||||||" custom_margin="-56px|0px|10px|205px|false|false" custom_margin_tablet="0px|0px|10px|0px|false|false" custom_padding="14px|22px|14px|22px|true|true" global_colors_info="{}"][/et_pb_button]
[/et_pb_column]
[et_pb_column type="1_2" _builder_version="5.9.0" background_color="#FFFFFF" custom_padding="18px|18px|18px|18px|true|true" border_radii="on|22px|22px|22px|22px" box_shadow_style="preset2" box_shadow_color="rgba(15,52,111,0.10)" global_colors_info="{}"]
[et_pb_image src="$hero" alt="Ordinateurs portables Lenovo reconditionnés à Ouagadougou" align="center" _builder_version="5.9.0" width="100%" global_colors_info="{}"][/et_pb_image]
[/et_pb_column][/et_pb_row][/et_pb_section]

[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#FFFFFF" custom_padding="22px||22px||true|false" global_colors_info="{}"]
[et_pb_row column_structure="1_4,1_4,1_4,1_4" _builder_version="5.9.0" width="90%" max_width="1280px" custom_padding="0px||0px||true|false" module_class="upnovo-trust-strip" global_colors_info="{}"]
[et_pb_column type="1_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_font_size="16px" header_3_text_color="#101828" text_font="DM Sans||||||||" text_font_size="14px" text_text_color="#5D6B82" global_colors_info="{}"]<h3>Testés et fiables</h3><p>Chaque machine est contrôlée avant livraison.</p>[/et_pb_text][/et_pb_column]
[et_pb_column type="1_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_font_size="16px" header_3_text_color="#101828" text_font="DM Sans||||||||" text_font_size="14px" text_text_color="#5D6B82" global_colors_info="{}"]<h3>Paiement rassurant</h3><p>Vous payez à la livraison après vérification.</p>[/et_pb_text][/et_pb_column]
[et_pb_column type="1_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_font_size="16px" header_3_text_color="#101828" text_font="DM Sans||||||||" text_font_size="14px" text_text_color="#5D6B82" global_colors_info="{}"]<h3>Livraison à Ouaga</h3><p>Quartier, repère et heure confirmés par téléphone.</p>[/et_pb_text][/et_pb_column]
[et_pb_column type="1_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_font_size="16px" header_3_text_color="#101828" text_font="DM Sans||||||||" text_font_size="14px" text_text_color="#5D6B82" global_colors_info="{}"]<h3>Assistance WhatsApp</h3><p>Conseil avant et après votre achat.</p>[/et_pb_text][/et_pb_column]
[/et_pb_row][/et_pb_section]

[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#F5F7FB" custom_padding="72px||66px||true|false" global_colors_info="{}"]
[et_pb_row _builder_version="5.9.0" width="90%" max_width="1280px" custom_padding="0px||22px||true|false" global_colors_info="{}"][et_pb_column type="4_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_2_font="Manrope|800|||||||" header_2_font_size="38px" header_2_font_size_phone="30px" header_2_line_height="1.12em" header_2_text_color="#101828" text_font="DM Sans||||||||" text_font_size="17px" text_text_color="#5D6B82" max_width="720px" global_colors_info="{}"]<h2>Choisissez selon votre besoin</h2><p>Des ordinateurs professionnels aujourd'hui, avec une boutique prête à accueillir montres connectées, appareils de cuisine et gadgets intelligents.</p>[/et_pb_text][/et_pb_column][/et_pb_row]
[et_pb_row column_structure="2_5,1_5,1_5,1_5" use_custom_gutter="on" gutter_width="2" _builder_version="5.9.0" width="90%" max_width="1280px" custom_padding="0px||0px||true|false" global_colors_info="{}"]
[et_pb_column type="2_5" _builder_version="5.9.0" background_color="#0D1526" custom_padding="28px|28px|28px|28px|true|true" border_radii="on|14px|14px|14px|14px" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_font_size="25px" header_3_text_color="#FFFFFF" text_font="DM Sans||||||||" text_text_color="#C6D0E0" global_colors_info="{}"]<h3>Ordinateurs reconditionnés</h3><p>ThinkPad Lenovo fiables pour le travail, les études et le business.</p><p><a href="/ordinateurs/">Voir les modèles</a></p>[/et_pb_text][/et_pb_column]
[et_pb_column type="1_5" _builder_version="5.9.0" background_color="#EAF1FF" custom_padding="28px|22px|28px|22px|true|true" border_radii="on|14px|14px|14px|14px" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_font_size="20px" header_3_text_color="#101828" text_font="DM Sans||||||||" text_text_color="#5D6B82" global_colors_info="{}"]<h3>Montres connectées</h3><p>Une catégorie prête pour vos prochains arrivages.</p>[/et_pb_text][/et_pb_column]
[et_pb_column type="1_5" _builder_version="5.9.0" background_color="#FFFFFF" custom_padding="28px|22px|28px|22px|true|true" border_radii="on|14px|14px|14px|14px" border_width_all="1px" border_color_all="#DDE4F0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_font_size="20px" header_3_text_color="#101828" text_font="DM Sans||||||||" text_text_color="#5D6B82" global_colors_info="{}"]<h3>Maison et cuisine</h3><p>Air fryers et appareils utiles au quotidien.</p>[/et_pb_text][/et_pb_column]
[et_pb_column type="1_5" _builder_version="5.9.0" background_color="#0B5CFF" custom_padding="28px|22px|28px|22px|true|true" border_radii="on|14px|14px|14px|14px" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_font_size="20px" header_3_text_color="#FFFFFF" text_font="DM Sans||||||||" text_text_color="#EAF1FF" global_colors_info="{}"]<h3>Gadgets intelligents</h3><p>Lunettes connectées, accessoires et nouveautés.</p>[/et_pb_text][/et_pb_column]
[/et_pb_row][/et_pb_section]

[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#FFFFFF" custom_padding="72px||72px||true|false" global_colors_info="{}"]
[et_pb_row _builder_version="5.9.0" width="90%" max_width="1280px" custom_padding="0px||16px||true|false" global_colors_info="{}"][et_pb_column type="4_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_2_font="Manrope|800|||||||" header_2_font_size="38px" header_2_font_size_phone="30px" header_2_text_color="#101828" text_font="DM Sans||||||||" text_text_color="#5D6B82" global_colors_info="{}"]<h2>Nos ThinkPad disponibles</h2><p>Des modèles professionnels, contrôlés et prêts à l'emploi.</p>[/et_pb_text][et_pb_shop type="featured" posts_number="3" columns_number="3" include_categories="17" show_pagination="off" _builder_version="5.9.0" title_font="Manrope|700|||||||" title_text_color="#101828" price_font="Manrope|800|||||||" price_text_color="#0B5CFF" sale_badge_background_color="#0B5CFF" global_colors_info="{}"][/et_pb_shop][et_pb_button button_url="/boutique/" button_text="Voir toute la boutique" button_alignment="center" _builder_version="5.9.0" custom_button="on" button_text_color="#FFFFFF" button_bg_color="#0B5CFF" button_border_width="0px" button_border_radius="10px" button_font="Manrope|700|||||||" custom_padding="14px|24px|14px|24px|true|true" custom_margin="28px||||false|false" global_colors_info="{}"][/et_pb_button][/et_pb_column][/et_pb_row]
[/et_pb_section]

[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#0D1526" custom_padding="66px||66px||true|false" global_colors_info="{}"]
[et_pb_row column_structure="3_5,2_5" make_equal="on" _builder_version="5.9.0" width="90%" max_width="1280px" custom_padding="0px||0px||true|false" global_colors_info="{}"]
[et_pb_column type="3_5" _builder_version="5.9.0" custom_padding="0px|32px|0px|0px|false|false" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_2_font="Manrope|800|||||||" header_2_font_size="40px" header_2_font_size_phone="31px" header_2_text_color="#FFFFFF" header_2_line_height="1.1em" text_font="DM Sans||||||||" text_font_size="18px" text_text_color="#C6D0E0" global_colors_info="{}"]<h2>Commandez sans stress.</h2><p>Choisissez votre machine, indiquez votre numéro et votre quartier, puis payez après vérification lors de la livraison.</p>[/et_pb_text][/et_pb_column]
[et_pb_column type="2_5" _builder_version="5.9.0" background_color="#FFFFFF" custom_padding="28px|28px|28px|28px|true|true" border_radii="on|14px|14px|14px|14px" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_text_color="#101828" text_font="DM Sans||||||||" text_text_color="#5D6B82" global_colors_info="{}"]<h3>Votre commande en 3 gestes</h3><p><strong>1.</strong> Ajoutez le produit au panier.</p><p><strong>2.</strong> Saisissez téléphone, quartier et repère.</p><p><strong>3.</strong> Nous vous appelons avant la livraison.</p>[/et_pb_text][et_pb_button button_url="/boutique/" button_text="Commencer ma commande" _builder_version="5.9.0" custom_button="on" button_text_color="#FFFFFF" button_bg_color="#0B5CFF" button_border_width="0px" button_border_radius="10px" button_font="Manrope|700|||||||" custom_padding="14px|20px|14px|20px|true|true" global_colors_info="{}"][/et_pb_button][/et_pb_column]
[/et_pb_row][/et_pb_section]

[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#EAF1FF" custom_padding="72px||72px||true|false" global_colors_info="{}"]
[et_pb_row column_structure="1_2,1_2" _builder_version="5.9.0" width="90%" max_width="1280px" custom_padding="0px||0px||true|false" global_colors_info="{}"]
[et_pb_column type="1_2" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_2_font="Manrope|800|||||||" header_2_font_size="38px" header_2_font_size_phone="30px" header_2_text_color="#101828" text_font="DM Sans||||||||" text_font_size="17px" text_text_color="#5D6B82" global_colors_info="{}"]<h2>Pourquoi un ordinateur professionnel reconditionné ?</h2><p>Vous obtenez une machine conçue pour durer, contrôlée localement et proposée à un prix plus accessible qu'un modèle professionnel neuf.</p>[/et_pb_text][/et_pb_column]
[et_pb_column type="1_2" _builder_version="5.9.0" global_colors_info="{}"][et_pb_accordion open_toggle_background_color="#FFFFFF" closed_toggle_background_color="#FFFFFF" icon_color="#0B5CFF" _builder_version="5.9.0" toggle_text_color="#101828" toggle_font="Manrope|700|||||||" body_font="DM Sans||||||||" body_text_color="#5D6B82" global_colors_info="{}"][et_pb_accordion_item title="Que signifie reconditionné ?" open="on" _builder_version="5.9.0" global_colors_info="{}"]<p>La machine a déjà été utilisée, puis vérifiée, nettoyée et préparée pour une nouvelle utilisation.</p>[/et_pb_accordion_item][et_pb_accordion_item title="Puis-je vérifier avant de payer ?" _builder_version="5.9.0" global_colors_info="{}"]<p>Oui. Le paiement à la livraison vous permet de vérifier le matériel avant de remettre l'argent.</p>[/et_pb_accordion_item][et_pb_accordion_item title="Comment se passe la livraison ?" _builder_version="5.9.0" global_colors_info="{}"]<p>Nous confirmons votre quartier, un repère et l'heure de livraison par téléphone.</p>[/et_pb_accordion_item][/et_pb_accordion][/et_pb_column]
[/et_pb_row][/et_pb_section]

[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#0B5CFF" custom_padding="44px||44px||true|false" global_colors_info="{}"]
[et_pb_row column_structure="3_4,1_4" _builder_version="5.9.0" width="90%" max_width="1280px" custom_padding="0px||0px||true|false" global_colors_info="{}"]
[et_pb_column type="3_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_font_size="27px" header_3_text_color="#FFFFFF" text_font="DM Sans||||||||" text_text_color="#EAF1FF" global_colors_info="{}"]<h3>Besoin d'aide pour choisir ?</h3><p>Dites-nous votre budget et votre usage. Nous vous orientons sans pression.</p>[/et_pb_text][/et_pb_column]
[et_pb_column type="1_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_button button_url="https://wa.me/22662377559?text=Bonjour%20Up%20Novo%20Tech%2C%20j%27ai%20besoin%20d%27aide%20pour%20choisir%20un%20ordinateur." url_new_window="on" button_text="Écrire sur WhatsApp" button_alignment="right" button_alignment_tablet="left" _builder_version="5.9.0" custom_button="on" button_text_color="#0B5CFF" button_bg_color="#FFFFFF" button_border_width="0px" button_border_radius="10px" button_font="Manrope|700|||||||" custom_padding="14px|22px|14px|22px|true|true" global_colors_info="{}"][/et_pb_button][/et_pb_column]
[/et_pb_row][/et_pb_section]
DIVI;
}

function upnovo_home_content(): string {
	$hero = home_url( '/wp-content/uploads/upnovo-assets/hero-premium-v2.png' );

	return <<<DIVI
[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#F5F8FF" custom_padding="28px||30px||true|false" overflow-x="hidden" overflow-y="hidden" global_colors_info="{}"]
[et_pb_row column_structure="3_5,2_5" make_equal="on" _builder_version="5.9.0" width="94%" max_width="1360px" min_height="570px" background_image="$hero" background_position="center" background_size="cover" custom_padding="72px|62px|72px|62px|true|true" custom_padding_tablet="54px|38px|54px|38px|true|true" custom_padding_phone="42px|24px|280px|24px|true|true" border_radii="on|26px|26px|26px|26px" overflow-x="hidden" overflow-y="hidden" module_class="upnovo-premium-hero" global_colors_info="{}"]
[et_pb_column type="3_5" _builder_version="5.9.0" global_colors_info="{}"]
[et_pb_text _builder_version="5.9.0" text_font="DM Sans||||||||" text_text_color="#DCE9FF" text_font_size="18px" text_font_size_phone="16px" text_line_height="1.65em" header_font="Manrope|800|||||||" header_text_color="#FFFFFF" header_font_size="58px" header_font_size_tablet="46px" header_font_size_phone="37px" header_line_height="1.03em" max_width="650px" global_colors_info="{}"]<p class="upnovo-eyebrow upnovo-eyebrow-light">ThinkPad reconditionnés à Ouagadougou</p><h1>Votre ordinateur professionnel, configuré pour vous.</h1><p>Choisissez la RAM et le SSD selon votre budget. Nous testons la machine, vous appelons, puis vous payez seulement après vérification à la livraison.</p>[/et_pb_text]
[et_pb_button button_url="/ordinateurs/" button_text="Choisir mon ThinkPad" button_alignment="left" _builder_version="5.9.0" custom_button="on" button_text_size="16px" button_text_color="#071A3A" button_bg_color="#FFFFFF" button_border_width="0px" button_border_radius="12px" button_font="Manrope|800|||||||" custom_margin="8px|12px|12px|0px|false|false" custom_padding="16px|24px|16px|24px|true|true" global_colors_info="{}"][/et_pb_button]
[et_pb_button button_url="https://wa.me/22662377559?text=Bonjour%20Up%20Novo%20Tech%2C%20aidez-moi%20%C3%A0%20choisir%20un%20ordinateur." url_new_window="on" button_text="Conseil WhatsApp" button_alignment="left" _builder_version="5.9.0" custom_button="on" button_text_size="16px" button_text_color="#FFFFFF" button_bg_color="rgba(255,255,255,0.10)" button_border_width="1px" button_border_color="#FFFFFF" button_border_radius="12px" button_font="Manrope|800|||||||" custom_margin="-66px|0px|12px|222px|false|false" custom_margin_tablet="0px|0px|12px|0px|false|false" custom_padding="15px|22px|15px|22px|true|true" global_colors_info="{}"][/et_pb_button]
[et_pb_text _builder_version="5.9.0" text_font="DM Sans|700|||||||" text_text_color="#FFFFFF" text_font_size="14px" custom_margin="12px||||false|false" module_class="upnovo-hero-proof" global_colors_info="{}"]<p>✓ Matériel testé&nbsp;&nbsp; ✓ RAM et SSD au choix&nbsp;&nbsp; ✓ Garantie échange 30 jours</p>[/et_pb_text]
[/et_pb_column][et_pb_column type="2_5" _builder_version="5.9.0" global_colors_info="{}"][/et_pb_column][/et_pb_row][/et_pb_section]

[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#FFFFFF" custom_padding="18px||28px||true|false" global_colors_info="{}"]
[et_pb_row column_structure="1_4,1_4,1_4,1_4" use_custom_gutter="on" gutter_width="2" _builder_version="5.9.0" width="94%" max_width="1360px" custom_padding="0px||0px||true|false" module_class="upnovo-trust-strip upnovo-trust-cards" global_colors_info="{}"]
[et_pb_column type="1_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_font_size="16px" header_3_text_color="#101828" text_font="DM Sans||||||||" text_font_size="14px" text_text_color="#5D6B82" global_colors_info="{}"]<h3>✓ Contrôle complet</h3><p>Écran, clavier, ports, batterie et stockage vérifiés.</p>[/et_pb_text][/et_pb_column]
[et_pb_column type="1_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_font_size="16px" header_3_text_color="#101828" text_font="DM Sans||||||||" text_font_size="14px" text_text_color="#5D6B82" global_colors_info="{}"]<h3>✓ Configuration claire</h3><p>Le supplément RAM ou SSD est affiché avant la commande.</p>[/et_pb_text][/et_pb_column]
[et_pb_column type="1_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_font_size="16px" header_3_text_color="#101828" text_font="DM Sans||||||||" text_font_size="14px" text_text_color="#5D6B82" global_colors_info="{}"]<h3>✓ Livraison confirmée</h3><p>Nous validons le quartier, le repère et l'heure par appel.</p>[/et_pb_text][/et_pb_column]
[et_pb_column type="1_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_font_size="16px" header_3_text_color="#101828" text_font="DM Sans||||||||" text_font_size="14px" text_text_color="#5D6B82" global_colors_info="{}"]<h3>✓ Paiement rassurant</h3><p>Vous vérifiez la machine avant de payer la livraison.</p>[/et_pb_text][/et_pb_column]
[/et_pb_row][/et_pb_section]

[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#F5F8FF" custom_padding="74px||72px||true|false" global_colors_info="{}"]
[et_pb_row _builder_version="5.9.0" width="94%" max_width="1360px" custom_padding="0px||22px||true|false" global_colors_info="{}"][et_pb_column type="4_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_2_font="Manrope|800|||||||" header_2_font_size="40px" header_2_font_size_phone="31px" header_2_text_color="#101828" text_font="DM Sans||||||||" text_font_size="17px" text_text_color="#5D6B82" max_width="760px" global_colors_info="{}"]<p class="upnovo-eyebrow">Une configuration sans surprise</p><h2>Choisissez la puissance utile, pas des options inutiles.</h2><p>Chaque fiche produit calcule automatiquement le prix final selon la mémoire et le stockage sélectionnés.</p>[/et_pb_text][/et_pb_column][/et_pb_row]
[et_pb_row column_structure="1_3,1_3,1_3" use_custom_gutter="on" gutter_width="2" make_equal="on" _builder_version="5.9.0" width="94%" max_width="1360px" custom_padding="0px||0px||true|false" module_class="upnovo-config-grid" global_colors_info="{}"]
[et_pb_column type="1_3" _builder_version="5.9.0" background_color="#FFFFFF" custom_padding="30px|30px|30px|30px|true|true" border_radii="on|18px|18px|18px|18px" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_font_size="24px" header_3_text_color="#101828" text_font="DM Sans||||||||" text_text_color="#5D6B82" module_class="upnovo-config-card" global_colors_info="{}"]<p class="upnovo-config-label">ESSENTIEL</p><h3>8 Go RAM + SSD 256 Go</h3><p>Navigation, bureautique, études, gestion et visioconférence.</p><p class="upnovo-config-price">Prix de base</p>[/et_pb_text][/et_pb_column]
[et_pb_column type="1_3" _builder_version="5.9.0" background_color="#EAF3FF" custom_padding="30px|30px|30px|30px|true|true" border_radii="on|18px|18px|18px|18px" border_width_all="2px" border_color_all="#0B5CFF" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_font_size="24px" header_3_text_color="#101828" text_font="DM Sans||||||||" text_text_color="#5D6B82" module_class="upnovo-config-card" global_colors_info="{}"]<p class="upnovo-config-label">LE PLUS CHOISI</p><h3>16 Go RAM + SSD 256 Go</h3><p>Multitâche, logiciels professionnels et nombreuses fenêtres ouvertes.</p><p class="upnovo-config-price">+25 000 F CFA</p>[/et_pb_text][/et_pb_column]
[et_pb_column type="1_3" _builder_version="5.9.0" background_color="#071A3A" custom_padding="30px|30px|30px|30px|true|true" border_radii="on|18px|18px|18px|18px" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_font_size="24px" header_3_text_color="#FFFFFF" text_font="DM Sans||||||||" text_text_color="#DCE9FF" module_class="upnovo-config-card upnovo-config-card-dark" global_colors_info="{}"]<p class="upnovo-config-label">CONFORT MAXIMAL</p><h3>16 Go RAM + SSD 512 Go</h3><p>Plus d'espace pour fichiers, logiciels, photos et projets lourds.</p><p class="upnovo-config-price">+55 000 F CFA</p>[/et_pb_text][/et_pb_column]
[/et_pb_row][/et_pb_section]

[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#FFFFFF" custom_padding="74px||76px||true|false" global_colors_info="{}"]
[et_pb_row _builder_version="5.9.0" width="94%" max_width="1360px" custom_padding="0px||18px||true|false" global_colors_info="{}"][et_pb_column type="4_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_2_font="Manrope|800|||||||" header_2_font_size="40px" header_2_font_size_phone="31px" header_2_text_color="#101828" text_font="DM Sans||||||||" text_text_color="#5D6B82" global_colors_info="{}"]<p class="upnovo-eyebrow">Disponibles maintenant</p><h2>Nos ThinkPad professionnels</h2><p>Ouvrez une fiche pour comparer les configurations et voir le prix exact.</p>[/et_pb_text][et_pb_shop type="featured" posts_number="3" columns_number="3" include_categories="17" show_pagination="off" _builder_version="5.9.0" title_font="Manrope|800|||||||" title_text_color="#101828" price_font="Manrope|800|||||||" price_text_color="#0B5CFF" sale_badge_background_color="#0B5CFF" module_class="upnovo-premium-shop" global_colors_info="{}"][/et_pb_shop][et_pb_button button_url="/ordinateurs/" button_text="Voir tous les ordinateurs" button_alignment="center" _builder_version="5.9.0" custom_button="on" button_text_color="#FFFFFF" button_bg_color="#0B5CFF" button_border_width="0px" button_border_radius="12px" button_font="Manrope|800|||||||" custom_padding="15px|24px|15px|24px|true|true" custom_margin="30px||||false|false" global_colors_info="{}"][/et_pb_button][/et_pb_column][/et_pb_row]
[/et_pb_section]

[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#071A3A" custom_padding="74px||74px||true|false" global_colors_info="{}"]
[et_pb_row _builder_version="5.9.0" width="94%" max_width="1360px" custom_padding="0px||20px||true|false" global_colors_info="{}"][et_pb_column type="4_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_2_font="Manrope|800|||||||" header_2_font_size="39px" header_2_font_size_phone="30px" header_2_text_color="#FFFFFF" text_font="DM Sans||||||||" text_text_color="#DCE9FF" max_width="760px" global_colors_info="{}"]<p class="upnovo-eyebrow upnovo-eyebrow-light">Le catalogue évolue</p><h2>Plus que des ordinateurs, toujours avec la même exigence.</h2><p>Les catégories sont prêtes pour accueillir les prochains arrivages, après contrôle et création de fiches complètes.</p>[/et_pb_text][/et_pb_column][/et_pb_row]
[et_pb_row column_structure="1_3,1_3,1_3" use_custom_gutter="on" gutter_width="2" make_equal="on" _builder_version="5.9.0" width="94%" max_width="1360px" custom_padding="0px||0px||true|false" module_class="upnovo-future-grid" global_colors_info="{}"]
[et_pb_column type="1_3" _builder_version="5.9.0" background_color="#FFFFFF" custom_padding="28px|28px|28px|28px|true|true" border_radii="on|18px|18px|18px|18px" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_text_color="#101828" text_font="DM Sans||||||||" text_text_color="#5D6B82" global_colors_info="{}"]<p class="upnovo-category-icon">IPHONE</p><h3>iPhone 13 à 17 reconditionnés</h3><p>Capacité, état, couleur, batterie et garantie clairement indiqués.</p><p><a href="/iphone-reconditionnes/"><strong>Découvrir la sélection à venir</strong></a></p>[/et_pb_text][/et_pb_column]
[et_pb_column type="1_3" _builder_version="5.9.0" background_color="#EAF3FF" custom_padding="28px|28px|28px|28px|true|true" border_radii="on|18px|18px|18px|18px" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_text_color="#101828" text_font="DM Sans||||||||" text_text_color="#5D6B82" global_colors_info="{}"]<p class="upnovo-category-icon">SMART</p><h3>Lunettes connectées</h3><p>Modèles intelligents avec fonctions, autonomie et compatibilité documentées.</p><p><a href="/lunettes-connectees/"><strong>Voir l’expérience prévue</strong></a></p>[/et_pb_text][/et_pb_column]
[et_pb_column type="1_3" _builder_version="5.9.0" background_color="#0B5CFF" custom_padding="28px|28px|28px|28px|true|true" border_radii="on|18px|18px|18px|18px" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_text_color="#FFFFFF" text_font="DM Sans||||||||" text_text_color="#EAF3FF" global_colors_info="{}"]<p class="upnovo-category-icon">GADGETS</p><h3>Montres et accessoires utiles</h3><p>Des gadgets sélectionnés pour leur utilité réelle et leur fiabilité.</p><p><a href="/gadgets-intelligents/"><strong>Découvrir les prochains arrivages</strong></a></p>[/et_pb_text][/et_pb_column]
[/et_pb_row][/et_pb_section]

[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#F5F8FF" custom_padding="74px||74px||true|false" global_colors_info="{}"]
[et_pb_row column_structure="1_2,1_2" use_custom_gutter="on" gutter_width="2" make_equal="on" _builder_version="5.9.0" width="94%" max_width="1220px" global_colors_info="{}"]
[et_pb_column type="1_2" _builder_version="5.9.0" background_color="#FFFFFF" custom_padding="36px|36px|36px|36px|true|true" border_radii="on|20px|20px|20px|20px" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_2_font="Manrope|800|||||||" header_2_font_size="36px" header_2_text_color="#101828" text_font="DM Sans||||||||" text_text_color="#5D6B82" global_colors_info="{}"]<p class="upnovo-eyebrow">Commande directe</p><h2>Pas de panier compliqué.</h2><p><strong>1.</strong> Consultez le produit.</p><p><strong>2.</strong> Sélectionnez RAM et SSD.</p><p><strong>3.</strong> Cliquez sur « Acheter maintenant ».</p><p><strong>4.</strong> Indiquez téléphone, quartier et repère.</p>[/et_pb_text][/et_pb_column]
[et_pb_column type="1_2" _builder_version="5.9.0" background_color="#0B5CFF" custom_padding="36px|36px|36px|36px|true|true" border_radii="on|20px|20px|20px|20px" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_2_font="Manrope|800|||||||" header_2_font_size="36px" header_2_text_color="#FFFFFF" text_font="DM Sans||||||||" text_text_color="#EAF3FF" global_colors_info="{}"]<p class="upnovo-eyebrow upnovo-eyebrow-light">Confirmation humaine</p><h2>Nous appelons avant de livrer.</h2><p>Votre commande est enregistrée immédiatement. Un membre de l'équipe confirme le modèle, le montant, votre disponibilité et le lieu de rencontre.</p>[/et_pb_text][et_pb_button button_url="/ordinateurs/" button_text="Commencer" _builder_version="5.9.0" custom_button="on" button_text_color="#0B5CFF" button_bg_color="#FFFFFF" button_border_width="0px" button_border_radius="12px" button_font="Manrope|800|||||||" custom_padding="14px|22px|14px|22px|true|true" global_colors_info="{}"][/et_pb_button][/et_pb_column]
[/et_pb_row][/et_pb_section]

[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#FFFFFF" custom_padding="68px||72px||true|false" global_colors_info="{}"]
[et_pb_row column_structure="1_2,1_2" use_custom_gutter="on" gutter_width="2" _builder_version="5.9.0" width="94%" max_width="1220px" global_colors_info="{}"]
[et_pb_column type="1_2" _builder_version="5.9.0" global_colors_info="{}"] [et_pb_text _builder_version="5.9.0" header_2_font="Manrope|800|||||||" header_2_font_size="38px" header_2_text_color="#101828" text_font="DM Sans||||||||" text_text_color="#5D6B82" global_colors_info="{}"]<p class="upnovo-eyebrow">Acheter avec confiance</p><h2>Les réponses avant votre commande.</h2><p>Nous affichons les options, les suppléments et les conditions de livraison sans frais cachés.</p>[/et_pb_text][/et_pb_column]
[et_pb_column type="1_2" _builder_version="5.9.0" global_colors_info="{}"] [et_pb_accordion open_toggle_background_color="#F5F8FF" closed_toggle_background_color="#F5F8FF" icon_color="#0B5CFF" _builder_version="5.9.0" toggle_text_color="#101828" toggle_font="Manrope|800|||||||" body_font="DM Sans||||||||" body_text_color="#5D6B82" global_colors_info="{}"] [et_pb_accordion_item title="Pourquoi le prix change-t-il ?" open="on" _builder_version="5.9.0" global_colors_info="{}"]<p>Une RAM supérieure et un SSD plus grand coûtent plus cher. Le prix final s'affiche dès que vous choisissez vos options.</p>[/et_pb_accordion_item][et_pb_accordion_item title="Puis-je vérifier avant de payer ?" _builder_version="5.9.0" global_colors_info="{}"]<p>Oui. Le paiement à la livraison permet de vérifier le matériel avant de remettre l'argent.</p>[/et_pb_accordion_item][et_pb_accordion_item title="Quels paiements seront ajoutés plus tard ?" _builder_version="5.9.0" global_colors_info="{}"]<p>La commande est prête à accueillir ensuite Mobile Money, carte bancaire ou d'autres prestataires. Pour l'instant, seul le paiement à la livraison est proposé.</p>[/et_pb_accordion_item][/et_pb_accordion][/et_pb_column]
[/et_pb_row][/et_pb_section]
DIVI;
}

function upnovo_shop_content( ?int $category = null ): string {
	$category_attr = $category ? ' include_categories="' . absint( $category ) . '"' : '';
	return <<<DIVI
[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#071A3A" custom_padding="58px||54px||true|false" global_colors_info="{}"]
[et_pb_row column_structure="3_5,2_5" _builder_version="5.9.0" width="94%" max_width="1360px" global_colors_info="{}"]
[et_pb_column type="3_5" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_font="Manrope|800|||||||" header_font_size="48px" header_font_size_phone="35px" header_text_color="#FFFFFF" text_font="DM Sans||||||||" text_font_size="18px" text_text_color="#DCE9FF" max_width="760px" global_colors_info="{}"]<p class="upnovo-eyebrow upnovo-eyebrow-light">Catalogue Up Novo Tech</p><h1>Choisissez le produit. Configurez-le. Commandez directement.</h1><p>Prix transparents en F CFA, livraison à Ouagadougou et paiement après vérification.</p>[/et_pb_text][/et_pb_column]
[et_pb_column type="2_5" _builder_version="5.9.0" background_color="#0B5CFF" custom_padding="24px|24px|24px|24px|true|true" border_radii="on|16px|16px|16px|16px" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_text_color="#FFFFFF" text_font="DM Sans||||||||" text_text_color="#EAF3FF" global_colors_info="{}"]<h3>Besoin d'une recommandation ?</h3><p>Envoyez votre budget et votre usage sur WhatsApp. Nous vous proposons une configuration adaptée.</p>[/et_pb_text][et_pb_button button_url="https://wa.me/22662377559?text=Bonjour%20Up%20Novo%20Tech%2C%20voici%20mon%20budget%20et%20mon%20usage%20%3A" url_new_window="on" button_text="Demander conseil" _builder_version="5.9.0" custom_button="on" button_text_color="#0B5CFF" button_bg_color="#FFFFFF" button_border_width="0px" button_border_radius="10px" button_font="Manrope|800|||||||" custom_padding="13px|18px|13px|18px|true|true" global_colors_info="{}"][/et_pb_button][/et_pb_column]
[/et_pb_row]
[/et_pb_section]
[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#F5F8FF" custom_padding="30px||76px||true|false" global_colors_info="{}"]
[et_pb_row _builder_version="5.9.0" width="94%" max_width="1360px" custom_padding="0px||22px||true|false" module_class="upnovo-category-links" global_colors_info="{}"][et_pb_column type="4_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" text_font="DM Sans|800|||||||" text_text_color="#101828" text_font_size="14px" global_colors_info="{}"]<p><a href="/ordinateurs/">Ordinateurs ThinkPad</a><a href="/iphone-reconditionnes/">iPhone reconditionnés</a><a href="/lunettes-connectees/">Lunettes connectées</a><a href="/gadgets-intelligents/">Montres connectées</a><a href="/gadgets-intelligents/">Accessoires</a></p>[/et_pb_text][/et_pb_column][/et_pb_row]
[et_pb_row _builder_version="5.9.0" width="94%" max_width="1360px" global_colors_info="{}"][et_pb_column type="4_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_shop type="latest" posts_number="12" columns_number="4"{$category_attr} show_pagination="on" _builder_version="5.9.0" title_font="Manrope|800|||||||" title_text_color="#101828" price_font="Manrope|800|||||||" price_text_color="#0B5CFF" sale_badge_background_color="#0B5CFF" module_class="upnovo-premium-shop" global_colors_info="{}"][/et_pb_shop][/et_pb_column][/et_pb_row]
[/et_pb_section]
DIVI;
}

function upnovo_cart_content(): string {
	return <<<DIVI
[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#F5F7FB" custom_padding="54px||70px||true|false" global_colors_info="{}"]
[et_pb_row _builder_version="5.9.0" width="90%" max_width="1120px" global_colors_info="{}"][et_pb_column type="4_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_font="Manrope|800|||||||" header_font_size="42px" header_font_size_phone="32px" header_text_color="#101828" global_colors_info="{}"]<h1>Votre panier</h1>[/et_pb_text][et_pb_wc_cart_notice _builder_version="5.9.0" global_colors_info="{}"][/et_pb_wc_cart_notice][/et_pb_column][/et_pb_row]
[et_pb_row column_structure="2_3,1_3" use_custom_gutter="on" gutter_width="2" _builder_version="5.9.0" width="90%" max_width="1120px" global_colors_info="{}"]
[et_pb_column type="2_3" _builder_version="5.9.0" background_color="#FFFFFF" custom_padding="24px|24px|24px|24px|true|true" border_radii="on|14px|14px|14px|14px" global_colors_info="{}"][et_pb_wc_cart_products _builder_version="5.9.0" global_colors_info="{}"][/et_pb_wc_cart_products][/et_pb_column]
[et_pb_column type="1_3" _builder_version="5.9.0" background_color="#FFFFFF" custom_padding="24px|24px|24px|24px|true|true" border_radii="on|14px|14px|14px|14px" global_colors_info="{}"][et_pb_wc_cart_totals _builder_version="5.9.0" global_colors_info="{}"][/et_pb_wc_cart_totals][/et_pb_column]
[/et_pb_row]
[et_pb_row _builder_version="5.9.0" width="90%" max_width="1120px" global_colors_info="{}"][et_pb_column type="4_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_wc_cross_sells _builder_version="5.9.0" global_colors_info="{}"][/et_pb_wc_cross_sells][/et_pb_column][/et_pb_row]
[/et_pb_section]
DIVI;
}

function upnovo_checkout_content(): string {
	return <<<DIVI
[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#F5F8FF" custom_padding="46px||76px||true|false" global_colors_info="{}"]
[et_pb_row _builder_version="5.9.0" width="94%" max_width="1180px" custom_padding="0px||18px||true|false" global_colors_info="{}"][et_pb_column type="4_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_font="Manrope|800|||||||" header_font_size="43px" header_font_size_phone="32px" header_text_color="#101828" text_font="DM Sans||||||||" text_text_color="#5D6B82" global_colors_info="{}"]<p class="upnovo-eyebrow">Commande sécurisée</p><h1>Finalisez en moins de deux minutes.</h1><p>Votre commande est enregistrée immédiatement. Nous vous appelons ensuite pour confirmer le produit, la configuration et la livraison.</p>[/et_pb_text][/et_pb_column][/et_pb_row]
[et_pb_row column_structure="3_5,2_5" use_custom_gutter="on" gutter_width="2" _builder_version="5.9.0" width="94%" max_width="1180px" global_colors_info="{}"]
[et_pb_column type="3_5" _builder_version="5.9.0" background_color="#FFFFFF" custom_padding="30px|30px|30px|30px|true|true" border_radii="on|18px|18px|18px|18px" module_class="upnovo-checkout-fields" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_text_color="#101828" text_font="DM Sans||||||||" text_text_color="#5D6B82" background_color="#EAF3FF" custom_padding="16px|18px|16px|18px|true|true" border_radii="on|12px|12px|12px|12px" global_colors_info="{}"]<h3>1. Vos coordonnées de livraison</h3><p>Indiquez un numéro joignable, votre quartier et un repère précis.</p>[/et_pb_text][et_pb_wc_checkout_billing _builder_version="5.9.0" global_colors_info="{}"][/et_pb_wc_checkout_billing][et_pb_wc_checkout_shipping _builder_version="5.9.0" global_colors_info="{}"][/et_pb_wc_checkout_shipping][et_pb_wc_checkout_additional_info _builder_version="5.9.0" global_colors_info="{}"][/et_pb_wc_checkout_additional_info][/et_pb_column]
[et_pb_column type="2_5" _builder_version="5.9.0" background_color="#FFFFFF" custom_padding="30px|30px|30px|30px|true|true" border_radii="on|18px|18px|18px|18px" module_class="upnovo-checkout-summary" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_text_color="#101828" text_font="DM Sans||||||||" text_text_color="#5D6B82" global_colors_info="{}"]<h3>2. Vérifiez votre commande</h3>[/et_pb_text][et_pb_wc_checkout_order_details _builder_version="5.9.0" global_colors_info="{}"][/et_pb_wc_checkout_order_details][et_pb_wc_checkout_payment_info _builder_version="5.9.0" global_colors_info="{}"][/et_pb_wc_checkout_payment_info][et_pb_text _builder_version="5.9.0" header_4_font="Manrope|800|||||||" header_4_text_color="#101828" text_font="DM Sans||||||||" text_text_color="#5D6B82" background_color="#F5F8FF" custom_padding="18px|18px|18px|18px|true|true" border_radii="on|12px|12px|12px|12px" custom_margin="18px||||false|false" module_class="upnovo-payment-roadmap" global_colors_info="{}"]<h4>Paiement actuel</h4><p><strong>Espèces à la livraison</strong>, après vérification du produit.</p><h4>Paiements futurs</h4><p>L'interface est prête à recevoir Mobile Money, carte bancaire ou un autre prestataire.</p>[/et_pb_text][/et_pb_column]
[/et_pb_row][/et_pb_section]
DIVI;
}

function upnovo_contact_content(): string {
	return <<<DIVI
[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#EAF1FF" custom_padding="70px||70px||true|false" global_colors_info="{}"]
[et_pb_row column_structure="2_5,3_5" use_custom_gutter="on" gutter_width="2" _builder_version="5.9.0" width="90%" max_width="1120px" global_colors_info="{}"]
[et_pb_column type="2_5" _builder_version="5.9.0" background_color="#0D1526" custom_padding="34px|34px|34px|34px|true|true" border_radii="on|22px|22px|22px|22px" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_font="Manrope|800|||||||" header_font_size="42px" header_font_size_phone="32px" header_text_color="#FFFFFF" text_font="DM Sans||||||||" text_font_size="17px" text_line_height="1.7em" text_text_color="#C6D0E0" global_colors_info="{}"]<h1>Parlons de votre besoin</h1><p>Décrivez votre budget, votre usage ou le modèle recherché. Nous vous répondons avec une recommandation claire.</p><p><strong>WhatsApp</strong><br>+226 62 37 75 59</p><p><strong>Adresse</strong><br>Somgandé, Ouagadougou, non loin de la clinique Jean Baptiste</p>[/et_pb_text][et_pb_button button_url="https://wa.me/22662377559?text=Bonjour%20Up%20Novo%20Tech" url_new_window="on" button_text="Ouvrir WhatsApp" _builder_version="5.9.0" custom_button="on" button_text_color="#0B5CFF" button_bg_color="#FFFFFF" button_border_width="0px" button_border_radius="10px" button_font="Manrope|700|||||||" custom_padding="14px|20px|14px|20px|true|true" global_colors_info="{}"][/et_pb_button][/et_pb_column]
[et_pb_column type="3_5" _builder_version="5.9.0" background_color="#FFFFFF" custom_padding="34px|34px|34px|34px|true|true" border_radii="on|22px|22px|22px|22px" global_colors_info="{}"][et_pb_contact_form email="sawadogovalentin53@gmail.com" success_message="Merci. Votre message a bien été envoyé." submit_button_text="Envoyer ma demande" _builder_version="5.9.0" custom_button="on" button_text_color="#FFFFFF" button_bg_color="#0B5CFF" button_border_width="0px" button_border_radius="10px" button_font="Manrope|700|||||||" form_field_background_color="#F5F7FB" form_field_text_color="#101828" form_field_font="DM Sans||||||||" global_colors_info="{}"][et_pb_contact_field field_id="Nom" field_title="Nom complet" field_type="input" fullwidth_field="on" required_mark="on" _builder_version="5.9.0" global_colors_info="{}"][/et_pb_contact_field][et_pb_contact_field field_id="Telephone" field_title="Téléphone" field_type="input" fullwidth_field="on" required_mark="on" _builder_version="5.9.0" global_colors_info="{}"][/et_pb_contact_field][et_pb_contact_field field_id="Besoin" field_title="Votre besoin" field_type="text" fullwidth_field="on" required_mark="on" _builder_version="5.9.0" global_colors_info="{}"][/et_pb_contact_field][/et_pb_contact_form][/et_pb_column]
[/et_pb_row][/et_pb_section]
DIVI;
}

function upnovo_english_content(): string {
	$hero = home_url( '/wp-content/uploads/upnovo-assets/hero-premium-v2.png' );
	return <<<DIVI
[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#F5F7FB" custom_padding="64px||64px||true|false" global_colors_info="{}"]
[et_pb_row column_structure="1_2,1_2" _builder_version="5.9.0" width="90%" max_width="1280px" global_colors_info="{}"]
[et_pb_column type="1_2" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_font="Manrope|800|||||||" header_font_size="52px" header_font_size_phone="36px" header_line_height="1.06em" header_text_color="#101828" text_font="DM Sans||||||||" text_font_size="18px" text_text_color="#5D6B82" global_colors_info="{}"]<p class="upnovo-eyebrow">Professionally refurbished laptops</p><h1>Reliable technology, delivered in Ouagadougou.</h1><p>Choose a tested Lenovo ThinkPad and pay after checking the computer at delivery.</p>[/et_pb_text][et_pb_button button_url="/boutique/" button_text="Browse laptops" _builder_version="5.9.0" custom_button="on" button_text_color="#FFFFFF" button_bg_color="#0B5CFF" button_border_width="0px" button_border_radius="10px" button_font="Manrope|700|||||||" custom_padding="14px|22px|14px|22px|true|true" global_colors_info="{}"][/et_pb_button][/et_pb_column]
[et_pb_column type="1_2" _builder_version="5.9.0" background_color="#FFFFFF" custom_padding="18px|18px|18px|18px|true|true" border_radii="on|22px|22px|22px|22px" global_colors_info="{}"][et_pb_image src="$hero" alt="Refurbished Lenovo laptops in Ouagadougou" _builder_version="5.9.0" global_colors_info="{}"][/et_pb_image][/et_pb_column]
[/et_pb_row][/et_pb_section]
[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#FFFFFF" custom_padding="64px||70px||true|false" global_colors_info="{}"][et_pb_row _builder_version="5.9.0" width="90%" max_width="1280px" global_colors_info="{}"][et_pb_column type="4_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_2_font="Manrope|800|||||||" header_2_text_color="#101828" text_font="DM Sans||||||||" text_text_color="#5D6B82" global_colors_info="{}"]<h2>Available computers</h2><p>Product prices are shown in West African CFA francs.</p>[/et_pb_text][et_pb_shop type="latest" posts_number="4" columns_number="4" include_categories="17" show_pagination="off" _builder_version="5.9.0" global_colors_info="{}"][/et_pb_shop][/et_pb_column][/et_pb_row][/et_pb_section]
DIVI;
}

function upnovo_deploy_pages(): array {
	$shop_id     = absint( get_option( 'woocommerce_shop_page_id' ) );
	$cart_id     = absint( get_option( 'woocommerce_cart_page_id' ) );
	$checkout_id = absint( get_option( 'woocommerce_checkout_page_id' ) );
	$account_id  = absint( get_option( 'woocommerce_myaccount_page_id' ) );
	$laptop_cat  = get_term_by( 'slug', 'ordinateurs-reconditionnes', 'product_cat' );

	$definitions = [
		'accueil' => [ 'Accueil', upnovo_home_content(), absint( get_option( 'page_on_front' ) ) ],
		'boutique' => [ 'Boutique', upnovo_shop_content(), $shop_id ],
		'ordinateurs' => [ 'Ordinateurs', upnovo_shop_content( $laptop_cat ? (int) $laptop_cat->term_id : 17 ), 0 ],
		'iphone-reconditionnes' => [ 'iPhone reconditionnés', upnovo_catalog_preview_content( 'iPhone d’occasion sélectionnés', 'iPhone 13 à 17, avec des informations qui inspirent confiance.', 'Chaque appareil publié indiquera clairement sa capacité, son état esthétique, la santé de la batterie, les accessoires inclus et les conditions de garantie.', [ [ 'Capacité et prix', '128 Go, 256 Go ou 512 Go avec le prix exact de chaque option.' ], [ 'État documenté', 'Photos réelles, grade esthétique et santé de batterie affichés avant la commande.' ], [ 'Achat rassurant', 'Appel de confirmation, vérification à la livraison et aucune avance demandée.' ] ], 'Bonjour Up Novo Tech, je souhaite être informé de la disponibilité d’un iPhone reconditionné.' ), 0 ],
		'lunettes-connectees' => [ 'Lunettes connectées', upnovo_catalog_preview_content( 'Smart glasses', 'Des lunettes connectées utiles, expliquées simplement.', 'Le futur catalogue présentera les fonctions réelles, l’autonomie, la compatibilité téléphone, les accessoires et les usages recommandés de chaque modèle.', [ [ 'Fonctions vérifiées', 'Appels, audio, photo, assistant ou traduction selon les capacités réelles du modèle.' ], [ 'Compatibilité claire', 'Android ou iPhone, application requise et langue disponible indiquées sur la fiche.' ], [ 'Autonomie réelle', 'Durée d’utilisation, recharge et contenu de la boîte documentés avant l’achat.' ] ], 'Bonjour Up Novo Tech, je souhaite être informé de la disponibilité de lunettes connectées.' ), 0 ],
		'gadgets-intelligents' => [ 'Gadgets intelligents', upnovo_catalog_preview_content( 'Objets tech sélectionnés', 'Des gadgets premium choisis pour leur utilité réelle.', 'Montres connectées, accessoires mobiles, air fryers et équipements pratiques arriveront progressivement, avec le même niveau de transparence que les ordinateurs.', [ [ 'Montres connectées', 'Compatibilité, autonomie, fonctions santé et appels présentées sans promesse floue.' ], [ 'Maison et cuisine', 'Air fryers et petits appareils avec puissance, capacité et garantie clairement affichées.' ], [ 'Accessoires utiles', 'Chargeurs, audio et gadgets sélectionnés pour leur fiabilité et leur valeur.' ] ], 'Bonjour Up Novo Tech, je souhaite connaître les prochains gadgets disponibles.' ), 0 ],
		'a-propos' => [ 'À propos', upnovo_page_layout( 'Votre partenaire tech à Ouagadougou', '<p>Up Novo Tech sélectionne des ordinateurs professionnels accessibles, les contrôle et vous accompagne avant comme après l\'achat.</p><p>Nous sommes situés à Somgandé, non loin de la clinique Jean Baptiste. Aucune somme n\'est exigée avant la rencontre et la livraison.</p><h2>Notre manière de travailler</h2><p><strong>Sélection :</strong> nous privilégions des gammes professionnelles reconnues.</p><p><strong>Contrôle :</strong> chaque machine est testée et préparée avant livraison.</p><p><strong>Conseil :</strong> nous recommandons selon l\'usage réel et le budget.</p><p><strong>Suivi :</strong> une garantie échange de 30 jours encadre l\'achat selon nos conditions.</p>', '#F5F7FB' ), 0 ],
		'livraison-paiement' => [ 'Livraison et paiement', upnovo_page_layout( 'Livraison et paiement', '<p>Le parcours est conçu pour acheter simplement à Ouagadougou, sans paiement en ligne obligatoire.</p><h2>1. Passez votre commande</h2><p>Ajoutez le produit au panier puis indiquez votre nom, votre téléphone, votre quartier, un repère clair et les instructions utiles.</p><h2>2. Nous confirmons par téléphone</h2><p>Notre équipe vous appelle pour valider le modèle, le prix, l\'adresse et le créneau de livraison.</p><h2>3. Vérifiez et payez à la livraison</h2><p>Vous pouvez vérifier le matériel lors de la remise. Le paiement se fait ensuite en espèces.</p><h2>Commande WhatsApp</h2><p>Après l\'enregistrement WooCommerce, un bouton permet aussi d\'envoyer le résumé de la commande sur WhatsApp. Même sans ce message, les informations restent enregistrées dans la boutique.</p>' ), 0 ],
		'faq' => [ 'FAQ', upnovo_page_layout( 'Questions fréquentes', '<h2>Les ordinateurs sont-ils neufs ?</h2><p>Non. Ce sont des ordinateurs professionnels d\'occasion, vérifiés, nettoyés et préparés pour une nouvelle utilisation.</p><h2>Puis-je payer à la livraison ?</h2><p>Oui. C\'est le mode de paiement principal configuré sur la boutique.</p><h2>Où livrez-vous ?</h2><p>La livraison est organisée à Ouagadougou. Pour une autre ville, contactez-nous sur WhatsApp avant de commander.</p><h2>Quelle garantie est proposée ?</h2><p>Une garantie échange de 30 jours s\'applique selon les conditions de vente et l\'état du produit retourné.</p><h2>Comment choisir le bon modèle ?</h2><p>Écrivez-nous votre budget et vos usages sur WhatsApp. Nous vous conseillons entre les modèles disponibles.</p>', '#F5F7FB' ), 0 ],
		'contact' => [ 'Contact', upnovo_contact_content(), 0 ],
		'panier' => [ 'Panier', upnovo_cart_content(), $cart_id ],
		'commande' => [ 'Commander', upnovo_checkout_content(), $checkout_id ],
		'mon-compte' => [ 'Mon compte', upnovo_page_layout( 'Mon compte', '[woocommerce_my_account]', '#F5F7FB', '1120px' ), $account_id ],
		'conditions-vente' => [ 'Conditions générales de vente', upnovo_page_layout( 'Conditions générales de vente', '<h2>Commande et confirmation</h2><p>Toute commande est enregistrée sur le site puis confirmée par téléphone. La disponibilité finale dépend du stock au moment de l\'appel.</p><h2>Paiement</h2><p>Le paiement principal se fait à la livraison, après vérification du produit.</p><h2>Produits reconditionnés</h2><p>Les ordinateurs sont des produits d\'occasion professionnelle. Des traces d\'usage normales peuvent être présentes sans affecter le fonctionnement.</p><h2>Garantie</h2><p>La garantie échange de 30 jours s\'applique selon l\'usage normal du matériel. Les dommages accidentels, logiciels malveillants et modifications non autorisées ne sont pas couverts.</p>' ), 0 ],
		'retours-garantie' => [ 'Retours et garantie', upnovo_page_layout( 'Retours et garantie', '<h2>Garantie échange de 30 jours</h2><p>Si un défaut matériel couvert est constaté pendant la période de garantie, contactez-nous immédiatement. Après vérification, un échange ou un avoir sur un nouvel achat peut être proposé.</p><h2>Avant le retour</h2><p>Conservez les accessoires livrés, sauvegardez vos données et ne faites pas réparer le produit par un tiers avant notre diagnostic.</p><h2>Exclusions</h2><p>Les chocs, liquides, surtensions, dommages logiciels, mots de passe oubliés et modifications non autorisées ne sont pas couverts.</p>' ), 17 ],
		'confidentialite' => [ 'Politique de confidentialité', upnovo_page_layout( 'Politique de confidentialité', '<h2>Données collectées</h2><p>Nous collectons les informations nécessaires au traitement d\'une commande ou d\'un message : nom, téléphone, adresse de livraison, contenu de la commande et instructions.</p><h2>Utilisation</h2><p>Ces informations servent à confirmer la commande, organiser la livraison, assurer le suivi client et répondre aux demandes.</p><h2>Conservation et contact</h2><p>Les données de commande sont conservées dans WooCommerce selon les besoins comptables et de service. Pour toute demande, contactez le +226 62 37 75 59.</p>' ), 0 ],
		'en' => [ 'English', upnovo_english_content(), 0 ],
	];

	$ids = [];
	foreach ( $definitions as $slug => [ $title, $content, $preferred_id ] ) {
		$page = $preferred_id ? get_post( $preferred_id ) : get_page_by_path( $slug, OBJECT, 'page' );
		$id   = $page instanceof WP_Post ? (int) $page->ID : 0;
		$data = [
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_name'    => $slug,
			'post_content' => $content,
		];
		if ( $id ) {
			$data['ID'] = $id;
		}
		$result = $id ? wp_update_post( $data, true ) : wp_insert_post( $data, true );
		if ( is_wp_error( $result ) ) {
			continue;
		}
		$id = (int) $result;
		update_post_meta( $id, '_et_pb_use_builder', 'on' );
		update_post_meta( $id, '_et_pb_page_layout', 'et_full_width_page' );
		update_post_meta( $id, '_et_pb_built_for_post_type', 'page' );
		update_post_meta( $id, '_et_pb_show_title', 'off' );
		$ids[ $slug ] = $id;
	}

	if ( isset( $ids['accueil'] ) ) {
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $ids['accueil'] );
	}
	foreach ( [ 'boutique' => 'woocommerce_shop_page_id', 'panier' => 'woocommerce_cart_page_id', 'commande' => 'woocommerce_checkout_page_id', 'mon-compte' => 'woocommerce_myaccount_page_id', 'conditions-vente' => 'woocommerce_terms_page_id' ] as $slug => $option ) {
		if ( isset( $ids[ $slug ] ) ) {
			update_option( $option, $ids[ $slug ] );
		}
	}
	if ( isset( $ids['confidentialite'] ) ) {
		update_option( 'wp_page_for_privacy_policy', $ids['confidentialite'] );
	}
	flush_rewrite_rules( false );
	return $ids;
}

function upnovo_deploy_menu( array $pages ): int {
	$menu = wp_get_nav_menu_object( 'Navigation principale' );
	$id   = $menu ? (int) $menu->term_id : (int) wp_create_nav_menu( 'Navigation principale' );
	foreach ( (array) wp_get_nav_menu_items( $id ) as $item ) {
		wp_delete_post( $item->ID, true );
	}
	$items = [
		'accueil' => 'Accueil',
		'ordinateurs' => 'Ordinateurs',
		'boutique' => 'Toute la boutique',
		'iphone-reconditionnes' => 'iPhone',
		'lunettes-connectees' => 'Smart glasses',
		'gadgets-intelligents' => 'Gadgets',
		'livraison-paiement' => 'Livraison et paiement',
		'contact' => 'Contact',
		'en' => 'EN',
	];
	foreach ( $items as $slug => $label ) {
		if ( empty( $pages[ $slug ] ) ) {
			continue;
		}
		wp_update_nav_menu_item( $id, 0, [
			'menu-item-title'     => $label,
			'menu-item-object'    => 'page',
			'menu-item-object-id' => $pages[ $slug ],
			'menu-item-type'      => 'post_type',
			'menu-item-status'    => 'publish',
		] );
	}
	$locations                 = get_theme_mod( 'nav_menu_locations', [] );
	$locations['primary-menu'] = $id;
	set_theme_mod( 'nav_menu_locations', $locations );
	return $id;
}

function upnovo_deploy_footer_menu( array $pages ): int {
	$menu = wp_get_nav_menu_object( 'Liens du pied de page' );
	$id   = $menu ? (int) $menu->term_id : (int) wp_create_nav_menu( 'Liens du pied de page' );
	foreach ( (array) wp_get_nav_menu_items( $id ) as $item ) {
		wp_delete_post( $item->ID, true );
	}
	foreach ( [ 'livraison-paiement' => 'Livraison et paiement', 'retours-garantie' => 'Retours et garantie', 'conditions-vente' => 'Conditions de vente', 'confidentialite' => 'Confidentialité', 'contact' => 'Contact' ] as $slug => $label ) {
		if ( empty( $pages[ $slug ] ) ) {
			continue;
		}
		wp_update_nav_menu_item( $id, 0, [
			'menu-item-title'     => $label,
			'menu-item-object'    => 'page',
			'menu-item-object-id' => $pages[ $slug ],
			'menu-item-type'      => 'post_type',
			'menu-item-status'    => 'publish',
		] );
	}
	return $id;
}

function upnovo_header_content( int $menu_id, string $logo ): string {
	return <<<DIVI
[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#0B5CFF" custom_padding="7px||7px||true|false" module_class="upnovo-header-note" global_colors_info="{}"][et_pb_row _builder_version="5.9.0" width="94%" max_width="1360px" custom_padding="0px||0px||true|false" global_colors_info="{}"][et_pb_column type="4_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" text_font="DM Sans|800|||||||" text_text_color="#FFFFFF" text_font_size="13px" text_orientation="center" global_colors_info="{}"]<p>Ouagadougou : livraison confirmée par appel · Vérifiez avant de payer · WhatsApp +226 62 37 75 59</p>[/et_pb_text][/et_pb_column][/et_pb_row][/et_pb_section]
[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#FFFFFF" custom_padding="15px||15px||true|false" module_class="upnovo-header-main" global_colors_info="{}"][et_pb_row column_structure="1_5,3_5,1_5" use_custom_gutter="on" gutter_width="2" _builder_version="5.9.0" width="94%" max_width="1360px" custom_padding="0px||0px||true|false" global_colors_info="{}"]
[et_pb_column type="1_5" _builder_version="5.9.0" global_colors_info="{}"][et_pb_image src="$logo" url="/" alt="Up Novo Tech" align="left" _builder_version="5.9.0" width="180px" width_phone="126px" global_colors_info="{}"][/et_pb_image][/et_pb_column]
[et_pb_column type="3_5" _builder_version="5.9.0" global_colors_info="{}"][et_pb_search placeholder="Rechercher un ThinkPad, iPhone ou gadget" show_button="on" button_text="Rechercher" _builder_version="5.9.0" text_font="DM Sans||||||||" text_text_color="#101828" background_color="#F5F8FF" border_radii="on|12px|12px|12px|12px" module_class="upnovo-main-search" global_colors_info="{}"][/et_pb_search][/et_pb_column]
[et_pb_column type="1_5" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" text_font="DM Sans|800|||||||" text_text_color="#101828" text_font_size="14px" text_orientation="right" module_class="upnovo-header-links" global_colors_info="{}"]<p><a href="https://wa.me/22662377559">Conseil WhatsApp</a><br><a href="/mon-compte/">Mon compte</a></p>[/et_pb_text][/et_pb_column]
[/et_pb_row][/et_pb_section]
[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#FFFFFF" custom_padding="0px||0px||true|false" border_styles_bottom="solid" border_color_bottom="#DDE6F2" border_width_bottom="1px" module_class="upnovo-header-nav" global_colors_info="{}"][et_pb_row _builder_version="5.9.0" width="94%" max_width="1360px" custom_padding="0px||0px||true|false" global_colors_info="{}"][et_pb_column type="4_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_menu menu_id="$menu_id" logo="" cart_icon="off" search_icon="off" _builder_version="5.9.0" menu_font="DM Sans|800|||||||" menu_text_color="#101828" menu_font_size="15px" active_link_color="#0B5CFF" dropdown_menu_background_color="#FFFFFF" mobile_menu_background_color="#FFFFFF" global_colors_info="{}"][/et_pb_menu][/et_pb_column][/et_pb_row][/et_pb_section]
DIVI;
}

function upnovo_footer_content( int $footer_menu_id, string $logo ): string {
	return <<<DIVI
[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#0D1526" custom_padding="62px||24px||true|false" module_class="upnovo-global-footer" global_colors_info="{}"]
[et_pb_row column_structure="2_5,1_5,1_5,1_5" use_custom_gutter="on" gutter_width="2" _builder_version="5.9.0" width="90%" max_width="1280px" global_colors_info="{}"]
[et_pb_column type="2_5" _builder_version="5.9.0" global_colors_info="{}"][et_pb_image src="$logo" url="/" alt="Up Novo Tech" align="left" _builder_version="5.9.0" width="178px" background_color="#FFFFFF" custom_padding="5px|8px|5px|8px|true|true" border_radii="on|10px|10px|10px|10px" global_colors_info="{}"][/et_pb_image][et_pb_text _builder_version="5.9.0" text_font="DM Sans||||||||" text_text_color="#AEBACD" text_font_size="15px" max_width="390px" global_colors_info="{}"]<p>Ordinateurs professionnels reconditionnés et appareils sélectionnés à Ouagadougou. Conseil, configuration, livraison et paiement après vérification.</p><p><strong>WhatsApp :</strong> +226 62 37 75 59<br><strong>Adresse :</strong> Somgandé, Ouagadougou</p>[/et_pb_text][/et_pb_column]
[et_pb_column type="1_5" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_text_color="#FFFFFF" text_font="DM Sans||||||||" text_text_color="#AEBACD" global_colors_info="{}"]<h3>Boutique</h3><p><a href="/boutique/">Tous les produits</a><br><a href="/ordinateurs/">Ordinateurs</a><br><a href="/iphone-reconditionnes/">iPhone</a><br><a href="/lunettes-connectees/">Smart glasses</a><br><a href="/gadgets-intelligents/">Gadgets</a></p>[/et_pb_text][/et_pb_column]
[et_pb_column type="1_5" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_text_color="#FFFFFF" text_font="DM Sans||||||||" text_text_color="#AEBACD" global_colors_info="{}"]<h3>Aide</h3><p><a href="/livraison-paiement/">Livraison et paiement</a><br><a href="/faq/">Questions fréquentes</a><br><a href="/retours-garantie/">Retours et garantie</a><br><a href="/contact/">Contact</a></p>[/et_pb_text][/et_pb_column]
[et_pb_column type="1_5" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_text_color="#FFFFFF" text_font="DM Sans||||||||" text_text_color="#AEBACD" global_colors_info="{}"]<h3>Informations</h3><p><a href="/conditions-vente/">Conditions de vente</a><br><a href="/confidentialite/">Confidentialité</a><br><a href="/en/">English</a></p>[/et_pb_text][/et_pb_column]
[/et_pb_row]
[et_pb_row _builder_version="5.9.0" width="90%" max_width="1280px" custom_padding="18px||0px||true|false" border_styles_top="solid" border_color_top="#26334A" border_width_top="1px" global_colors_info="{}"][et_pb_column type="4_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" text_font="DM Sans||||||||" text_text_color="#8290A6" text_font_size="13px" global_colors_info="{}"]<p>© 2026 Up Novo Tech. Tous droits réservés.</p>[/et_pb_text][/et_pb_column][/et_pb_row]
[/et_pb_section]
DIVI;
}

function upnovo_product_body_content(): string {
	return <<<DIVI
[et_pb_section fb_built="1" _builder_version="5.9.0" background_color="#F5F8FF" custom_padding="40px||70px||true|false" global_colors_info="{}"]
[et_pb_row _builder_version="5.9.0" width="94%" max_width="1360px" custom_padding="0px||12px||true|false" global_colors_info="{}"][et_pb_column type="4_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_wc_breadcrumb _builder_version="5.9.0" link_text_color="#5D6B82" global_colors_info="{}"][/et_pb_wc_breadcrumb][/et_pb_column][/et_pb_row]
[et_pb_row column_structure="2_5,2_5,1_5" use_custom_gutter="on" gutter_width="2" make_equal="on" _builder_version="5.9.0" width="94%" max_width="1360px" custom_padding="0px||0px||true|false" module_class="upnovo-product-top" global_colors_info="{}"]
[et_pb_column type="2_5" _builder_version="5.9.0" background_color="#FFFFFF" custom_padding="22px|22px|22px|22px|true|true" border_radii="on|20px|20px|20px|20px" module_class="upnovo-product-gallery" global_colors_info="{}"][et_pb_wc_images _builder_version="5.9.0" global_colors_info="{}"][/et_pb_wc_images][/et_pb_column]
[et_pb_column type="2_5" _builder_version="5.9.0" background_color="#FFFFFF" custom_padding="30px|30px|30px|30px|true|true" border_radii="on|20px|20px|20px|20px" module_class="upnovo-product-buy" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" text_font="DM Sans|800|||||||" text_text_color="#0B5CFF" text_font_size="13px" letter_spacing="1px" global_colors_info="{}"]<p>RECONDITIONNÉ PROFESSIONNEL</p>[/et_pb_text][et_pb_wc_title title_level="h1" _builder_version="5.9.0" title_font="Manrope|800|||||||" title_text_color="#101828" title_font_size="38px" title_font_size_phone="31px" title_line_height="1.08em" global_colors_info="{}"][/et_pb_wc_title][et_pb_wc_rating _builder_version="5.9.0" global_colors_info="{}"][/et_pb_wc_rating][et_pb_wc_price _builder_version="5.9.0" price_font="Manrope|800|||||||" price_text_color="#0B5CFF" price_font_size="30px" global_colors_info="{}"][/et_pb_wc_price][et_pb_wc_description description_type="short_description" _builder_version="5.9.0" text_font="DM Sans||||||||" text_text_color="#5D6B82" text_font_size="16px" global_colors_info="{}"][/et_pb_wc_description][et_pb_text _builder_version="5.9.0" header_4_font="Manrope|800|||||||" header_4_text_color="#101828" text_font="DM Sans||||||||" text_text_color="#5D6B82" background_color="#F5F8FF" custom_padding="15px|16px|15px|16px|true|true" border_radii="on|12px|12px|12px|12px" module_class="upnovo-config-hint" global_colors_info="{}"]<h4>Choisissez votre configuration</h4><p>Le prix final se met à jour selon la RAM et le SSD.</p>[/et_pb_text][et_pb_wc_add_to_cart _builder_version="5.9.0" button_bg_color="#0B5CFF" button_text_color="#FFFFFF" button_border_width="0px" button_border_radius="12px" button_font="Manrope|800|||||||" module_id="configuration" module_class="upnovo-buy-panel" global_colors_info="{}"][/et_pb_wc_add_to_cart][et_pb_wc_meta _builder_version="5.9.0" text_font="DM Sans||||||||" text_text_color="#5D6B82" global_colors_info="{}"][/et_pb_wc_meta][/et_pb_column]
[et_pb_column type="1_5" _builder_version="5.9.0" background_color="#071A3A" custom_padding="26px|22px|26px|22px|true|true" border_radii="on|20px|20px|20px|20px" module_class="upnovo-product-trust" global_colors_info="{}"][et_pb_text _builder_version="5.9.0" header_3_font="Manrope|800|||||||" header_3_text_color="#FFFFFF" header_4_font="Manrope|800|||||||" header_4_text_color="#FFFFFF" text_font="DM Sans||||||||" text_text_color="#DCE9FF" text_font_size="14px" global_colors_info="{}"]<h3>Achetez sereinement</h3><div class="upnovo-trust-item"><h4>Livraison locale</h4><p>Ouagadougou, après confirmation par appel.</p></div><div class="upnovo-trust-item"><h4>Vérification avant paiement</h4><p>Contrôlez le produit avant de payer.</p></div><div class="upnovo-trust-item"><h4>Garantie échange</h4><p>30 jours selon les conditions de vente.</p></div><div class="upnovo-trust-item"><h4>Besoin d'aide ?</h4><p>WhatsApp : +226 62 37 75 59</p></div>[/et_pb_text][et_pb_button button_url="https://wa.me/22662377559?text=Bonjour%20Up%20Novo%20Tech%2C%20j%27ai%20une%20question%20sur%20ce%20produit." url_new_window="on" button_text="Poser une question" _builder_version="5.9.0" custom_button="on" button_text_color="#0B5CFF" button_bg_color="#FFFFFF" button_border_width="0px" button_border_radius="10px" button_font="Manrope|800|||||||" custom_padding="13px|14px|13px|14px|true|true" global_colors_info="{}"][/et_pb_button][/et_pb_column]
[/et_pb_row]
[et_pb_row _builder_version="5.9.0" width="94%" max_width="1360px" custom_padding="26px||0px||true|false" global_colors_info="{}"][et_pb_column type="4_4" _builder_version="5.9.0" background_color="#FFFFFF" custom_padding="30px|30px|30px|30px|true|true" border_radii="on|18px|18px|18px|18px" global_colors_info="{}"][et_pb_wc_tabs _builder_version="5.9.0" tabs_font="Manrope|800|||||||" body_font="DM Sans||||||||" global_colors_info="{}"][/et_pb_wc_tabs][/et_pb_column][/et_pb_row]
[et_pb_row _builder_version="5.9.0" width="94%" max_width="1360px" custom_padding="24px||0px||true|false" global_colors_info="{}"][et_pb_column type="4_4" _builder_version="5.9.0" global_colors_info="{}"][et_pb_wc_related_products posts_number="4" columns_number="4" _builder_version="5.9.0" title_font="Manrope|800|||||||" module_class="upnovo-premium-shop" global_colors_info="{}"][/et_pb_wc_related_products][/et_pb_column][/et_pb_row]
[/et_pb_section]
DIVI;
}

function upnovo_layout_post( string $post_type, string $title, string $content ): int {
	$existing = get_page_by_title( $title, OBJECT, $post_type );
	$data     = [
		'post_type'    => $post_type,
		'post_status'  => 'publish',
		'post_title'   => $title,
		'post_content' => $content,
	];
	if ( $existing ) {
		$data['ID'] = $existing->ID;
	}
	$id = $existing ? wp_update_post( $data, true ) : wp_insert_post( $data, true );
	if ( is_wp_error( $id ) ) {
		return 0;
	}
	$id = (int) $id;
	update_post_meta( $id, '_et_pb_use_builder', 'on' );
	update_post_meta( $id, '_et_pb_page_layout', 'et_full_width_page' );
	update_post_meta( $id, '_et_pb_built_for_post_type', $post_type );
	if ( function_exists( 'et_builder_enable_for_post' ) ) {
		et_builder_enable_for_post( $id );
	}
	return $id;
}

function upnovo_deploy_theme_builder( int $menu_id, int $footer_menu_id ): void {
	if ( ! function_exists( 'et_theme_builder_get_theme_builder_post_id' ) || ! function_exists( 'et_theme_builder_store_template' ) ) {
		return;
	}
	$logo_id = (int) get_theme_mod( 'custom_logo' );
	$logo    = $logo_id ? wp_get_attachment_url( $logo_id ) : home_url( '/wp-content/uploads/upnovo-assets/logo-blue.png' );
	$header  = upnovo_layout_post( 'et_header_layout', 'Up Novo Global Header', upnovo_header_content( $menu_id, $logo ) );
	$footer  = upnovo_layout_post( 'et_footer_layout', 'Up Novo Global Footer', upnovo_footer_content( $footer_menu_id, $logo ) );
	$product = upnovo_layout_post( 'et_body_layout', 'Up Novo Product Template', upnovo_product_body_content() );
	if ( ! $header || ! $footer || ! $product ) {
		return;
	}

	$theme_builder_id = et_theme_builder_get_theme_builder_post_id( true, true );
	$templates        = et_theme_builder_get_theme_builder_templates( true, $theme_builder_id );
	$default_id       = 0;
	$product_id       = 0;
	foreach ( $templates as $template ) {
		if ( ! empty( $template['default'] ) ) {
			$default_id = (int) $template['id'];
		}
		if ( in_array( 'singular:post_type:product:all', $template['use_on'] ?? [], true ) ) {
			$product_id = (int) $template['id'];
		}
	}

	$default_id = (int) et_theme_builder_store_template( $theme_builder_id, [
		'id' => $default_id,
		'title' => 'Up Novo Global Template',
		'autogenerated_title' => '0',
		'default' => '1',
		'enabled' => '1',
		'layouts' => [
			'header' => [ 'id' => $header, 'enabled' => true ],
			'body' => [ 'id' => 0, 'enabled' => true ],
			'footer' => [ 'id' => $footer, 'enabled' => true ],
		],
		'use_on' => [],
		'exclude_from' => [],
	], true );

	$product_id = (int) et_theme_builder_store_template( $theme_builder_id, [
		'id' => $product_id,
		'title' => 'Up Novo Product Pages',
		'autogenerated_title' => '0',
		'default' => '0',
		'enabled' => '1',
		'layouts' => [
			'header' => [ 'id' => $header, 'enabled' => true ],
			'body' => [ 'id' => $product, 'enabled' => true ],
			'footer' => [ 'id' => $footer, 'enabled' => true ],
		],
		'use_on' => [ 'singular:post_type:product:all' ],
		'exclude_from' => [],
	], false );

	foreach ( [ $default_id, $product_id ] as $template_id ) {
		if ( $template_id && ! in_array( $template_id, array_map( 'intval', get_post_meta( $theme_builder_id, '_et_template', false ) ), true ) ) {
			add_post_meta( $theme_builder_id, '_et_template', $template_id );
		}
	}
	if ( $default_id ) {
		update_post_meta( $default_id, '_et_header_layout_global', '1' );
		update_post_meta( $default_id, '_et_footer_layout_global', '1' );
	}
	if ( $product_id ) {
		update_post_meta( $product_id, '_et_header_layout_global', '1' );
		update_post_meta( $product_id, '_et_footer_layout_global', '1' );
	}
	delete_transient( 'et_theme_builder_template_layouts' );
	if ( function_exists( 'et_core_clear_cache' ) ) {
		et_core_clear_cache();
	}
}

function upnovo_checkout_fields( array $fields ): array {
	$fields['billing'] = upnovo_billing_fields( $fields['billing'] );
	$fields['order']['order_comments']['label']       = 'Instructions de livraison';
	$fields['order']['order_comments']['placeholder'] = 'Appelez avant d\'arriver, créneau souhaité, personne à contacter...';
	return $fields;
}

function upnovo_billing_fields( array $fields ): array {
	unset( $fields['billing_company'], $fields['billing_state'], $fields['billing_postcode'] );
	$fields['billing_first_name']['label']       = 'Prénom';
	$fields['billing_last_name']['label']        = 'Nom';
	$fields['billing_phone']['label']            = 'Téléphone / WhatsApp';
	$fields['billing_phone']['placeholder']      = '+226 62 37 75 59';
	$fields['billing_phone']['required']         = true;
	$fields['billing_phone']['priority']         = 25;
	$fields['billing_email']['label']            = 'E-mail';
	$fields['billing_email']['required']         = false;
	$fields['billing_country']['default']        = 'BF';
	$fields['billing_city']['label']             = 'Ville';
	$fields['billing_city']['default']           = 'Ouagadougou';
	$fields['billing_city']['custom_attributes'] = [ 'readonly' => 'readonly' ];
	$fields['billing_address_1']['label']        = 'Quartier / secteur';
	$fields['billing_address_1']['placeholder']  = 'Ex. Somgandé, Zone 1';
	$fields['billing_address_2']['label']        = 'Repère précis';
	$fields['billing_address_2']['label_class']  = [];
	$fields['billing_address_2']['placeholder']  = 'Près de la clinique, école ou boutique...';
	$fields['billing_address_2']['required']     = true;
	return $fields;
}

function upnovo_default_address_fields( array $fields ): array {
	$fields['address_1']['label']        = 'Quartier / secteur';
	$fields['address_1']['placeholder']  = 'Ex. Somgandé, Zone 1';
	$fields['address_2']['label']        = 'Repère précis';
	$fields['address_2']['label_class']  = [];
	$fields['address_2']['placeholder']  = 'Près de la clinique, école ou boutique...';
	$fields['address_2']['required']     = true;
	$fields['city']['label']             = 'Ville';
	$fields['city']['default']           = 'Ouagadougou';
	$fields['city']['custom_attributes'] = [ 'readonly' => 'readonly' ];
	return $fields;
}

function upnovo_country_locale( array $locale ): array {
	$locale['BF']['address_1'] = [ 'label' => 'Quartier / secteur', 'placeholder' => 'Ex. Somgandé, Zone 1', 'required' => true ];
	$locale['BF']['address_2'] = [ 'label' => 'Repère précis', 'placeholder' => 'Près de la clinique, école ou boutique...', 'required' => true, 'label_class' => [] ];
	$locale['BF']['city']      = [ 'label' => 'Ville', 'required' => true ];
	$locale['BF']['phone']     = [ 'label' => 'Téléphone / WhatsApp', 'required' => true, 'priority' => 25 ];
	$locale['BF']['state']     = [ 'hidden' => true, 'required' => false ];
	$locale['BF']['postcode']  = [ 'hidden' => true, 'required' => false ];
	return $locale;
}

function upnovo_record_order_context( WC_Order $order ): void {
	$order->add_order_note( 'Commande locale enregistrée. Confirmer par téléphone avant la livraison.' );
	$order->update_meta_data( '_upnovo_whatsapp_url', upnovo_order_whatsapp_url( $order ) );
	$order->save();
}

function upnovo_order_whatsapp_url( WC_Order $order ): string {
	$lines = [
		'Bonjour Up Novo Tech, je confirme la commande #' . $order->get_order_number() . '.',
		'Nom : ' . trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
		'Téléphone : ' . $order->get_billing_phone(),
		'Adresse : ' . trim( $order->get_billing_address_1() . ', ' . $order->get_billing_address_2() ),
		'Produits :',
	];
	foreach ( $order->get_items() as $item ) {
		$lines[] = '- ' . $item->get_name() . ' x ' . $item->get_quantity();
	}
	$lines[] = 'Total : ' . wp_strip_all_tags( $order->get_formatted_order_total() );
	return 'https://wa.me/' . UPNOVO_WHATSAPP . '?text=' . rawurlencode( implode( "\n", $lines ) );
}

function upnovo_thankyou_whatsapp( int $order_id ): void {
	$order = wc_get_order( $order_id );
	if ( ! $order ) {
		return;
	}
	$url = $order->get_meta( '_upnovo_whatsapp_url' ) ?: upnovo_order_whatsapp_url( $order );
	echo '<section class="upnovo-whatsapp-confirm"><h2>Commande bien enregistrée</h2><p>Vos informations sont déjà dans notre boutique. Vous pouvez aussi envoyer le résumé sur WhatsApp pour accélérer la confirmation.</p><a class="button" target="_blank" rel="noopener" href="' . esc_url( $url ) . '">Confirmer aussi sur WhatsApp</a></section>';
}

function upnovo_buy_now_field(): void {
	echo '<input type="hidden" name="upnovo-buy-now" value="1">';
}

function upnovo_buy_now_redirect( string $url ): string {
	return isset( $_REQUEST['upnovo-buy-now'] ) ? wc_get_checkout_url() : $url;
}

function upnovo_catalog_action( string $html, WC_Product $product, array $args ): string {
	$url     = get_permalink( $product->get_id() );
	$details = '<a class="button upnovo-details-button" href="' . esc_url( $url ) . '">Voir les détails</a>';
	if ( ! $product->is_in_stock() ) {
		return '<div class="upnovo-product-actions">' . $details . '<span class="upnovo-stock-note">Indisponible</span></div>';
	}
	$buy = '<a class="button upnovo-card-buy" href="' . esc_url( $url . '#configuration' ) . '">Acheter maintenant</a>';
	return '<div class="upnovo-product-actions">' . $details . $buy . '</div>';
}

function upnovo_loop_button_text( string $text, WC_Product $product ): string {
	return $product->is_in_stock() ? 'Voir les détails' : 'Indisponible';
}

function upnovo_floating_whatsapp(): void {
	if ( is_admin() ) {
		return;
	}
	$url = 'https://wa.me/' . UPNOVO_WHATSAPP . '?text=' . rawurlencode( 'Bonjour Up Novo Tech, je souhaite un renseignement.' );
	echo '<a class="upnovo-whatsapp-float" target="_blank" rel="noopener" aria-label="Contacter Up Novo Tech sur WhatsApp" href="' . esc_url( $url ) . '">WhatsApp</a>';
}

function upnovo_enqueue_styles(): void {
	wp_register_style( 'upnovo-commerce', false, [], UPNOVO_SITE_VERSION );
	wp_enqueue_style( 'upnovo-commerce' );
	wp_add_inline_style( 'upnovo-commerce', upnovo_css() );
	wp_enqueue_script( 'jquery' );
	wp_add_inline_script( 'jquery', upnovo_js() );
}

function upnovo_js(): string {
	return <<<'JS'
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('ul.products li.product').forEach(function (card) {
    if (card.querySelector('.upnovo-product-actions')) return;
    var productLink = card.querySelector('a.woocommerce-LoopProduct-link, a[href*="/product/"]');
    if (!productLink) return;
    var url = productLink.href;
    var actions = document.createElement('div');
    actions.className = 'upnovo-product-actions';
    var details = document.createElement('a');
    details.className = 'button upnovo-details-button';
    details.href = url;
    details.textContent = 'Voir les détails';
    actions.appendChild(details);
    if (card.classList.contains('outofstock')) {
      var stock = document.createElement('span');
      stock.className = 'upnovo-stock-note';
      stock.textContent = 'Indisponible';
      actions.appendChild(stock);
    } else {
      var buy = document.createElement('a');
      buy.className = 'button upnovo-card-buy';
      buy.href = url + '#configuration';
      buy.textContent = 'Acheter maintenant';
      actions.appendChild(buy);
    }
    card.appendChild(actions);
  });
});
JS;
}

function upnovo_css(): string {
	return <<<'CSS'
:root{--upnovo-bg:#F5F7FB;--upnovo-surface:#FFFFFF;--upnovo-ink:#101828;--upnovo-blue:#0B5CFF;--upnovo-blue-dark:#0846C7;--upnovo-panel:#EAF1FF;--upnovo-muted:#5D6B82;--upnovo-line:#DDE4F0;--upnovo-footer:#0D1526;--upnovo-success:#168A57}
body{font-family:"DM Sans",sans-serif;color:var(--upnovo-ink);background:var(--upnovo-bg)}
h1,h2,h3,h4,h5,h6,.woocommerce-loop-product__title,.woocommerce div.product .product_title{font-family:"Manrope",sans-serif;font-weight:800;color:var(--upnovo-ink)}
.upnovo-eyebrow{color:var(--upnovo-blue);font-weight:700;font-size:14px;letter-spacing:.08em;text-transform:uppercase;margin-bottom:16px}
.upnovo-header-main a,.upnovo-global-footer a{color:inherit}
.upnovo-header-nav .et_pb_menu{background:transparent!important}
.upnovo-header-nav .et_pb_menu__wrap{justify-content:center}
.upnovo-header-nav .et_pb_menu__menu{display:block!important;width:100%}
.upnovo-header-nav .et_pb_menu__menu nav{width:100%}
.upnovo-header-nav .et_pb_menu__menu nav>ul{display:flex!important;align-items:center;justify-content:center;gap:28px;flex-wrap:wrap;list-style:none!important;margin:0!important;padding:0!important}
.upnovo-header-nav .et_pb_menu__menu nav>ul>li{display:block;list-style:none!important;margin:0!important;padding:0!important}
.upnovo-header-nav .et_pb_menu__menu nav>ul>li>a{display:block;padding:16px 0;color:var(--upnovo-ink);font-weight:700}
.upnovo-header-nav .et_mobile_nav_menu{display:none!important}
.upnovo-header-main .et_pb_searchform{display:flex!important;align-items:center;width:100%}
.upnovo-header-main .et_pb_searchform>div{width:100%}
.upnovo-header-main .et_pb_search input.et_pb_s{display:block;width:100%!important;min-height:46px;border:0!important;border-radius:10px;padding:0 16px!important;background:#fff;color:var(--upnovo-ink)}
.upnovo-header-main .et_pb_search input.et_pb_searchsubmit{display:none!important}
.et-db #et-boc .et-l .et_pb_shop ul.products,.woocommerce ul.products{display:grid!important;grid-template-columns:repeat(4,minmax(0,1fr));gap:18px;margin:0!important}
.et-db #et-boc .et-l .et_pb_shop ul.products li.product,.woocommerce ul.products li.product{width:auto!important;margin:0!important;background:var(--upnovo-surface);border:1px solid var(--upnovo-line);border-radius:14px;padding:12px 12px 16px;overflow:hidden;display:flex;flex-direction:column}
.woocommerce ul.products li.product a img{background:var(--upnovo-bg);border-radius:10px;aspect-ratio:1/1;object-fit:contain;margin:0 0 14px!important}
.woocommerce ul.products li.product .woocommerce-loop-product__title{font-size:16px!important;line-height:1.3;min-height:42px;padding:0!important}
.woocommerce ul.products li.product .price{color:var(--upnovo-blue)!important;font-family:"Manrope",sans-serif;font-weight:800;font-size:17px!important;margin-top:auto}
.woocommerce ul.products li.product .button,.woocommerce a.button,.woocommerce button.button,.woocommerce input.button,.woocommerce #respond input#submit{background:var(--upnovo-blue)!important;color:#fff!important;border:0!important;border-radius:10px!important;font-family:"Manrope",sans-serif;font-weight:700;padding:13px 16px!important;text-align:center}
.woocommerce ul.products li.product .button:hover,.woocommerce a.button:hover,.woocommerce button.button:hover{background:var(--upnovo-blue-dark)!important;color:#fff!important}
.woocommerce span.onsale{background:var(--upnovo-blue)!important;border-radius:999px!important;min-height:0!important;line-height:1!important;padding:8px 10px!important;top:18px!important;left:18px!important}
.woocommerce form .form-row input.input-text,.woocommerce form .form-row textarea,.woocommerce form .form-row select,.select2-container--default .select2-selection--single{background:#fff;border:1px solid var(--upnovo-line);border-radius:10px;min-height:48px;padding:12px 14px;color:var(--upnovo-ink)}
.woocommerce form .form-row textarea{min-height:120px}
.woocommerce form .form-row label{font-family:"Manrope",sans-serif;font-weight:700;color:var(--upnovo-ink);margin-bottom:6px}
.woocommerce table.shop_table{border:1px solid var(--upnovo-line);border-radius:12px;background:#fff;overflow:hidden}
.woocommerce-checkout #payment{background:var(--upnovo-panel);border-radius:12px}
.woocommerce-checkout #payment div.payment_box{background:#fff;color:var(--upnovo-ink)}
.woocommerce-checkout #payment div.payment_box:before{border-bottom-color:#fff}
.upnovo-buy-now{display:inline-block;margin-left:10px;background:var(--upnovo-footer)!important}
.upnovo-whatsapp-confirm{background:#E8F8F0;border:1px solid #BFE8D3;border-radius:14px;padding:24px;margin:28px 0}
.upnovo-whatsapp-confirm h2{margin:0 0 8px}
.upnovo-whatsapp-float{position:fixed;right:18px;bottom:18px;z-index:99999;background:#25D366;color:#062812!important;font-family:"Manrope",sans-serif;font-weight:800;padding:13px 18px;border-radius:999px;box-shadow:0 8px 24px rgba(10,49,31,.2)}
.upnovo-whatsapp-float:hover{color:#062812!important;transform:translateY(-1px)}
.upnovo-trust-strip>.et_pb_column{border-right:1px solid var(--upnovo-line);padding-right:18px}
.upnovo-trust-strip>.et_pb_column:last-child{border-right:0}
.upnovo-global-footer .et_pb_text a{color:#AEBACD}
.upnovo-global-footer .et_pb_text a:hover{color:#fff}
@media(max-width:980px){
 .et-db #et-boc .et-l .et_pb_shop ul.products,.woocommerce ul.products{grid-template-columns:repeat(2,minmax(0,1fr))}
	.upnovo-header-nav .et_pb_menu__menu{display:none!important}
	.upnovo-header-nav .et_mobile_nav_menu{display:flex!important;justify-content:flex-end;width:100%;padding:10px 0}
	.upnovo-header-nav .mobile_menu_bar:before{color:var(--upnovo-blue);font-size:34px}
	.upnovo-header-nav .et_mobile_menu{list-style:none!important;margin:0!important;padding:12px!important;border-top:3px solid var(--upnovo-blue);background:#fff!important}
	.upnovo-header-nav .et_mobile_menu li{list-style:none!important;margin:0!important}
	.upnovo-header-nav .et_mobile_menu li a{display:block;padding:12px;color:var(--upnovo-ink);font-weight:700;border-bottom:1px solid var(--upnovo-line)}
 .upnovo-header-main .et_pb_row{display:grid;grid-template-columns:120px 1fr;align-items:center;gap:12px}
 .upnovo-header-main .et_pb_column{width:auto!important;margin:0!important}
 .upnovo-header-main .et_pb_column:nth-child(2){grid-column:1/-1;grid-row:2}
 .upnovo-header-main .et_pb_column:nth-child(3){grid-column:2;grid-row:1}
 .upnovo-trust-strip>.et_pb_column{width:50%!important;margin:0 0 18px!important}
}
@media(max-width:767px){
 .et-db #et-boc .et-l .et_pb_shop ul.products,.woocommerce ul.products{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
 .woocommerce ul.products li.product{padding:8px 8px 12px}
 .woocommerce ul.products li.product .woocommerce-loop-product__title{font-size:14px!important;min-height:38px}
 .woocommerce ul.products li.product .button{font-size:13px!important;padding:11px 8px!important}
 .upnovo-header-note p{font-size:11px}
 .upnovo-header-main .et_pb_search{display:none}
 .upnovo-header-main .et_pb_row{grid-template-columns:100px 1fr}
 .upnovo-header-main .et_pb_column:nth-child(2){display:none}
 .upnovo-trust-strip>.et_pb_column{width:100%!important;border-right:0;border-bottom:1px solid var(--upnovo-line);padding:0 0 12px;margin-bottom:12px!important}
 .upnovo-buy-now{display:block;margin:10px 0 0;text-align:center}
 .upnovo-whatsapp-float{right:12px;bottom:12px;padding:12px 15px;font-size:14px}
}
/* Premium commerce layer */
:root{--upnovo-bg:#F5F8FF;--upnovo-panel:#EAF3FF;--upnovo-footer:#071A3A;--upnovo-shadow:0 18px 50px rgba(7,26,58,.09)}
body{background:var(--upnovo-bg);-webkit-font-smoothing:antialiased}
.upnovo-header-main{box-shadow:0 8px 24px rgba(7,26,58,.05);position:relative;z-index:20}
.upnovo-header-main .et_pb_row{align-items:center}
.upnovo-header-main .et_pb_image img{display:block;width:100%;height:auto}
.upnovo-header-links a{color:var(--upnovo-ink)!important}
.upnovo-header-links a:first-child{color:var(--upnovo-blue)!important}
.upnovo-main-search .et_pb_searchform{border:2px solid var(--upnovo-blue);border-radius:13px;overflow:hidden;background:#fff}
.upnovo-main-search .et_pb_searchform>div{display:flex;width:100%}
.upnovo-main-search input.et_pb_s{border-radius:0!important;background:#fff!important;min-height:50px!important;padding-left:18px!important}
.upnovo-main-search input.et_pb_searchsubmit{display:block!important;position:static!important;width:auto!important;min-width:116px!important;border:0!important;background:var(--upnovo-blue)!important;color:#fff!important;font-family:"Manrope",sans-serif!important;font-weight:800!important;padding:0 18px!important;font-size:14px!important}
.upnovo-header-nav .et_pb_menu__menu nav>ul{gap:32px}
.upnovo-header-nav .et_pb_menu__menu nav>ul>li>a{padding:15px 0}
.upnovo-premium-hero{box-shadow:0 26px 70px rgba(7,26,58,.18);background-color:#071A3A}
.upnovo-premium-hero:before{content:"";position:absolute;inset:0;background:linear-gradient(90deg,rgba(7,26,58,.98) 0%,rgba(7,26,58,.90) 36%,rgba(7,26,58,.20) 68%,rgba(7,26,58,0) 100%);pointer-events:none}
.upnovo-premium-hero>.et_pb_column{position:relative;z-index:1}
.upnovo-eyebrow-light{color:#A9CBFF!important}
.upnovo-hero-proof{display:inline-block;background:rgba(255,255,255,.10);border:1px solid rgba(255,255,255,.22);border-radius:999px;padding:10px 15px}
.upnovo-trust-cards{background:#fff;border:1px solid var(--upnovo-line);border-radius:16px;padding:18px 20px!important;box-shadow:0 12px 32px rgba(7,26,58,.06)}
.upnovo-trust-cards>.et_pb_column{padding:0 18px;border-right:1px solid var(--upnovo-line)}
.upnovo-trust-cards h3{font-size:15px!important}
.upnovo-config-grid>.et_pb_column,.upnovo-future-grid>.et_pb_column{box-shadow:var(--upnovo-shadow);transition:transform .2s ease,box-shadow .2s ease}
.upnovo-config-grid>.et_pb_column:hover,.upnovo-future-grid>.et_pb_column:hover{transform:translateY(-4px);box-shadow:0 24px 60px rgba(7,26,58,.13)}
.upnovo-config-label,.upnovo-category-icon{display:inline-block;color:var(--upnovo-blue);font-family:"Manrope",sans-serif;font-weight:800;font-size:12px;letter-spacing:.08em;background:#EAF3FF;border-radius:999px;padding:7px 10px;margin-bottom:16px}
.upnovo-config-price{font-family:"Manrope",sans-serif;font-size:21px;color:var(--upnovo-blue);font-weight:800;margin-top:22px}
.upnovo-config-card-dark .upnovo-config-label{background:rgba(255,255,255,.13);color:#fff}
.upnovo-config-card-dark .upnovo-config-price{color:#8AB7FF}
.upnovo-category-links p{display:flex;gap:10px;flex-wrap:wrap}
.upnovo-category-links a{display:inline-flex;background:#fff;color:var(--upnovo-ink);border:1px solid var(--upnovo-line);border-radius:999px;padding:10px 15px;transition:.2s ease}
.upnovo-category-links a:hover{background:var(--upnovo-blue);border-color:var(--upnovo-blue);color:#fff}
.et-db #et-boc .et-l .et_pb_shop ul.products li.product,.woocommerce ul.products li.product{border:1px solid #DDE6F2;border-radius:18px;padding:12px 12px 14px;box-shadow:0 10px 30px rgba(7,26,58,.06);transition:transform .2s ease,box-shadow .2s ease;background:#fff}
.et-db #et-boc .et-l .et_pb_shop ul.products li.product:hover,.woocommerce ul.products li.product:hover{transform:translateY(-4px);box-shadow:0 22px 50px rgba(7,26,58,.12)}
.woocommerce ul.products li.product a img{border-radius:14px;aspect-ratio:4/3;padding:8px;background:#F5F8FF}
.woocommerce ul.products li.product .woocommerce-loop-product__title{font-size:17px!important;min-height:45px;margin:2px 2px 5px}
.woocommerce ul.products li.product .price{font-size:18px!important;margin:4px 2px 12px}
.woocommerce ul.products li.product .price:before{content:"À partir de ";display:block;color:var(--upnovo-muted);font-family:"DM Sans",sans-serif;font-size:12px;font-weight:700;margin-bottom:2px}
.upnovo-product-actions{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:auto}
.woocommerce ul.products li.product .upnovo-product-actions .button{margin:0!important;display:flex!important;align-items:center;justify-content:center;min-height:44px;font-size:13px!important;padding:11px 8px!important}
.woocommerce ul.products li.product .upnovo-details-button{background:#fff!important;color:var(--upnovo-blue)!important;border:1px solid var(--upnovo-blue)!important}
.woocommerce ul.products li.product .upnovo-details-button:hover{background:#EAF3FF!important;color:var(--upnovo-blue-dark)!important}
.woocommerce ul.products li.product .upnovo-card-buy{background:var(--upnovo-blue)!important;color:#fff!important}
.upnovo-stock-note{display:flex;align-items:center;justify-content:center;border-radius:10px;background:#F3F4F6;color:#667085;font-family:"Manrope",sans-serif;font-weight:800;font-size:12px}
.upnovo-product-top{align-items:stretch}
.upnovo-product-top>.et_pb_column{box-shadow:0 18px 48px rgba(7,26,58,.08)}
.upnovo-product-gallery .woocommerce-product-gallery{margin:0!important}
.upnovo-product-gallery .woocommerce-product-gallery__image img{border-radius:14px;background:#F5F8FF}
.upnovo-product-buy .price{margin:8px 0 18px!important}
.upnovo-product-buy table.variations{margin:12px 0 14px!important;border:0!important}
.upnovo-product-buy table.variations tr{display:block;margin-bottom:16px}
.upnovo-product-buy table.variations th,.upnovo-product-buy table.variations td{display:block;width:100%!important;padding:0!important;border:0!important;text-align:left}
.upnovo-product-buy table.variations th label{font-family:"Manrope",sans-serif;font-weight:800;color:var(--upnovo-ink);font-size:14px;margin-bottom:7px;display:block}
.upnovo-product-buy table.variations select{width:100%!important;min-height:50px;border:1px solid var(--upnovo-line);border-radius:12px;background:#fff;padding:0 14px;color:var(--upnovo-ink);font-family:"DM Sans",sans-serif;font-weight:700}
.upnovo-product-buy .reset_variations{display:inline-block;margin-top:7px;color:var(--upnovo-blue)!important;font-weight:700}
.upnovo-product-buy .woocommerce-variation-price{font-family:"Manrope",sans-serif;font-size:25px;font-weight:800;color:var(--upnovo-blue);margin:8px 0 14px}
.upnovo-product-buy .single_variation_wrap{margin-top:8px}
.upnovo-product-buy .quantity{display:none!important}
.upnovo-product-buy .single_add_to_cart_button{display:block!important;width:100%!important;min-height:54px!important;font-size:16px!important;background:var(--upnovo-blue)!important;box-shadow:0 12px 26px rgba(11,92,255,.25)}
.upnovo-product-buy .single_add_to_cart_button:disabled{background:#A9B7CC!important;box-shadow:none}
.upnovo-product-trust{box-shadow:0 18px 48px rgba(7,26,58,.14)}
.upnovo-product-trust h3{font-size:22px}
.upnovo-trust-item{padding:16px 0;border-bottom:1px solid rgba(255,255,255,.14)}
.upnovo-trust-item:last-child{border-bottom:0}
.upnovo-trust-item h4{font-size:14px;margin:0 0 5px}
.upnovo-trust-item p{font-size:13px;line-height:1.45;margin:0}
.upnovo-checkout-fields,.upnovo-checkout-summary{box-shadow:0 18px 48px rgba(7,26,58,.08)}
.upnovo-checkout-summary{position:sticky;top:24px;align-self:flex-start}
.upnovo-checkout-summary #order_review_heading{display:none}
.woocommerce-checkout-review-order-table .product-name{font-weight:700}
.woocommerce-checkout #payment{background:#EAF3FF;border:1px solid #CFE0FA;border-radius:14px;padding:8px}
.woocommerce-checkout #payment ul.payment_methods{border-bottom:0!important}
.woocommerce-checkout #payment #place_order{width:100%;min-height:54px;font-size:16px!important;box-shadow:0 12px 26px rgba(11,92,255,.24)}
.upnovo-payment-roadmap h4{font-size:14px;margin:0 0 4px}
.upnovo-payment-roadmap p{font-size:13px;margin:0 0 12px}
.upnovo-payment-roadmap p:last-child{margin-bottom:0}
.woocommerce form .form-row input.input-text,.woocommerce form .form-row textarea,.woocommerce form .form-row select,.select2-container--default .select2-selection--single{border-color:#CFD9E8;border-radius:12px;min-height:50px}
.woocommerce form .form-row input.input-text:focus,.woocommerce form .form-row textarea:focus{outline:2px solid rgba(11,92,255,.18);border-color:var(--upnovo-blue)}
.woocommerce-info,.woocommerce-message{border-radius:12px;background:#fff;border-top-color:var(--upnovo-blue)}
@media(max-width:1180px){
 .upnovo-product-top{display:grid!important;grid-template-columns:1fr 1fr;gap:18px}
 .upnovo-product-top>.et_pb_column{width:auto!important;margin:0!important}
 .upnovo-product-top>.et_pb_column:nth-child(3){grid-column:1/-1}
 .upnovo-product-trust .et_pb_text_inner{display:grid;grid-template-columns:repeat(4,1fr);gap:14px}
 .upnovo-product-trust .et_pb_text_inner>h3{grid-column:1/-1}
 .upnovo-trust-item{border-bottom:0;border-right:1px solid rgba(255,255,255,.14);padding:0 14px 0 0}
}
@media(max-width:980px){
 .upnovo-premium-hero:before{background:linear-gradient(90deg,rgba(7,26,58,.98) 0%,rgba(7,26,58,.88) 58%,rgba(7,26,58,.20) 100%)}
 .upnovo-main-search input.et_pb_searchsubmit{min-width:92px!important;padding:0 12px!important}
 .upnovo-header-main .et_pb_row{grid-template-columns:160px 1fr}
 .upnovo-product-top{grid-template-columns:1fr}
 .upnovo-product-top>.et_pb_column:nth-child(3){grid-column:auto}
 .upnovo-product-trust .et_pb_text_inner{grid-template-columns:1fr 1fr}
 .upnovo-checkout-summary{position:static}
}
@media(max-width:767px){
 .upnovo-header-main .et_pb_row{grid-template-columns:130px 1fr;gap:8px}
 .upnovo-header-main .et_pb_column:nth-child(2){display:block!important;grid-column:1/-1;grid-row:2}
 .upnovo-header-main .et_pb_column:nth-child(3){grid-column:2;grid-row:1}
 .upnovo-header-links{font-size:12px!important}
 .upnovo-main-search input.et_pb_searchsubmit{min-width:86px!important;font-size:12px!important}
 .upnovo-premium-hero{min-height:610px!important;background-position:68% bottom!important}
 .upnovo-premium-hero:before{background:linear-gradient(180deg,rgba(7,26,58,.98) 0%,rgba(7,26,58,.92) 48%,rgba(7,26,58,.18) 76%,rgba(7,26,58,0) 100%)}
 .upnovo-hero-proof{border-radius:14px;line-height:1.65}
 .upnovo-trust-cards{padding:16px!important}
 .upnovo-trust-cards>.et_pb_column{width:100%!important;border-right:0!important;border-bottom:1px solid var(--upnovo-line);padding:0 0 12px!important;margin:0 0 12px!important}
 .upnovo-trust-cards>.et_pb_column:last-child{border-bottom:0;margin-bottom:0!important}
 .upnovo-product-actions{grid-template-columns:1fr}
 .woocommerce ul.products li.product .woocommerce-loop-product__title{font-size:14px!important;min-height:38px}
 .woocommerce ul.products li.product .price{font-size:15px!important}
 .upnovo-product-trust .et_pb_text_inner{grid-template-columns:1fr}
 .upnovo-trust-item{border-right:0;border-bottom:1px solid rgba(255,255,255,.14);padding:12px 0}
 .upnovo-category-links p{flex-wrap:nowrap;overflow-x:auto;padding-bottom:6px}
 .upnovo-category-links a{white-space:nowrap}
}
@media(prefers-reduced-motion:reduce){*{scroll-behavior:auto!important;transition:none!important;animation:none!important}}
CSS;
}
