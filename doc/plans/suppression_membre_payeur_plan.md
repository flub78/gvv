# Plan : suppression du membre payeur

*Exigences : [PRD](../prds/suppression_membre_payeur_prd.md). Conception : [conception](../design_notes/suppression_membre_payeur_design.md).*

## 1. Découpage

| Lot | Contenu | Conception | État |
|---|---|---|---|
| 1 | Retrait du payeur dans le code | §2, §4 | fait |
| 2 | Migration de suppression des colonnes | §3 | fait |
| 3 | Mise en production | — | à faire |

Les lots 1 et 2 forment une seule livraison. Le numéro de migration est pris au moment de l'implémentation : le numéro suivant disponible. Le plan des pages statiques prévoit lui aussi une migration ; la première branche fusionnée prend le premier numéro libre.

## 2. Lot 1 — Retrait du payeur dans le code

- [x] `comptes_model` : `compte_pilote`, `get_pilote_comptes`, `has_compte_in_section` sur le seul compte du membre.
- [x] `achats` : retour sur le compte du membre.
- [x] Facturation : un achat, ou un vol planeur facturé selon les règles ACES, n'est plus débité sur le compte désigné par `membres.compte` ; les vols planeur à facturer ne lisent plus cette colonne.
- [x] Fiche membre : champ, sélecteur, rubrique « Facturation » et compte des tickets retirés ; création d'un membre sans le drapeau `compte`.
- [x] Fusion et renommage de membres : plus de propagation du payeur, `compte` et `membre_payeur` retirés des champs fusionnés ; aperçu de fusion sans ces champs.
- [x] Outil d'anonymisation (`membre/sync_accounts`, développement seulement) : les comptes sont rattachés par `comptes.pilote` uniquement (l'ancien rattachement renommait le compte du payeur au nom du membre payé).
- [x] Métadonnées et textes (fr, en, nl) du champ retirés.
- [x] Tests existants adaptés : `ComptesModelSectionTest` (un membre dont la fiche désignait un payeur est résolu vers son propre compte), `MembresFusionTest` (test de propagation du payeur retiré), `VolsPlaneurePayeurFacturationTest` et `ReservationsBalanceCheckTest` (plus de lecture ni d'écriture de `membres.compte`).

## 3. Lot 2 — Migration

- [x] Migration 195 : rattachements existants écrits au journal, puis clé étrangère, index, colonnes `membre_payeur` et `compte` retirés ; `down` recrée les colonnes vides avec index et clé étrangère ; rejouable.
- [x] `config/migration.php` et `install/gvv_init.sql` régénéré.
- [x] Test PHPUnit de la migration (`SuppressionMembrePayeurMigrationTest`) : suppression sans toucher aux comptes, descente avec colonnes vides et clé étrangère, montée rejouable ; le test crée ses propres rattachements et laisse la base au niveau 195.
- [x] `RestaurationAncienneSauvegardeTest` vérifié.
- [x] Test Playwright (`membre-sans-payeur.spec.js`) : la fiche membre ne propose plus de payeur et s'enregistre ; comptes et carte de cotisation couverts par les tests du tableau de bord existants.
- [ ] Suite PHPUnit complète et tests Playwright des membres, des comptes et du tableau de bord.

## 4. Lot 3 — Mise en production

- [ ] Avant déploiement : exécuter la requête de repérage (`membres_payeur_prod.sql`) et conserver son résultat.
- [ ] Déploiement et migration.
- [ ] Contrôle : soldes inchangés, plus aucun rattachement à un autre compte.

## 5. Clôture

- [ ] PRD, conception et plan au statut « fait ».
- [ ] `doc/done.md` complété.
