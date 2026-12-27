# Plan de nettoyage des journaux

**Statut :** appliqué le 27/12/2026

But : un journal où une erreur signale un vrai problème. Mesure de référence : les suites PHPUnit et Playwright du 27/12/2026, de 08:57 à 09:58.

## 1. Résultat

Lignes `ERROR` écrites pendant les suites PHPUnit et Playwright complètes. Le début de chaque requête est daté en UTC : les lignes sont comptées selon leur position dans le fichier, pas selon leur heure.

| Sévérité | Avant | Après | Origine principale avant correction |
|---|---:|---:|---|
| Avertissement PHP | 5 219 | 0 | `chmod()` protégé par `@` mais journalisé quand même ; formulaires ouverts sur un élément inexistant ; données absentes non testées |
| Erreur applicative | 338 | 143 | Refus normaux et tests de cas d'erreur |
| Métadonnées | 198 | 0 | Énumération manquante pour la portée des types de documents |
| Obsolescence PHP 8 | 49 004 | 26 | Graphiques pChart, recherche dans les vols planeur |
| Traduction absente | 6 982 | 10 | Recherche facultative d'un libellé journalisée comme une erreur ; clés manquantes |
| Page inexistante | 301 | 283 | Tests qui demandent des adresses absentes |
| **Total** | **62 042** | **462** | |

Les 26 obsolescences restantes viennent de `system/helpers/html_helper.php`, cœur de CodeIgniter, non modifié.

## 2. Lots

| Lot | Contenu | État |
|---|---|---|
| 1 | Obsolescences PHP : conversions explicites, valeurs nulles, propriétés déclarées, bibliothèque Requests | fait |
| 2 | Traductions : recherche facultative silencieuse, clés manquantes ajoutées dans les trois langues | fait |
| 3 | Erreurs volontairement ignorées (`@`) : plus journalisées | fait |
| 4 | Élément inexistant : message « introuvable » au lieu d'un formulaire vide | fait |
| 5 | Autres avertissements : données absentes, variables non définies | fait |
| 6 | Journal daté à l'heure de Paris dès le début de chaque requête | fait |
| 7 | Refus normaux (réservation, absence de compte pilote) classés en information | fait |
| 8 | Vérification : suites complètes et nouvelle mesure | fait |

Le cœur de CodeIgniter (`system/`) n'est pas modifié : les corrections qui le concernent passent par ses extensions (`MY_Log`, `MY_Lang`, `MY_Table`, `MY_download_helper`).

## 3. Ce qui reste journalisé en erreur, à dessein

- les refus qui touchent à la sécurité : jeton CSRF absent, origine étrangère, connexion ou accès non autorisé ;
- les pages inexistantes ;
- les erreurs provoquées par les tests de cas d'erreur.
