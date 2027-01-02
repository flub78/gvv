# Plan de développement — Intégrité des exercices clos

*Statut : lots 0 à 4 réalisés — 2027-01-02. Exigences : [PRD](../prds/integrite_exercices_clos_prd.md). Conception : [note de conception](../design_notes/integrite_exercices_clos_design.md).*

## 1. Découpage

Problème, objectifs et critères de succès sont dans le PRD. Chaque lot laisse GVV utilisable, se termine par ses tests. Les lots 2 à 4, qui partagent une migration, sont dans un même commit. Une seule pull request réunit tous les lots.

| Lot | Contenu | Exigences | Réalisation | État |
|---|---|---|---|---|
| 0 | Transactions fiables | préalable à EF-06, EF-10, EF-17 | 10 à 15 min | fait |
| 1 | Verrou dans le modèle | EF-01 à EF-09, EF-40, ENF-01, ENF-02 | 25 à 40 min | fait |
| 2 | Clôture, réouverture, historique | EF-10 à EF-18, EF-20, EF-21, EF-38, EF-41 (historique) | 25 à 40 min | fait |
| 3 | Photographie et contrôle | EF-09, EF-10, EF-19, EF-22 à EF-28, EF-37, EF-41, ENF-03 | 25 à 35 min | fait |
| 4 | Écriture inverse | EF-05, EF-29 à EF-35 | 15 à 25 min | fait |
| 5 | Mise en service | critères de succès | 5 à 10 min | à faire |
| — | Retrait du mode RAN, après l'exercice 2027 | EF-39 | 5 à 10 min | à faire en 2028 |

EF-36, ENF-04, ENF-05 et ENF-06 s'appliquent à tous les lots. Une exigence citée dans deux lots est commencée dans le premier et terminée dans le second.

Les durées sont des estimations du temps de Claude Code, corrections et tests ciblés compris. Elles ne comptent ni la suite Playwright complète, ni vos relectures et vos essais, qui fixeront le calendrier réel.

**Ordre** : les lots 0 et 1 ferment les failles connues et sont utiles même si la suite attend. Les lots 2, 3 et 4 se font dans cet ordre.

**Calendrier** : livrer les lots 0 à 3 avant la clôture de l'exercice 2026. Celle de 2025 a eu lieu en juin 2026. La clôture 2026 profitera ainsi du nouveau mécanisme et aura une vraie photographie.

**Ressources** : base de test de gvv.net, comptes de `bin/create_test_users.sh`, un super-trésorier pour valider le lot 2. Aucun service externe ni bibliothèque nouvelle.

## 2. Règles communes

* **Migration** : une seule, la 208, pour les lots 2, 3 et 4, puisqu'ils sont livrés ensemble. `config/migration.php`, puis `install/gvv_init.sql` régénéré par `bin/gvv_schema_initial.php` avec `GVV_TENANT=gvvnet`. Colonnes d'audit sur chaque nouvelle table.
* **Textes** en français, anglais et néerlandais.
* **Données de test** : chaque test crée sa propre section, avec ses comptes, ses écritures et ses clôtures, et les supprime même en cas d'échec. Aucun test ne clôture ni ne rouvre une section réelle de gvv.net.
* **Nommage** : les fichiers de test commencent par `Compta` ou `compta`, pour être classés dans « Comptabilité ». Chaque test porte son scénario Gherkin.
* **Tests existants** : certains créent peut-être des écritures dans une période close, ce qui sera refusé. Chaque cas est examiné. Seules les données du test sont déplacées dans une période ouverte ; aucune vérification n'est affaiblie, et chaque changement est signalé dans la pull request.

## 3. Lot 0 — Transactions fiables

### Réalisation

- [x] `Transaction_metier` (conception §3).
- [x] Utilisation dans toutes les opérations qui imbriquaient des transactions :

| Opération | Ce qui pouvait rester après une panne |
|---|---|
| Modification d'une écriture | cumuls des comptes faux, et succès annoncé à tort |
| Saisie RAN | écriture de 2024 sans sa compensation |
| Saisie d'une cotisation | écritures sans la cotisation du membre |
| Achat, dont facturation des vols | achat sans son écriture |
| Paiement HelloAsso | une écriture sur deux, et verrou du paiement levé trop tôt |

- [x] Recherche des autres transactions de l'application : aucune autre imbrication. L'import, `oneshot` et la fusion de membres ouvrent une seule transaction. Ils passeront par `Transaction_metier` au lot 1, quand ils appelleront le modèle des écritures.
- [x] Échec d'une modification annoncé à l'utilisateur, en trois langues.

### Tests

- PHPUnit avec le vrai pilote, et non la base simulée : exception ou erreur SQL, au niveau interne ou externe ; erreur ignorée par une étape ; rien de visible avant la fin ; opération suivante normale après un échec ; saisie RAN, achat et paiement HelloAsso interrompus, paiement repris ensuite.
- HTTP : modification d'écriture et saisie de cotisation interrompues, tout reste comme avant et l'échec est affiché.
- Les tests du webhook HelloAsso étaient sautés, car ils dépendaient d'identifiants de comptes disparus de la base. Ils cherchent ou créent maintenant leurs comptes.

### Validation

- [x] Méthode retenue pour provoquer une panne : un déclencheur SQL temporaire, limité aux lignes du test (`PanneSql`). Elle servira aussi au lot 2 et ne laisse aucun point d'entrée de test dans le code livré.

## 4. Lot 1 — Verrou dans le modèle

### Réalisation

- [x] Vérification unique et exception dédiée ; verrou partagé sur la section.
- [x] `Ecritures_model` : création, modification, suppression, pointage, libellés, déplacement entre comptes pour la fusion.
- [x] Suppression : date de gel de la section de l'écriture (EF-03).
- [x] Raccordement des écritures directes :

| Fichier | Opération |
|---|---|
| `compta.php` | import, modification, pointage |
| `comptes.php` | réouverture |
| `openflyers.php` | initialisation des soldes, mouvements, suppressions |
| `oneshot.php` | conversions ponctuelles |
| `rapprochements.php`, `dbchecks.php` | suppressions groupées |
| `admin.php` | anonymisation, données de test |
| `membres_fusion_model.php` | déplacement des écritures |

- [x] Modification et suppression d'un achat, création et modification d'un vol facturé : une seule opération, avec leurs écritures. Aujourd'hui, les écritures sont supprimées puis recréées sans transaction.
- [x] Traduction du refus en message clair dans chaque contrôleur, dont les réponses JSON ; liste des refus pour les opérations groupées (EF-06).
- [x] Import : écritures closes signalées dès la prévisualisation et non sélectionnables.
- [x] `Comptes_model` : code et section figés si le compte a des écritures closes (EF-08) ; champs désactivés et raison affichée dans le formulaire.
- [x] Mode RAN limité aux écritures de 2024 dans les formulaires et le modèle (EF-40).
- [x] Test d'architecture : aucune écriture dans `ecritures` hors du modèle.

### Tests

- PHPUnit : création, modification et suppression le jour du gel, la veille et le lendemain ; entrée et sortie de la période close ; section de l'écriture différente de la section active ; aucune section active ; section sans date de gel ; changement de code refusé, changement de nom accepté ; pointage accepté sur une écriture close ; fusion de membres sur un exercice clos.
- PHPUnit : mode RAN activé, une écriture de 2025 ou un vol en période close restent refusés.
- HTTP : import mêlant écritures ouvertes et closes ; facturation d'un vol en période close ; suppression groupée avec un seul refus, rien n'est supprimé.
- HTTP et Playwright : message de refus visible à la saisie et à la suppression ; HTTP seul pour l'import.

### Validation

- [x] Critères de succès 1 et 2 du PRD.
- [x] Temps d'enregistrement d'une écriture sans différence perceptible (ENF-02) : le verrou ajoute moins de 0,1 ms.
- [x] Parcours courants inchangés : facturation d'un vol, paiement en ligne, rapprochement, bar.

## 5. Lot 2 — Clôture, réouverture, historique

### Réalisation

- [x] Migration : `clotures.statut` et colonnes d'audit, `clotures_historique`, `ecritures.cloture_id`. `down()` supprime les lignes `retiree`.
- [x] `Clotures_model` : seules les clôtures en vigueur donnent la date de gel ; suppression de la sous-requête d'`Ecritures_model`.
- [x] `Cloture_exercice` : clôture, réouverture, changement de date de gel ; verrou exclusif de la section.
- [x] Fusion de membres : une seule transaction, le déplacement des écritures validait le début de la fusion.
- [x] Écran de clôture : montants au 31/12, refus sans section, exercice non terminé ou compte manquant.
- [x] Écran de réouverture : motif obligatoire, avertissement, liste exacte des écritures supprimées, anciennes clôtures comprises.
- [x] Écran des dates de gel : motif obligatoire, passage par `Cloture_exercice`.
- [x] Écran d'historique.
- [x] Saisies RAN inscrites dans l'historique.
- [x] Test d'architecture étendu à `clotures` et à ses tables.

### Tests

- PHPUnit : charges et produits à zéro après clôture ; clôturer puis rouvrir redonne les soldes de départ ; seul le dernier exercice se rouvre ; ancienne clôture reconnue par son libellé ; date de gel précédente rétablie.
- HTTP : panne à chaque étape de la clôture et de la réouverture, état initial conservé ; double envoi du formulaire, une seule clôture ; écriture saisie pendant une clôture, soit antérieure et prise en compte, soit refusée.
- HTTP : droits de clôture, de réouverture et de changement de date de gel inchangés.
- Playwright : un seul parcours pour les lots 1 à 4, `compta-exercices-clos.spec.js`.

### Validation

- [x] Critères de succès 3 et 4 du PRD.
- [x] Migration appliquée puis annulée sur une base contenant des clôtures, données d'origine identiques.
- [x] Essai par un super-trésorier sur une section de test.

## 6. Lot 3 — Photographie et contrôle

### Réalisation

- [x] Migration : `clotures_soldes`, `clotures_ecarts`, `clotures.photo_apres_coup` ; photographie de la dernière clôture de chaque section.
- [x] Soldes de tous les comptes à une date, en une requête groupée.
- [x] Photographie dans la clôture et le changement de date de gel.
- [x] `Controle_clotures`, page dans les vérifications de la base : résultat par section, détail des écarts, mention « établie après coup ».
- [x] Clôture bloquée en cas d'écart ; acceptation motivée par l'administrateur du club.
- [x] Nouvelle clôture : soldes changés depuis la précédente (EF-19).
- [x] Adaptation des photographies par la fusion de membres et la saisie RAN.

### Tests

- PHPUnit : photographie égale aux soldes affichés par la balance ; écriture close modifiée, ajoutée ou supprimée directement en base, écart exact signalé ; compte apparu ou disparu ; contrôle sans effet sur les données ; valeurs d'origine consultables après acceptation ; contrôle conforme après une fusion et après une saisie RAN.
- HTTP : acceptation d'un écart refusée au trésorier et sans motif.
- HTTP : écart affiché, clôture bloquée, acceptation, clôture possible.

### Validation

- [x] Critères de succès 5 et 7 du PRD.
- [x] Contrôle en moins de 5 s pour 50 000 écritures (ENF-03) : page affichée en 0,11 s pour 27 000 écritures et quatre sections.
- [x] Contrôle conforme sur gvv.net pour toutes les sections.

## 7. Lot 4 — Écriture inverse

### Réalisation

- [x] Migration : `ecritures.annule_id`, unique.
- [x] Action « Annuler par une écriture inverse » sur une écriture close, dans le journal, la fiche et le message de refus.
- [x] Formulaire prérempli, avertissement sur le résultat de l'exercice en cours, puis proposition de saisir l'écriture correcte.
- [x] Lien entre les deux écritures, dans les deux sens.
- [x] Refus pour une écriture déjà annulée ou une écriture de clôture.

### Tests

- PHPUnit : soldes de l'exercice clos inchangés, effet nul après annulation ; seconde annulation refusée, puis possible si l'écriture inverse est supprimée ; écriture de clôture refusée ; date close refusée ; supprimer l'achat d'origine ne supprime pas l'écriture inverse.
- HTTP : trésorier d'une autre section refusé.
- HTTP et Playwright : du refus de suppression à l'écriture corrigée.

### Validation

- [x] Critère de succès 6 du PRD.

## 8. Lot 5 — Mise en service

- [x] Suites PHPUnit et Playwright complètes. Échecs restants, hors de ce projet : numéros de membre (7 tests PHPUnit), et tests Playwright qui supposent des vols dans l'année en cours.
- [x] Avant la livraison : bilan, résultat et balance de chaque exercice clos exportés sur gvv.net, puis comparés après migration (critère 8).
- [ ] Sauvegarde, puis déploiement en production par vos soins ou avec votre accord explicite.
- [ ] En production : contrôle lancé une première fois, résultat examiné avec le trésorier.
- [ ] Restauration d'une sauvegarde antérieure, puis migration, sur gvv.net.
- [ ] Mode RAN désactivé en production, sauf besoin.

## 9. Documentation utilisateur

Dans `doc/users/fr/07_comptabilite.md`, avec le lot concerné :

- [x] Lot 1 : ce que bloque une date de gel, et pourquoi.
- [x] Lot 2 : clôturer un exercice, le rouvrir, lire l'historique.
- [x] Lot 3 : lire le contrôle et réagir à un écart.
- [x] Lot 4 : corriger une erreur d'un exercice clos, avec un exemple chiffré.

## 10. Risques

| Risque | Parade |
|---|---|
| Un parcours courant refusé à tort après le lot 1 | Tests des parcours courants ; message donnant date et section |
| Une opération qui dépendait d'une validation intermédiaire | Lot 0 livré seul, avant le verrou |
| Attente ou blocage entre saisies et clôture | Verrou exclusif réservé à la clôture, transaction courte |
| Photographie initiale prise sur un exercice déjà altéré | Mention « établie après coup » ; comparaison avec les bilans approuvés, à faire par le trésorier |
| Retour à l'ancien code après une réouverture | `down()` obligatoire avant le retour (conception §9) |

## 11. Après l'exercice 2027

- [ ] Retirer le mode RAN : réglage, saisie, bandeau, tests et section 6.7 du PRD.
