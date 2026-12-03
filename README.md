# LFG - Editorial Tools

Suivi éditorial pour WordPress, pensé pour un administrateur qui donne des consignes et un agent (humain ou IA) qui reprend les articles. Une fiche de suivi par article, façon messagerie, des états clairs et une API REST pour les agents.

Editorial follow-up for WordPress, built for an administrator who gives instructions and an agent (human or AI) who reworks the posts. One follow-up sheet per post, laid out like a chat, clear states, and a REST API for agents.

WordPress 6.9 · PHP 8.1 · GPL-2.0-or-later · [English below](#english)

## Français

### Installation

1. Télécharger le zip de la dernière version depuis les [releases](https://github.com/JuReyms/lfg-editorial-tools/releases).
2. Dans WordPress : Extensions > Ajouter > Téléverser une extension, choisir le zip, puis activer.
3. Le menu **Suivi éditorial** apparaît dans l’administration.

### Les états d’une fiche

| État | Sens |
|---|---|
| Non traité | Aucun suivi encore. |
| Incomplet | Publiée, mais à compléter. L’agent la complète puis la passe à À relire. |
| À reprendre | Un cycle de travail commence : le titre, le classement et le volume du contenu sont notés comme point de départ. |
| À relire | Travail fait, en attente de validation. |
| Validé | Décision de l’administrateur (ou d’un compte qu’il délègue). |
| Statu quo | La fiche tient pour l’instant ; on la reprendra plus tard. Décision de l’administrateur, sauf réglage qui l’ouvre à l’agent pour un lot. |

L’agent passe une fiche dans l’état qu’il veut, sauf **Validé** et **poser Statu quo**. Le suivi ne change jamais le statut de publication d’un article.

### La fiche de suivi

Chaque article a sa fiche, ouverte par le lien **Suivi éditorial** de la liste des articles ou par le bouton **Suivi** de la barre d’administration.

- **En-tête** : retour à la liste, vignette, titre et bouton du panneau des détails.
- **Ligne du fil** : **Consigne générale** (les règles du site, avec un point rouge quand elles ont changé), **Voir la page** (aperçu dans un nouvel onglet) et la **pastille d’état**, dont le menu applique l’état d’un clic.
- **Échanges** : les consignes de l’administrateur et les Retours de l’agent dans un seul fil daté, le plus récent en bas. La consigne à lire est bordée de rouge.
- **Zone d’écriture** : chacun écrit son message, la consigne pour l’administrateur, le Retour pour l’agent. Ctrl + Entrée envoie. Un nouveau Retour remplace le précédent, qui reste dans le fil.
- **Panneau des détails** (colonne de droite sur grand écran, panneau glissant sur téléphone) : éditeur, fiches voisines, mémo de passage, changements depuis le point de départ, délégation de la validation.

Une consigne envoyée après le dernier Retour de l’agent est **à lire** : repère dans la fiche, filtre **Consigne à lire** de la liste et entrée **Suivi éditorial → Consignes** avec sa pastille. Elle est marquée lue quand l’agent modifie son Retour.

### Outils de l’administrateur

- **Vue d’ensemble** : compteurs par état, consignes à lire, chantiers du site, et les réglages (consigne générale avec ses versions précédentes, mémo de passage, délégation générale, Statu quo par l’agent, lien de la roadmap). Le bouton **Fiche suivante** ouvre la première fiche de la file de travail.
- **Mémo de passage** : une liste de points à vérifier à chaque reprise, la même pour toutes les fiches, cochée au fil du travail. Elle repart de zéro à chaque nouveau cycle.
- **Actions groupées** : une action par état dans la liste des articles, et la délégation de la validation à un compte.
- **Filtre par identifiants** : coller une liste d’identifiants (ou `edit.php?lfg_ids=12,34,56`) pour retrouver un lot et lui appliquer une action groupée.
- **Dupliquer en brouillon** : dans les listes Articles et Pages.
- **Chantiers du site** : À faire, En cours, À valider, En pause, Terminé, avec responsable, note et source ; un aperçu dans le widget du tableau de bord.

### API des agents

Un agent peut faire tout le suivi par l’API REST, sous `/wp-json/lfg-editorial/v1/` : file de travail, fiches, Retours et états, mémo, chantiers, bilan de passe. Il utilise son compte WordPress et un mot de passe d’application. L’API applique les mêmes règles que l’interface : Validé reste réservé, et une écriture sur une fiche modifiée entre-temps est refusée. Spécification : [docs/api.md](docs/api.md).

### Publier une version

1. Passer la version dans l’en-tête de `lfg-editorial-tools.php` et dans `LFG_EDITORIAL_TOOLS_VERSION`.
2. Ajouter sa section `## X.Y.Z` en haut de `CHANGELOG.md`.
3. Commiter et pousser `main`.
4. Lancer `bash bin/release.sh` : zip dans `dist/`, étiquette `vX.Y.Z`, release GitHub avec le zip et la section du journal.

`bash bin/release.sh --zip` construit seulement le zip, à essayer sur un site local avant toute publication. Le zip ne contient que les fichiers commités, sans les fichiers de développement (liste dans `.gitattributes`).

### Journal

Voir [CHANGELOG.md](CHANGELOG.md).

## English

### Installation

1. Download the latest zip from the [releases](https://github.com/JuReyms/lfg-editorial-tools/releases).
2. In WordPress: Plugins > Add New > Upload Plugin, choose the zip, then activate.
3. The **Suivi éditorial** menu appears in the admin. The interface is in French.

### Post states

| State | Meaning |
|---|---|
| Non traité (untouched) | No follow-up yet. |
| Incomplet (incomplete) | Published but needs completing. The agent completes it, then moves it to À relire. |
| À reprendre (to rework) | A work cycle starts: title, terms and content size are recorded as the starting point. |
| À relire (to review) | Work done, waiting for approval. |
| Validé (approved) | The administrator's decision (or a delegated account's). |
| Statu quo (as is) | Fine for now, to be revisited later. The administrator's decision, unless a setting opens it to the agent for a batch. |

The agent can move a post to any state except **approved** and **setting as is**. The follow-up never changes a post's publication status.

### The follow-up sheet

Each post has its sheet, opened from the **Suivi éditorial** link in the posts list or the **Suivi** button in the admin bar.

- **Header**: back to the list, thumbnail, title and the details panel button.
- **Thread bar**: **Consigne générale** (the site-wide rules, with a red dot when they changed), **Voir la page** (preview in a new tab) and the **state pill**, whose menu applies a state in one click.
- **Thread**: the administrator's instructions and the agent's reports in one dated thread, newest at the bottom. The unread instruction has a red border.
- **Composer**: each side writes its own message, instructions for the administrator, reports for the agent. Ctrl + Enter sends. A new report replaces the previous one, which stays in the thread.
- **Details panel** (right column on wide screens, sliding panel on phones): editor link, neighbouring posts, checklist, changes since the starting point, approval delegation.

### Administrator tools

- **Overview**: counters per state, unread instructions, site tasks, and settings (site-wide instructions with previous versions, checklist, global delegation, as-is by the agent, roadmap link). **Fiche suivante** opens the first post of the work queue.
- **Checklist**: the same points to check on every post, ticked while working, reset on each new cycle.
- **Bulk actions**: one action per state in the posts list, and approval delegation.
- **ID filter**: paste a list of IDs (or `edit.php?lfg_ids=12,34,56`) to find a batch and apply a bulk action.
- **Duplicate as draft**: in the Posts and Pages lists.
- **Site tasks**: to do, in progress, to approve, paused, done, with owner, note and source; shown in the dashboard widget.

### Agent API

An agent can do the whole follow-up through the REST API under `/wp-json/lfg-editorial/v1/`: work queue, posts, reports and states, checklist, site tasks, activity report. It uses its WordPress account and an application password. The API enforces the same rules as the interface: approval stays reserved, and a write on a post changed in the meantime is rejected. Specification (in French): [docs/api.md](docs/api.md).

### Publishing a release

1. Bump the version in the `lfg-editorial-tools.php` header and in `LFG_EDITORIAL_TOOLS_VERSION`.
2. Add its `## X.Y.Z` section at the top of `CHANGELOG.md`.
3. Commit and push `main`.
4. Run `bash bin/release.sh`: zip in `dist/`, `vX.Y.Z` tag, GitHub release with the zip and the changelog section.

`bash bin/release.sh --zip` only builds the zip, to try on a local site before publishing. The zip contains committed files only, without development files (listed in `.gitattributes`).

### Changelog

See [CHANGELOG.md](CHANGELOG.md) (in French).
