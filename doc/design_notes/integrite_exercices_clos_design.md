# Conception : intégrité des exercices clos

*Statut : validé — 2027-01-02. Exigences : [PRD](../prds/integrite_exercices_clos_prd.md). Plan : [plan](../plans/integrite_exercices_clos_plan.md).*

## 1. Vue d'ensemble

Aujourd'hui, chaque écran contrôle la date de gel, ou l'oublie. La conception place le verrou dans le modèle des écritures, seul point d'écriture de la table `ecritures`.

![Composants](diagrams/integrite_exercices_clos_composants.png)

*Conventions des diagrammes : [PlantUML dans GVV](../development/plantuml_conventions.md#composants).*

* **`Ecritures_model`** : seul à écrire dans `ecritures`. Applique le verrou.
* **`Clotures_model`** : seul à connaître la date de gel. Conserve photographies et historique.
* **`Cloture_exercice`** : enchaîne les étapes d'une clôture, d'une réouverture ou d'un changement de date de gel.
* **`Controle_clotures`** : compare les photographies aux soldes recalculés. Ne corrige rien.
* **`Transaction_metier`** : garantit le tout ou rien (§3).

Les contrôles des formulaires restent, pour prévenir l'utilisateur plus tôt. Ils ne portent plus la garantie.

## 2. Données

![Schéma](diagrams/integrite_exercices_clos_schema.png)

*Conventions des diagrammes : [PlantUML dans GVV](../development/plantuml_conventions.md#entité-association).*

* **`clotures`** : une ligne n'est plus supprimée à la réouverture, elle passe à `retiree`. La date de gel d'une section est la plus récente des lignes `en_vigueur`. Toutes les lectures passent par `Clotures_model`, y compris la sous-requête aujourd'hui écrite dans `Ecritures_model`.
* **`clotures_soldes`** : la photographie. Code et nom du compte sont recopiés. `compte_id` n'est pas une clé étrangère : la photographie survit au compte.
* **`clotures_historique`** : clôture, réouverture, changement de date de gel, écart accepté, fusion, saisie RAN. Aucune ligne n'est modifiée ni supprimée.
* **`clotures_ecarts`** : valeurs avant et après, quand une opération autorisée change une photographie. Les valeurs d'origine restent ainsi consultables (EF-27).
* **`ecritures.cloture_id`** : rattache les écritures de clôture (EF-15). Vide pour les anciennes, reconnues par leur libellé (EF-38).
* **`ecritures.annule_id`** : dans l'écriture inverse, désigne l'écriture annulée. L'unicité interdit une seconde annulation ; supprimer l'écriture inverse la rend de nouveau possible (EF-34).

## 3. Tout ou rien

**Le mécanisme actuel ne protège pas.** Dans CodeIgniter 2, `trans_start()` ne compte pas le premier niveau. Une transaction ouverte dans une autre valide donc tout ce qui précède. `create_ecriture()` ouvre la sienne : l'entourer d'une transaction, comme le font `change_ecriture()` et le mode RAN, ne permet aucun retour en arrière.

`system/` n'étant pas modifiable, `Transaction_metier` exécute un traitement en tenant elle-même le niveau d'imbrication : seul le niveau le plus externe valide ou annule. Une exception ou une erreur SQL, à n'importe quel niveau, annule l'ensemble. Le code existant qui appelle `trans_start()` fonctionne à l'intérieur sans changement.

**Effets hors de la base** : la suppression d'un fichier joint ne s'annule pas. `Transaction_metier::apres_validation()` la reporte après la validation, et l'oublie si l'opération est annulée.

**Attention aux tests** : la base simulée de `integration_bootstrap.php` compte correctement les niveaux et masque ce défaut. L'atomicité se vérifie donc avec le vrai pilote, par des tests HTTP.

## 4. Verrou

* Chaque création, modification ou suppression passe par une même vérification, avec l'ancienne date et la nouvelle, pour la section de l'écriture et celles de ses deux comptes. Une écriture sans section, ou rattachée à une autre, change en effet les soldes de ces comptes.
* Un refus lève une exception dédiée, qui porte la date de gel, la section et l'écriture. Une valeur de retour pourrait être ignorée par l'appelant ; une exception annule aussi toute l'opération en cours (EF-06). Chaque contrôleur la traduit en message.
* **Accès simultanés** : une écriture prend un verrou partagé sur la ligne de sa section, une clôture un verrou exclusif. Aucune écriture ne peut se glisser dans un exercice pendant sa clôture, et deux clôtures ne peuvent pas se croiser (EF-14).
* **Opérations sans effet sur les soldes** (EF-07) : pointage et anonymisation des libellés ont leurs propres méthodes, qui n'acceptent ni date, ni compte, ni montant.
* **Comptes** : `Comptes_model` refuse de changer le code ou la section d'un compte ayant des écritures closes (EF-08). `Plan_comptable_model` refuse de renommer un code utilisé par un tel compte, car la base reporterait le changement sur le compte.
* **Garantie dans le temps** (ENF-01) : un test d'architecture interdit d'écrire dans `ecritures` hors de `Ecritures_model`, et dans `clotures` et ses tables hors de `Clotures_model`. Il suit le modèle de `ReservationsSingleWritePointTest`. Les migrations en sont exclues.

## 5. Clôture et réouverture

![Clôture](diagrams/integrite_exercices_clos_cloture.png)

*Conventions des diagrammes : [PlantUML dans GVV](../development/plantuml_conventions.md#séquence).*

* La clôture est d'abord créée `retiree`, donc sans effet. Ses écritures lui sont rattachées, puis elle passe `en_vigueur` : elles n'ont pas besoin d'exception au verrou.
* **Ordre des exercices** : seul le premier exercice ouvert d'une section peut être clos ; une section jamais close commence par l'exercice terminé de son choix.
* **Verrou de la section** : il est pris avant toute lecture. Une seconde demande, qui attendait, voit ainsi la clôture faite par la première et la refuse.
* **Réouverture** : la clôture passe à `retiree`, puis ses écritures sont supprimées, dans la même transaction. La période est alors ouverte et la suppression suit le chemin normal. Le pointage n'empêche pas de supprimer une écriture de clôture. Si la clôture précédente n'a pas de photographie, elle en reçoit une, « établie après coup ».
* **Ancienne clôture** : les écritures reconnues par leur libellé sont affichées. La confirmation porte sur cette liste exacte ; si elle a changé entre-temps, la réouverture est refusée.
* **Nouvelle clôture du même exercice** : la comparaison se fait avec la dernière photographie `retiree` de même section et de même date (EF-19).
* **Écran des dates de gel** : il n'écrit plus directement et passe par `Cloture_exercice`. Seule la dernière date se change ou se supprime. La changer retire l'ancienne ligne et en crée une autre, ce qui conserve sa photographie. Une date liée à des écritures de clôture ne se change que par la réouverture (EF-20).

## 6. Photographie et contrôle

* Photographie et recalcul viennent de la même requête groupée, qui calcule tous les comptes à la fois (11 ms pour 27 000 écritures sur le poste de développement).
* La photographie contient les comptes de la section, toutes écritures confondues, comme la balance.
* Un compte absent de la photographie mais mouvementé dans la période close est un écart, comme l'inverse.
* **Opérations qui adaptent une photographie** : fusion de membres, saisie RAN, écart accepté. Chacune se fait dans sa transaction et écrit une ligne d'historique avec les valeurs avant et après. Fusion et saisie RAN ajoutent des montants sans recalculer la photographie : un écart antérieur reste visible.
* **Écart accepté** : l'acceptation porte sur les écarts affichés. S'ils ont changé entre-temps, elle est refusée.
* **Fusion** : `Membres_fusion_model` utilise une méthode dédiée d'`Ecritures_model`, limitée à deux comptes de même code et de même section. Dans la photographie, les totaux du compte source sont ajoutés à ceux du compte de destination.

## 7. Écriture inverse

* L'écriture inverse est une création ordinaire, soumise au verrou, avec `annule_id` renseigné.
* Le lien affiché dans les deux sens se lit dans `annule_id` seul.
* Elle n'est pas rattachée à l'achat d'origine : sinon, modifier ou supprimer cet achat la supprimerait.

## 8. Mode RAN

* L'exception au verrou est un paramètre interne d'`Ecritures_model`, utilisé par la seule saisie rétrospective. Il n'est accepté que pour une création datée de 2024 et si le mode est activé.
* Aujourd'hui, activer le mode lève aussi le contrôle de date des formulaires pour toute date, vols et achats compris. Ce contournement est limité aux écritures de 2024 (EF-40).
* Le code propre au mode reste groupé, pour être retiré d'un bloc après l'exercice 2027 (EF-39).

## 9. Mise en service

* La migration crée les tables et colonnes, marque `en_vigueur` les clôtures existantes et photographie la dernière de chaque section, avec `photo_apres_coup`. Elle ne modifie aucune écriture existante.
* **Retour en arrière** : l'ancien code ignore `statut` et verrait comme closes les périodes rouvertes. Le `down()` supprime donc les lignes `retiree`.
* **Restauration d'une sauvegarde ancienne** : la migration s'applique comme à une mise à jour.

## 10. Choix écartés

| Option | Raison |
|---|---|
| Déclencheurs dans la base | Contournement difficile, mais messages pauvres, restaurations et migrations plus fragiles |
| Soldes de clôture comme base de calcul | Aucun gain utile, et une photographie fausse fausserait les bilans |
| Chaînage des écritures par empreinte | Détecte aussi les changements de libellé, mais complique fusion et réouverture |
| Corriger les transactions dans `system/` | Cœur de CodeIgniter, non modifiable ; effet sur toute l'application |
