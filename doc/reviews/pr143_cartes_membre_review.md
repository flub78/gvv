# Revue de code — PR #143 : cartes de membre (année, export/import avec fonds, copie, photo EXIF)

- **Branche** : `feature/cartes-membre-annee-export-fonds`
- **Date** : 2026-12-20
- **Périmètre** : `git diff main..HEAD` — contrôleur `cartes_membre.php`,
  modèle `cartes_membre_model.php`, vue `cartes_membre/bs_config.php`,
  bibliothèques `Cartes_membre_pdf.php` et `Banniere_club.php`, fichiers de
  langue, tests PHPUnit et Playwright.

## Synthèse

Le changement est ciblé et testé : l'aller-retour export/import, la copie et
le redressement des photos sont couverts, et les tests nettoient ce qu'ils
créent. Le chemin d'un fond relu en base est identique au chemin écrit : le
remplacement d'un fond ne supprime donc pas le fichier qu'on vient d'écrire
(vérifié sur gvv.net).

Le point le plus sérieux existait déjà avant la PR, mais elle l'expose davantage.
La mise en page importée n'est validée qu'en surface, alors que l'export a
désormais vocation à circuler entre saisons et entre instances.

## Problèmes relevés

### 1. Mise en page importée non validée : affichage sans échappement et plantages — *existant, aggravé*

`import_config()` vérifie seulement que `recto` et `verso` sont des tableaux,
puis enregistre le reste tel quel. Ensuite :

- `bs_config.php` réaffiche `x`, `y`, `size`, `width` des champs sans
  `htmlspecialchars` (lignes 266-300 et 340-342). Un fichier JSON reçu d'un
  autre club peut injecter du HTML ou du script dans la page de l'administrateur
  qui l'importe.
- `rgb_to_hex()` attend un tableau de trois entiers : une couleur mal formée
  provoque une erreur fatale et une page tronquée. La génération PDF est
  exposée de la même façon (police inconnue, clés manquantes).
- La seule issue est alors « Réinitialiser au défaut ».

**Correction proposée** : normaliser la mise en page à l'import, avec les mêmes
règles que `_parse_layout_from_post()` (nombres convertis, couleur `[r,g,b]`
bornée, police et alignement pris dans une liste blanche, texte converti en
chaîne). Rejeter le fichier avec la cause si une face est inexploitable, et
échapper toutes les valeurs dans la vue.

### 2. Échecs d'écriture non détectés : message de succès à tort — *important*

`_save_fond_contenu()`, comme `save_layout()` qui existait déjà, ignore le
retour de `file_put_contents()`. Si le dossier `configuration/` n'est pas
accessible en écriture à www-data (le cas s'est déjà produit pour
`uploads/photos`), la référence est quand même enregistrée en base et
l'utilisateur lit « Configuration importée ». La carte sort ensuite sans fond.
Cela contredit la règle « ne jamais rejeter une action silencieusement ».
L'import peut aussi rester à moitié fait : mise en page écrite, fond non écrit.

**Correction proposée** : tester le retour des écritures et renvoyer une
erreur `ecriture` avec un message. Écrire les fonds avant la mise en page,
pour qu'un échec ne laisse rien de modifié.

### 3. `_flash_result()` couple tous les messages d'erreur à `$year - 1` — *mineur*

`sprintf($message, $year - 1)` est appliqué à toutes les erreurs, alors que
seule `copy_empty` utilise l'année. Un nouveau code d'erreur absent de
`$errors` produirait un avertissement « undefined index » et un message vide.

**Correction proposée** : passer l'année source avec le résultat, ou formater
seulement le message `vide`, et prévoir un message par défaut.

### 4. Photo JPEG toujours ré-encodée — *mineur*

Dans `render_photo_cropped()`, une photo JPEG passe toujours par GD et est
ré-encodée (qualité 92), même si elle est déjà droite et au bon format.
L'effet est une légère perte de qualité et du temps de calcul en plus pour
un lot de cartes. Les photos sont limitées à 1600 px à l'envoi : il n'y a pas
de risque mémoire.

**Correction proposée** : lire l'orientation d'abord, et insérer le fichier
directement quand elle vaut 1 et que le format convient.

### 5. Dépendance de `Cartes_membre_pdf` vers `Banniere_club` — *mineur*

Le redressement EXIF est réutilisé, ce qui évite de le dupliquer. En
contrepartie, la bibliothèque PDF des cartes charge la bibliothèque de la
bannière pour une fonction purement graphique.

**Correction proposée** : à terme, déplacer `redresser()` dans un helper
d'images commun. Ce n'est pas bloquant.

### 6. Code et données mortes — *mineur*

- La clé de langue `gvv_cartes_membre_layout_save` n'est plus utilisée (la vue
  utilise `..._layout_save_year`) dans les trois langues.
- Le champ `mime` des fonds exportés n'est jamais relu à l'import (le type
  est redéterminé depuis le contenu).

**Correction proposée** : supprimer la clé de langue. Garder `mime` comme
information lisible du fichier, ou le retirer.

### 7. `ReflectionMethod::setAccessible()` dans `CartesMembrePdfTest` — *mineur*

Cet appel n'a plus d'effet depuis PHP 8.1 et il est déprécié en 8.5.

**Correction proposée** : supprimer l'appel.

## Liste des corrections (par criticité décroissante)

| # | Problème | Criticité | Statut |
|---|----------|-----------|--------|
| 1 | Valider et normaliser la mise en page importée ; échapper la vue | Élevée (existant, aggravé) | Fait : `_sanitize_layout()`, valeurs échappées, `rgb_to_hex()` tolérant |
| 2 | Détecter les échecs d'écriture, pas de succès affiché à tort | Moyenne | Fait : `save_layout()` et `_save_fond_contenu()` renvoient un booléen, fonds écrits avant la mise en page |
| 3 | Messages d'erreur de `_flash_result()` découplés de `$year - 1` | Faible | Fait |
| 4 | Ne ré-encoder une photo JPEG que si nécessaire | Faible | Fait |
| 6 | Retirer la clé de langue inutilisée et le champ `mime` | Faible | Fait |
| 7 | Retirer `setAccessible()` du test | Faible | Fait |
| 5 | Helper d'images commun pour `redresser()` | Faible | À discuter |
