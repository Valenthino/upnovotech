# Up Novo Tech — boutique WooCommerce (thème WoodMart)

Source versionnée de la boutique Up Novo Tech, déployée sur https://upnovotech.com :

- français par défaut, prix en F CFA, livraison à Ouagadougou ;
- WoodMart (thème enfant `woodmart-child`) pour le système visuel, WooCommerce comme source de vérité ;
- connexion et création de compte **uniquement par code WhatsApp** ;
- paiement à la livraison, après vérification de l'appareil ;
- avis produits collectés auprès des clients livrés, jamais rédigés en interne.

## Structure

Les fichiers de `wordpress/sandbox/` sont le miroir versionné de
`wp-content/novamira-sandbox/` sur le serveur.

| Fichier | Rôle |
| --- | --- |
| `upnovo-woodmart.php` | Couche métier : statut de disponibilité, actions WhatsApp, badges, redirections héritées. |
| `upnovo-woodmart-commerce.php` | Commande Burkina Faso : champs, quartier/repère, géolocalisation, portillon d'avis. |
| `upnovo-mobile.php` | Couche mobile : outils boutique (puces, tri, filtre disponibilité), ajout rapide, bannière, onglet actif. |
| `upnovo-account.php` | Compte client WhatsApp uniquement : suppression des parcours e-mail / mot de passe. |
| `upnovo-reviews.php` | Invitation d'avis par WhatsApp après livraison, jeton signé, dépôt d'avis sans compte. |
| `upnovo-reviews-admin.php` | Saisie des avis recueillis hors du site (Produits → Avis UpNovo). |
| `templates/myaccount/` | Gabarits WooCommerce surchargés (connexion, détails du compte). |
| `assets/` | Feuilles de style et script de la couche mobile, du compte, des avis et du blog. |

`upnovo-openwa.php` (vérification WhatsApp / OTP) et `upnovo-woodmart-notify.php`
restent sur le serveur et ne sont pas modifiés ici.

## Connexion et compte

Il n'existe qu'une seule porte d'entrée : le numéro WhatsApp.

- inscription par e-mail désactivée (`woocommerce_enable_myaccount_registration` filtré) ;
- gabarit de connexion remplacé : ni identifiant, ni mot de passe, ni mot de passe oublié ;
- `?action=register` et `/mon-compte/lost-password/` redirigent vers la page compte ;
- le panneau latéral de connexion WoodMart est désactivé dans les réglages de l'en-tête
  (`whb_header_771248` → élément compte → `login_dropdown = false`) ;
- la page « Détails du compte » ne propose plus de mot de passe ; l'e-mail y est facultatif.

`wp-login.php` reste accessible : c'est la porte de l'administration.

## Avis produits

Aucun avis n'est rédigé en interne. Le catalogue n'en comptait aucun au moment
de la refonte — ni en base, ni dans les sauvegardes du 12 et du 23 août, où
chaque produit portait déjà `_wc_review_count = 0`.

Le circuit est le suivant :

1. trois jours après le passage d'une commande en « Terminée », le client reçoit
   sur WhatsApp un lien par produit acheté ;
2. le lien porte un jeton HMAC valable trente jours. Il n'ouvre pas de session :
   il autorise uniquement le dépôt d'un avis sur ce produit, pour cette commande ;
3. l'avis est enregistré au nom de la commande (prénom + initiale), marqué
   « achat vérifié », sans e-mail ni mot de passe.

L'écran **Produits → Avis UpNovo** permet de saisir les retours reçus autrement
(message WhatsApp, appel, remarque à la livraison), au nom du client qui les a
réellement formulés.

## Blog

63 articles publiés, en français, répartis de septembre 2024 à août 2026, dans
neuf catégories. Chaque article porte une phrase clé et une méta-description
Yoast, une image mise en avant, et des liens internes vers les fiches produits,
les catégories et les autres articles (278 liens internes au total).

## Déploiement

Les fichiers sont chargés comme extensions de bac à sable Nova Mira depuis
`wp-content/novamira-sandbox/`. Un fichier renommé en `.disabled` n'est plus
chargé.

Après déploiement, vérifier :

1. WoodMart et WooCommerce actifs, thème enfant `woodmart-child`.
2. Pages WooCommerce reliées à `Boutique`, `Panier`, `Commander`, `Mon compte`.
3. Moyen de paiement « Paiement à la livraison » actif.
4. Zone `Ouagadougou` avec le mode « Livraison à Ouagadougou ».
5. Passerelle WhatsApp configurée (Réglages → UpNovo WhatsApp), numéro `+226 62 37 75 59`.
6. Aucun champ mot de passe sur le site public.

## Limite WhatsApp

WooCommerce enregistre la commande même si le client n'ouvre pas WhatsApp. Les
messages sortants (confirmation, changement de statut, invitation d'avis)
passent par la passerelle configurée dans `upnovo-openwa.php`.
