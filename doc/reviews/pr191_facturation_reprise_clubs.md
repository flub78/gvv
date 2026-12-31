# Revue de code — PR #191 : facturation configurable, reprise des clubs

*2026-12-30. Branche `feature/facturation-reprise-clubs`, `a7281664`.*

**Périmètre.** Le code propre à la PR 191 (34 fichiers), relu en entier.
Comme elle termine la pile 182 à 191, la revue couvre aussi le cœur de la
facturation configurable : bibliothèques `Grilles_*` et
`Facturation_configurable`, contrôleurs, modèles, migrations 203 à 207,
éditeur JavaScript.

**Non relus en détail** : `Grilles_reprise`, les traductions, le guide
utilisateur, les tests Playwright.

## Bilan

Le moteur, la validation et l'accès aux données sont bien séparés, le
vocabulaire est fermé, et les saisies sont échappées à l'affichage. Les tests
relancés passent : 881 unitaires, et 78 MySQL sur la facturation, les
catégories et les rôles. Les suites complètes n'ont pas été relancées.

Un défaut est à corriger avant la bascule d'un club : modifier un vol peut lui
faire perdre sa facturation. Il existait déjà avec les modules historiques.

## Problèmes, par criticité décroissante

### 1. Modifier un vol peut supprimer sa facturation — élevé, reproduit

`Vols_avion_model::update()` et `Vols_planeur_model::update()` suppriment les
achats du vol, l'enregistrent, puis le refacturent. `verifie_facturable()`
est appelée avant, pour refuser un vol « avant de perdre la facturation en
place ». Mais elle ne contrôle que la grille : un produit sans tarif à la date
du vol n'est découvert qu'ensuite, par `Achats_model::create()`.

Reproduit avec un vol avion facturé (2 achats), dont la date est ramenée avant
le premier tarif :

| | Achats | Date du vol |
|---|---|---|
| avant | 2 | 2098-06-15 |
| après le refus | **0** | **2089-06-15** |

L'écran affiche une erreur, mais le vol est modifié et n'est plus facturé. Le
code du planeur suit le même ordre ; il n'a pas été essayé. À la création, le
cas est traité : le vol est supprimé si sa facturation échoue.

**Correction proposée** : simuler la facturation dans
`verifie_facturable()` (`simuler_vol_avion()` et `simuler_vol_planeur()`
existent et refusent un tarif absent), dans la classe `Facturation` pour
couvrir aussi les modules historiques. Le vol planeur reçu du formulaire n'a
pas les données de la machine qu'attendent ces modules : elles sont à ajouter.
Une transaction autour de `update()` protégerait en plus des autres échecs.

### 2. Grilles communes : un produit d'une seule section est accepté — moyen, reproduit

Pour une configuration commune, `Grilles_tarifaires_model::connus()` renvoie
les produits de toutes les sections. À la facturation, `get_tarif()` ne
cherche que dans la section active.

Une grille commune citant un produit propre à une autre section est donc
activée sans erreur, puis chaque vol concerné est refusé. Combiné au
problème 1, un vol existant perd sa facturation.

**Correction proposée** : signaler, avant l'activation, les produits absents
d'une section qui a ce type de vols. Un avertissement plutôt qu'un refus : la
ligne peut ne viser que les machines d'une section.

### 3. Un enregistrement en échec est annoncé comme réussi — moyen

- `Grilles_tarifaires_model::modifier_brouillon()` ignore le résultat de
  `trans_complete()` et renvoie toujours `TRUE`. Si une requête échoue, tout
  est annulé et l'écran affiche « enregistré ».
- `Types_vol_model` et `Categories_facturation_model` : `creer()`,
  `modifier()` et `affecter()` ne contrôlent pas non plus la requête.

`db_debug` vaut `FALSE` dans la configuration d'exemple : rien d'autre ne
signale l'erreur. Constaté à la lecture, non reproduit.

**Correction proposée** : lever une exception, comme `activer()`.

### 4. Quota d'heures et vol payé par un tiers — à décider

Le quota est calculé sur les achats au nom du pilote. Un vol payé à 100 % par
un autre n'y entre jamais, et un vol partagé n'y entre que pour moitié : le
forfait dure alors plus longtemps que prévu. Le module CPTA fait le même
calcul, c'est donc une équivalence voulue. À faire confirmer par CPTA, et à
écrire dans la conception.

### 5. Modification simultanée d'un brouillon — faible

`enregistrer()` compare l'empreinte avant le verrou `FOR UPDATE` posé par
`modifier_brouillon()`. Deux enregistrements au même instant passent tous les
deux, et le premier est perdu sans message.

**Correction proposée** : passer l'empreinte à `modifier_brouillon()` et la
comparer sous le verrou.

### 6. Code mort autour des autorisations — faible

Le retrait de l'écran « Règles d'accès aux données » laisse :

- `Gvv_Authorization::can_access_data()` et `can_edit_row()`,
  `Gvv_Controller::can_edit_row()` : aucun appelant hors des tests ;
- `Authorization_model` : `get_`, `add_` et `remove_data_access_rule(s)`, et
  la table `data_access_rules` ;
- `views/authorization/role_form.php` (le contrôleur charge `bs_role_form`)
  et `bs_user_roles.php.backup` ;
- `Authorization::edit_role()` et `delete_role()` : aucun lien n'y mène.

Des règles que rien n'applique donnent une fausse impression de protection.

**Correction proposée** : supprimer les deux vues tout de suite ; décider à
part du reste, qui demande une migration.

### 7. Duplication — faible

- `abbeville_avion_ulm.csv` et `cpta_avion.csv` sont identiques à l'octet
  près. Un seul fichier « avion générique » suffirait, sauf si l'on tient à un
  fichier par club.
- `module_facturation()` est copiée dans les deux modèles de vols.
- `_afficher()` et `_retour()` sont presque identiques dans les trois
  contrôleurs, et `executer()` dans les cinq migrations. Pour les migrations,
  c'est acceptable : chacune doit rester autonome.
- Le bouton de retrait d'un justificatif est écrit deux fois dans
  `views/compta/bs_formView.php` (lignes 317 et 346).

### 8. Texte non protégé dans du JavaScript — faible

Aux mêmes lignes 317 et 346, `gvv_confirm_remove_file` est placé tel quel dans
une chaîne JavaScript entre apostrophes. Les trois traductions actuelles n'en
contiennent pas ; une apostrophe ajoutée plus tard casserait la page.
`js_str()` est déjà utilisée ligne 395. De plus, l'infobulle du bouton est une
question (« Êtes-vous sûr… ») : un libellé « Retirer » serait plus juste.

### 9. Accessibilité de l'éditeur — faible

Dans `grilles_tarifaires.js`, les listes « source », « produit »,
« quantité » et « facturé à » n'ont ni étiquette ni `aria-label`, au
contraire des champs voisins.

### 10. Requêtes répétées — faible

- `Types_vol_model::publier()` ajoute deux requêtes à chaque page de GVV.
- `Grilles_tarifaires::_peut_modifier()` relit les sections pour chaque
  version commune affichée, si l'utilisateur n'est pas super-trésorier.

Sans effet sensible avec les volumes actuels ; non mesuré.

### 11. Modification refusée : le lien avec l'événement du vol est perdu — moyen

`pre_update()` des contrôleurs de vols supprime l'événement associé au vol
(qualification, premier vol…) avant `update()`. Si la modification est
ensuite refusée, l'événement est déjà supprimé. Le défaut existait avant la
PR.

Pour un vol planeur, `pre_update()` supprimait aussi les achats : la première
correction du problème 1, faite dans le modèle, ne suffisait donc pas à
l'écran. Reproduit en modifiant un vol par le formulaire.

**Correction** : `pre_update()` est retirée des deux contrôleurs. Les
événements sont remplacés dans `post_update()`, une fois le vol modifié, et
`update()` s'occupe déjà de la facturation.

### 12. Avertissement PHP du module générique — faible

`Facturation::facture_vol_avion()` lit `$tarif_dc_info['prix']` sans vérifier
qu'un tarif de double commande existe à la date du vol (lignes 359 et 411 de
la version relue).

### 13. Vol ULM ou remorqueur : qualification perdue à la modification — moyen

La fiche d'un vol avion propose les qualifications de la section active
(`vols_avion.php:269`), mais ne recoche que celles de l'activité 3
(`vols_avion.php:881`). Dans une autre section, une qualification déjà
enregistrée apparaît donc décochée, et elle est supprimée dès que l'on
enregistre le vol. Constaté dans la section Planeur en écrivant le test du
problème 11 ; le défaut existait avant la PR.

La base de test contient 12 qualifications avion liées à des vols de la
section Planeur, où la fiche ne les affichait pas du tout. De plus, après un
refus, la fiche (avion et planeur) revenait avec toutes les cases décochées :
corriger puis enregistrer supprimait aussi les qualifications.

**Correction** : la fiche d'un vol avion affiche, cochées, toutes les
qualifications que le vol porte déjà, en plus de celles de la section. Après
un refus, les fiches avion et planeur gardent les cases telles que cochées.

## Points vérifiés sans anomalie

- **Droits** : toutes les écritures des trois contrôleurs passent par POST ;
  la section est contrôlée avant de créer, d'enregistrer, d'activer, de
  retirer ou de supprimer ; l'import est réservé à l'administrateur.
- **Affichage** : messages, libellés, noms et données de l'éditeur sont
  échappés ; le JavaScript n'utilise pas `innerHTML`.
- **Fichiers CSV** : taille et nombre de lignes bornés, formules de tableur
  neutralisées, rien n'est enregistré avant confirmation.
- **Produit de remplacement** : conservé à l'enregistrement et à l'import,
  avec un test.
- **Icônes** : plus aucune référence à `eye.png`, `email.png` ou
  `delete.png` ; le lien de courriel échappe l'adresse.

## Suivi des corrections

| # | Problème | Criticité | État |
|---|---|---|---|
| 1 | Facturation perdue à la modification d'un vol | élevée | fait : facturation simulée avant la modification, pour tous les modules (voir aussi 11) ; tests PHPUnit et Playwright, avion et planeur |
| 2 | Produit d'une autre section dans une grille commune | moyenne | fait : avertissement dans l'éditeur ; tests PHPUnit et Playwright |
| 3 | Échec d'enregistrement annoncé comme réussi | moyenne | fait : exception dans les modèles, message à l'écran ; test avec une base en panne |
| 4 | Quota et vol payé par un tiers | à décider | question à poser à CPTA |
| 5 | Modification simultanée d'un brouillon | faible | fait : empreinte comparée sous le verrou ; test |
| 6 | Code mort des autorisations | faible | fait pour les deux vues ; à discuter pour le reste |
| 7 | Duplication | faible | fait pour le bouton de retrait ; à discuter pour le reste |
| 8 | Texte non protégé dans du JavaScript | faible | fait : `js_str()`, libellé « Retirer ce fichier » |
| 9 | Étiquettes de l'éditeur | faible | fait, critères compris ; test Playwright |
| 10 | Requêtes répétées | faible | à surveiller |
| 11 | Événement perdu si la modification est refusée | moyenne | fait : remplacé après la modification ; test Playwright |
| 12 | Avertissement PHP du module générique | faible | fait ; test PHPUnit |
| 13 | Qualification perdue à la modification d'un vol ULM ou remorqueur | moyenne | fait ; test Playwright |
