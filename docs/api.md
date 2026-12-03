# API du suivi éditorial

Cette API permet à un agent de faire son travail de suivi sans passer par les pages d’administration. Il peut :
- lire la consigne générale du site et sa file de travail ;
- lire une fiche complète ;
- écrire son Retour et changer l’état ;
- cocher le mémo de passage ;
- relire le bilan de sa passe.

Elle applique exactement les règles de la fiche de suivi : un compte ne peut rien faire par l’API qu’il ne puisse faire dans l’interface.

Adresse de base : `https://<site>/wp-json/lfg-editorial/v1/`

## Accès

- **Compte** : le compte WordPress de l’agent, avec le droit de modifier les articles (`edit_posts`). Le compte n’a besoin d’aucun réglage propre à l’extension.
- **Authentification** : un mot de passe d’application, créé par l’administrateur dans le profil du compte (**Utilisateurs → Profil → Mots de passe d’application**). L’agent l’envoie en authentification HTTP Basic, sous la forme `identifiant:mot de passe d’application`.
- **Sans authentification**, les routes répondent `401` avec le code `rest_forbidden`. Avec un mot de passe refusé, elles répondent aussi `401`, mais avec le code `incorrect_password` (ou `invalid_username` pour un identifiant inconnu).
- **Validé** reste réservé à l’administrateur et aux comptes qu’il délègue. Un autre compte reçoit `403` s’il demande cet état.

Les dates sont au format ISO 8601, avec le fuseau du site (`2026-11-29T10:45:00+01:00`). Les textes sont en texte brut : les retours à la ligne sont gardés, le HTML est retiré.

## Déroulé conseillé pour une passe

1. `GET site` : lire la consigne générale du site, la liste du mémo et les règles.
2. `GET queue` : prendre la première fiche de la file.
3. `GET posts/{id}` : lire la fiche (consignes, Retour, mémo, états permis) et noter sa `revision`. Si `lock` montre un autre compte, passer à la fiche suivante.
   Facultatif : `POST posts/{id}/lock` pour signaler qu’on commence la fiche.
4. Faire le travail sur l’article lui-même, par l’éditeur ou l’API REST de WordPress.
5. `POST posts/{id}/memo` : cocher les points vérifiés.
6. `POST posts/{id}` avec la `revision` lue, le nouveau Retour et l’état.
7. Recommencer à l’étape 2. Le verrou se lève seul au bout de 30 minutes, ou tout de suite avec `POST posts/{id}/lock` et `{ "release": true }`.
8. En fin de passe, `GET activity?since=…` pour le bilan.

## Routes

### `GET site`

Renvoie la consigne générale du site, les états, la liste du mémo et les règles du suivi.

```json
{
  "site": { "name": "…", "url": "https://…/" },
  "version": "0.17.0",
  "account": { "id": 12, "name": "…", "is_admin": false },
  "site_brief": { "text": "Ton direct…", "author": { "id": 1, "name": "…" }, "time": "2026-11-29T09:00:00+01:00", "can_send": true, "history": [ { "text": "…", "author": { "…": "…" }, "time": "…" } ] },
  "states": { "unprocessed": "Non traité", "incomplete": "Incomplet", "queued": "À reprendre", "review": "À relire", "approved": "Validé", "as_is": "Statu quo" },
  "rules": {
    "queue_order": ["brief", "queued", "incomplete", "unprocessed", "as_is"],
    "as_is_reserved_to": "administrator",
    "agent_can_set_as_is": false,
    "agent_can_leave_as_is": true,
    "approved_reserved_to": "administrator_or_delegate",
    "retour_max_length": 5000,
    "memo_resets_on": ["queued", "incomplete"]
  },
  "memo": [ { "id": "…", "label": "Étiquettes d’artistes et de lieu" } ],
  "roadmap_url": "https://github.com/…/ROADMAP.md",
  "task_states": { "todo": "À faire", "in-progress": "En cours", "review": "À valider", "paused": "En pause", "done": "Terminé" }
}
```

### `GET queue`

C’est la file de travail : les fiches à traiter, dans l’ordre où les prendre. Paramètres :
- `page` (par défaut 1) et `per_page` (20 par défaut, 100 au plus) ;
- `status` : un ou plusieurs statuts WordPress séparés par des virgules, par exemple `status=publish` pour laisser les brouillons de côté. Sans `status`, la file prend tous les statuts de la liste des articles. Un statut inconnu est refusé (`400`).

**Ordre de la file :**
1. Les fiches avec une **consigne à lire**, la plus ancienne consigne d’abord.
2. **À reprendre**.
3. **Incomplet**.
4. **Non traité**.
5. **Statu quo**.

Une fiche n’apparaît qu’une fois. Les fiches **À relire** attendent la validation et les fiches **Validé** sont terminées : elles n’entrent pas dans la file.

```json
{
  "groups": { "brief": { "label": "Consigne à lire", "total": 3 }, "queued": { "label": "À reprendre", "total": 12 } },
  "total": 616, "page": 1, "per_page": 20,
  "items": [
    { "queue_group": "brief", "id": 123, "title": "…", "status": "publish", "state": "queued", "state_label": "À reprendre",
      "brief_pending": true, "modified": "…", "link": "https://…", "edit_link": "https://…/wp-admin/post.php?post=123&action=edit",
      "followup_link": "https://…/wp-admin/admin.php?page=lfg-editorial-tools&post=123&task=track",
      "lock": null }
  ]
}
```

### `GET posts`

Renvoie une liste de fiches, avec les mêmes éléments que la file. Les filtres se combinent :
- `state` : un des états de `GET site` ;
- `brief=pending` : seulement les fiches avec une consigne à lire ;
- `ids` : une liste d’identifiants séparés par des virgules ou des espaces, 500 au plus. Les fiches sortent dans l’ordre de la liste.
- `search` : une recherche dans les articles ;
- `status` : un ou plusieurs statuts WordPress, comme pour la file ;
- `page` et `per_page` : la pagination, comme pour la file.

Exemple : `GET posts?state=queued&per_page=50`.

### `GET posts/{id}`

Renvoie la fiche complète. En plus des éléments de la liste :

| Champ | Contenu |
|---|---|
| `revision` | La version de la fiche lue. Elle est obligatoire pour écrire. Elle change à chaque écriture et ne revient jamais à une valeur déjà vue, même si la fiche retrouve un état précédent. C’est un jeton opaque : le comparer seulement à l’égalité. |
| `lock` | Le verrou « en cours par » : `by`, `mine` (`true` si c’est le compte qui appelle), `since`, `expires`, `message`. `null` sans verrou actif. |
| `available_states` | Les états que ce compte peut donner à la fiche maintenant : `[{ "key", "label" }]`. |
| `can_validate` | `true` si ce compte peut passer la fiche à Validé. |
| `decision` | Qui a validé ou posé le Statu quo, et quand. `null` sinon. |
| `pending_brief` | La consigne à lire (`id`, `time`), ou `null`. |
| `briefs` | Le fil des consignes, la plus récente en premier : `id`, `text`, `author`, `time`. |
| `retour` | Le Retour actuel : `text`, `author`, `time`. |
| `retour_history` | Le journal des Retours précédents, 20 au plus. |
| `memo` | `done`, `total`, `missing` (les libellés non cochés) et `items` (`id`, `label`, `checked`, `checked_by`, `checked_at`). |
| `changes` | Le titre, les catégories, les étiquettes, le nombre de mots du texte (`words`), d’images (`images`) et de liens internes (`internal_links`), au début du travail, c’est-à-dire au passage à « À reprendre » ou à « Incomplet » (`since_queued`), et maintenant (`now`). Les points de départ enregistrés avant la 0.15.0 n’ont pas les trois compteurs. `null` sans point de départ. |

### `POST posts/{id}`

Écrit le Retour et change l’état. Le corps est en JSON :

```json
{ "revision": "c47eb483de98b8fe7d9c", "retour": "Titre corrigé, étiquettes de lieu ajoutées.", "state": "review" }
```

- **`revision`** est obligatoire : c’est celle de la dernière lecture de la fiche. Si la fiche a changé depuis (état, Retour ou nouvelle consigne), l’API répond `409` avec la nouvelle `revision`. Il faut alors relire la fiche avant de renvoyer.
- **`retour`** est facultatif. S’il est envoyé, il remplace le Retour, et l’ancien passe au journal. Sinon, le Retour ne change pas. Un Retour réduit à « undefined » ou « null » est refusé (`400`).
- **`state`** est facultatif. S’il est absent, l’état ne change pas. S’il est envoyé, il doit figurer dans `available_states` ; sinon l’API répond `403` avec la liste des états permis.
- **`brief_seen`** est facultatif : c’est l’identifiant de la consigne que l’agent a lue. Par défaut, c’est la plus récente au moment de la lecture.

**Consigne à lire.** Elle est marquée lue quand un compte non administrateur **modifie** son Retour. Un enregistrement qui ne change que l’état la laisse à lire, et la réponse le dit.

**Réponse :**

```json
{
  "saved": true,
  "changed": { "state": { "from": "queued", "to": "review" }, "retour": true },
  "brief": { "acknowledged": true, "pending": false, "message": "Consigne marquée lue." },
  "lock_warning": null,
  "post": { "…": "la fiche complète, avec sa nouvelle revision" }
}
```

Passer une fiche à « À reprendre » ou à « Incomplet » remet son mémo de passage à zéro. C’est un nouveau cycle de travail.

**États permis pour un compte non administrateur :** tous, dans n’importe quel ordre, sauf deux décisions d’administrateur :
- **Validé** (`approved`), sauf pour un compte délégué ;
- **poser Statu quo** (`as_is`), sauf quand l’administrateur a allumé le réglage « L’agent peut poser Statu quo » (`rules.agent_can_set_as_is` dans `GET site`). Sortir une fiche du Statu quo reste toujours possible.

`available_states` donne toujours la liste exacte pour la fiche lue.

L’écriture pose ou prolonge le verrou du compte. Si un autre compte tenait déjà la fiche, l’écriture a quand même lieu, et `lock_warning` dit qui l’avait en cours.

### `POST posts/{id}/lock`

Signale « en cours par » ce compte, pour 30 minutes, prolongé à chaque écriture. C’est un avertissement : il n’empêche aucune écriture. Il s’affiche aussi en haut de la fiche de suivi, et ouvrir la fiche dans l’administration pose le même verrou.

- `{}` : prendre le verrou. Si un autre compte le tient, la réponse est `409` (`lfg_editorial_locked`) avec son verrou.
- `{ "release": true }` : lever son verrou. Un administrateur peut lever celui d’un autre compte.

### `POST posts/{id}/memo`

Coche ou décoche des points du mémo. Ces points ne demandent pas de `revision`.

```json
{ "checks": { "id-du-point": true, "autre-point": false } }
```

`{ "reset": true }` décoche tout. Un point inconnu ou inactif est refusé (`400`), avec sa liste dans `unknown`. La réponse renvoie le mémo à jour.

### `POST site/brief`

Envoie la consigne générale du site, pour la rédiger avec l’administrateur. Ouvert à l’administrateur et aux comptes qui tiennent la liste du mémo (l’agent). Dans les pages du site, seul l’administrateur la modifie.

- Corps : `{ "text": "…" }`, 5 000 caractères au plus, en texte brut.
- La version remplacée est gardée dans `history` (10 versions au plus). L’administrateur peut la restaurer depuis la vue d’ensemble.
- Réponse : `changed` (`false` si le texte était identique), puis la consigne et son historique, comme dans `GET site`.
- `site_brief.can_send` dans `GET site` dit si le compte peut l’envoyer.

### `POST site/memo`

Remplace la liste du mémo de passage. Ouvert à l’administrateur et aux comptes qui modifient les articles des autres, comme dans l’interface.

```json
{ "items": [ { "id": "id-d-un-point-existant", "label": "Étiquettes d’artistes et de lieu" }, { "label": "Nouveau point", "active": false } ] }
```

- La liste envoyée remplace l’ancienne, dans cet ordre.
- Un point gardé doit renvoyer son `id` (lu dans `GET site`) pour garder ses coches.
- Un point sans `id` est créé.
- Un point absent de la liste est supprimé.
- `active` vaut `true` par défaut.

### `POST posts/{id}/duplicate`

Copie la fiche dans un nouveau brouillon : titre, contenu, catégories, étiquettes et image de une. Ouvert aux comptes qui peuvent modifier la fiche et créer des articles. Réponse : `id`, `status` (`draft`) et `edit_link` du brouillon.

### Chantiers du site

Les chantiers sont la vue de travail de la roadmap : ce qui est à faire sur le site, avec un état et un responsable. La roadmap reste la référence écrite ; l’agent qui la tient y reporte les chantiers par l’API. Chaque chantier peut porter un `ref` : un repère stable tiré de la roadmap (par exemple `editorial-tools-api`). Il permet de retrouver le chantier et de le mettre à jour sans créer de doublon.

États : `todo` (À faire), `in-progress` (En cours), `review` (À valider), `paused` (En pause), `done` (Terminé).

#### `GET tasks`

Tous les chantiers ouverts et terminés, le plus récemment modifié en premier. Filtres : `state` et `ref`.

```json
{ "total": 1, "items": [ { "id": 42, "title": "Page À propos", "state": "in-progress", "state_label": "En cours", "owner": "Agent",
  "source": "ROADMAP.md", "note": "Texte en relecture.", "ref": "page-a-propos", "updated_by": { "id": 12, "name": "…" }, "updated_at": "…", "edit_link": "https://…" } ] }
```

#### `POST tasks`

Crée un chantier. Corps : `title` (obligatoire), `state` (`todo` par défaut), `owner`, `source`, `note`, `ref`. Réponse `201` avec le chantier.

**Avec un `ref` déjà connu, la route met à jour ce chantier au lieu d’en créer un second** (réponse `200`, `created: false`). L’agent peut donc renvoyer toute sa roadmap à chaque passe : seuls les champs envoyés changent.

#### `POST tasks/{id}`

Modifie un chantier : seuls les champs envoyés changent (`title`, `state`, `owner`, `source`, `note`, `ref`).

- `source` : une URL HTTP(S) ou un chemin relatif dans le dépôt (`work/2026-11-24-brief.md`). Un chemin local (`C:\\…`, `file://`) ou avec `..` est refusé (`400`).
- `note` : 500 caractères au plus.
- `ref` : déjà utilisé par un autre chantier, il est refusé (`409`, avec l’`id` de ce chantier).

Ouvert à l’administrateur et aux comptes qui modifient les articles des autres (l’agent). Les autres comptes lisent les chantiers mais ne les modifient pas.

#### `DELETE tasks/{id}`

Met le chantier à la corbeille. Réservé à l’administrateur. Pour l’agent, un chantier fini passe à `done`.

### `GET activity`

C’est le bilan de passe : les fiches qui ont changé d’état ou de Retour depuis `since`. `since` accepte une date ISO ou `AAAA-MM-JJ`. Sans `since`, le bilan couvre les dernières 24 heures.

```json
{
  "since": "2026-11-29T08:00:00+01:00",
  "totals": { "posts": 21, "retours": 21, "states": { "queued": 15, "review": 6 } },
  "items": [ { "id": 123, "title": "…", "state": "review", "changes": [ { "type": "state", "from": "queued", "to": "review", "by": { "id": 12, "name": "…" }, "at": "…" }, { "type": "retour", "by": { "…": "…" }, "at": "…" } ] } ]
}
```

Le journal des changements existe depuis la 0.14.0 : les changements plus anciens n’y figurent pas. Chaque fiche garde ses 30 derniers changements.

## Erreurs

Les erreurs suivent le format de l’API REST de WordPress : `{ "code", "message", "data": { "status", … } }`.

| Code | Statut | Cas |
|---|---|---|
| `rest_forbidden` | 401 | Pas d’authentification. |
| `incorrect_password` | 401 | Mot de passe d’application refusé (`invalid_username` pour un identifiant inconnu). |
| `rest_forbidden` | 403 | Compte authentifié, mais sans le droit demandé (par exemple envoyer la consigne générale avec un compte qui ne tient pas le mémo). |
| `lfg_editorial_locked` | 409 | Prendre le verrou : un autre compte a la fiche en cours (`data.lock`). |
| `lfg_editorial_invalid_status` | 400 | Statut WordPress inconnu (`data.unknown`, `data.statuses`). |
| `lfg_editorial_invalid_memo` | 400 | Point du mémo sans libellé. |
| `lfg_editorial_invalid_title` | 400 | Chantier sans titre. |
| `lfg_editorial_invalid_source` | 400 | Source de chantier refusée (chemin local ou avec `..`). |
| `lfg_editorial_ref_taken` | 409 | Repère `ref` déjà utilisé par un autre chantier (`data.id`). |
| `lfg_editorial_not_duplicated` | 400 | La copie en brouillon a échoué. |
| `lfg_editorial_not_found` | 404 | Fiche introuvable. |
| `lfg_editorial_forbidden` | 403 | Le compte ne peut pas modifier cette fiche. |
| `lfg_editorial_conflict` | 409 | La `revision` n’est plus la bonne : relire la fiche. |
| `lfg_editorial_state_not_allowed` | 403 | Cet état n’est pas permis maintenant (`data.available_states`). |
| `lfg_editorial_invalid_state` | 400 | État inconnu. |
| `lfg_editorial_invalid_retour` | 400 | Retour vide de sens (« undefined », « null »). |
| `lfg_editorial_unknown_memo_item` | 400 | Point du mémo inconnu ou inactif (`data.unknown`). |
| `lfg_editorial_invalid_since` | 400 | Date `since` illisible. |
