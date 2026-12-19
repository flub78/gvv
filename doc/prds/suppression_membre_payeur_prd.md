# PRD : suppression du membre payeur

*Statut : brouillon — 2026-12-19. Conception : [suppression du membre payeur](../design_notes/suppression_membre_payeur_design.md). Plan : [plan](../plans/suppression_membre_payeur_plan.md).*

## 1. Contexte

La fiche d'un membre peut désigner un « membre payeur » : les vols, achats et cotisations de ce membre sont alors débités sur le compte d'un autre membre, typiquement un parent ou un conjoint.

Ce mécanisme date de l'époque où chaque membre n'avait qu'un compte. Depuis les sections, chaque membre a un compte par section où il est actif, et le payeur est cherché dans la section de la dépense. Le mécanisme ne fonctionne donc que si le payeur a un compte dans chaque section où vole la personne qu'il paie, ce que rien ne garantit :

* une conjointe active en section Avion dont le payeur n'a pas de compte Avion ne peut pas y être facturée ;
* la carte « Payer ma cotisation » se fonde sur la personne connectée, alors que les comptes affichés et débités sont ceux du payeur : selon la session utilisée, une cotisation ne peut plus être payée ;
* le payeur ne peut pas régler la cotisation de la personne qu'il paie.

Les trésoriers n'utilisent plus ce mécanisme : ils ouvrent un compte par personne, même quand les parents paient plusieurs comptes. Une seule personne encore active dépendait d'un payeur ; ses comptes ont été ouverts à la main. Les autres fiches concernées sont inactives depuis plusieurs années.

## 2. Objectifs

* Une personne, un compte par section où elle est active : chaque dépense est débitée sur le compte de la personne qui l'engage.
* Plus aucune dépense ni cotisation ne peut échouer faute de compte du payeur.

## 3. Périmètre

### 3.1 Inclus

* Le retrait du champ « Membre payeur » de la fiche membre et de tous ses effets.
* Le retrait de l'ancien rattachement direct d'un membre au compte d'un autre membre, encore présent dans les données.

### 3.2 Exclus

* L'ouverture de comptes pour les membres qui avaient un payeur : la seule personne active est déjà traitée, les membres inactifs ne sont pas refacturés.
* Le transfert des soldes et de l'historique : les écritures passées restent sur le compte du payeur.
* Un moyen pour un membre de payer depuis son compte les dépenses d'un autre membre.

## 4. Exigences

* La fiche membre ne propose plus de membre payeur.
* Vols, achats, tickets et cotisations d'un membre sont débités sur son propre compte de la section concernée.
* Le tableau de bord d'un membre présente ses propres comptes.
* Un membre qui n'a pas de compte dans la section d'une dépense est traité comme tout membre sans compte.
* Les anciens rattachements sont supprimés des données. Les écritures passées et les soldes ne changent pas.

## 5. Critères de réussite

* Aucune fiche membre ne désigne plus de payeur ni le compte d'un autre membre.
* Un membre dépense et paie sa cotisation sur son propre compte, depuis sa propre session.
* Les soldes de tous les comptes sont inchangés par la suppression.
