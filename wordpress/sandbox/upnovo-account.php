<?php
/**
 * UpNovo Tech - le compte client passe uniquement par WhatsApp.
 *
 * La verification WhatsApp existait deja (upnovo-openwa.php) mais elle etait
 * posee au-dessus des formulaires WooCommerce : le client voyait d'abord un
 * champ "Identifiant ou e-mail", un mot de passe, un "Mot de passe oublie" et
 * une inscription par e-mail. Trois chemins pour une seule porte, dont deux qui
 * demandent une adresse e-mail que la plupart de nos clients n'utilisent pas.
 *
 * Ce fichier retire les deux autres chemins :
 * - l'inscription par e-mail est desactivee ;
 * - le gabarit de connexion est remplace par le seul panneau WhatsApp ;
 * - les points d'entree qui restaient (?action=register, mot de passe perdu,
 *   "Creer un compte" dans l'en-tete) renvoient sur la page compte ;
 * - la page "Details du compte" ne propose plus de mot de passe.
 *
 * wp-login.php n'est pas touche : c'est la porte de l'administration, et la
 * fermer enfermerait la boutique dehors.
 */

defined( 'ABSPATH' ) || exit;

define( 'UPNOVO_ACCOUNT_VERSION', '1.0.0' );

/* -------------------------------------------------------------------------
 * Reglages WooCommerce
 * ---------------------------------------------------------------------- */

/**
 * Filtrer l'option plutot que la reecrire en base : le reglage reste lisible
 * dans WooCommerce, et rien ne se "reactive" tout seul apres une mise a jour.
 */
function upnovo_account_no_registration( $value ) {
	return is_admin() ? $value : 'no';
}
add_filter( 'pre_option_woocommerce_enable_myaccount_registration', 'upnovo_account_no_registration', 20 );
add_filter( 'option_woocommerce_enable_myaccount_registration', 'upnovo_account_no_registration', 20 );

/* -------------------------------------------------------------------------
 * Gabarit de connexion
 * ---------------------------------------------------------------------- */

/**
 * WooCommerce cherche ses gabarits dans le theme puis dans le plugin. On glisse
 * le notre entre les deux, sans toucher au theme enfant.
 */
function upnovo_account_locate_template( $template, $template_name, $template_path ) {
	$ours = array( 'myaccount/form-login.php', 'myaccount/form-edit-account.php' );

	if ( ! in_array( $template_name, $ours, true ) ) {
		return $template;
	}

	$path = WP_CONTENT_DIR . '/novamira-sandbox/templates/' . $template_name;

	return file_exists( $path ) ? $path : $template;
}
add_filter( 'woocommerce_locate_template', 'upnovo_account_locate_template', 20, 3 );

/**
 * Le panneau lateral de connexion de WoodMart (icone compte de l'en-tete et de
 * la barre basse) portait lui aussi un formulaire identifiant / mot de passe.
 * Il est desactive dans les reglages de l'en-tete WoodMart
 * (structure > element compte > login_dropdown = false), pas ici : l'icone
 * ouvre desormais simplement la page Mon compte.
 */

/* -------------------------------------------------------------------------
 * Les portes qui restaient ouvertes
 * ---------------------------------------------------------------------- */

/**
 * ?action=register, la recuperation de mot de passe et wp-login.php?action=register
 * menaient encore a un formulaire e-mail. Tout revient sur la page compte, ou
 * la seule action possible est de recevoir un code WhatsApp.
 */
function upnovo_account_close_email_routes(): void {
	if ( is_admin() || wp_doing_ajax() || is_user_logged_in() ) {
		return;
	}

	$account = wc_get_page_permalink( 'myaccount' );
	if ( ! $account ) {
		return;
	}

	$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

	if ( 'register' === $action ) {
		wp_safe_redirect( $account, 302 );
		exit;
	}

	if ( function_exists( 'is_account_page' ) && is_account_page() && is_wc_endpoint_url( 'lost-password' ) ) {
		wp_safe_redirect( $account, 302 );
		exit;
	}
}
add_action( 'template_redirect', 'upnovo_account_close_email_routes', 2 );

/**
 * wp-login.php?action=register et ?action=lostpassword ne servent plus personne :
 * aucun compte client n'a de mot de passe choisi par son proprietaire.
 * La connexion administrateur, elle, reste intacte.
 */
function upnovo_account_close_wp_login(): void {
	$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

	if ( in_array( $action, array( 'register', 'lostpassword', 'retrievepassword' ), true ) ) {
		wp_safe_redirect( wc_get_page_permalink( 'myaccount' ), 302 );
		exit;
	}
}
add_action( 'login_init', 'upnovo_account_close_wp_login', 5 );

/**
 * WoodMart imprime "Creer un compte" dans son panneau lateral de connexion, en
 * dur, sans filtre. Le lien ne menerait plus nulle part (?action=register
 * redirige) : on le retire du document plutot que de le cacher en CSS, pour
 * qu'aucun lecteur d'ecran ne l'annonce.
 */
function upnovo_account_hide_register_links( string $html ): string {
	$clean = preg_replace(
		'#<a[^>]+class="[^"]*create-account-button[^"]*"[^>]*>.*?</a>#is',
		'',
		$html
	);

	return null === $clean ? $html : $clean;
}

/**
 * Le tampon ne s'ouvre que la ou ce lien existe : le panneau de connexion, donc
 * les pages ou le client n'est pas identifie.
 */
function upnovo_account_buffer_start(): void {
	if ( is_admin() || wp_doing_ajax() || is_user_logged_in() || is_feed() ) {
		return;
	}
	ob_start( 'upnovo_account_hide_register_links' );
}
add_action( 'template_redirect', 'upnovo_account_buffer_start', 20 );

/* -------------------------------------------------------------------------
 * Details du compte : pas de mot de passe
 * ---------------------------------------------------------------------- */

/**
 * Un client connecte par code WhatsApp n'a pas de mot de passe a changer, et
 * lui en proposer un ferait croire qu'il existe une seconde facon d'entrer.
 * Le numero verifie est affiche a la place, en lecture seule.
 */
function upnovo_account_edit_fields(): void {
	$phone = get_user_meta( get_current_user_id(), 'billing_phone', true );

	printf(
		'<p class="upn-account-phone"><strong>Num&eacute;ro WhatsApp&nbsp;:</strong> %s<span>C\'est ce num&eacute;ro qui vous connecte et qui re&ccedil;oit le suivi de vos commandes. Pour en changer, %s.</span></p>',
		esc_html( $phone ? $phone : 'non renseign&eacute;' ),
		sprintf(
			'<a href="%s" target="_blank" rel="noopener nofollow">&eacute;crivez-nous sur WhatsApp</a>',
			esc_url( function_exists( 'upnovo_wm_wa_url' ) ? upnovo_wm_wa_url( 'Bonjour UpNovo Tech, je souhaite changer le numero de mon compte.' ) : 'https://wa.me/22662377559' )
		)
	);
}
add_action( 'woocommerce_edit_account_form', 'upnovo_account_edit_fields', 5 );

/**
 * L'e-mail n'est plus obligatoire : beaucoup de nos clients n'en utilisent pas,
 * et le compte est deja identifie par le numero WhatsApp verifie.
 */
function upnovo_account_required_fields( array $fields ): array {
	unset( $fields['account_email'] );
	return $fields;
}
add_filter( 'woocommerce_save_account_details_required_fields', 'upnovo_account_required_fields', 20 );

/* -------------------------------------------------------------------------
 * Style
 * ---------------------------------------------------------------------- */

function upnovo_account_enqueue(): void {
	$path = WP_CONTENT_DIR . '/novamira-sandbox/assets/upnovo-account.css';

	wp_enqueue_style(
		'upnovo-account',
		content_url( '/novamira-sandbox/assets/upnovo-account.css' ),
		array( 'upnovo-woodmart' ),
		file_exists( $path ) ? (string) filemtime( $path ) : UPNOVO_ACCOUNT_VERSION
	);
}
add_action( 'wp_enqueue_scripts', 'upnovo_account_enqueue', 10050 );

/* -------------------------------------------------------------------------
 * Le nom affiche
 * ---------------------------------------------------------------------- */

/**
 * A la creation, un compte s'appelle "Client WhatsApp 7559". C'est suffisant
 * pour une commande, pas pour signer un avis produit : on invite a le changer,
 * une fois, sur la page Details du compte.
 */
function upnovo_account_name_notice(): void {
	$user = wp_get_current_user();

	if ( ! $user || 0 !== strpos( (string) $user->display_name, 'Client WhatsApp' ) ) {
		return;
	}

	wc_print_notice(
		sprintf(
			'Votre compte s\'affiche encore sous le nom &laquo;&nbsp;%1$s&nbsp;&raquo;. <a href="%2$s">Indiquez votre nom</a> pour vos commandes et vos avis.',
			esc_html( $user->display_name ),
			esc_url( wc_get_endpoint_url( 'edit-account', '', wc_get_page_permalink( 'myaccount' ) ) )
		),
		'notice'
	);
}
add_action( 'woocommerce_account_dashboard', 'upnovo_account_name_notice', 5 );
