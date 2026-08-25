---
slug: dimensionner-un-onduleur
title: Dimensionner un onduleur correctement : le calcul en trois étapes
date: 2026-06-04 09:10:00
category: Électricité et connexion
tags: onduleur, electricite, protection, equipement, entreprise, cout
excerpt: Un onduleur trop petit s'arrête au mauvais moment, un onduleur trop gros coûte pour rien. Voici le calcul exact.
focus: dimensionner un onduleur
seo_title: Dimensionner un onduleur correctement : le calcul
metadesc: Comment calculer la puissance et l'autonomie d'un onduleur : VA contre watts, charge réelle, durée de tenue et erreurs de branchement à éviter.
image: 427
alt: Poste de travail informatique protégé
caption: Un onduleur se dimensionne sur la charge réelle, pas sur les étiquettes.
---
**Un onduleur mal dimensionné coupe au moment où vous en avez besoin, ou coûte le double pour rien. Le calcul tient en trois étapes.**

Voir d'abord [pourquoi un onduleur est nécessaire](https://upnovotech.com/blog/coupures-courant-onduleur-materiel/). Cet article traite du dimensionnement.

## Étape 1 : comprendre VA et watts

Les onduleurs sont vendus en **VA** (volt-ampères), pas en watts. Ce ne sont pas les mêmes unités, et la confusion coûte cher.

Les watts mesurent la puissance réellement consommée. Les VA mesurent la puissance apparente, toujours supérieure.

**La règle de conversion** : multipliez les VA par **0,6** pour obtenir une estimation prudente en watts. Certains fabricants annoncent un facteur de 0,8 ou 0,9 ; prenez 0,6 pour avoir de la marge, sauf si la fiche indique explicitement la puissance en watts.

| Onduleur annoncé | Puissance réelle utilisable |
| --- | --- |
| 650 VA | environ 390 W |
| 850 VA | environ 510 W |
| 1 000 VA | environ 600 W |
| 1 500 VA | environ 900 W |
| 2 000 VA | environ 1 200 W |

## Étape 2 : additionner la charge réelle

Listez ce que vous voulez maintenir pendant une coupure, avec la consommation réelle et non l'étiquette de l'alimentation.

| Appareil | Consommation réelle |
| --- | --- |
| Ordinateur portable en charge | 45 à 90 W |
| Ordinateur de bureau + écran | 150 à 300 W |
| Écran externe seul | 20 à 40 W |
| Box internet et routeur | 10 à 20 W |
| Téléphone en charge | 10 à 25 W |
| Imprimante jet d'encre en veille | 5 à 10 W |
| Ventilateur sur pied | 45 à 75 W |

**Deux avertissements importants.**

**L'imprimante laser ne se branche jamais sur un onduleur.** Son four appelle plusieurs centaines de watts en pointe et fait disjoncter l'onduleur. Branchez-la directement, sur une prise parasurtension. Voir [imprimante laser ou jet d'encre](https://upnovotech.com/blog/imprimante-laser-ou-jet-encre-bureau/).

**L'étiquette d'une alimentation n'est pas sa consommation.** Une alimentation marquée « 500 W » est un maximum théorique ; la machine consomme souvent la moitié. Si vous voulez le chiffre exact, un wattmètre de prise coûte peu et lève tout doute.

## Étape 3 : choisir l'autonomie

C'est le point qui décide de la taille de la batterie, donc du prix.

**Deux stratégies très différentes.**

**Stratégie 1 : tenir le temps de sauvegarder et d'éteindre.** Cinq à dix minutes suffisent. Vous protégez le travail en cours et le matériel, sans plus. C'est le choix le plus économique et il couvre l'essentiel du besoin.

**Stratégie 2 : continuer à travailler pendant la coupure.** Il faut alors trente minutes à plusieurs heures, ce qui suppose un onduleur nettement plus gros ou des batteries externes.

**La règle d'or** : l'autonomie chute très vite quand la charge augmente. Un onduleur qui tient trente minutes à 30 % de charge ne tiendra que cinq minutes à 80 %.

**Visez une charge de 50 à 70 % de la capacité de l'onduleur.** C'est le point d'équilibre : au-delà, l'autonomie s'effondre et la batterie souffre ; en dessous, vous avez payé pour rien.

## L'exemple type

Un poste de travail avec un portable, un écran externe, la box et le routeur :

- portable : 65 W ;
- écran : 30 W ;
- box et routeur : 20 W ;
- **total : 115 W**.

À 60 % de charge cible, il faut un onduleur d'environ 190 W utilisables, soit environ **320 VA**. Un modèle de 650 VA offre une marge confortable et une autonomie correcte.

**Le conseil pratique** : sur un portable, la batterie fait déjà le travail. L'onduleur sert surtout à maintenir **l'écran, la box et le routeur** — c'est-à-dire la connexion. Un petit modèle suffit alors, et c'est le meilleur rapport utilité/prix pour travailler pendant les coupures. Voir [travailler malgré les coupures](https://upnovotech.com/blog/travailler-avec-les-coupures/).

## Les erreurs de branchement

- **Brancher une imprimante laser** sur l'onduleur.
- **Brancher un climatiseur ou un réfrigérateur** sur un onduleur informatique : le démarrage du compresseur le fait disjoncter.
- **Mettre une multiprise sur la sortie batterie** et y brancher progressivement tout le bureau. La charge dépasse la capacité sans qu'on s'en rende compte.
- **Utiliser les prises « parasurtension seule »** pour du matériel qui doit rester alimenté : elles protègent mais ne fournissent rien pendant une coupure. Lisez les étiquettes de l'onduleur : les deux groupes de prises ne font pas la même chose.
- **Oublier de brancher la box internet.** Un ordinateur alimenté sans connexion ne sert souvent à rien.

## L'entretien, et la vérité sur les batteries

La batterie d'un onduleur est un consommable. Elle dure généralement **deux à quatre ans**, moins sous un climat chaud, car la chaleur est son principal ennemi.

- **Placez l'onduleur dans un endroit ventilé**, jamais dans un placard fermé ni contre un mur exposé au soleil.
- **Testez-le tous les trois mois** : débranchez-le du secteur et vérifiez que la charge tient réellement le temps annoncé.
- **Remplacez la batterie** quand l'autonomie tombe nettement. Un onduleur dont la batterie est morte donne une fausse sécurité — c'est pire que pas d'onduleur du tout, parce que vous ne prenez plus de précautions.
- **Vérifiez que la batterie est remplaçable** au moment de l'achat, et que le format est trouvable localement. C'est le même raisonnement que pour [les kits solaires](https://upnovotech.com/blog/lampes-kits-solaires-maison/).

## Quelle puissance d'onduleur choisir

Additionnez la consommation réelle en watts de ce que vous voulez maintenir, puis divisez par 0,6 pour obtenir les VA nécessaires, et visez une charge finale de 50 à 70 % de la capacité de l'onduleur. Pour un poste de travail sur ordinateur portable, un modèle de 650 VA suffit largement : la batterie du portable assure déjà la continuité, et l'onduleur maintient surtout l'écran, la box et le routeur.

?? Quelle différence entre VA et watts sur un onduleur ?
Les VA mesurent la puissance apparente et les watts la puissance réellement consommée. Multipliez les VA par 0,6 pour obtenir une estimation prudente en watts : un onduleur de 1 000 VA fournit environ 600 W utilisables.

?? Peut-on brancher une imprimante sur un onduleur ?
Une imprimante jet d'encre, oui. Une imprimante laser, non : son four appelle plusieurs centaines de watts en pointe et fait disjoncter l'onduleur. Branchez-la directement sur une prise parasurtension.

?? Combien de temps tient un onduleur pendant une coupure ?
Cela dépend entièrement de la charge. Un onduleur qui tient trente minutes à 30 % de sa capacité ne tiendra que cinq minutes à 80 %. Visez une charge de 50 à 70 % pour un compromis raisonnable entre autonomie et coût.

?? Combien de temps dure la batterie d'un onduleur ?
Deux à quatre ans, moins sous un climat chaud car la chaleur accélère son vieillissement. Testez l'autonomie tous les trois mois et remplacez la batterie dès qu'elle chute nettement : un onduleur à batterie morte donne une fausse sécurité.

### Pour aller plus loin

- [La documentation technique d'APC sur le dimensionnement](https://www.apc.com/fr/fr/) propose des calculateurs de charge et d'autonomie.
- [La norme IEC 62040 sur les alimentations sans interruption](https://www.iec.ch/) définit les catégories d'onduleurs et leurs performances.

> Pour un poste de travail complet, voir [équiper un petit bureau à Ouagadougou](https://upnovotech.com/blog/equiper-petit-bureau-ouagadougou/).
