<?php
/**
 * Ecran de connexion client - WhatsApp uniquement.
 *
 * Remplace le gabarit WooCommerce myaccount/form-login.php. Il n'y a plus ni
 * identifiant, ni mot de passe, ni inscription par e-mail : le compte se cree
 * tout seul a la premiere verification du numero WhatsApp (voir
 * upnovo_openwa_find_or_create_user).
 *
 * L'administration reste accessible par wp-login.php : ce gabarit ne concerne
 * que la page Mon compte cote boutique.
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_before_customer_login_form' );

?>
<div class="upn-account-login">

	<ul class="upn-account-why">
		<li>Pas de mot de passe &agrave; retenir : un code re&ccedil;u sur WhatsApp suffit.</li>
		<li>Vos commandes et votre adresse de livraison sont retrouv&eacute;es automatiquement.</li>
		<li>C'est le m&ecirc;me num&eacute;ro qui sert &agrave; suivre la livraison.</li>
	</ul>

	<p class="upn-account-help">
		Un souci pour recevoir le code&nbsp;?
		<a href="<?php echo esc_url( function_exists( 'upnovo_wm_wa_url' ) ? upnovo_wm_wa_url( "Bonjour UpNovo Tech, je n'arrive pas a recevoir mon code de connexion." ) : 'https://wa.me/22662377559' ); ?>" target="_blank" rel="noopener nofollow">&Eacute;crivez-nous sur WhatsApp</a>.
	</p>

</div>
<?php

do_action( 'woocommerce_after_customer_login_form' );
