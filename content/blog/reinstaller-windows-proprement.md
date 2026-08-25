---
slug: reinstaller-windows-proprement
title: Réinstaller Windows proprement : la méthode qui ne perd rien
date: 2025-10-28 09:30:00
category: Configuration et performances
tags: windows-11, entretien, sauvegarde, ordinateur-portable, logiciel, reparation
excerpt: Une machine qui rame retrouve sa vitesse d'origine après une réinstallation. Voici l'ordre des opérations, et ce qu'il faut sauver avant.
focus: réinstaller Windows
seo_title: Réinstaller Windows proprement : la méthode qui ne perd rien
metadesc: Comment réinstaller Windows sans rien perdre : la liste de sauvegarde, la clé d'activation, les pilotes à prévoir et l'ordre des opérations après l'installation.
image: 427
alt: Ordinateur portable pendant une installation système
caption: Ce qui prend du temps, c'est ce qu'on n'a pas préparé avant.
---
**Une machine qui met trois minutes à démarrer retrouve son état d'origine après une réinstallation. L'opération n'est pas difficile ; ce qui pose problème, c'est ce qu'on découvre avoir oublié une fois qu'il est trop tard.**

## Étape 1 : décider si c'est vraiment nécessaire

Avant de réinstaller, deux vérifications valent la peine.

**La machine a-t-elle un disque dur plutôt qu'un SSD ?** Si oui, la réinstallation ne réglera presque rien : la lenteur vient du disque. Remplacez-le, l'effet sera bien supérieur. Voir [ajouter de la RAM ou un SSD](https://upnovotech.com/blog/ajouter-ram-ssd-soi-meme/).

**La machine chauffe-t-elle ?** Une machine qui se bride thermiquement est lente pour une raison physique. Un nettoyage du radiateur et une pâte thermique neuve régleront le problème ; une réinstallation, non. Voir [reconnaître un ordinateur qui a chauffé](https://upnovotech.com/blog/ordinateur-qui-a-chauffe-reconnaitre/).

La réinstallation est la bonne réponse quand la lenteur vient du **logiciel** : trop de programmes au démarrage, système encombré, comportement erratique, infection suspectée.

## Étape 2 : la liste de sauvegarde

Voici ce qu'on oublie, dans l'ordre où on le regrette.

- **Les documents, photos et téléchargements**, y compris ceux qui traînent sur le Bureau.
- **Les favoris et mots de passe du navigateur.** Ils s'exportent, ou se synchronisent si vous êtes connecté à un compte.
- **Les données des logiciels de gestion** — comptabilité, facturation, stock. Ces fichiers ne sont presque jamais dans « Documents » : ils se trouvent dans des dossiers d'application. Cherchez la fonction de sauvegarde du logiciel lui-même.
- **Les profils de messagerie** si vous utilisez un client local plutôt qu'un webmail.
- **Les licences des logiciels payants**, et les adresses e-mail avec lesquelles ils ont été achetés.
- **Les codes de secours** de vos comptes à double authentification. Voir [pourquoi ils comptent](https://upnovotech.com/blog/double-authentification-pourquoi/).
- **La liste des logiciels installés.** Prenez une simple capture d'écran de la liste des programmes : cela vous évitera de chercher pendant des jours ce que vous aviez.

Copiez tout sur un **disque externe**, pas sur une autre partition du même disque. Voir [cloud, disque dur, clé USB](https://upnovotech.com/blog/cloud-disque-dur-cle-usb-ou-mettre-quoi/).

## Étape 3 : vérifier l'activation

Sur la plupart des machines de marque récentes, **la licence Windows est inscrite dans la carte mère**. Après réinstallation, l'activation se fait automatiquement, sans clé à saisir. C'est le cas des ThinkPad et de la majorité des portables professionnels.

Vérifiez tout de même avant : dans Paramètres → Système → Activation, l'état doit indiquer que Windows est activé avec une licence numérique. Si une clé est nécessaire, notez-la avant d'effacer quoi que ce soit.

Si vous êtes connecté à un compte Microsoft, liez la licence à ce compte : la réactivation devient triviale.

## Étape 4 : préparer les pilotes

C'est le piège classique. Vous réinstallez, vous redémarrez, et le Wi-Fi ne fonctionne pas — donc vous ne pouvez pas télécharger le pilote Wi-Fi.

**Avant de commencer** : téléchargez le pilote réseau depuis le site du constructeur, pour votre modèle exact, et copiez-le sur la clé USB à côté de l'image d'installation. Cinq minutes qui évitent un blocage complet.

Les constructeurs proposent en général un outil qui installe automatiquement tous les pilotes une fois le réseau disponible. Prévoyez seulement le réseau.

## Étape 5 : l'installation

**Le support.** Téléchargez l'outil officiel de création de support Microsoft et préparez une clé USB de 8 Go ou plus. Le contenu de la clé sera effacé.

**Deux options.**

*La réinitialisation intégrée* (Paramètres → Système → Récupération) est plus simple et propose de conserver vos fichiers. Elle suffit dans la plupart des cas.

*L'installation complète depuis la clé USB* repart de zéro, en supprimant les partitions. C'est plus radical et plus propre, notamment en cas d'infection suspectée.

**Deux règles absolues** : la machine doit être **branchée sur secteur** pendant toute l'opération, et il faut du **courant stable**. Une installation interrompue par une coupure laisse un système inutilisable. Sur ce point, voir [travailler malgré les coupures](https://upnovotech.com/blog/travailler-avec-les-coupures/) et [protéger son matériel](https://upnovotech.com/blog/coupures-courant-onduleur-materiel/).

## Étape 6 : après l'installation, dans le bon ordre

- **Installer les pilotes**, en commençant par le réseau, puis via l'outil du constructeur.
- **Lancer les mises à jour Windows** et les relancer jusqu'à ce qu'il n'y en ait plus — souvent trois ou quatre passages.
- **Installer les logiciels utiles seulement**, un par un. C'est l'occasion de ne pas réinstaller les trois quarts.
- **Restaurer vos fichiers** depuis le disque externe.
- **Reconfigurer les sauvegardes** avant de recommencer à travailler. C'est le moment où l'on oublie, et où l'on repart pour deux ans sans sauvegarde. Voir [sauvegarder ses données](https://upnovotech.com/blog/sauvegarder-donnees-connexion-chere/).
- **Vérifier le démarrage** : dans le gestionnaire des tâches, onglet Démarrage, désactivez tout ce qui n'a pas besoin de se lancer avec la machine.

## Combien de temps prévoir

L'installation elle-même prend environ trente minutes sur un SSD. Les mises à jour, une à trois heures selon la connexion. La réinstallation des logiciels et la restauration des fichiers, le reste de la demi-journée.

**Prévoyez une demi-journée entière**, et ne commencez pas la veille d'une échéance.

## Faut-il réinstaller Windows pour accélérer un ordinateur

Seulement si la lenteur vient du logiciel : programmes accumulés au démarrage, système encombré, comportement erratique. Si la machine a encore un disque dur, remplacez-le par un SSD, l'effet sera bien supérieur. Si elle chauffe, nettoyez le radiateur et refaites la pâte thermique. Dans ces deux cas, une réinstallation ne changera presque rien.

?? Perd-on sa licence Windows en réinstallant ?
Non, dans la plupart des cas. Sur les machines de marque récentes, la licence est inscrite dans la carte mère et l'activation se fait automatiquement. Vérifiez tout de même l'état d'activation avant de commencer, et notez la clé si une saisie est demandée.

?? Quels fichiers oublie-t-on le plus souvent ?
Les données des logiciels de gestion, qui ne se trouvent pas dans le dossier Documents, les profils de messagerie locale, les favoris et mots de passe du navigateur, et les codes de secours de la double authentification.

?? Que faire si le Wi-Fi ne fonctionne pas après l'installation ?
C'est le piège classique. Téléchargez le pilote réseau de votre modèle exact avant de commencer et copiez-le sur la clé USB d'installation. Sans réseau, vous ne pourrez pas télécharger le pilote qui active le réseau.

?? Combien de temps faut-il prévoir ?
Environ trente minutes pour l'installation sur un SSD, puis une à trois heures de mises à jour selon la connexion, et le reste d'une demi-journée pour les logiciels et les fichiers. Prévoyez une demi-journée complète.

### Pour aller plus loin

- [L'outil officiel de création de support Windows](https://www.microsoft.com/fr-fr/software-download/windows11) permet de préparer une clé USB d'installation.
- [Le centre de téléchargement Lenovo](https://support.lenovo.com/fr/fr) fournit les pilotes par numéro de série ou de modèle.

> Nos ordinateurs sont livrés avec un système propre déjà installé et activé : voir [notre procédure](https://upnovotech.com/blog/comment-nous-preparons-un-appareil-reconditionne/).
