<?php
/**
 * UpNovo Tech - couche mobile.
 *
 * WoodMart sait faire un site qui retrecit. Il ne sait pas faire une boutique
 * qui se tient dans une main : la carte produit y garde sa fiche technique, le
 * fil d'Ariane pousse les produits sous la ligne de flottaison, et la barre
 * basse existe sans que le panier s'y voie.
 *
 * Ce fichier ne remplace pas WoodMart. Il ajoute ce qui manque au telephone :
 * une barre d'outils boutique compacte (recherche, puces de categories, tri),
 * un bouton d'ajout rapide sur la photo, un onglet actif et un compteur de
 * panier lisibles dans la barre basse, et la banniere UpNovo.
 *
 * Tout le style est sous media queries : l'affichage bureau est intact.
 */

defined( 'ABSPATH' ) || exit;

define( 'UPNOVO_MOBILE_VERSION', '1.0.0' );
define( 'UPNOVO_MOBILE_SOON_TAG', 'bientot-disponible' );

/* -------------------------------------------------------------------------
 * Assets
 * ---------------------------------------------------------------------- */

function upnovo_mobile_asset( string $file ): array {
	$path = WP_CONTENT_DIR . '/novamira-sandbox/assets/' . $file;

	return array(
		content_url( '/novamira-sandbox/assets/' . $file ),
		file_exists( $path ) ? (string) filemtime( $path ) : UPNOVO_MOBILE_VERSION,
	);
}

function upnovo_mobile_enqueue(): void {
	list( $css, $css_ver ) = upnovo_mobile_asset( 'upnovo-mobile.css' );
	wp_enqueue_style( 'upnovo-mobile', $css, array( 'upnovo-woodmart' ), $css_ver );

	list( $js, $js_ver ) = upnovo_mobile_asset( 'upnovo-mobile.js' );
	wp_enqueue_script( 'upnovo-mobile', $js, array(), $js_ver, true );

	// La feuille des articles est chargee par upnovo-blog.php, qui sait sur
	// quelles vues elle sert.
}
add_action( 'wp_enqueue_scripts', 'upnovo_mobile_enqueue', 10040 );

function upnovo_mobile_body_class( array $classes ): array {
	if ( ! is_admin() ) {
		$classes[] = 'upn-has-bottom-bar';
	}
	return $classes;
}
add_filter( 'body_class', 'upnovo_mobile_body_class' );

/* -------------------------------------------------------------------------
 * Formulations
 * ---------------------------------------------------------------------- */

/**
 * La traduction francaise de WoodMart rend _x( 'On', 'meta-date' ) par
 * "Active" : le mot a ete traduit dans le sens "allume", pas dans le sens
 * "le tel jour". Sous chaque article, la date se lisait donc
 * "Active 26 septembre 2024".
 */
function upnovo_mobile_date_prefix( $translated, $text, $context, $domain ) {
	if ( 'woodmart' === $domain && 'meta-date' === $context && 'On' === $text ) {
		return 'Publi&eacute; le';
	}

	return $translated;
}
add_filter( 'gettext_with_context', 'upnovo_mobile_date_prefix', 20, 4 );

/* -------------------------------------------------------------------------
 * Barre d'outils boutique
 * ---------------------------------------------------------------------- */

/**
 * Les categories mises en avant, dans l'ordre du catalogue reel : celles qui
 * portent le plus de produits d'abord, "Tout" en tete.
 */
function upnovo_mobile_chip_terms(): array {
	$cached = wp_cache_get( 'upnovo_mobile_chips', 'upnovo' );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$terms = get_terms(
		array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => true,
			'parent'     => 0,
			'orderby'    => 'count',
			'order'      => 'DESC',
			'number'     => 12,
		)
	);

	$terms = is_wp_error( $terms ) ? array() : $terms;
	wp_cache_set( 'upnovo_mobile_chips', $terms, 'upnovo', HOUR_IN_SECONDS );

	return $terms;
}

function upnovo_mobile_current_cat_id(): int {
	if ( ! is_product_category() ) {
		return 0;
	}
	$term = get_queried_object();
	return $term instanceof WP_Term ? (int) $term->term_id : 0;
}

/**
 * Un lien de tri qui conserve la categorie, la recherche et le filtre de
 * disponibilite en cours.
 */
function upnovo_mobile_url( array $args ): string {
	$base = ( is_product_category() || is_product_tag() )
		? get_term_link( get_queried_object() )
		: get_permalink( wc_get_page_id( 'shop' ) );

	if ( is_wp_error( $base ) || ! $base ) {
		$base = home_url( '/boutique/' );
	}

	$keep = array();
	foreach ( array( 's', 'orderby', 'upn_stock' ) as $key ) {
		if ( isset( $_GET[ $key ] ) && '' !== $_GET[ $key ] ) { // phpcs:ignore WordPress.Security.NonceVerification
			$keep[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}
	}

	if ( isset( $keep['s'] ) ) {
		$keep['post_type'] = 'product';
	}

	$args = array_merge( $keep, $args );
	$args = array_filter(
		$args,
		static function ( $value ) {
			return null !== $value && '' !== $value;
		}
	);

	return $args ? add_query_arg( $args, $base ) : $base;
}

function upnovo_mobile_current_orderby(): string {
	$orderby = isset( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	return in_array( $orderby, array( 'date', 'price', 'price-desc', 'title' ), true ) ? $orderby : 'date';
}

function upnovo_mobile_stock_only(): bool {
	return isset( $_GET['upn_stock'] ) && '1' === $_GET['upn_stock']; // phpcs:ignore WordPress.Security.NonceVerification
}

/**
 * "Disponible" veut dire commandable aujourd'hui. Sur ce catalogue un article a
 * venir porte l'etiquette "bientot-disponible" : l'ecarter suffit, et reste
 * coherent avec ce que la carte annonce deja.
 */
function upnovo_mobile_filter_stock( WP_Query $query ): void {
	if ( is_admin() || ! $query->is_main_query() || ! upnovo_mobile_stock_only() ) {
		return;
	}

	$is_catalog = $query->is_post_type_archive( 'product' )
		|| $query->is_tax( 'product_cat' )
		|| $query->is_tax( 'product_tag' )
		|| ( $query->is_search() && 'product' === $query->get( 'post_type' ) );

	if ( ! $is_catalog ) {
		return;
	}

	$tax_query   = (array) $query->get( 'tax_query' );
	$tax_query[] = array(
		'taxonomy' => 'product_tag',
		'field'    => 'slug',
		'terms'    => array( UPNOVO_MOBILE_SOON_TAG ),
		'operator' => 'NOT IN',
	);

	$query->set( 'tax_query', $tax_query );
}
add_action( 'pre_get_posts', 'upnovo_mobile_filter_stock', 20 );

function upnovo_mobile_shop_tools(): void {
	if ( ! ( is_shop() || is_product_category() || is_product_tag() ) ) {
		return;
	}

	global $wp_query;

	$orderby     = upnovo_mobile_current_orderby();
	$stock_only  = upnovo_mobile_stock_only();
	$current_cat = upnovo_mobile_current_cat_id();
	$search      = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$found       = (int) $wp_query->found_posts;

	$sorts = array(
		'date'       => 'Nouveautés',
		'price'      => 'Prix ↑',
		'price-desc' => 'Prix ↓',
		'title'      => 'A – Z',
	);

	echo '<div class="upn-shop-tools">';

	// Pas de champ de recherche ici : l'en-tete en porte deja un, colle en haut
	// de l'ecran, et la barre basse a son onglet Recherche. Un troisieme
	// n'ajouterait que de la hauteur.

	// Une recherche en cours merite d'etre rappelee, et annulable.
	if ( '' !== $search ) {
		printf(
			'<p class="upn-searching">Résultats pour <strong>%1$s</strong> <a href="%2$s" rel="nofollow">Effacer</a></p>',
			esc_html( $search ),
			esc_url( get_permalink( wc_get_page_id( 'shop' ) ) )
		);
	}

	echo '<nav class="upn-chips" aria-label="Catégories">';
	printf(
		'<a class="upn-chip%1$s" href="%2$s">Tout</a>',
		$current_cat ? '' : ' is-active',
		esc_url( upnovo_mobile_url( array() ) )
	);
	foreach ( upnovo_mobile_chip_terms() as $term ) {
		$link = get_term_link( $term );
		if ( is_wp_error( $link ) ) {
			continue;
		}
		printf(
			'<a class="upn-chip%1$s" href="%2$s">%3$s</a>',
			$current_cat === (int) $term->term_id ? ' is-active' : '',
			esc_url( $link ),
			esc_html( $term->name )
		);
	}
	echo '</nav>';

	echo '<nav class="upn-sort" aria-label="Trier et filtrer">';
	foreach ( $sorts as $key => $label ) {
		printf(
			'<a class="%1$s" href="%2$s">%3$s</a>',
			$orderby === $key ? 'is-active' : '',
			esc_url( upnovo_mobile_url( array( 'orderby' => 'date' === $key ? null : $key ) ) ),
			esc_html( $label )
		);
	}
	printf(
		'<a class="upn-sort__stock%1$s" href="%2$s" rel="nofollow"><span class="upn-radio" aria-hidden="true"></span>En stock</a>',
		$stock_only ? ' is-active' : '',
		esc_url( upnovo_mobile_url( array( 'upn_stock' => $stock_only ? null : '1' ) ) )
	);
	echo '</nav>';

	printf(
		'<p class="upn-count">%s</p>',
		esc_html( sprintf( _n( '%s appareil', '%s appareils', $found, 'upnovo' ), number_format_i18n( $found ) ) )
	);

	echo '</div>';
}

/**
 * L'archive boutique est un gabarit WoodMart en blocs : elle n'appelle pas
 * woocommerce_before_shop_loop. On s'accroche donc au rendu du bloc de la
 * grille produits, juste avant qu'elle sorte.
 */
function upnovo_mobile_inject_tools( string $content, array $block ): string {
	static $done = false;

	if ( $done || is_admin() || 'wd/sa-archive-products' !== ( $block['blockName'] ?? '' ) ) {
		return $content;
	}

	$done = true;

	ob_start();
	upnovo_mobile_shop_banner();
	upnovo_mobile_shop_tools();
	$before = (string) ob_get_clean();

	return $before . $content;
}
add_filter( 'render_block', 'upnovo_mobile_inject_tools', 20, 2 );

/* -------------------------------------------------------------------------
 * Ajout rapide sur la photo
 * ---------------------------------------------------------------------- */

/**
 * Les icones sont posees en SVG dans le document, pas en masque CSS : sur les
 * WebView Android d'entree de gamme que nos clients utilisent, un masque CSS
 * s'affiche parfois comme une pastille vide.
 */
function upnovo_mobile_icon( string $name ): string {
	$icons = array(
		'plus'  => '<path d="M12 5v14M5 12h14"/>',
		'arrow' => '<path d="M5 12h13M13 6l6 6-6 6"/>',
	);

	if ( 'whatsapp' === $name ) {
		return '<svg class="upn-i" viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true" focusable="false">'
			. '<path d="M12.04 2C6.6 2 2.2 6.4 2.2 11.84c0 1.74.46 3.44 1.32 4.94L2.1 22l5.34-1.4a9.8 9.8 0 004.6 1.16c5.43 0 9.84-4.4 9.84-9.84C21.89 6.4 17.48 2 12.04 2zm0 17.96a8.2 8.2 0 01-4.17-1.14l-.3-.18-3.17.83.85-3.09-.2-.32a8.13 8.13 0 01-1.25-4.34c0-4.5 3.67-8.16 8.18-8.16a8.1 8.1 0 018.16 8.17c0 4.5-3.67 8.16-8.17 8.16zm4.49-6.11c-.25-.13-1.46-.72-1.68-.8-.23-.09-.39-.13-.56.12-.16.25-.64.8-.78.97-.15.16-.29.18-.53.06-.25-.13-1.04-.38-1.98-1.22-.73-.65-1.23-1.46-1.37-1.7-.14-.25-.02-.38.11-.5.11-.11.25-.29.37-.44.13-.15.17-.25.25-.42.08-.16.04-.31-.02-.44-.06-.12-.56-1.34-.76-1.84-.2-.48-.4-.42-.56-.43h-.47c-.16 0-.42.06-.64.31-.22.25-.84.82-.84 2s.86 2.32.98 2.48c.12.16 1.69 2.58 4.1 3.62.57.25 1.02.39 1.37.5.58.19 1.1.16 1.52.1.46-.07 1.42-.58 1.62-1.14.2-.56.2-1.04.14-1.14-.06-.1-.22-.16-.47-.29z"/>'
			. '</svg>';
	}

	return '<svg class="upn-i" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
		. ( $icons[ $name ] ?? $icons['plus'] )
		. '</svg>';
}

/**
 * Une pastille dans le coin de la photo. Elle fait ce que le produit permet :
 * ajouter au panier, ouvrir les options, ou demander sur WhatsApp. Jamais un
 * bouton d'achat sur un article qui n'est pas commandable.
 */
function upnovo_mobile_quick_add(): void {
	global $product;

	if ( ! $product instanceof WC_Product ) {
		return;
	}

	$orderable = function_exists( 'upnovo_wm_is_orderable' )
		? upnovo_wm_is_orderable( $product )
		: $product->is_purchasable();

	if ( ! $orderable ) {
		$url = function_exists( 'upnovo_wm_product_wa_url' )
			? upnovo_wm_product_wa_url( $product, 'notify' )
			: 'https://wa.me/22662377559';

		printf(
			'<a class="upn-quick-add upn-quick-add--wa" href="%1$s" target="_blank" rel="noopener nofollow" aria-label="%2$s">%3$s</a>',
			esc_url( $url ),
			esc_attr( sprintf( 'Demander %s sur WhatsApp', $product->get_name() ) ),
			upnovo_mobile_icon( 'whatsapp' )
		);
		return;
	}

	if ( ! $product->is_type( 'simple' ) || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
		printf(
			'<a class="upn-quick-add upn-quick-add--options" href="%1$s" aria-label="%2$s">%3$s</a>',
			esc_url( $product->get_permalink() ),
			esc_attr( sprintf( 'Voir les options de %s', $product->get_name() ) ),
			upnovo_mobile_icon( 'arrow' )
		);
		return;
	}

	printf(
		'<a class="upn-quick-add add_to_cart_button ajax_add_to_cart" href="%1$s" data-quantity="1" data-product_id="%2$d" data-product_sku="%3$s" rel="nofollow" aria-label="%4$s">%5$s</a>',
		esc_url( $product->add_to_cart_url() ),
		(int) $product->get_id(),
		esc_attr( $product->get_sku() ),
		esc_attr( sprintf( 'Ajouter %s au panier', $product->get_name() ) ),
		upnovo_mobile_icon( 'plus' )
	);
}
add_action( 'woocommerce_before_shop_loop_item_title', 'upnovo_mobile_quick_add', 25 );

/* -------------------------------------------------------------------------
 * Deux gestes distincts sur la carte produit
 * ---------------------------------------------------------------------- */

/**
 * La carte propose deux actions qui ne servent pas la meme intention :
 *
 * - la pastille « + » ajoute au panier sans quitter la page. Le client continue
 *   de parcourir la boutique et accumule ;
 * - le bouton « Commander » ajoute au panier puis emmene directement au
 *   paiement. Le client a decide, il ne veut pas passer par le panier.
 *
 * Le drapeau upn_commander distingue les deux au moment de la redirection.
 */
const UPNOVO_ORDER_FLAG = 'upn_commander';

/**
 * « Ajouter au panier » decrit un rangement ; « Commander » decrit une
 * intention. Sur une carte, c'est la seconde qui correspond au geste.
 */
function upnovo_mobile_order_text( $text, $product = null ) {
	if ( is_admin() || ! $product instanceof WC_Product ) {
		return $text;
	}

	if ( ! $product->is_type( 'simple' ) || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
		return $text;
	}

	if ( function_exists( 'upnovo_wm_is_orderable' ) && ! upnovo_wm_is_orderable( $product ) ) {
		return $text;
	}

	return 'Commander';
}
add_filter( 'woocommerce_product_add_to_cart_text', 'upnovo_mobile_order_text', 30, 2 );

/**
 * Le bouton de la carte porte le drapeau et perd la classe AJAX : il faut un
 * vrai chargement de page pour arriver au paiement.
 */
function upnovo_mobile_order_button( $html, $product ) {
	if ( ! $product instanceof WC_Product ) {
		return $html;
	}

	if ( ! $product->is_type( 'simple' ) || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
		return $html;
	}

	if ( function_exists( 'upnovo_wm_is_orderable' ) && ! upnovo_wm_is_orderable( $product ) ) {
		return $html;
	}

	$url = add_query_arg( UPNOVO_ORDER_FLAG, '1', $product->add_to_cart_url() );

	return sprintf(
		'<a href="%1$s" data-quantity="1" class="button product_type_simple upn-order-btn" data-product_id="%2$d" data-product_sku="%3$s" rel="nofollow">%4$s</a>',
		esc_url( $url ),
		(int) $product->get_id(),
		esc_attr( $product->get_sku() ),
		esc_html( $product->add_to_cart_text() )
	);
}
add_filter( 'woocommerce_loop_add_to_cart_link', 'upnovo_mobile_order_button', 40, 2 );

/**
 * Apres l'ajout, « Commander » va au paiement. Sans le drapeau, rien ne change :
 * la pastille « + » et la fiche produit gardent leur comportement.
 */
function upnovo_mobile_order_redirect( $url ) {
	if ( empty( $_REQUEST[ UPNOVO_ORDER_FLAG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return $url;
	}

	return wc_get_checkout_url();
}
add_filter( 'woocommerce_add_to_cart_redirect', 'upnovo_mobile_order_redirect', 20 );

/**
 * « Article ajoute au panier. Voir le panier » n'a pas de sens quand on arrive
 * deja sur la page de paiement : le message annonce l'etape suivante.
 */
function upnovo_mobile_order_notice( $message, $products = array() ) {
	if ( empty( $_REQUEST[ UPNOVO_ORDER_FLAG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return $message;
	}

	return 'Votre article est dans le panier. Renseignez la livraison ci-dessous : vous v&eacute;rifiez l\'appareil avant de payer.';
}
add_filter( 'wc_add_to_cart_message_html', 'upnovo_mobile_order_notice', 20, 2 );

/* -------------------------------------------------------------------------
 * Banniere UpNovo
 * ---------------------------------------------------------------------- */

function upnovo_mobile_banner_id(): int {
	$stored = (int) get_option( 'upnovo_banner_id' );
	if ( $stored && 'attachment' === get_post_type( $stored ) ) {
		return $stored;
	}

	$found = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			's'              => 'Banner_Upnovo',
		)
	);

	if ( $found ) {
		update_option( 'upnovo_banner_id', (int) $found[0], false );
		return (int) $found[0];
	}

	return 0;
}

/**
 * [upnovo_banner] - la photo de gamme UpNovo avec son bandeau de texte.
 */
function upnovo_mobile_banner_shortcode( $atts ): string {
	$atts = shortcode_atts(
		array(
			'title' => 'Ordinateurs, iPhone et accessoires vérifiés',
			'text'  => 'Testés pièce par pièce à Ouagadougou. Vous vérifiez avant de payer.',
			'cta'   => 'Voir la boutique',
			'link'  => '',
			'class' => '',
		),
		$atts,
		'upnovo_banner'
	);

	$id = upnovo_mobile_banner_id();
	if ( ! $id ) {
		return '';
	}

	$link = $atts['link'] ? $atts['link'] : get_permalink( wc_get_page_id( 'shop' ) );
	$img  = wp_get_attachment_image(
		$id,
		'large',
		false,
		array(
			'class'    => 'upn-banner__img',
			'loading'  => 'lazy',
			'decoding' => 'async',
			'alt'      => 'Sélection Up Novo Tech : ordinateur portable ThinkPad, iPhone, casque, lunettes connectées et sacoche',
		)
	);

	return sprintf(
		'<a class="upn-banner %1$s" href="%2$s">%3$s<span class="upn-banner__body"><span class="upn-banner__title">%4$s</span><span class="upn-banner__text">%5$s</span>%6$s</span></a>',
		esc_attr( $atts['class'] ),
		esc_url( $link ),
		$img,
		esc_html( $atts['title'] ),
		esc_html( $atts['text'] ),
		$atts['cta'] ? '<span class="upn-banner__cta">' . esc_html( $atts['cta'] ) . '</span>' : ''
	);
}
add_shortcode( 'upnovo_banner', 'upnovo_mobile_banner_shortcode' );

/**
 * En tete de boutique, la banniere remplace le titre de page nu. Elle ne
 * s'affiche pas sur une recherche, un tri ou une page 2 : le client y cherche
 * un resultat, pas une accroche.
 */
function upnovo_mobile_shop_banner(): void {
	if ( ! is_shop() ) {
		return;
	}
	if ( isset( $_GET['s'] ) || isset( $_GET['orderby'] ) || isset( $_GET['upn_stock'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return;
	}
	if ( 1 < (int) get_query_var( 'paged' ) ) {
		return;
	}

	echo do_shortcode( '[upnovo_banner]' );
}
