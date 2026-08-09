# Up Novo Tech — boutique Divi 5 + WooCommerce

Source de la refonte de la boutique Up Novo Tech, déployée sur le site WordPress temporaire :

- https://indigo-leopard-817330.hostingersite.com/
- français par défaut avec une page d'accès en anglais ;
- Divi 5 pour les pages, le menu, l'en-tête, le pied de page et le modèle produit ;
- WooCommerce en XOF avec livraison à Ouagadougou et paiement à la livraison ;
- parcours de commande orienté mobile avec téléphone/WhatsApp, quartier, repère et instructions de livraison ;
- résumé WhatsApp prérempli après la création d'une commande.

## Structure

- `wordpress/upnovo-commerce.php` : configuration versionnée du site et composants WooCommerce/Divi.
- `assets/upnovo-logo-header-v2.png` : variante recadrée du logo utilisée dans l'en-tête et le pied de page.
- `exports/site-inventory.json` : inventaire de la livraison WordPress.

## Déploiement WordPress

Le fichier PHP est chargé comme extension de bac à sable Nova Mira à l'emplacement :

`wp-content/novamira-sandbox/upnovo-commerce.php`

La constante `UPNOVO_SITE_VERSION` rend les migrations répétables. Lorsqu'elle change, la migration remet à jour les pages gérées par Up Novo, les menus et les modèles Divi Theme Builder, puis conserve les contenus visuellement éditables dans Divi.

Après déploiement, vérifier dans WordPress :

1. Divi 5 actif et WooCommerce actif.
2. Page d'accueil statique réglée sur `Accueil`.
3. Pages WooCommerce reliées à `Boutique`, `Panier`, `Commander` et `Mon compte`.
4. Moyen de paiement `Paiement à la livraison` actif.
5. Zone `Ouagadougou` avec le mode `Livraison à Ouagadougou`.
6. Numéro WhatsApp `+226 62 37 75 59`.

## Limite WhatsApp

WooCommerce enregistre les coordonnées et la commande même si le client n'ouvre pas WhatsApp. Le bouton de confirmation ouvre ensuite un message prérempli. L'envoi entièrement automatique vers WhatsApp nécessite des identifiants WhatsApp Business/Cloud API, qui ne sont pas inclus dans ce dépôt.

