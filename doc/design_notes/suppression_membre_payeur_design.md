# Conception : suppression du membre payeur

*Statut : brouillon — 2026-12-19. Exigences : [PRD](../prds/suppression_membre_payeur_prd.md). Plan : [plan](../plans/suppression_membre_payeur_plan.md).*

## 1. Situation actuelle

Deux colonnes de `membres` rattachent un membre au compte d'un autre :

* **`membre_payeur`** (clé étrangère vers `membres.mlogin`) : mécanisme en vigueur depuis la migration 053. Le payeur est résolu à chaque recherche de compte, dans la section de la dépense.
* **`compte`** (identifiant de compte) : ancien rattachement direct. La migration 053 devait la supprimer ; elle est restée et reste remplie pour les mêmes familles. Elle sert encore de drapeau dans la création d'un membre (« compte déjà fourni, ne pas en créer ») et la facturation la suit encore : un achat, ou un vol planeur facturé selon les règles ACES, est débité sur le compte qu'elle désigne.

La résolution du payeur est concentrée dans `comptes_model` :

* `compte_pilote()` : compte d'un membre dans une section ;
* `get_pilote_comptes()` : comptes d'un membre, toutes sections (tableau de bord) ;
* `has_compte_in_section()`.

Elle est complétée par trois usages dispersés :

* la redirection vers le compte du payeur après un achat (`achats`) ;
* le compte des tickets sur la fiche membre ;
* la propagation lors d'une fusion ou d'un renommage de membre.

## 2. Principe

Un membre n'est plus jamais résolu vers le compte d'un autre. Les trois méthodes de `comptes_model` cherchent le compte du membre lui-même, et les usages dispersés disparaissent. Il n'y a pas de nouveau composant : la suppression simplifie l'existant.

Aucun compte n'est ouvert par la suppression : la règle d'ouverture des comptes (création du membre, gestion des rôles) s'applique désormais à tous les membres sans exception.

## 3. Migration

* Avant toute suppression, la migration écrit au journal chaque rattachement existant (membre, payeur, compte). Elle en garde ainsi la trace sans table supplémentaire.
* Elle retire ensuite la clé étrangère et l'index de `membre_payeur`, puis les colonnes `membre_payeur` et `compte`.
* Son `down` recrée les colonnes vides, avec leur index et leur clé étrangère. Les anciens rattachements ne sont récupérables que depuis une sauvegarde : c'est voulu, puisqu'ils ne doivent plus servir.
* Les écritures et les comptes ne sont pas touchés.

## 4. Effets dans le code

| Usage | Après |
|---|---|
| `comptes_model` : `compte_pilote`, `get_pilote_comptes`, `has_compte_in_section` | Compte du membre lui-même uniquement |
| `achats` : retour sur le compte du payeur après un achat | Retour sur le compte du membre |
| Fiche membre : champ, sélecteur, compte des tickets | Retirés ; tickets sur le compte du membre |
| Création d'un membre : drapeau `compte` | Comptes créés s'ils n'existent pas, sans drapeau |
| Facturation (`Facturation`, `Facturation_aces`, vols planeur à facturer) : débit sur le compte désigné par `compte` | Débit sur le compte du pilote |
| Fusion et renommage de membres | Plus de propagation du payeur |
| Métadonnées, textes (fr, en, nl), aperçu de fusion | Champ retiré |

## 5. Tests

* **Migration** (base réelle) :
  * colonnes absentes après la montée, présentes et vides après la descente ;
  * soldes des comptes inchangés.

  La base de test étant déjà au niveau de la migration, les colonnes n'existent plus et ne contiennent rien à préserver : le test redescend, crée ses propres rattachements, remonte, et laisse toujours la base remontée.
* **Comptes** : un membre dont la fiche désignait un payeur est résolu vers son propre compte.
* **Parcours** (Playwright) : la fiche membre ne propose plus de payeur ; un membre voit ses propres comptes et sa carte de cotisation.
* **Tests existants à adapter :**
  * `ComptesModelSectionTest` (résolution par le payeur) ;
  * `MembresFusionTest` (propagation du payeur) ;
  * `RestaurationAncienneSauvegardeTest` (rejoue la migration 053 sur une ancienne sauvegarde ; il doit rester valide une fois les colonnes supprimées).
