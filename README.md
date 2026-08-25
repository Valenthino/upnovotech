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


## Blog : chaîne de publication

Les articles du blog sont versionnés en Markdown dans `content/blog/` et publiés
sur WordPress par une chaîne en deux temps.

### 1. Construire le lot

```
python3 tools/build_posts.py
```

Le script convertit chaque source en blocs Gutenberg et écrit
`exports/blog-bundle.json`. Il refuse de produire un lot si un slug ou une date
est en double, ou si un lien interne pointe vers un article inexistant. La liste
des articles déjà en ligne est tenue dans `content/published-slugs.txt`.

Le corps d'un article accepte : titres `##` et `###`, listes `-`, tableaux `|`,
encadré `>` et questions `??` suivies de leur réponse. Les questions alimentent
le bloc FAQ de Yoast, qui génère le schéma `FAQPage` lu par Google et par les
assistants IA.

### 2. Publier

Le bundle est récupéré par WordPress directement depuis GitHub, ce qui évite
tout téléversement. Depuis un contexte d'exécution PHP sur le site :

```php
$base = 'https://raw.githubusercontent.com/Valenthino/upnovotech/<branche>/';
$src  = wp_remote_retrieve_body( wp_remote_get( $base . 'tools/publish-posts.php' ) );
file_put_contents( WP_CONTENT_DIR . '/novamira-sandbox/upnovo-publish-posts.php', $src );
require_once WP_CONTENT_DIR . '/novamira-sandbox/upnovo-publish-posts.php';
upnovo_publish_blog_bundle_from_url( $base . 'exports/blog-bundle.json' );
```

L'opération est idempotente : elle se repère au slug, met à jour les articles
existants et n'en duplique aucun. Chaque article importé porte la méta
`_upnovo_blog_import`. Ne pas confondre avec `_upnovo_blog_source`, déjà
utilisée sur le site pour stocker le Markdown complet des articles antérieurs.

## Référencement et lecture par les IA

Les réglages suivants sont actifs sur le site :

- `robots.txt` autorise explicitement GPTBot, ClaudeBot, PerplexityBot,
  Google-Extended, OAI-SearchBot et une vingtaine d'autres agents ;
- `/llms.txt` publie l'index du site, `/llms-full.txt` le texte intégral ;
- tout contenu est disponible en Markdown en ajoutant `.md` à son URL, ou via
  un en-tête `Accept: text/markdown` ; les robots IA reconnus le reçoivent
  automatiquement ;
- chaque page annonce ces deux ressources dans son `<head>`
  (`rel="alternate" type="text/markdown"` et `rel="llms-txt"`) ;
- chaque article publie un schéma `Article`, `BreadcrumbList` et `FAQPage`.
