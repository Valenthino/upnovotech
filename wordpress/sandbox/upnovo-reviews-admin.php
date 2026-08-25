<?php
/**
 * UpNovo Tech - saisie des avis recueillis hors du site.
 *
 * Beaucoup de retours clients arrivent par WhatsApp, au telephone ou de vive
 * voix au moment de la livraison, et n'atteignent jamais la fiche produit. Cet
 * ecran permet de les saisir tels quels, avec le nom du client, la date reelle
 * et le numero de commande quand il existe.
 *
 * Ce n'est pas un generateur : chaque ligne doit correspondre a un client reel
 * qui a dit ce qui est ecrit et accepte d'etre cite. Les avis saisis ici sont
 * marques _upnovo_source = "saisie_manuelle" pour rester distinguables de ceux
 * deposes par le client lui-meme, et ne sont marques "achat verifie" que si un
 * numero de commande reel est fourni.
 *
 * Emplacement : Produits > Avis UpNovo.
 */

defined( 'ABSPATH' ) || exit;

function upnovo_reviews_admin_menu(): void {
	add_submenu_page(
		'edit.php?post_type=product',
		'Avis clients UpNovo',
		'Avis UpNovo',
		'moderate_comments',
		'upnovo-avis',
		'upnovo_reviews_admin_page'
	);
}
add_action( 'admin_menu', 'upnovo_reviews_admin_menu', 80 );

function upnovo_reviews_admin_page(): void {
	if ( ! current_user_can( 'moderate_comments' ) ) {
		wp_die( 'Accès refusé.' );
	}

	$report = array();

	if ( isset( $_POST['upnovo_reviews_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['upnovo_reviews_nonce'] ) ), 'upnovo_reviews_import' ) ) {
		$raw    = isset( $_POST['upnovo_reviews_csv'] ) ? wp_unslash( $_POST['upnovo_reviews_csv'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$report = upnovo_reviews_import( (string) $raw );
	}

	$stats = upnovo_reviews_stats();

	echo '<div class="wrap"><h1>Avis clients UpNovo</h1>';

	echo '<div class="notice notice-info" style="padding:12px 14px;max-width:900px">';
	echo '<p><strong>Les avis se recoltent, ils ne se redigent pas.</strong> Trois jours apr&egrave;s chaque commande pass&eacute;e en &laquo;&nbsp;Termin&eacute;e&nbsp;&raquo;, le client re&ccedil;oit automatiquement sur WhatsApp un lien par produit achet&eacute;. Il lui suffit de choisir une note et d\'&eacute;crire une phrase : ni compte, ni mot de passe, ni adresse e-mail.</p>';
	echo '<p>Le formulaire ci-dessous sert &agrave; saisir les retours re&ccedil;us <em>autrement</em> : un message WhatsApp, un appel, un mot dit &agrave; la livraison. Saisissez-les au nom du client qui les a r&eacute;ellement dits, et seulement s\'il accepte d\'&ecirc;tre cit&eacute;. Un avis invent&eacute; ou sign&eacute; du nom de quelqu\'un qui n\'a rien achet&eacute; est trompeur pour l\'acheteur et vous expose&nbsp;: c\'est aussi ce qu\'interdit la charte visuelle enregistr&eacute;e du site.</p>';
	echo '</div>';

	printf(
		'<p><strong>%1$d</strong> avis publi&eacute;s sur <strong>%2$d</strong> produits &mdash; note moyenne <strong>%3$s</strong>. Invitations WhatsApp envoy&eacute;es&nbsp;: <strong>%4$d</strong>.</p>',
		(int) $stats['reviews'],
		(int) $stats['products_with_reviews'],
		$stats['reviews'] ? esc_html( number_format_i18n( $stats['average'], 2 ) ) : '&mdash;',
		(int) $stats['invites']
	);

	if ( $report ) {
		printf(
			'<div class="notice notice-%1$s"><p>%2$d avis enregistr&eacute;(s), %3$d ligne(s) ignor&eacute;e(s).</p>%4$s</div>',
			$report['errors'] ? 'warning' : 'success',
			(int) $report['created'],
			count( $report['errors'] ),
			$report['errors'] ? '<ul style="list-style:disc;margin-left:20px"><li>' . implode( '</li><li>', array_map( 'esc_html', $report['errors'] ) ) . '</li></ul>' : ''
		);
	}

	echo '<h2>Saisir des avis re&ccedil;us hors du site</h2>';
	echo '<p>Une ligne par avis, s&eacute;par&eacute;e par des points-virgules&nbsp;:</p>';
	echo '<p><code>produit ; nom du client ; note ; date ; texte ; num&eacute;ro de commande</code></p>';
	echo '<ul style="list-style:disc;margin-left:20px;max-width:900px">';
	echo '<li><strong>produit</strong>&nbsp;: identifiant, UGS ou d&eacute;but du nom du produit.</li>';
	echo '<li><strong>nom</strong>&nbsp;: il sera raccourci automatiquement (&laquo;&nbsp;Ali Ou&eacute;draogo&nbsp;&raquo; devient &laquo;&nbsp;Ali O.&nbsp;&raquo;).</li>';
	echo '<li><strong>note</strong>&nbsp;: de 1 &agrave; 5.</li>';
	echo '<li><strong>date</strong>&nbsp;: AAAA-MM-JJ, la date r&eacute;elle du retour.</li>';
	echo '<li><strong>num&eacute;ro de commande</strong>&nbsp;: facultatif. S\'il est renseign&eacute; et valide, l\'avis porte la mention &laquo;&nbsp;achat v&eacute;rifi&eacute;&nbsp;&raquo;.</li>';
	echo '</ul>';

	echo '<form method="post">';
	wp_nonce_field( 'upnovo_reviews_import', 'upnovo_reviews_nonce' );
	echo '<p><textarea name="upnovo_reviews_csv" rows="10" style="width:100%;max-width:900px;font-family:monospace" placeholder="UPN-TP-T480S ; Adama S. ; 5 ; 2026-07-14 ; Machine propre, batterie tient la journee. Livre a Tanghin le meme jour. ; 1043"></textarea></p>';
	submit_button( 'Enregistrer ces avis' );
	echo '</form>';

	echo '</div>';
}

function upnovo_reviews_stats(): array {
	global $wpdb;

	$reviews = (int) $wpdb->get_var(
		"SELECT COUNT(*) FROM {$wpdb->comments} c
		 INNER JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID
		 WHERE p.post_type = 'product' AND c.comment_approved = '1'"
	);

	$products = (int) $wpdb->get_var(
		"SELECT COUNT(DISTINCT c.comment_post_ID) FROM {$wpdb->comments} c
		 INNER JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID
		 WHERE p.post_type = 'product' AND c.comment_approved = '1'"
	);

	$average = (float) $wpdb->get_var(
		"SELECT AVG(m.meta_value) FROM {$wpdb->commentmeta} m
		 INNER JOIN {$wpdb->comments} c ON c.comment_ID = m.comment_ID
		 WHERE m.meta_key = 'rating' AND c.comment_approved = '1'"
	);

	$invites = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s",
			'_upnovo_review_request_sent'
		)
	);

	return array(
		'reviews'               => $reviews,
		'products_with_reviews' => $products,
		'average'               => $average,
		'invites'               => $invites,
	);
}

function upnovo_reviews_find_product( string $needle ): int {
	$needle = trim( $needle );

	if ( '' === $needle ) {
		return 0;
	}

	if ( ctype_digit( $needle ) && 'product' === get_post_type( (int) $needle ) ) {
		return (int) $needle;
	}

	$by_sku = wc_get_product_id_by_sku( $needle );
	if ( $by_sku ) {
		return (int) $by_sku;
	}

	$found = get_posts(
		array(
			'post_type'      => 'product',
			'post_status'    => 'any',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			's'              => $needle,
		)
	);

	return $found ? (int) $found[0] : 0;
}

function upnovo_reviews_import( string $raw ): array {
	$created = 0;
	$errors  = array();

	foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $index => $line ) {
		$line = trim( $line );
		if ( '' === $line ) {
			continue;
		}

		$cols = array_map( 'trim', explode( ';', $line ) );
		$no   = $index + 1;

		if ( count( $cols ) < 5 ) {
			$errors[] = sprintf( 'Ligne %d : il faut au moins produit ; nom ; note ; date ; texte.', $no );
			continue;
		}

		$product_id = upnovo_reviews_find_product( $cols[0] );
		if ( ! $product_id ) {
			$errors[] = sprintf( 'Ligne %d : produit introuvable (%s).', $no, $cols[0] );
			continue;
		}

		$rating = (int) $cols[2];
		if ( $rating < 1 || $rating > 5 ) {
			$errors[] = sprintf( 'Ligne %d : la note doit aller de 1 a 5.', $no );
			continue;
		}

		$date = date_create( $cols[3] );
		if ( ! $date ) {
			$errors[] = sprintf( 'Ligne %d : date illisible (%s), attendu AAAA-MM-JJ.', $no, $cols[3] );
			continue;
		}

		$text = trim( $cols[4] );
		if ( mb_strlen( $text ) < 10 ) {
			$errors[] = sprintf( 'Ligne %d : le texte de l\'avis est trop court.', $no );
			continue;
		}

		$name  = function_exists( 'upnovo_reviews_public_name' ) ? upnovo_reviews_public_name( $cols[1] ) : $cols[1];
		$order = isset( $cols[5] ) && '' !== $cols[5] ? wc_get_order( trim( $cols[5] ) ) : null;

		$comment_id = wp_insert_comment(
			array(
				'comment_post_ID'  => $product_id,
				'comment_author'   => $name,
				'comment_content'  => $text,
				'comment_type'     => 'review',
				'comment_approved' => 1,
				'comment_date'     => $date->format( 'Y-m-d H:i:s' ),
				'comment_date_gmt' => get_gmt_from_date( $date->format( 'Y-m-d H:i:s' ) ),
				'user_id'          => $order ? (int) $order->get_customer_id() : 0,
			)
		);

		if ( ! $comment_id ) {
			$errors[] = sprintf( 'Ligne %d : enregistrement impossible.', $no );
			continue;
		}

		update_comment_meta( $comment_id, 'rating', $rating );
		update_comment_meta( $comment_id, '_upnovo_source', 'saisie_manuelle' );
		update_comment_meta( $comment_id, '_upnovo_recorded_by', get_current_user_id() );

		if ( $order ) {
			update_comment_meta( $comment_id, 'verified', 1 );
			update_comment_meta( $comment_id, '_upnovo_order_id', $order->get_id() );
		}

		$created++;
	}

	if ( $created ) {
		upnovo_reviews_refresh_all();
	}

	return array(
		'created' => $created,
		'errors'  => $errors,
	);
}

/**
 * WooCommerce garde la note moyenne et le nombre d'avis en meta produit :
 * inserer un commentaire directement ne les met pas a jour.
 */
function upnovo_reviews_refresh_all(): void {
	global $wpdb;

	$ids = $wpdb->get_col(
		"SELECT DISTINCT c.comment_post_ID FROM {$wpdb->comments} c
		 INNER JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID
		 WHERE p.post_type = 'product'"
	);

	foreach ( $ids as $id ) {
		WC_Comments::clear_transients( (int) $id );
		$product = wc_get_product( (int) $id );
		if ( $product ) {
			WC_Comments::get_average_rating_for_product( $product );
			WC_Comments::get_review_count_for_product( $product );
		}
	}
}
