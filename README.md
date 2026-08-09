# Up Novo Tech — boutique Divi 5 + WooCommerce

Source de la refonte de la boutique Up Novo Tech, déployée sur le site WordPress temporaire :

- https://indigo-leopard-817330.hostingersite.com/
- français par défaut avec une page d'accès en anglais ;
- Divi 5 pour les pages, le menu, l'en-tête, le pied de page et le modèle produit ;
- WooCommerce en XOF avec livraison à Ouagadougou et paiement à la livraison ;
- parcours sans bouton « Ajouter au panier » : « Voir les détails » ou « Acheter maintenant » ;
- ThinkPad variables avec RAM 8/16 Go et SSD 256/512 Go, prix calculé avant commande ;
- parcours de commande orienté mobile avec téléphone/WhatsApp, quartier, repère et instructions de livraison ;
- résumé WhatsApp prérempli après la création d'une commande.

## Structure

- `wordpress/upnovo-commerce.php` : configuration versionnée du site et composants WooCommerce/Divi.
- `assets/upnovo-logo-header-v2.png` : variante recadrée du logo utilisée dans l'en-tête et le pied de page.
- `assets/upnovo-hero-premium-v2.png` : visuel hero ThinkPad premium généré à partir de la photo d'inventaire fournie.
- `exports/site-inventory.json` : inventaire de la livraison WordPress.

## Expérience commerciale

- Les cartes produits proposent uniquement « Voir les détails » et « Acheter maintenant ».
- Le bouton d'achat de la fiche produit exige une configuration puis ouvre directement la commande.
- Les suppléments configurés sont +25 000 F CFA pour 16 Go de RAM, +30 000 F CFA pour le SSD 512 Go et +55 000 F CFA pour 16 Go + 512 Go.
- Les pages iPhone, Smart Glasses et Gadgets sont déjà publiées dans Divi comme pages premium de pré-lancement.
- Des brouillons WooCommerce iPhone 13 à 17 et lunettes connectées sont prêts dans l'administration, sans prix ni stock fictifs.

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
7. Ne publier un brouillon iPhone ou gadget qu'après ajout des photos réelles, prix, stock, variantes et conditions de garantie.

## Limite WhatsApp

WooCommerce enregistre les coordonnées et la commande même si le client n'ouvre pas WhatsApp. Le bouton de confirmation ouvre ensuite un message prérempli. L'envoi entièrement automatique vers WhatsApp nécessite des identifiants WhatsApp Business/Cloud API, qui ne sont pas inclus dans ce dépôt.
