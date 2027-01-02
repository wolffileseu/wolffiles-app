# Modifier des fichiers

Vous pouvez modifier tous les fichiers, en attente ou en ligne. Cliquez sur **Modifier** dans la liste ou sur la page publique. À la fin, cliquez toujours sur **Sauvegarder les modifications**.

Le formulaire a six onglets : **Contenu** **(1)**, **Remarque** **(2)**, **Infos du fichier** **(3)**, **Tags** **(4)**, **Captures d’écran** **(5)** et **Statut** **(6)**.

![Onglets du formulaire](picture:edit-tabs)

## Contenu

1. **Titre** **(1)** : le nom que voient les visiteurs. Attention aux fichiers déjà en ligne : si vous changez le titre, l’adresse web change aussi et les anciens liens ne marchent plus.
2. **Slug** **(2)** : partie de l’adresse web. Laissez-le tel quel.
3. **Catégorie** **(3)** : d’abord le jeu, puis le type de fichier.
4. **Utilisateur** **(4)** : la personne qui a envoyé le fichier. Ne le changez pas.
5. **Description** **(5)** : du texte simple, sans mise en forme.
6. **Description (texte enrichi)** **(6)** : texte avec du gras, des liens et des listes. S’il y a quelque chose ici, les visiteurs ne voient que ce texte.
7. **Sauvegarder les modifications** **(7)**

![Onglet Contenu avec tous les champs](picture:edit-content)

## Remarque

Ici, vous écrivez une remarque jaune placée au-dessus de la description, par exemple « Cette map nécessite la version 2.60b ». Il y a un champ par langue, par exemple l’allemand **(1)** et l’anglais **(2)**. Si une langue est vide, les visiteurs voient le texte anglais, sinon l’allemand.

![Onglet Remarque avec un champ par langue](picture:edit-notice)

## Infos du fichier

1. **Nom du fichier** **(1)** : le nom au téléchargement. Laissez-le, les serveurs et les joueurs le cherchent.
2. **Nom de la map** **(2)** : le nom sur le serveur. Il relie la map aux bots, aux serveurs et à l’aperçu 3D.
3. **Version** **(3)** : par exemple B3 ou 1.2.
4. **Auteur original** **(4)** : la personne qui a fait le fichier.
5. **Date de sortie** **(5)** : 2004-05-17, 2004-05 ou seulement 2004.
6. **Mode de jeu** **(6)** : par exemple Objectif.
7. **Vidéo YouTube** **(7)** : collez l’adresse de la vidéo. Elle apparaît avec les images.
8. **Date estimée seulement** **(8)** : activez-le si la date n’est pas sûre.
9. **Jeu** **(9)** : doit correspondre à la catégorie.

![Onglet Infos du fichier avec les champs numérotés](picture:edit-fileinfo)

Le site remplit lui-même **Taille du fichier** et **SHA256**. SHA256 est l’empreinte du fichier : elle permet au site de reconnaître les doublons. Ne changez jamais ces deux champs.

## Tags

Choisissez ce qui existe déjà **(1)**. De bons tags sont par exemple Objective, Sniper, Snow, Small. Trois à cinq suffisent. Créez-en un nouveau seulement si aucun ne convient.

![Onglet Tags avec les tags choisis](picture:edit-tags)

## Captures d’écran

1. Chaque image montre son numéro **(1)**.
2. Avec **Ajouter des captures d’écran** **(2)**, vous en envoyez de nouvelles.
3. Pour en supprimer, écrivez leurs numéros dans **Supprimer des captures d’écran (ID)** **(3)**, séparés par des virgules, par exemple 12,15.
4. Cliquez sur **Sauvegarder les modifications**. Rien n’est modifié avant.

![Onglet Captures d’écran avec numéros, ajout et suppression](picture:edit-pictures)

Supprimez une image seulement si ce n’est pas la bonne, si elle est en double ou si elle montre quelque chose d’interdit. On ne peut pas la récupérer.

## Statut

1. **Analyse antivirus** **(1)** : le résultat.
2. **Statut** **(2)** : utilisez plutôt les boutons du haut. Si vous changez seulement le statut ici, il n’y a ni annonce ni date de publication.
3. **Motif du rejet** **(3)** : l’auteur de l’envoi lit ce texte.
4. **Est mis en avant** **(4)** : seulement après accord d’un admin.
5. **Aucun virus** **(5)** : réglé par l’analyse antivirus. Seul un admin peut le changer.

![Onglet Statut avec les champs numérotés](picture:edit-status)

**Libellé de mise en avant** est le petit texte affiché sur un fichier mis en avant. **Résultat de l’analyse antivirus** est la réponse de l’antivirus. Laissez ces deux champs tels quels.

## Remplacer le fichier et relancer l’analyse

En haut de la page :

1. **Remplacer le fichier** **(1)** : si l’auteur envoie un fichier réparé
2. **Relancer l’analyse antivirus** **(2)** : si l’analyse manque ou a échoué

![Boutons Remplacer le fichier et Relancer l’analyse antivirus](picture:edit-tools)

Pour remplacer un fichier :

1. Choisissez le nouveau fichier **(1)** et attendez la fin de l’envoi.
2. Indiquez la nouvelle version **(2)**, s’il y en a une.
3. Écrivez ce qui a changé **(3)**.
4. Laissez **Conserver l’ancien fichier comme version précédente** coché **(4)**. Sinon l’ancien fichier est supprimé.
5. Cochez **(5)** si les images de la nouvelle archive doivent être ajoutées.
6. Cliquez sur **Remplacer le fichier** **(6)**.

![Page pour remplacer un fichier avec les étapes numérotées](picture:replace-file)

Le titre, la description, les téléchargements, les notes, les commentaires et les images restent. Le contenu, l’aperçu 3D et l’analyse antivirus sont refaits. Tant que l’analyse n’est pas finie, il est écrit **Pas encore analysé**. Regardez ensuite le résultat. Si un virus est trouvé, le site rejette le fichier aussitôt, même s’il était en ligne.

Remplacez seulement si c’est vraiment le même fichier, réparé. Pour une **nouvelle version**, mieux vaut un envoi à part, regroupé avec l’ancien.

## Relier maps et bots

Sous le formulaire d’une map, il y a le cadre **Fichiers de bots / waypoints**. Pour un fichier de bots, un cadre montre ses maps. Le site crée lui-même la plupart de ces liens.

1. **Attacher** **(1)** : ajouter un autre fichier de bots
2. **Marquer comme vérifié** **(2)** : vous avez vérifié que les deux vont bien ensemble
3. **Détacher** **(3)** : les deux ne vont pas ensemble. Aucun fichier n’est supprimé.

![Cadre avec les fichiers de bots reliés](picture:linked-bots)

Le nombre sous **Conf.** indique à quel point le site est sûr de lui : 0,82 veut dire 82 %.

Après **Attacher**, choisissez le fichier **(1)** et cliquez sur **Attacher** **(2)**.

![Fenêtre pour relier un fichier de bots](picture:linked-bots-add)

## Demandez avant de changer

- le **slug**, et le titre d’un fichier connu
- le **nom du fichier**
- l’**utilisateur**
- **Est mis en avant**
- la description, si l’auteur l’a écrite lui-même. Vous pouvez corriger les fautes.

Suite : [Autres rubriques](handbook:other-areas)
