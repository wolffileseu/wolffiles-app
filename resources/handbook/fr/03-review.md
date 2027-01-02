# Vérifier un envoi

Prenez votre temps. Deux ou trois minutes par fichier, c’est normal.

## Ouvrir la vérification

Cliquez sur **Vérifier l’envoi**, dans la liste ou en haut de la page de modification. Un panneau s’ouvre sur le côté. Il ne change rien, vous pouvez seulement regarder.

1. **Analyse antivirus** **(1)**
2. **Nom du fichier et informations** **(2)** : taille, jeu, catégorie, nom de la map, version, auteur
3. **Télécharger le fichier pour l’examiner** **(3)**, si vous voulez l’ouvrir vous-même
4. **Autres fiches avec le même nom de fichier ou de map** **(4)**

![Haut de la vérification avec antivirus, informations, téléchargement et mêmes noms](picture:check-open)

Plus bas :

1. **Contenu** **(1)** : chaque fichier de l’archive avec sa taille
2. **Readme** **(2)** : le fichier texte que l’auteur a joint
3. **Choisir un autre readme** **(3)**, si le site n’a pas choisi le bon texte
4. **Images** **(4)**

![Bas de la vérification avec contenu, readme et images](picture:check-contents)

## L’analyse antivirus

| Il est écrit | Signification | Ce que vous faites |
|---|---|---|
| **Aucun virus** | Rien n’a été trouvé. | Continuez. |
| **Pas encore analysé** | L’analyse n’est pas encore faite. | Attendez. Après une heure, cliquez sur **Relancer l’analyse antivirus** sur la page de modification. |
| **Échec de l’analyse** | Le fichier n’a pas pu être analysé. | Cliquez sur **Relancer l’analyse antivirus**. Si cela échoue encore, demandez à un admin. |
| **Virus détecté** | Quelque chose a été trouvé. | N’approuvez jamais. Le plus souvent, le site a déjà rejeté le fichier lui-même. S’il attend encore, rejetez-le. Prévenez toujours un admin. |

![Cadre vert : aucun virus](picture:virus-clean)

![Cadre orange : pas encore analysé](picture:virus-open)

![Cadre orange : échec de l’analyse](picture:virus-error)

![Cadre rouge : virus détecté](picture:virus-found)

Le site ne vous laisse pas approuver un fichier infecté. Mais l’analyse ne détecte pas tout. Si un fichier sans virus vous paraît suspect, posez la question.

## Le fichier existe-t-il déjà ?

Un fichier exactement identique est refusé dès l’envoi. Vous voyez donc surtout des fichiers avec le **même nom**.

- **Même fichier, autre titre :** rejetez, motif **Déjà sur Wolffiles**.
- **Version plus récente ou plus ancienne :** gardez-la et regroupez les versions, voir plus bas.
- **Même nom, mais autre map :** gardez les deux. Ajoutez l’auteur ou la version dans le titre.

## Titre

- Le titre est le nom de la map, du mod ou de l’outil : **Frostwerk**, pas **my new map**.
- La version va dans le champ **Version**, pas dans le titre. Le site l’ajoute lui-même au titre.
- N’écrivez pas tout en majuscules. Pas de « !!! », pas de publicité.

## Catégorie et jeu

- **ET** est Wolfenstein: Enemy Territory, **RtCW** est Return to Castle Wolfenstein, **ETQW** est Enemy Territory: Quake Wars.
- Comment le savoir ? Lisez le readme. Les archives de maps pour ET contiennent souvent un fichier dont le nom finit par `.arena` et un autre dont le nom finit par `.script`. En cas de doute, [demandez à l’auteur de l’envoi](handbook:reject) ou à un admin.
- La partie de la catégorie située avant la flèche doit correspondre au jeu, par exemple **ET → Maps**.
- Les bots sont des joueurs dirigés par l’ordinateur. Les waypoints leur indiquent les chemins à suivre dans une map. Les deux vont dans la catégorie **Bots**, pas dans **Maps**.

## Nom et contenu du fichier

Une map est un fichier `.pk3`. C’est une archive, donc un paquet de plusieurs fichiers, comme un `.zip`. À l’intérieur, il y a un fichier `maps/nom.bsp`. Sans lui, ce n’est pas une map.

Dans un pack, chaque archive a son propre titre **(1)**.

![Contenu d’un pack de maps, chaque archive avec son titre](picture:check-pack)

S’il y a des programmes, vous voyez une remarque orange **(1)**. C’est normal pour les outils et certains mods. Dans une map, un programme n’est jamais normal.

![Remarque orange : contient des programmes](picture:check-programs)

## Nom de la map, description et auteur

- **Nom de la map :** le nom que les joueurs tapent sur le serveur, donc celui du fichier `.bsp` sans l’extension.
- **Description :** deux ou trois phrases suffisent. S’il n’y en a pas, reprenez celles du readme.
- **Auteur original :** la personne qui a fait le fichier, pas celle qui l’envoie. Regardez dans le readme. Si vous ne trouvez rien, laissez le champ vide. Ne devinez jamais.

## Images

Une image du jeu suffit. Elle doit montrer la map, pas un menu. Il n’y en a pas ? Vous pouvez en faire une dans le jeu et l’ajouter sur la page de modification. L’absence d’image n’est pas une raison de rejeter.

## Version et famille de versions

Les versions d’une même map doivent être regroupées. Les visiteurs ne voient alors que la plus récente dans les listes, et toutes les versions sur sa page. Chaque fichier garde sa page, ses commentaires et ses notes.

Si le site ou l’auteur de l’envoi pense qu’un fichier est une nouvelle version, vous voyez deux boutons sur la page de modification :

1. **Accepter comme nouvelle version de …** **(1)**, si c’est bien le cas
2. **Sans rapport** **(2)**, si ce sont des maps différentes

![Page de modification avec les deux boutons pour la version proposée](picture:version-suggestion)

Choisissez ensuite la version la plus récente **(1)** et cliquez sur **Soumettre** **(2)**.

![Fenêtre qui demande quelle version est la plus récente](picture:version-accept)

Dans la liste, les mêmes boutons se trouvent derrière les trois points de la ligne.

### Regrouper vous-même des versions

1. Ouvrez la liste sans filtre et cochez les deux fichiers **(1)** **(2)**.
2. Cliquez sur **Regrouper comme versions** **(3)**.

![Liste avec deux fichiers cochés et le bouton Regrouper comme versions](picture:version-join)

3. Choisissez la plus récente **(1)** et cliquez sur **Soumettre** **(2)**.

![Fenêtre pour regrouper des versions](picture:version-join-dialog)

Vous vous êtes trompé ? Cliquez sur **Détacher la version** sur la page de modification. Rien n’est supprimé.

## À qui appartient le contenu ?

Nous pouvons partager ce que les auteurs autorisent à partager. C’est presque toujours le cas pour les maps, mods et outils gratuits.

**N’approuvez jamais :**

- un jeu complet ou des parties d’un jeu
- des fichiers originaux du jeu, par exemple `pak0.pk3`, `mp_pak0.pk3` ou `sp_pak1.pk3`. Si un tel nom est présent, vous voyez une remarque orange.
- des clés CD et tout ce qui contourne la protection du jeu, par exemple les cracks et les générateurs de clés
- tout ce qui sert à tricher dans le jeu, par exemple les aimbots et les wallhacks
- des fichiers que l’auteur ne veut pas voir partagés. C’est souvent écrit dans le readme.

Pour les patchs officiels et les versions de démonstration des jeux, c’est un admin qui décide. Demandez-lui toujours.

## Symboles et histoire

Les jeux se passent pendant la Seconde Guerre mondiale. Certaines maps peuvent donc montrer des symboles de cette époque. Cela ne suffit pas pour rejeter un fichier.

- Nous gardons ces fichiers tels quels, car ils font partie de l’histoire du jeu. La page affiche alors une remarque neutre. C’est un admin qui l’ajoute.
- Écrivez le titre et la description de façon neutre. Pas de blagues, pas d’éloges.
- Si un envoi appelle aujourd’hui à la haine ou glorifie des crimes, rejetez-le avec le motif **Contenu haineux ou illégal** et prévenez un admin.

## Readme

Le readme donne l’auteur, la version et les règles de partage. Lisez-le. S’il n’y en a pas, ce n’est pas grave. S’il y en a plusieurs, utilisez **Choisir un autre readme**.

Suite : [Approuver un fichier](handbook:approve)
