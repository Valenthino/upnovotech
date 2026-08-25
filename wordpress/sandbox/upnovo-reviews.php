<?php
/**
 * UpNovo Tech - collecte des avis clients.
 *
 * Constat de depart : la boutique n'a aucun avis. Ni en base (0 ligne de type
 * "review", 0 meta "rating"), ni dans les sauvegardes du 12 et du 23 aout, ou
 * chaque produit porte deja _wc_review_count = 0. Il n'y a donc rien a
 * restaurer : il y a un canal a ouvrir.
 *
 * Ce fichier ouvre ce canal, en s'appuyant sur ce que la boutique a deja de
 * plus solide : le numero WhatsApp verifie de chaque client.
 *
 * 1. Trois jours apres une commande livree, le client recoit sur WhatsApp un
 *    lien par produit achete.
 * 2. Le lien porte un jeton signe. Il n'ouvre pas de session : il autorise
 *    seulement a deposer un avis sur ce produit, pour cette commande, pendant
 *    trente jours. Un lien transfere ne donne acces a rien d'autre.
 * 3. L'avis arrive signe du nom de la commande, marque "achat verifie", sans
 *    que le client ait eu a taper une adresse e-mail ni un mot de passe.
 *
 * Un ecran d'administration permet aussi de saisir les avis recueillis
 * autrement (de vive voix, en boutique, dans une conversation WhatsApp), avec
 * le nom du client et la date reelle. C'est de la saisie de dossier, pas de la
 * fabrication : chaque ligne doit correspondre a un client qui a reellement
 * dit ce qui est ecrit et accepte d'etre cite.
 */

defined( 'ABSPATH' ) || exit;

define( 'UPNOVO_REVIEWS_VERSION', '1.0.0' );
define( 'UPNOVO_REVIEWS_DELAY', 3 * DAY_IN_SECONDS );
define( 'UPNOVO_REVIEWS_TOKEN_LIFE', 30 * DAY_IN_SECONDS );

/* -------------------------------------------------------------------------
 * Jetons d'invitation
 * ---------------------------------------------------------------------- */

/**
 * Un jeton = commande + produit + date d'emission, signe avec les cles du site.
 * Rien n'est stocke : la signature suffit a le verifier, et l'horodatage a le
 * perimer.
 */
function upnovo_reviews_token( int $order_id, int $product_id, int $issued = 0 ): string {
	$issued  = $issued ? $issued : time();
	$payload = $order_id . '.' . $product_id . '.' . $issued;
	$sig     = hash_hmac( 'sha256', $payload, wp_salt( 'upnovo_reviews' ) );

	return $payload . '.' . substr( $sig, 0, 32 );
}

/**
 * Renvoie array( order_id, product_id ) si le jeton est valide et vivant.
 */
function upnovo_reviews_read_token( string $token ): ?array {
	$parts = explode( '.', $token );
	if ( 4 !== count( $parts ) ) {
		return null;
	}

	list( $order_id, $product_id, $issued, $sig ) = $parts;

	$order_id   = absint( $order_id );
	$product_id = absint( $product_id );
	$issued     = absint( $issued );

	if ( ! $order_id || ! $product_id || ! $issued ) {
		return null;
	}

	if ( ( time() - $issued ) > UPNOVO_REVIEWS_TOKEN_LIFE ) {
		return null;
	}

	$expected = upnovo_reviews_token( $order_id, $product_id, $issued );

	if ( ! hash_equals( $expected, $token ) ) {
		return null;
	}

	return array(
		'order_id'   => $order_id,
		'product_id' => $product_id,
	);
}

function upnovo_reviews_link( int $order_id, int $product_id ): string {
	return add_query_arg(
		'upn_avis',
		rawurlencode( upnovo_reviews_token( $order_id, $product_id ) ),
		get_permalink( $product_id )
	);
}

/* -------------------------------------------------------------------------
 * L'invitation WhatsApp
 * ---------------------------------------------------------------------- */

function upnovo_reviews_schedule( int $order_id, string $from, string $to, $order ): void {
	if ( ! in_array( $to, array( 'completed' ), true ) ) {
		return;
	}

	if ( get_post_meta( $order_id, '_upnovo_review_request_sent', true ) ) {
		return;
	}

	if ( wp_next_scheduled( 'upnovo_reviews_send_request', array( $order_id ) ) ) {
		return;
	}

	wp_schedule_single_event( time() + UPNOVO_REVIEWS_DELAY, 'upnovo_reviews_send_request', array( $order_id ) );
}
add_action( 'woocommerce_order_status_changed', 'upnovo_reviews_schedule', 50, 4 );

/**
 * Un seul message par commande, avec un lien par produit. Deux messages pour
 * une meme commande seraient lus comme du demarchage.
 */
function upnovo_reviews_send_request( int $order_id ): void {
	$order = wc_get_order( $order_id );

	if ( ! $order || 'completed' !== $order->get_status() ) {
		return;
	}

	if ( $order->get_meta( '_upnovo_review_request_sent' ) ) {
		return;
	}

	if ( ! function_exists( 'upnovo_openwa_send_text' ) || ! function_exists( 'upnovo_openwa_normalize_phone' ) ) {
		return;
	}

	$phone = upnovo_openwa_normalize_phone( (string) $order->get_billing_phone(), $order->get_billing_country() );
	if ( '' === $phone ) {
		return;
	}

	$lines = array();
	foreach ( $order->get_items() as $item ) {
		$product_id = (int) $item->get_product_id();
		if ( ! $product_id || ! comments_open( $product_id ) ) {
			continue;
		}
		$lines[] = sprintf( '%s : %s', $item->get_name(), upnovo_reviews_link( $order_id, $product_id ) );
	}

	if ( ! $lines ) {
		return;
	}

	$name    = trim( (string) $order->get_billing_first_name() );
	$message = sprintf(
		"Bonjour%s, ici Up Novo Tech.\n\nVotre commande #%s a bien ete livree. Votre avis aiderait beaucoup les prochains clients de Ouagadougou a choisir.\n\n%s\n\nUn clic, des etoiles, une phrase : c'est tout. Aucun mot de passe a saisir.\n\nSi quelque chose ne va pas avec votre appareil, repondez plutot ici : nous reglons d'abord le probleme.",
		$name ? ' ' . $name : '',
		$order->get_order_number(),
		implode( "\n\n", $lines )
	);

	$sent = upnovo_openwa_send_text( $phone, $message );

	if ( is_wp_error( $sent ) ) {
		$order->add_order_note( 'Demande d\'avis WhatsApp non envoyee : ' . $sent->get_error_message() );
		return;
	}

	$order->update_meta_data( '_upnovo_review_request_sent', time() );
	$order->save();
	$order->add_order_note( 'Demande d\'avis envoyee sur WhatsApp.' );
}
add_action( 'upnovo_reviews_send_request', 'upnovo_reviews_send_request', 10, 1 );

/* -------------------------------------------------------------------------
 * L'arrivee sur la fiche produit
 * ---------------------------------------------------------------------- */

/**
 * Le jeton en cours pour cette page, ou null. Memoise : il est lu par le
 * portillon d'avis, par le formulaire et par la validation.
 */
function upnovo_reviews_current_token(): ?array {
	static $checked = false;
	static $data    = null;

	if ( $checked ) {
		return $data;
	}

	$checked = true;

	$raw = isset( $_GET['upn_avis'] ) ? sanitize_text_field( wp_unslash( $_GET['upn_avis'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( '' === $raw ) {
		$raw = isset( $_POST['upn_avis'] ) ? sanitize_text_field( wp_unslash( $_POST['upn_avis'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	}

	if ( '' === $raw ) {
		return null;
	}

	$token = upnovo_reviews_read_token( $raw );
	if ( ! $token ) {
		return null;
	}

	$order = wc_get_order( $token['order_id'] );
	if ( ! $order ) {
		return null;
	}

	// Le produit doit vraiment figurer dans cette commande.
	$found = false;
	foreach ( $order->get_items() as $item ) {
		if ( (int) $item->get_product_id() === $token['product_id'] ) {
			$found = true;
			break;
		}
	}

	if ( ! $found ) {
		return null;
	}

	$token['raw']   = $raw;
	$token['order'] = $order;
	$data           = $token;

	return $data;
}

function upnovo_reviews_token_matches_product(): bool {
	$token = upnovo_reviews_current_token();

	return $token && get_queried_object_id() === $token['product_id'];
}

/**
 * Le portillon WhatsApp de la fiche produit accepte aussi un jeton valide :
 * le client a deja prouve qu'il possede le numero, puisque le lien lui est
 * arrive dessus.
 */
function upnovo_reviews_open_gate( $verified ) {
	if ( $verified ) {
		return $verified;
	}

	if ( ! upnovo_reviews_token_matches_product() ) {
		return $verified;
	}

	$token = upnovo_reviews_current_token();

	return array(
		'phone'   => $token['order']->get_billing_phone(),
		'country' => $token['order']->get_billing_country(),
		'source'  => 'review_token',
	);
}
add_filter( 'upnovo_whatsapp_verified_session', 'upnovo_reviews_open_gate', 10, 1 );

/**
 * WooCommerce exige un compte connecte pour commenter un produit. Le jeton vaut
 * cette preuve, et seulement pour ce produit.
 */
function upnovo_reviews_allow_token_comment( $pre ) {
	return upnovo_reviews_token_matches_product() ? '0' : $pre;
}
add_filter( 'pre_option_comment_registration', 'upnovo_reviews_allow_token_comment', 30 );

/**
 * Le formulaire n'a plus rien a demander : le nom vient de la commande,
 * l'adresse e-mail ne sert pas.
 */
function upnovo_reviews_form_args( array $args ): array {
	if ( ! upnovo_reviews_token_matches_product() ) {
		return $args;
	}

	$token = upnovo_reviews_current_token();
	$order = $token['order'];
	$name  = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );

	unset( $args['must_log_in'] );

	$args['fields']        = array();
	$args['comment_field'] = upnovo_reviews_rating_field() . $args['comment_field'];
	$args['submit_button'] = str_replace( '</p>', '', $args['submit_button'] ?? '' );

	$args['title_reply'] = $name
		? sprintf( 'Votre avis, %s', esc_html( $order->get_billing_first_name() ) )
		: 'Votre avis';

	$args['comment_notes_before'] = sprintf(
		'<p class="upn-review-verified">Achat v&eacute;rifi&eacute; &mdash; commande #%s. Votre avis sera sign&eacute; &laquo;&nbsp;%s&nbsp;&raquo;.</p>',
		esc_html( $order->get_order_number() ),
		esc_html( upnovo_reviews_public_name( $name ) )
	);

	$args['label_submit'] = 'Publier mon avis';

	return $args;
}
add_filter( 'woocommerce_product_review_comment_form_args', 'upnovo_reviews_form_args', 30 );

/**
 * Le champ etoiles de WooCommerce n'apparait pas quand le formulaire est ouvert
 * par jeton : on le repose, plus le jeton lui-meme.
 */
function upnovo_reviews_rating_field(): string {
	$token = upnovo_reviews_current_token();

	$html = sprintf( '<input type="hidden" name="upn_avis" value="%s" />', esc_attr( $token['raw'] ) );

	if ( 'yes' !== get_option( 'woocommerce_enable_review_rating' ) ) {
		return $html;
	}

	$html .= '<div class="comment-form-rating upn-stars"><label for="rating">Votre note</label><select name="rating" id="rating" required>';
	$html .= '<option value="">Choisir&hellip;</option>';
	foreach ( array( 5 => 'Parfait', 4 => 'Bien', 3 => 'Correct', 2 => 'Moyen', 1 => 'Mauvais' ) as $value => $label ) {
		$html .= sprintf( '<option value="%1$d">%1$d &ndash; %2$s</option>', $value, esc_html( $label ) );
	}
	$html .= '</select></div>';

	return $html;
}

/**
 * "Ali Ouedraogo" devient "Ali O." : un client qui laisse un avis sur une
 * boutique de quartier n'a pas demande que son nom complet soit indexe.
 */
function upnovo_reviews_public_name( string $full ): string {
	$full  = trim( preg_replace( '/\s+/', ' ', $full ) );
	$parts = explode( ' ', $full );

	if ( '' === $full ) {
		return 'Client UpNovo';
	}

	if ( 1 === count( $parts ) ) {
		return $parts[0];
	}

	$last = array_pop( $parts );

	return implode( ' ', $parts ) . ' ' . mb_strtoupper( mb_substr( $last, 0, 1 ) ) . '.';
}

/**
 * L'avis est enregistre au nom de la commande, marque achat verifie, et
 * rattache au compte client quand il existe.
 */
function upnovo_reviews_stamp_comment( array $commentdata ): array {
	$post_id = absint( $commentdata['comment_post_ID'] ?? 0 );

	if ( ! $post_id || 'product' !== get_post_type( $post_id ) ) {
		return $commentdata;
	}

	$token = upnovo_reviews_current_token();

	if ( ! $token || $token['product_id'] !== $post_id ) {
		return $commentdata;
	}

	$order = $token['order'];
	$name  = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );

	$commentdata['comment_author']       = upnovo_reviews_public_name( $name );
	$commentdata['comment_author_email'] = $order->get_billing_email();
	$commentdata['comment_author_url']   = '';
	$commentdata['comment_type']         = 'review';
	$commentdata['user_id']              = (int) $order->get_customer_id();

	return $commentdata;
}
add_filter( 'preprocess_comment', 'upnovo_reviews_stamp_comment', 5 );

function upnovo_reviews_mark_verified( int $comment_id, $approved, array $commentdata ): void {
	$token = upnovo_reviews_current_token();

	if ( ! $token || $token['product_id'] !== absint( $commentdata['comment_post_ID'] ?? 0 ) ) {
		return;
	}

	update_comment_meta( $comment_id, 'verified', 1 );
	update_comment_meta( $comment_id, '_upnovo_order_id', $token['order_id'] );
	update_comment_meta( $comment_id, '_upnovo_source', 'whatsapp_invite' );
}
add_action( 'comment_post', 'upnovo_reviews_mark_verified', 10, 3 );

/**
 * Apres publication, revenir sur la fiche sans le jeton dans l'URL : il ne doit
 * pas trainer dans l'historique du telephone ni dans un partage de lien.
 */
function upnovo_reviews_redirect_after( $location, $comment ) {
	if ( 'product' !== get_post_type( $comment->comment_post_ID ) ) {
		return $location;
	}

	return remove_query_arg( 'upn_avis', $location ) . '#reviews';
}
add_filter( 'comment_post_redirect', 'upnovo_reviews_redirect_after', 20, 2 );

/* -------------------------------------------------------------------------
 * Les commentaires sont pour les produits, pas pour le blog
 * ---------------------------------------------------------------------- */

/**
 * Le systeme de commentaires de WordPress porte ici une seule chose : les avis
 * produits. Sur les articles il n'apporte qu'une file de moderation et des
 * retroliens que le site s'envoie a lui-meme a chaque lien interne.
 *
 * Le reglage global doit rester ouvert, parce qu'il s'applique aussi aux
 * produits : on ferme donc article par article, a la creation.
 */
function upnovo_reviews_close_post_comments( array $data ): array {
	if ( 'post' === ( $data['post_type'] ?? '' ) ) {
		$data['comment_status'] = 'closed';
		$data['ping_status']    = 'closed';
	}

	return $data;
}
add_filter( 'wp_insert_post_data', 'upnovo_reviews_close_post_comments', 20 );

/* -------------------------------------------------------------------------
 * Une fiche sans avis
 * ---------------------------------------------------------------------- */

/**
 * "Il n'y a pas encore d'avis" laisse le visiteur devant un vide. Autant dire
 * ce qui est vrai : les avis viennent des clients livres, et il peut demander
 * a voir l'appareil avant d'acheter.
 */
function upnovo_reviews_empty_wording( $translated, $text, $domain ) {
	if ( 'woocommerce' !== $domain ) {
		return $translated;
	}

	if ( 'There are no reviews yet.' !== $text ) {
		return $translated;
	}

	return 'Aucun avis publi&eacute; pour le moment. Nos avis viennent uniquement de clients livr&eacute;s, invit&eacute;s sur WhatsApp apr&egrave;s leur commande : nous n\'en publions pas d\'autres. En attendant, vous pouvez venir voir et tester l\'appareil avant de payer.';
}
add_filter( 'gettext', 'upnovo_reviews_empty_wording', 20, 3 );

/* -------------------------------------------------------------------------
 * Style
 * ---------------------------------------------------------------------- */

function upnovo_reviews_enqueue(): void {
	$path = WP_CONTENT_DIR . '/novamira-sandbox/assets/upnovo-reviews.css';

	wp_enqueue_style(
		'upnovo-reviews',
		content_url( '/novamira-sandbox/assets/upnovo-reviews.css' ),
		array( 'upnovo-woodmart' ),
		file_exists( $path ) ? (string) filemtime( $path ) : UPNOVO_REVIEWS_VERSION
	);
}
add_action( 'wp_enqueue_scripts', 'upnovo_reviews_enqueue', 10060 );
