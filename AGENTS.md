# AGENTS.md — LFG - Editorial Tools

Consignes pour tout agent de code ou contributeur qui travaille dans ce dépôt. Lire d'abord le [README](README.md) pour savoir ce que fait l'extension, puis [docs/api.md](docs/api.md) avant de toucher à l'API.

Langue du dépôt : **français** (interface, commentaires, documentation, messages de commit). Les identifiants de code restent en anglais, avec le préfixe `lfg_editorial_` en PHP et `lfg-editorial-` en CSS.

## Carte du code

| Fichier | Rôle |
|---|---|
| `lfg-editorial-tools.php` | En-tête, version (`LFG_EDITORIAL_TOOLS_VERSION`), chargement des fichiers et des styles. |
| `includes/workflow.php` | États du suivi, transitions permises par compte, enregistrement d'une fiche (`lfg_editorial_save()`), consignes, journal des Retours, verrou « en cours par ». Le cœur : l'interface et l'API passent toutes deux par ici. |
| `includes/admin.php` | Fiche de suivi (fil des échanges, zone d'écriture, panneau des détails), vue d'ensemble, menu, colonne et filtres de la liste des articles. |
| `includes/followup.php` | En-tête de la fiche, menu d'état, fiches voisines du filtre, liste des consignes à lire. |
| `includes/api.php` | API REST des agents, sous `/wp-json/lfg-editorial/v1/`. |
| `includes/queue.php` | File de travail (« Fiche suivante » et `GET queue`), filtre par identifiants. |
| `includes/memo.php` | Mémo de passage : liste des points, coches par fiche. |
| `includes/site-brief.php` | Consigne générale du site et ses versions précédentes. |
| `includes/delegation-admin.php` | Délégation de la validation et actions groupées. |
| `includes/roadmap.php` | Chantiers du site (type de contenu privé `lfg_site_task`) et widget du tableau de bord. |
| `includes/duplicate.php` | Dupliquer en brouillon. |
| `includes/adminbar.php` | Bouton « Suivi » de la barre d'administration. |
| `includes/upgrade.php` | Rattrapages de données lors d'une mise à jour. |
| `assets/admin.css`, `assets/admin.js` | Styles et comportements de l'administration, sans dépendance ni jQuery. |
| `bin/release.sh` | Publication d'une version (exclu du zip). |

## Règles à respecter

- **Compatibilité** : WordPress 6.9 et PHP 8.1 minimum. Pas de dépendance externe, pas d'étape de construction : le dossier se déploie tel quel.
- **Droits** : vérifier `edit_post` pour chaque fiche (`lfg_editorial_can_track()`), `manage_options` pour les décisions d'administrateur. Formulaires en POST avec nonce ; actions groupées par le formulaire natif de la liste.
- **États** : ils restent distincts du statut de publication, que le suivi ne change jamais. **Validé** est réservé à l'administrateur et aux comptes délégués ; **poser Statu quo** aussi, sauf réglage allumé par l'administrateur. Les règles d'état vivent dans `lfg_editorial_available_states()` : l'interface, les actions groupées et l'API doivent toutes s'y fier, jamais les dupliquer.
- **Une seule voie d'écriture** : toute modification d'une fiche passe par `lfg_editorial_save()`, qui contrôle la transition, garde le journal des Retours et note les changements pour le bilan.
- **Chacun son message** : l'administrateur écrit les consignes, l'agent son Retour. Un Retour vide ou identique (aux retours à la ligne près, voir `lfg_editorial_text_changed()`) ne change rien.
- **API** : chaque réponse et chaque erreur suit `docs/api.md`, à tenir à jour dans le même commit que le code. Une écriture exige la `revision` lue ; une version périmée répond 409.
- **Neutralité** : l'extension sert plusieurs sites et plusieurs agents. Aucun nom de personne, d'agent, de site ni de chemin local dans le code, la documentation ou les textes de l'interface.
- **Accessibilité** : libellés pour les lecteurs d'écran, focus visible, `prefers-reduced-motion` respecté, zones tactiles d'au moins 40 px sur téléphone.

## Tester

Sur un WordPress local, jamais sur un site en production :

1. Copier les fichiers dans `wp-content/plugins/lfg-editorial-tools/` (les sources restent dans ce dépôt, à part).
2. Vérifier la syntaxe : `php -l` sur chaque fichier PHP modifié.
3. Essayer avec un compte administrateur **et** un compte éditeur (l'agent) : changement d'état, Validé refusé à l'éditeur, consigne marquée lue seulement quand le Retour change.
4. Pour l'API : un mot de passe d'application sur un compte de test, puis les appels de `docs/api.md`, refus compris (401, 403, 409).
5. Pour l'interface : bureau (1280 × 800 et 1440 × 900) et téléphone (375 px), sans débordement horizontal (`document.documentElement.scrollWidth` égal à `innerWidth`).
6. Sauvegarder puis restaurer les métadonnées des fiches touchées, et supprimer les comptes de test.

## Changer de version

1. Une branche par chantier (`feat/…`, `fix/…`, `docs/…`), fusionnée dans `main` une fois testée.
2. Passer la version dans l'en-tête de `lfg-editorial-tools.php` et dans `LFG_EDITORIAL_TOOLS_VERSION`.
3. Ajouter la section de la version en haut de `CHANGELOG.md` : ce qui change pour la personne qui utilise l'extension.
4. Commits courts, en français, au présent : `api : filtre par statut`, `fiche : menu d'état`.
5. Publier avec `bash bin/release.sh` (voir le README). Publier une release la met à disposition des sites : ne le faire qu'avec l'accord de la personne qui maintient l'extension.
