<?php
/**
 * Publication des articles du blog Up Novo Tech depuis exports/blog-bundle.json.
 *
 * Le bundle JSON est produit par tools/build_posts.py puis versionne dans le
 * depot. WordPress le recupere directement sur GitHub, ce qui evite d'avoir a
 * televerser quoi que ce soit : le depot reste la seule source de verite.
 *
 * Le script cree ou met a jour chaque article en se basant sur le slug, applique
 * la date de publication, la categorie, les etiquettes, l'image mise en avant et
 * les metadonnees Yoast.
 *
 * Idempotent : relancer le script met a jour les articles existants sans doublon.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Auteur de tous les articles du blog : le compte administrateur Up Novo Tech.
 */
if ( ! defined( 'UPNOVO_BLOG_AUTHOR_ID' ) ) {
	define( 'UPNOVO_BLOG_AUTHOR_ID', 5 );
}

/**
 * Importe un lot d'articles decrit par le bundle JSON.
 *
 * @param string $bundle_path Chemin absolu du fichier blog-bundle.json.
 * @param bool   $dry_run     Si vrai, rien n'est ecrit en base.
 * @return array Rapport d'execution.
 */
function upnovo_publish_blog_bundle( $bundle_path, $dry_run = false ) {
	if ( ! file_exists( $bundle_path ) ) {
		return array( 'error' => 'Bundle introuvable : ' . $bundle_path );
	}

	$bundle = json_decode( file_get_contents( $bundle_path ), true );
	if ( ! is_array( $bundle ) || empty( $bundle['posts'] ) ) {
		return array( 'error' => 'Bundle illisible ou vide.' );
	}

	$report = array(
		'created' => array(),
		'updated' => array(),
		'skipped' => array(),
		'errors'  => array(),
	);

	foreach ( $bundle['posts'] as $item ) {
		$slug = sanitize_title( $item['slug'] );

		$existing = get_posts(
			array(
				'name'        => $slug,
				'post_type'   => 'post',
				'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'numberposts' => 1,
			)
		);
		$post_id = $existing ? $existing[0]->ID : 0;

		if ( $dry_run ) {
			$report[ $post_id ? 'updated' : 'created' ][] = $slug;
			continue;
		}

		$postarr = array(
			'post_title'    => $item['title'],
			'post_name'     => $slug,
			'post_content'  => $item['content'],
			'post_excerpt'  => $item['excerpt'],
			'post_status'   => 'publish',
			'post_type'     => 'post',
			'post_author'   => UPNOVO_BLOG_AUTHOR_ID,
			'post_date'     => $item['date'],
			'post_date_gmt' => get_gmt_from_date( $item['date'] ),
			'edit_date'     => true,
		);

		if ( $post_id ) {
			$postarr['ID'] = $post_id;
			$result        = wp_update_post( $postarr, true );
		} else {
			$result = wp_insert_post( $postarr, true );
		}

		if ( is_wp_error( $result ) ) {
			$report['errors'][] = $slug . ' : ' . $result->get_error_message();
			continue;
		}

		$post_id = (int) $result;

		// Categorie : la creer si le blog ne la possede pas encore.
		$category = get_term_by( 'name', $item['category'], 'category' );
		if ( ! $category ) {
			$created  = wp_insert_term( $item['category'], 'category' );
			$category = is_wp_error( $created ) ? null : get_term( $created['term_id'], 'category' );
		}
		if ( $category ) {
			wp_set_post_categories( $post_id, array( (int) $category->term_id ), false );
		}

		if ( ! empty( $item['tags'] ) ) {
			wp_set_post_tags( $post_id, $item['tags'], false );
		}

		if ( ! empty( $item['image'] ) && get_post( (int) $item['image'] ) ) {
			set_post_thumbnail( $post_id, (int) $item['image'] );
		}

		// Metadonnees Yoast : mot-cle principal, titre SEO et meta description.
		update_post_meta( $post_id, '_yoast_wpseo_focuskw', $item['focus'] );
		update_post_meta( $post_id, '_yoast_wpseo_title', $item['seo_title'] );
		update_post_meta( $post_id, '_yoast_wpseo_metadesc', $item['metadesc'] );
		update_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', '0' );
		update_post_meta( $post_id, '_yoast_wpseo_meta-robots-nofollow', '0' );

		// Trace de provenance : utile pour rejouer ou nettoyer un import.
		// Cle distincte de _upnovo_blog_source, deja utilisee sur ce site pour
		// stocker le Markdown complet des articles anterieurs.
		update_post_meta( $post_id, '_upnovo_blog_import', $slug . '.md' );

		$report[ $existing ? 'updated' : 'created' ][] = $slug . ' #' . $post_id;
	}

	if ( ! $dry_run ) {
		// Yoast doit reconstruire ses indexables pour que le schema suive.
		if ( function_exists( 'YoastSEO' ) ) {
			delete_transient( 'wpseo_sitemap_cache_validator_post' );
		}
		wp_cache_flush();
	}

	return $report;
}

/**
 * Recupere le bundle publie sur GitHub puis lance l'import.
 *
 * @param string $url     URL brute du fichier blog-bundle.json.
 * @param bool   $dry_run Si vrai, rien n'est ecrit en base.
 * @return array Rapport d'execution.
 */
function upnovo_publish_blog_bundle_from_url( $url, $dry_run = false ) {
	$response = wp_remote_get( $url, array( 'timeout' => 60 ) );

	if ( is_wp_error( $response ) ) {
		return array( 'error' => $response->get_error_message() );
	}

	if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
		return array( 'error' => 'HTTP ' . wp_remote_retrieve_response_code( $response ) . ' sur ' . $url );
	}

	$cache_dir = WP_CONTENT_DIR . '/uploads/upnovo-blog';
	if ( ! is_dir( $cache_dir ) ) {
		wp_mkdir_p( $cache_dir );
	}

	$cache_file = $cache_dir . '/blog-bundle.json';
	file_put_contents( $cache_file, wp_remote_retrieve_body( $response ) );

	return upnovo_publish_blog_bundle( $cache_file, $dry_run );
}
