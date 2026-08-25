---
slug: ajouter-ram-ssd-soi-meme
title: Ajouter de la RAM ou un SSD soi-même : ce qui est faisable, ce qui ne l'est pas
date: 2025-07-17 09:20:00
category: Configuration et performances
tags: ordinateur-portable, thinkpad, reparation, entretien, configuration, budget
excerpt: Sur beaucoup de portables professionnels, ces deux opérations prennent vingt minutes. Sur d'autres, elles sont impossibles. Voici comment le savoir avant.
focus: ajouter de la RAM
seo_title: Ajouter de la RAM ou un SSD soi-même : ce qui est faisable
metadesc: Comment savoir si votre ordinateur portable accepte plus de mémoire ou un SSD, les précautions à prendre et les cas où l'opération est impossible.
image: 163
alt: Ordinateur portable ThinkPad ouvert pour une intervention
caption: Sur un ThinkPad, la trappe d'accès change tout.
---
**Passer de 8 à 16 Go de mémoire ou remplacer un disque dur par un SSD transforme une machine plus sûrement que n'importe quel réglage logiciel. Sur les portables professionnels, c'est souvent une affaire de vingt minutes.**

Attention toutefois : ce n'est pas vrai partout. Certaines machines ont leur mémoire soudée à la carte mère, définitivement. La première étape est donc de savoir à quoi vous avez affaire.

## Étape 1 : savoir ce que la machine accepte

Ne démontez rien avant d'avoir vérifié trois choses.

**Le modèle exact.** Pas « ThinkPad T480 » mais le numéro de type complet, inscrit sur l'étiquette du dessous. Deux machines portant le même nom commercial peuvent avoir des cartes mères différentes.

**Ce que dit le constructeur.** La [base PSREF de Lenovo](https://psref.lenovo.com/) donne, pour chaque modèle : le nombre d'emplacements mémoire, la mémoire maximale acceptée, le type de mémoire, et le format des supports de stockage. C'est la source qui fait autorité.

**Ce qui est déjà installé.** Sur Windows, le gestionnaire des tâches indique la mémoire installée, le nombre d'emplacements utilisés et la vitesse. C'est ce qui vous dira si vous ajoutez une barrette ou si vous remplacez celle qui est là.

## Les cas de figure

| Situation | Faisable ? |
| --- | --- |
| Deux emplacements, un occupé | Oui, le plus simple : on ajoute |
| Deux emplacements, deux occupés | Oui, mais il faut remplacer |
| Un emplacement + mémoire soudée | Partiellement : on complète le soudé |
| Mémoire entièrement soudée | Non, définitif |
| Emplacement SSD libre | Oui, on ajoute |
| Disque dur seul à remplacer | Oui, avec transfert du système |

**Les ThinkPad des séries T et L** des générations récentes sont généralement bien pourvus : un ou deux emplacements accessibles derrière une trappe ou un capot inférieur. C'est l'un de leurs arguments les plus solides. Voir [quel ThinkPad choisir](https://upnovotech.com/blog/quel-thinkpad-choisir-t460s-t480s-t580/).

**Les ultraportables très fins**, toutes marques confondues, ont souvent la mémoire soudée. Sur ces machines, la configuration d'achat est définitive — ce qui est un argument pour acheter directement en 16 Go.

## Choisir la bonne pièce

**Pour la mémoire**, quatre paramètres doivent correspondre :

- le **format** (SODIMM pour les portables) ;
- le **type** (DDR3, DDR4, DDR5 — ils ne sont pas interchangeables) ;
- la **fréquence** : une barrette plus rapide fonctionnera à la vitesse de la plus lente ;
- la **capacité maximale** acceptée par la carte mère.

Si vous ajoutez à une barrette existante, prenez le même type et de préférence la même capacité : les deux barrettes travaillent alors en parallèle, ce qui apporte un gain réel, surtout sur la partie graphique intégrée.

**Pour le stockage**, identifiez le format accepté :

- **SATA 2,5 pouces** : l'ancien format, celui des disques durs. Un SSD SATA se glisse à la place.
- **M.2 SATA** ou **M.2 NVMe** : de petites barrettes. Attention, l'emplacement se ressemble mais les protocoles diffèrent : une machine qui n'accepte que le SATA ne démarrera pas sur un NVMe.

En cas de doute, PSREF tranche.

## Les précautions qui évitent les dégâts

- **Éteignez complètement**, débranchez le chargeur, et retirez la batterie si elle est amovible. Sur les modèles à batterie interne, désactivez-la dans le BIOS avant d'ouvrir — les ThinkPad récents proposent ce réglage.
- **Déchargez l'électricité statique** en touchant une surface métallique reliée à la terre avant de manipuler les composants. C'est un risque réel, surtout en saison sèche.
- **N'utilisez pas de tournevis aimanté approximatif** ni de couteau. Un jeu de tournevis de précision coûte peu et évite d'abîmer les vis.
- **Ne forcez jamais.** Une barrette mémoire s'insère en biais à environ 30 degrés, puis s'abaisse jusqu'au clic des clips latéraux. Si ça résiste, l'orientation est mauvaise.
- **Rangez les vis par groupes.** Elles n'ont pas toutes la même longueur, et une vis trop longue au mauvais endroit perce une piste.
- **Profitez de l'ouverture pour dépoussiérer** le radiateur et le ventilateur. C'est le moment idéal, et cela change la température de fonctionnement. Voir [nettoyer un ordinateur dans la poussière](https://upnovotech.com/blog/nettoyer-ordinateur-poussiere-harmattan/).

## Le cas du remplacement de disque

Ajouter un SSD dans un emplacement libre est simple. **Remplacer** le disque de démarrage l'est moins, car il faut y remettre le système.

Deux méthodes :

**Le clonage.** Un boîtier USB accueille le nouveau SSD, un logiciel copie l'intégralité de l'ancien disque, puis on permute. Tout est conservé, y compris les logiciels installés. C'est la méthode la plus confortable.

**L'installation propre.** On installe Windows à neuf sur le SSD et on récupère ses fichiers depuis l'ancien disque. C'est plus long, mais on repart sans les lenteurs accumulées. Voir [réinstaller Windows proprement](https://upnovotech.com/blog/reinstaller-windows-proprement/).

Dans les deux cas : **sauvegardez avant**. Voir [sauvegarder ses données](https://upnovotech.com/blog/sauvegarder-donnees-connexion-chere/).

## Ce que ça change réellement

- **Disque dur remplacé par un SSD** : le changement le plus spectaculaire qui existe. Démarrage divisé par quatre ou cinq, ouverture des logiciels quasi immédiate. Une machine de sept ans redevient agréable.
- **8 Go portés à 16 Go** : gain net si vous travaillez avec beaucoup d'onglets, des conteneurs ou des machines virtuelles. Gain faible si vous faites de la bureautique simple — dans ce cas, l'argent est mieux placé ailleurs.
- **16 Go portés à 32 Go** : sans effet perceptible pour la plupart des usages.

## Quand ne pas le faire soi-même

- Si la machine est encore **sous garantie** et que l'ouverture l'annule — vérifiez les conditions avant.
- Si l'accès demande de **démonter le clavier ou la carte mère**, ce qui est le cas sur certains ultraportables.
- Si vous n'êtes pas à l'aise. Une intervention ratée coûte plus cher que la prestation d'un professionnel.

## Peut-on ajouter de la mémoire à un ordinateur portable

Cela dépend du modèle. Beaucoup de portables professionnels, notamment les ThinkPad des séries T et L, disposent d'emplacements accessibles derrière une trappe, et l'opération prend une vingtaine de minutes. Les ultraportables très fins ont souvent la mémoire soudée à la carte mère, ce qui rend l'ajout impossible. Vérifiez le nombre d'emplacements et la mémoire maximale sur la fiche constructeur avant tout achat de pièce.

?? Comment savoir si mon ordinateur accepte plus de mémoire ?
Relevez le numéro de type exact sous la machine, puis consultez la fiche constructeur, qui indique le nombre d'emplacements et la mémoire maximale. Le gestionnaire des tâches de Windows indique de son côté combien d'emplacements sont déjà occupés.

?? Faut-il des barrettes de mémoire identiques ?
Ce n'est pas obligatoire, mais c'est préférable. Deux barrettes de même type et de même capacité fonctionnent en parallèle, ce qui apporte un gain réel, en particulier sur la partie graphique intégrée au processeur.

?? Remplacer un disque dur par un SSD fait-il vraiment une différence ?
C'est le changement le plus spectaculaire possible sur une machine ancienne : le démarrage est divisé par quatre ou cinq et l'ouverture des logiciels devient quasi immédiate. Il devance largement un ajout de mémoire en termes de confort ressenti.

?? L'ouverture de l'ordinateur annule-t-elle la garantie ?
Cela dépend du constructeur et du type d'intervention. Beaucoup de fabricants professionnels considèrent l'ajout de mémoire et de stockage comme une opération utilisateur normale, mais vérifiez les conditions exactes avant d'ouvrir un appareil encore couvert.

### Pour aller plus loin

- [La base PSREF de Lenovo](https://psref.lenovo.com/) donne les emplacements, capacités maximales et manuels de démontage par modèle.
- [Les guides de démontage d'iFixit](https://fr.ifixit.com/Device/Laptop) illustrent pas à pas l'accès aux composants de nombreux portables.

> Nos ordinateurs sont livrés avec la mémoire et le stockage indiqués sur la fiche, et le radiateur déjà nettoyé : voir [notre procédure](https://upnovotech.com/blog/comment-nous-preparons-un-appareil-reconditionne/).
