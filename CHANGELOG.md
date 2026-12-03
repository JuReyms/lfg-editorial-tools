# Journal des changements

## 0.17.0 (03/12/2026)

La fiche de suivi devient une messagerie : lire l'échange, écrire, changer l'état. Le reste passe dans un panneau.

- **En-tête sur une ligne** : retour à la liste, vignette, titre, et bouton du panneau des détails.
- **Ligne au-dessus du fil** : **Consigne générale**, **Voir la page** (aperçu dans un nouvel onglet, pour analyser la page) et la **pastille d'état**. Un clic sur la pastille ouvre un menu (**Valider**, **Passer à À relire**, **Renvoyer à À reprendre**, Incomplet, Statu quo, Non traité, selon les droits du compte) qui applique l'état tout de suite, avec le message en cours s'il y en a un. L'état en place est seul coché, en tête du menu. Sur téléphone, la ligne tient sur une seule rangée. La consigne à lire est signalée dans le fil, sur sa bulle.
- **Échanges** : consignes et Retours dans un seul fil, avec une pastille aux initiales, un repère par jour, la consigne à gauche en bulle bleu clair et le Retour de l'agent à droite en bulle vert clair. Le fil prend la hauteur de l'écran, défile dans sa zone et s'ouvre sur le message le plus récent.
- **Zone d'écriture** en bas du fil : un champ qui s'agrandit dès qu'on le touche et grandit avec le texte et un bouton d'envoi rond (Ctrl + Entrée). Chacun son message : l'administrateur écrit les consignes, l'agent son Retour ; l'administrateur ne modifie plus le Retour de l'agent (il peut retirer un message par la petite corbeille de la bulle). Un Retour envoyé remplace le précédent, qui reste dans le fil.
- **Panneau des détails** : colonne de droite sur grand écran (refermable), panneau glissant depuis le côté sur tablette et téléphone. Il regroupe Modifier dans l'éditeur, Voir la page, fiche précédente et suivante, le mémo de passage, les changements et la délégation.
- **Consigne générale** : le bouton **Consigne générale** de la ligne du fil l'ouvre seule, dans une petite fenêtre. Un point rouge le signale quand elle a changé depuis la dernière fois que le compte l'a ouverte.
- **Voir les changements** devient une liste (« Avant / Maintenant », ou « 6 → 88 » pour les compteurs). **Mémo** : une seule ligne « Cochés le … » quand tous les points l'ont été d'un coup.
- Sur la fiche, le titre de l'extension laisse la place à celui de l'article, et les avis des autres extensions passent sous les échanges.
- **Correctif** : enregistrer une fiche dont le Retour vient de l'API ne crée plus de passage en double ni ne marque la consigne comme lue. Les retours à la ligne (envoyés autrement par un formulaire et par l'API) ne comptent plus comme un changement du Retour.

## 0.16.0 (30/11/2026)

- **Chantiers : état En pause**, pour un chantier arrêté pour l'instant qu'on reprendra plus tard. Il a son propre groupe, avec un bandeau violet, dans la vue d'ensemble et le widget, entre À valider et Terminé, et se filtre dans la liste des chantiers.
- **Chantiers cliquables** dans la vue d'ensemble et le widget : le titre ouvre la fiche du chantier, pour les comptes qui peuvent la modifier.
- **Chantiers par l'API** : `GET tasks`, `POST tasks`, `POST tasks/{id}`, `DELETE tasks/{id}` (administrateur). Un repère `ref` tiré de la roadmap permet à l'agent de créer puis de mettre à jour ses chantiers sans doublon. La roadmap reste la référence écrite, et l'agent qui la tient y reporte les chantiers.
- **Copier une fiche en brouillon par l'API** : `POST posts/{id}/duplicate`.
- **`GET site`** donne aussi le lien de la roadmap et les états des chantiers.
- **États des fiches : l'agent passe une fiche où il veut**, dans la fiche de suivi, en masse et par l'API, retour à Non traité compris. Deux décisions restent à l'administrateur : **Validé** (ou un compte délégué) et **poser Statu quo**. L'agent peut toujours sortir une fiche du Statu quo pour la passe suivante.
- **Réglage « L'agent peut poser Statu quo »** dans la vue d'ensemble (administrateur, éteint par défaut) : l'allumer quand on demande à l'agent un lot de Statu quo, puis l'éteindre. `GET site` l'indique dans `rules.agent_can_set_as_is`.
- Dans la fiche d'un chantier, une source refusée (chemin local) laisse maintenant la source précédente en place, au lieu de l'effacer.

## 0.15.2 (29/11/2026)

- **Incomplet → À relire** : une fiche Incomplet se travaille directement et part à la relecture une fois complétée, sans passer par À reprendre (ce qui remettait le mémo à zéro). Signalé par un agent sur la 0.15.1.
- **Point de départ des fiches Incomplet** : il est aussi enregistré au passage à Incomplet, pour que **Voir les changements** et `changes` comparent le travail fait.

## 0.15.1 (29/11/2026)

- **Consigne générale envoyée par l'agent** : `POST site/brief` est ouvert à l'administrateur et aux comptes qui tiennent la liste du mémo, pour rédiger la consigne avec l'agent. Dans les pages du site, seul l'administrateur la modifie.
- **Versions précédentes de la consigne générale** : chaque version remplacée est gardée (10 au plus), avec son auteur et sa date. L'administrateur les voit sous le champ de la vue d'ensemble et peut en restaurer une ; l'API les donne dans `GET site` (`site_brief.history`).

## 0.15.0 (29/11/2026)

Retour d'usage d'un agent sur l'API 0.14.0.

- **`revision` qui ne revient jamais en arrière** : elle change à chaque écriture, même quand la fiche retrouve un état précédent (À reprendre, Incomplet, puis À reprendre). Une écriture faite avec une lecture ancienne est donc toujours refusée.
- **Mots, images et liens internes** : le point de départ (passage à À reprendre) et la valeur actuelle comptent aussi les mots du texte, les images et les liens internes, dans l'API (`changes`) et dans **Voir les changements**. Pour les reprises commencées après la mise à jour.
- **Filtre `status`** sur `queue` et `posts` : `status=publish` laisse les brouillons de côté. Sans filtre, toutes les fiches comme avant.
- **Verrou « en cours par »** : posé quand un compte ouvre la fiche de suivi ou écrit par l'API, levé seul après 30 minutes sans activité, ou par `POST posts/{id}/lock`. Il s'affiche dans la fiche, dans la file et dans la fiche de l'API. C'est un avertissement : il n'empêche aucune écriture.
- **Écrire la consigne générale** (`POST site/brief`, administrateur) **et la liste du mémo** (`POST site/memo`, administrateur et agent) par l'API.
- **Documentation des 401** : sans authentification (`rest_forbidden`) ou mot de passe refusé (`incorrect_password`).

## 0.14.0 (29/11/2026)

Une API pour les agents, et des outils communs à l'API et à l'interface.

- **API des agents** (`/wp-json/lfg-editorial/v1/`, spécification dans `docs/api.md`) : consigne générale et règles du site, file de travail, liste filtrée des fiches, fiche complète, écriture du Retour et de l'état, mémo de passage, bilan de passe. Accès par le compte de l'agent et un mot de passe d'application, sans autre réglage. Chaque écriture suit les règles de la fiche de suivi : Validé reste réservé à l'administrateur et aux comptes délégués, une consigne n'est marquée lue que si le Retour change, et une écriture sur une fiche modifiée entre-temps est refusée.
- **Consigne générale du site** : un administrateur écrit dans la vue d'ensemble les règles propres au site (ton, ce qu'on ne touche pas, priorités). Elles s'affichent en haut de chaque fiche de suivi et l'API les donne à l'agent.
- **Fiche suivante** : un bouton de la vue d'ensemble ouvre la première fiche de la file de travail : consignes à lire, puis À reprendre, Incomplet, Non traité et Statu quo.
- **Journal des changements** de chaque fiche (état et Retour, 30 derniers), qui sert au bilan de passe. Il commence avec cette version.

## 0.13.0 (29/11/2026)

- **Statu quo ouvert à l’agent** : c’est désormais l’étape entre À reprendre et Validé. Un compte non administrateur le pose sur une fiche publiée en Non traité, À reprendre ou À relire, dans la fiche ou par l’action groupée **Passer à Statu quo** (les autres fiches sont ignorées, avec leur raison), et le lève vers À reprendre. Il garde le mémo de passage sur ces fiches. Validé reste à l’administrateur et aux comptes délégués.
- **Filtre par identifiants** dans la liste des articles : un champ **Identifiants** accepte une liste collée (virgules, espaces ou retours à la ligne, 500 au plus), ou l’adresse `edit.php?lfg_ids=12,34,56`. Toutes les fiches trouvées s’affichent sur une seule page, pour les cocher d’un coup et leur appliquer une action groupée, Statu quo par exemple. Un bandeau donne le nombre trouvé, les identifiants introuvables et un lien pour retirer le filtre. Le filtre se combine avec les autres et suit la fiche de suivi (**Précédente / Suivante**).

## 0.12.0 (27/11/2026)

Retour d'usage de l'agent sur la 0.11.1, et mise en page de la fiche de suivi.

- **Faux positif sur les fiches suivies avant le repère** : quand on ne sait pas quelle consigne l’agent a vue (fiches suivies avant le repère), toute consigne plus ancienne que son dernier Retour compte comme lue. Le rattrapage repasse une fois, avec une nouvelle clé, à la première ouverture de l’administration après la mise à jour.
- **Repère de consigne** : il ne s’efface plus à un simple enregistrement. Il faut que l’agent modifie son Retour. Un enregistrement sans Retour modifié le signale : « la consigne reste à lire ».
- **Journal des Retours** : un Retour vide, ou réduit à « undefined » ou « null » par un script en échec, n’entre plus au journal ; un tel Retour est refusé à l’enregistrement, et les passages « undefined » déjà enregistrés sont masqués.
- **Fiche de suivi réorganisée** : à gauche le travail (panneau **Consignes** avec le fil puis la nouvelle consigne, panneau **Retour** avec son journal, boutons d’enregistrement) ; à droite le pilotage (**État du suivi**, **Mémo de passage**, **Voir les changements**, **Validation**). La phrase d’aide sur le Statu quo ne s’affiche plus sur toutes les fiches.
- **En-tête de la fiche** : un cadre avec la vignette, le badge de l’état, le statut de publication et la position dans la liste, un titre plus grand, les boutons **Modifier dans l’éditeur** et **Voir sur le site**, et **Précédente / Suivante** à droite.
- **Vue d’ensemble** : les six compteurs sur une ligne en haut ; à gauche, les **Consignes à lire** (les fiches concernées, avec leur état, la date et le début de la consigne, un clic pour ouvrir la fiche) puis les **Chantiers du site** ; à droite, le mémo de passage, la délégation et le lien de la roadmap. Les listes restent courtes : 8 consignes au plus et 5 chantiers par état, puis « Et N autres ».
- **Chantiers du site**, dans la Vue d’ensemble et le widget : chaque état (**À faire**, **En cours**, **À valider**) a un bandeau à sa couleur, avec le nombre de chantiers à droite, pour séparer les groupes d’un coup d’œil.
- **Réglage du mémo** : colonnes fixes, les libellés ne sont plus coupés.
- **Version des fichiers CSS et JS** : elle suit celle de l’extension ; les navigateurs prennent la nouvelle copie à chaque version.
- **Compteur Validé** du widget et de la Vue d’ensemble : il compte toutes les fiches validées, comme les autres compteurs et comme la liste qu’il ouvre, avec la mention « dont N cette semaine ». Il ne comptait que les sept derniers jours.

## 0.11.1 (27/11/2026)

- **Consignes déjà saisies** : à la première ouverture de l’administration après la mise à jour, les dernières consignes encore non lues retrouvent leur repère dans la fiche, la liste **Consignes** et la pastille du menu. Les consignes, les Retours et les états restent intacts.

## 0.11.0 (27/11/2026)

- **Liste du mémo ouverte à l’agent** : les comptes qui modifient les articles des autres (l’agent, les éditeurs) tiennent la liste avec l’administrateur, dans **Suivi éditorial → Vue d’ensemble**. Sous la liste, « Liste modifiée par … le … ».
- **Ajouter un point** : un bouton ajoute une ligne à la liste, au lieu de trois lignes vides fixes.

## 0.10.1 (27/11/2026)

- L’entrée **Consignes à lire** du menu **Suivi éditorial** s’appelle simplement **Consignes**, avec sa pastille.
- **Listes ouvertes depuis le menu Suivi éditorial** : elles portent un titre clair (**Consignes**, **Suivi éditorial : Incomplet**…) au lieu de « Articles », n’affichent plus le bouton « Ajouter un article », qui faisait croire qu’on allait ajouter une consigne, et rappellent qu’une consigne s’ajoute depuis le suivi de l’article. La liste **Articles** habituelle ne change pas.

## 0.10.0 (27/11/2026)

Trois demandes de l'agent du 27/11/2026.

- **Repère « consigne à lire »** : quand un administrateur ajoute une consigne après le dernier Retour de l’agent, la fiche de suivi l’indique à côté du titre **Consignes** (« Consigne du 27/11 à 14h10 à lire, après le dernier Retour de l’agent »). Le repère s’efface quand l’agent enregistre son Retour depuis la fiche. Si une consigne arrive pendant que la fiche est ouverte, l’enregistrement ne l’efface pas : la fiche reste ouverte et le signale. Le Retour modifié par un administrateur, ou une action groupée, ne touche pas au repère.
- **Retrouver ces fiches** : la mention **Consigne à lire** dans la colonne **Suivi éditorial**, le filtre **Consigne à lire** dans la liste (combinable avec l’état, et suivi par la navigation de la fiche), et l’entrée **Consignes à lire** du menu **Suivi éditorial**, avec une pastille qui compte les fiches, comme pour les commentaires en attente.
- **Journal des Retours** : chaque Retour qui change est gardé avec sa date et son auteur, 20 au maximum. Sous la zone, le bloc repliable **Passages précédents (n)** les montre du plus récent au plus ancien, en lecture seule. Au premier changement, l’ancien texte est gardé lui aussi. Un administrateur peut retirer un passage.
- **Mémo de passage** : une liste de points à vérifier à chaque reprise, la même pour toutes les fiches, saisie par un administrateur dans **Suivi éditorial → Vue d’ensemble** (ordre, actif, suppression). Elle est vide par défaut : tant qu’aucun point n’est actif, rien n’apparaît. Dans la fiche de suivi, entre Consignes et Retour, une case par point actif et un compteur (« 2/6 ») ; chaque case s’enregistre au clic, avec la date et l’auteur. L’agent et l’administrateur cochent et décochent ; en **Statu quo**, le mémo est en lecture seule pour l’agent. Les coches repartent de zéro quand la fiche passe à **À reprendre** ou **Incomplet**, ou avec **Tout décocher** ; une fiche validée garde les siennes. Après un enregistrement, un avertissement non bloquant nomme les points restés vides. La colonne **Suivi éditorial** affiche l’avancement d’un mémo commencé (« Mémo 3/6 »). Un point renommé garde ses coches ; un point désactivé n’est plus compté.

## 0.9.0 (27/11/2026)

- **Menu Suivi éditorial** dans la colonne de l’administration, juste sous Articles : **Vue d’ensemble** (l’ancienne page Articles → LFG - Editorial Tools), un lien par état (**Non traité**, **Incomplet**, **À reprendre**, **À relire**, **Validé**, **Statu quo**) qui ouvre la liste des articles filtrée, et **Chantiers du site**, qui quitte le Tableau de bord. L’état ouvert reste surligné dans le menu.
- **Anciennes adresses** : un lien vers l’ancienne page (`edit.php?page=lfg-editorial-tools…`) redirige vers la nouvelle, avec les mêmes paramètres. Les fiches de suivi mises de côté restent accessibles.

## 0.8.0 (27/11/2026)

- **Bouton Suivi dans la barre d’administration** : sur la page publique d’un article et dans son écran de modification, le bouton **Suivi : [état]** ouvre directement sa fiche de suivi, avec les consignes et le retour. Il n’apparaît que pour un compte qui peut suivre cet article. Sur un écran étroit, il reste visible sous forme d’icône.
- L’éditeur de blocs en plein écran masque la barre d’administration : le bouton s’y voit seulement si le plein écran est désactivé.

## 0.7.0 (27/11/2026)

- **Consignes : ce qu’il faut faire.** La fiche de suivi a un fil de consignes daté, la plus récente en haut. Un administrateur dicte une nouvelle consigne dans une grande zone ; elle s’ajoute au fil avec la date, l’heure et son nom, sans effacer les précédentes. Une case permet de retirer une consigne devenue fausse. Les éditeurs et l’agent lisent le fil sans pouvoir le modifier.
- **Retour : ce qui a été fait, ou pas.** L’ancienne « Note de relecture » devient une grande zone que l’agent ou l’éditeur réécrit à chaque passage. Son contenu actuel est conservé. Sous la zone, le compte et la date de la dernière modification.
- **Insérer la date** : un bouton au-dessus de chaque zone place la date et l’heure au curseur, sur sa propre ligne, puis passe à la ligne pour continuer à écrire. Il sert aussi bien à l’administrateur qu’à l’agent.
- **Retours à la ligne conservés** : la note les supprimait à l’enregistrement ; un texte sur plusieurs paragraphes reste maintenant tel quel. Les deux zones acceptent jusqu’à 5 000 caractères.

## 0.6.0 (27/11/2026)

- **L’administrateur fait comme il veut** : dans la fiche de suivi, il peut passer une fiche dans n’importe quel état, quel que soit l’état de départ et même si elle n’est pas publiée. Par exemple Validé vers Statu quo, Statu quo vers Validé, ou retour à **Non traité**.
- **Remettre à Non traité** efface l’état enregistré : la fiche retrouve le filtre et le compteur **Non traité**. La note est conservée.
- **Actions groupées de l’administrateur** : une action par état (**Passer à Incomplet**, **À reprendre**, **À relire**, **Validé**, **Statu quo**, et **Remettre à Non traité**). Chacune s’applique à toutes les fiches sélectionnées, sauf celles qui sont déjà dans l’état visé, et conserve les notes. Le message donne le nombre de fiches changées et nomme les autres.
- **Pour un éditeur, rien ne change** : **Passer à Incomplet** ne touche que les fiches publiées **Non traité**, **Passer à Validé** que les fiches **À relire** qu’il peut valider, et il ne pose ni ne lève un statu quo.

## 0.5.1 (27/11/2026)

- **Actions groupées** (Passer à Statu quo, Passer à Incomplet, Passer à Validé) : le message de retour nomme chaque fiche ignorée avec sa raison, par exemple « pas publiée (Privé) », « état Validé, non concerné » ou l’erreur renvoyée à l’enregistrement. Jusqu’à 20 fiches sont listées. Avant, il ne donnait que le nombre de fiches ignorées.

## 0.5.0 (27/11/2026)

- **Nouvel état Statu quo** : une fiche publiée laissée en l’état pour l’instant, sans être validée. Seul un administrateur le pose ou le lève, depuis **Non traité**, **Incomplet**, **À reprendre** ou **À relire**. La fiche garde qui a décidé et quand. Un éditeur voit l’état et peut modifier la note, pas l’état.
- **Retrouver ces fiches** : badge violet ardoise dans la colonne **Suivi éditorial**, entrée **Statu quo** dans le filtre, place en fin de tri par état, compteur dans le widget, et navigation de la fiche de suivi dans ce filtre.
- **Action groupée Passer à Statu quo** pour les administrateurs. Elle ignore les brouillons, les fiches **Validé** et celles déjà en **Statu quo**, et conserve la note.
- Lever un statu quo vers **À reprendre** enregistre un nouveau point de départ, comme pour une fiche validée.
- Le widget passe à six compteurs sur deux colonnes : **Non traité (publiés)** n’occupe plus toute la largeur.
- **Page LFG - Editorial Tools** (menu Articles) : l’aperçu du widget est à gauche, les réglages des administrateurs à droite (délégation générale et lien de la roadmap). Plus besoin de repasser par le tableau de bord pendant le travail. Le texte « Choisis une fiche… » et son bouton **Ouvrir les articles** disparaissent. Un compte sans réglages voit l’aperçu seul. Sur un écran étroit, les blocs s’empilent.

## 0.4.10 (27/11/2026)

- **Fiche de suivi, lien public** : à côté de **Ouvrir dans l’éditeur**, le lien **Ouvrir** affiche la page publique dans un nouvel onglet. Pour un brouillon ou une fiche en attente, il devient **Aperçu**.
- **Fiche de suivi, vignette** : l’en-tête montre l’image de une, sinon la première image de la médiathèque trouvée dans le contenu, sinon une case « Pas d’image ». Elle est chargée à la demande, en taille intermédiaire, et ouvre la même page publique. Sa boîte a une taille fixe : rien ne bouge pendant le chargement.
- **Fiche de suivi, navigation** : **Précédente**, **Suivante** et la position (« Fiche 3 sur 82 ») suivent la liste d’où l’on vient, avec son filtre, sa recherche et son tri. Le retour aux articles rouvre la page de la liste qui contient la fiche. **Précédente** disparaît à la première fiche ; à la dernière, le lien revient à la liste.
- **Enregistrer et suivante** enregistre l’état et la note, avec la même protection contre un ancien onglet, puis ouvre la fiche suivante avec un message de confirmation. La suivante est choisie avant l’enregistrement : une fiche qui sort du filtre en changeant d’état ne fait pas sauter la suivante.

## 0.4.9 (27/11/2026)

- Le widget affiche un compteur **Non traité (publiés)** : les fiches publiées sans état que le compte peut suivre. Son lien ouvre la liste filtrée sur **Non traité** et les articles publiés, avec le même nombre. Le comptage ne modifie aucune fiche.

## 0.4.8 (27/11/2026)

- La liste des articles propose l’action groupée **Passer à Incomplet**. Elle ne touche que les fiches publiées **Non traité** que le compte peut modifier et conserve la note existante. Les autres fiches sont comptées comme ignorées.
- Les messages de retour des actions groupées ne restent plus dans l’adresse de la liste.

## 0.4.7 (non publiée)

- Le widget gagne en lisibilité : titres de section avec icône, compteurs à liseré coloré, couleur par état de chantier avec leur nombre, responsable et source en pastilles, liens d’action en boutons.
- Au-delà de trois chantiers dans un état, le widget indique combien restent hors de la liste.

## 0.4.6 (25/11/2026)

- L’état **Incomplet** repère les fiches publiées qui manquent de matière. Il apparaît dans le filtre, le tri et le widget.
- La fiche de suivi sépare le formulaire, les changements et la validation. **Annuler** et **Retour aux articles** partagent la place à côté d’**Enregistrer**.
- Le widget met davantage en évidence les chantiers et aère ses sections.

## 0.4.5 (25/11/2026)

- Le lien **Retour aux articles** conserve les filtres, le tri et la page de départ.
- Un ancien formulaire de suivi ne peut plus remplacer une note modifiée depuis son ouverture.
- Un administrateur peut valider une fiche **À reprendre** directement. Le bouton **Valider** est accessible sous les liens des fiches éligibles dans la liste.

## 0.4.4 (24/11/2026)

- L’en-tête **Suivi éditorial** trie la liste des articles par état.
- Sous le badge, les liens **Suivi**, **Modifier** et **Voir** ouvrent le suivi, l’éditeur et la fiche sur le site. Pour un brouillon, **Aperçu** ouvre la prévisualisation.

## 0.4.3 (24/11/2026)

- Les compteurs et les chantiers sont mieux séparés dans le widget. Les derniers chantiers terminés sont repliés en bas.
- La colonne **Suivi éditorial** affiche un badge d’état et un lien **Voir** sous le badge.

## 0.4.2 (24/11/2026)

- Le widget compte les validations des sept derniers jours.
- Le widget et les fiches précisent qui peut valider.
- Un lien vers la roadmap peut être configuré par un administrateur.
- Les chantiers acceptent une URL ou un chemin relatif au dépôt.
- La liste des articles propose l’action groupée **Passer à Validé**.
- La fiche distingue le compte qui a délégué et le compte qui a validé.

## 0.4.1 (24/11/2026)

- Le widget du tableau de bord porte le nom **LFG - Editorial Tools**.
- La liste des chantiers propose des filtres par état et par responsable.

## 0.4.0 (24/11/2026)

- Widget **À faire sur le site** avec les compteurs du suivi des articles et les derniers chantiers par état.
- Écran **Chantiers du site** avec responsable, note, lien de référence et attribution de la dernière mise à jour.

## 0.3.0 (24/11/2026)

- Délégation générale à un compte désigné dans Editorial Tools.
- Actions groupées dans Articles pour attribuer ou retirer une délégation sur une sélection.

## 0.2.1 (24/11/2026)

- Nom affiché dans WordPress : LFG - Editorial Tools.

## 0.2.0 (24/11/2026)

- Un administrateur peut déléguer la validation d’une fiche à un compte qui peut la modifier.
- La fiche validée affiche le compte qui a validé et la date.

## 0.1.0 (24/11/2026)

- Suivi des articles avec quatre états, une note interne, une colonne et un filtre dans Articles.
- Comparaison du titre, des catégories et des étiquettes avec le début du lot.
- Duplication des articles et des pages en brouillon.
