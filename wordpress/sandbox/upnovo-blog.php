<?php
/**
 * UpNovo Tech - couche editoriale du blog.
 *
 * Les articles vivent desormais sous /blog/. Ce fichier porte ce que ce
 * deplacement et la mise en forme editoriale demandent :
 *
 * - redirections 301 depuis les anciennes adresses a la racine ;
 * - signature unique de la boutique, sans nom de personne ;
 * - fiche d'article : rubrique, duree de lecture, sommaire, articles lies ;
 * - fil d'Ariane et donnees structurees coherents avec la nouvelle arborescence.
 */

defined( 'ABSPATH' ) || exit;

// Le logo de la boutique, utilise comme image de marque dans les donnees
// structurees.
define( 'UPNOVO_BLOG_LOGO_ID', 105 );

// Le compte unique sous lequel paraissent les articles.
define( 'UPNOVO_BLOG_AUTHOR_ID', 5 );

define( 'UPNOVO_BLOG_VERSION', '1.0.0' );

/* -------------------------------------------------------------------------
 * Assets
 * ---------------------------------------------------------------------- */

function upnovo_blog_enqueue(): void {
	if ( ! ( is_singular( 'post' ) || is_home() || is_category() || is_tag() || is_author() || is_date() ) ) {
		return;
	}

	$path = WP_CONTENT_DIR . '/novamira-sandbox/assets/upnovo-blog.css';

	wp_enqueue_style(
		'upnovo-blog',
		content_url( '/novamira-sandbox/assets/upnovo-blog.css' ),
		array( 'upnovo-woodmart' ),
		file_exists( $path ) ? (string) filemtime( $path ) : UPNOVO_BLOG_VERSION
	);
}
add_action( 'wp_enqueue_scripts', 'upnovo_blog_enqueue', 10070 );

/* -------------------------------------------------------------------------
 * Les anciennes adresses
 * ---------------------------------------------------------------------- */

/**
 * Les articles etaient publies a la racine (/mon-article/). Ils sont sous
 * /blog/. Une visite sur l'ancienne adresse doit arriver sur la nouvelle, pas
 * sur une page introuvable : c'est ce qui preserve le referencement acquis.
 *
 * On ne redirige que ce qui correspond reellement a un article : une page, une
 * fiche produit ou une categorie gardent leur propre adresse.
 */
function upnovo_blog_redirect_legacy(): void {
	if ( ! is_404() || is_admin() || wp_doing_ajax() ) {
		return;
	}

	$path = trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

	if ( '' === $path || false !== strpos( $path, '/' ) ) {
		return;
	}

	$post = get_page_by_path( $path, OBJECT, 'post' );

	if ( ! $post || 'publish' !== $post->post_status ) {
		return;
	}

	wp_safe_redirect( get_permalink( $post ), 301 );
	exit;
}
add_action( 'template_redirect', 'upnovo_blog_redirect_legacy', 5 );

/* -------------------------------------------------------------------------
 * La signature
 * ---------------------------------------------------------------------- */

/**
 * Les articles sont ecrits par la boutique, pas par une personne nommee. Le
 * compte auteur reste celui de la boutique pour les donnees structurees, mais
 * la ligne "Publie par ..." et son avatar n'apportent rien au lecteur et
 * exposaient jusqu'ici une adresse personnelle.
 */
function upnovo_blog_author_name( $name ) {
	return is_admin() ? $name : 'Up Novo Tech';
}
add_filter( 'the_author', 'upnovo_blog_author_name', 20 );
add_filter( 'get_the_author_display_name', 'upnovo_blog_author_name', 20 );

/**
 * L'archive d'auteur n'a pas de sens sur une boutique a signature unique : elle
 * duplique le blog. On la renvoie vers le blog plutot que de laisser deux
 * adresses servir la meme liste.
 */
function upnovo_blog_no_author_archive(): void {
	if ( ! is_author() ) {
		return;
	}

	$blog = get_permalink( (int) get_option( 'page_for_posts' ) );

	if ( $blog ) {
		wp_safe_redirect( $blog, 301 );
		exit;
	}
}
add_action( 'template_redirect', 'upnovo_blog_no_author_archive', 6 );

/* -------------------------------------------------------------------------
 * En-tete d'article
 * ---------------------------------------------------------------------- */

/**
 * La rubrique reelle de l'article : la sous-rubrique s'il en a une, sinon la
 * rubrique. Sert au fil d'Ariane et a l'en-tete.
 */
function upnovo_blog_primary_term( int $post_id ): ?WP_Term {
	$terms = get_the_terms( $post_id, 'category' );

	if ( ! $terms || is_wp_error( $terms ) ) {
		return null;
	}

	// Une sous-rubrique est plus precise qu'une rubrique : elle gagne.
	foreach ( $terms as $t ) {
		if ( $t->parent ) {
			return $t;
		}
	}

	return $terms[0];
}

/**
 * 200 mots par minute, arrondi a la minute superieure. Le chiffre n'a pas
 * besoin d'etre exact : il sert a dire "court" ou "long" avant de commencer.
 */
function upnovo_blog_reading_time( string $content ): int {
	$words = str_word_count( remove_accents( wp_strip_all_tags( $content ) ) );

	return max( 1, (int) ceil( $words / 200 ) );
}

/**
 * L'en-tete que WoodMart ne sait pas composer : rubrique, titre, date, duree.
 */
function upnovo_blog_article_header(): void {
	if ( ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
		return;
	}

	$id   = get_the_ID();
	$term = upnovo_blog_primary_term( $id );

	echo '<div class="upn-article-head">';

	if ( $term ) {
		$parent = $term->parent ? get_term( $term->parent, 'category' ) : null;

		echo '<nav class="upn-article-kicker" aria-label="Rubrique">';
		printf( '<a href="%s">Blog</a>', esc_url( get_permalink( (int) get_option( 'page_for_posts' ) ) ) );

		if ( $parent && ! is_wp_error( $parent ) ) {
			printf( '<span aria-hidden="true">/</span><a href="%s">%s</a>', esc_url( get_term_link( $parent ) ), esc_html( $parent->name ) );
		}

		printf( '<span aria-hidden="true">/</span><a href="%s">%s</a>', esc_url( get_term_link( $term ) ), esc_html( $term->name ) );
		echo '</nav>';
	}

	printf( '<h1 class="upn-article-title">%s</h1>', esc_html( get_the_title() ) );

	$excerpt = get_the_excerpt();
	if ( $excerpt ) {
		printf( '<p class="upn-article-standfirst">%s</p>', esc_html( wp_strip_all_tags( $excerpt ) ) );
	}

	printf(
		'<p class="upn-article-meta"><span>Up Novo Tech</span><span aria-hidden="true">&middot;</span><time datetime="%1$s">%2$s</time><span aria-hidden="true">&middot;</span><span>%3$d min de lecture</span></p>',
		esc_attr( get_the_date( 'c' ) ),
		esc_html( get_the_date() ),
		upnovo_blog_reading_time( (string) get_post_field( 'post_content', $id ) )
	);

	echo '</div>';
}

/* -------------------------------------------------------------------------
 * Articles lies
 * ---------------------------------------------------------------------- */

/**
 * Trois articles de la meme sous-rubrique, a defaut de la meme rubrique. Un
 * lecteur qui finit un article sur la batterie veut la suite sur la batterie,
 * pas un article sur les imprimantes.
 */
function upnovo_blog_related( int $post_id, int $limit = 3 ): array {
	$term = upnovo_blog_primary_term( $post_id );

	if ( ! $term ) {
		return array();
	}

	$args = array(
		'post_type'           => 'post',
		'posts_per_page'      => $limit,
		'post__not_in'        => array( $post_id ),
		'ignore_sticky_posts' => true,
		'no_found_rows'       => true,
		'orderby'             => 'rand',
		'cat'                 => $term->term_id,
	);

	$posts = get_posts( $args );

	// La sous-rubrique peut etre trop etroite : on remonte a la rubrique parente.
	if ( count( $posts ) < $limit && $term->parent ) {
		$args['cat']          = $term->parent;
		$args['post__not_in'] = array_merge( array( $post_id ), wp_list_pluck( $posts, 'ID' ) );
		$args['posts_per_page'] = $limit - count( $posts );
		$posts = array_merge( $posts, get_posts( $args ) );
	}

	return $posts;
}

function upnovo_blog_related_block(): void {
	if ( ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
		return;
	}

	$related = upnovo_blog_related( (int) get_the_ID() );

	if ( ! $related ) {
		return;
	}

	echo '<aside class="upn-related" aria-label="À lire ensuite">';
	echo '<h2 class="upn-related__title">À lire ensuite</h2>';
	echo '<div class="upn-related__grid">';

	foreach ( $related as $p ) {
		$thumb = get_the_post_thumbnail_url( $p->ID, 'medium' );

		printf(
			'<a class="upn-related__item" href="%1$s">%2$s<span class="upn-related__body"><span class="upn-related__name">%3$s</span><span class="upn-related__time">%4$d min</span></span></a>',
			esc_url( get_permalink( $p ) ),
			$thumb ? '<span class="upn-related__thumb"><img src="' . esc_url( $thumb ) . '" alt="" loading="lazy" decoding="async" /></span>' : '',
			esc_html( get_the_title( $p ) ),
			upnovo_blog_reading_time( (string) $p->post_content )
		);
	}

	echo '</div></aside>';
}

/* -------------------------------------------------------------------------
 * Insertion dans le contenu
 * ---------------------------------------------------------------------- */

/**
 * WoodMart compose la page article avec ses propres parties. Plutot que de
 * remplacer son gabarit, on encadre le contenu : l'en-tete avant, les articles
 * lies apres.
 */
function upnovo_blog_wrap_content( string $content ): string {
	// Sans excerpt saisi a la main, get_the_excerpt() rejoue les filtres de
	// the_content pour fabriquer un resume : on se rappellerait alors nous-memes
	// en boucle. La garde coupe la reentrance.
	static $en_cours = false;

	if ( $en_cours || ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}

	$en_cours = true;

	ob_start();
	upnovo_blog_article_header();
	$head = (string) ob_get_clean();

	ob_start();
	upnovo_blog_related_block();
	$foot = (string) ob_get_clean();

	$en_cours = false;

	return $head . '<div class="upn-article-body">' . $content . '</div>' . $foot;
}
add_filter( 'the_content', 'upnovo_blog_wrap_content', 20 );

/**
 * Le titre et la date sont desormais dans notre en-tete : ceux du theme font
 * double emploi. On les marque pour que la feuille de style les retire, plutot
 * que de deviner le gabarit.
 */
function upnovo_blog_body_class( array $classes ): array {
	if ( is_singular( 'post' ) ) {
		$classes[] = 'upn-article';
	}

	return $classes;
}
add_filter( 'body_class', 'upnovo_blog_body_class' );

/**
 * Le compte qui signe les articles est la boutique, pas une personne. Par
 * defaut WordPress lui fabrique une adresse Gravatar a partir de l'e-mail du
 * proprietaire : cette adresse se retrouve telle quelle dans les donnees
 * structurees de la page, et elle pointe vers un profil personnel.
 *
 * On la remplace par le logo. Le branchement se fait sur pre_get_avatar_data,
 * qui est le point de passage de WordPress lui-meme : Yoast, le theme et les
 * commentaires y puisent tous, alors que les filtres propres a Yoast changent
 * de nom d'une version a l'autre.
 */
function upnovo_blog_brand_avatar( $args, $id_or_email ) {
	$id = 0;

	if ( is_numeric( $id_or_email ) ) {
		$id = (int) $id_or_email;
	} elseif ( $id_or_email instanceof WP_User ) {
		$id = (int) $id_or_email->ID;
	} elseif ( $id_or_email instanceof WP_Post ) {
		$id = (int) $id_or_email->post_author;
	} elseif ( $id_or_email instanceof WP_Comment ) {
		$id = (int) $id_or_email->user_id;
	} elseif ( is_string( $id_or_email ) && is_email( $id_or_email ) ) {
		$u  = get_user_by( 'email', $id_or_email );
		$id = $u ? (int) $u->ID : 0;
	}

	if ( UPNOVO_BLOG_AUTHOR_ID !== $id ) {
		return $args;
	}

	$logo = wp_get_attachment_url( UPNOVO_BLOG_LOGO_ID );
	if ( ! $logo ) {
		return $args;
	}

	$args['url']          = $logo;
	$args['found_avatar'] = true;

	return $args;
}
add_filter( 'pre_get_avatar_data', 'upnovo_blog_brand_avatar', 10, 2 );
