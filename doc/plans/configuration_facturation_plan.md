# Plan de développement : Configuration de la facturation

**PRD :** [configuration_facturation_prd.md](../prds/configuration_facturation_prd.md)
**Conception :** [configuration_facturation_design.md](../design_notes/configuration_facturation_design.md)
**Dernière mise à jour :** 2026-12-30
**Statut :** étape 0 réalisée (PR 182), étape 1 réalisée (PR 183), étape 2 réalisée (PR 184), étape 3 réalisée sauf les cas de référence (PR 185, question 3), étape 4a réalisée (PR 186), étape 4b réalisée (PR 187), étape 5a réalisée (PR 188), étape 5b réalisée (PR 189), étape 5c réalisée (PR 190), étape 6 commencée : fichiers des clubs et guide livrés (PR 191), bascules à faire. Tout est dans `main` depuis le 2026-12-31, sans déploiement en production

Ce plan ne reprend pas les exigences : il les cite par leur identifiant (EF…, CU…) du PRD.

## 1. Objectif et ordre retenu

Livrer la facturation par **grilles tarifaires**, d'abord pour les vols avion, puis pour les vols planeur. Chaque étape est vérifiée contre le module historique avant de passer à la suivante.

L'avion passe en premier parce que tous les clubs sauf ACES utilisent la facturation avion du module générique : une seule configuration à reproduire, avec trois composantes (exceptions, heures de vol, suppléments), sans ticket ni forfait. La base de gvv.net contient 16 630 vols avion et ULM pour la comparaison.

Une partie des lots 4 et 5 du PRD est donc avancée avant les lots 1 et 2. C'est possible parce que la facturation avion générique n'utilise pas la catégorie du membre, et que les types de vol peuvent être lus dans leur définition actuelle.

| Étape | Contenu | Lots du PRD | Dépend de |
| :--- | :--- | :--- | :--- |
| 0 ✅ | Choix « configurable », réversible | 5 (EF21, EF22, EF22a) | — |
| 1 ✅ | Grilles et moteur avion, comparateur | 4 et 5, partie avion | 0 |
| 2 ✅ | Écrans : versions, éditeur de grilles, activation | 4 (CU1) | 1 |
| 3 ✅ | Simulateur, échange par tableur | 4 (CU2, CU5) | 2 |
| 4a ✅ | Types de vol | 2 (CU4) | — |
| 4b ✅ | Catégories de membre | 1 (CU3) | — |
| 5a ✅ | Planeur : moteur, comparateur, grilles ACCABS et ULM | 3, 4 et 5, partie planeur | 1, 4 |
| 5b ✅ | Planeur : écrans, simulateur, échange par tableur | 4, partie planeur | 5a |
| 5c ✅ | Planeur : ce qui manque à CPTA et DAC | 5, partie planeur | 5a |
| 6 | Reprise club par club, puis bascule | 5 (EF18 à EF20) | 5 |
| 7 | Agent IA | 6 (CU6) | 6 |

**Conséquence :** « configurable » vaut pour tous les vols d'un club. Un club qui a des vols planeur ne peut donc pas basculer avant la fin de l'étape 5.

## 2. Points à trancher

| # | Question | Proposition | À décider avant |
| :--- | :--- | :--- | :--- |
| 1 | Supplément double commande et payeur : le module générique facture toujours le supplément au pilote, même quand un payeur prend le vol à 100 %. Il transmet le payeur à une fonction qui l'ignore. | **Décidé le 2026-12-29 : reproduire à l'identique** (EF19) ; la correction se décidera avec le choix 4 du PRD | — |
| 2 | Réductions par catégorie (C2) | **Décidé le 2026-12-29 : produits distincts**, comme aujourd'hui | — |
| 3 | Cas de référence (C3) | Les ajouter si les trésoriers les jugent utiles. Non décidé : l'étape 3 est livrée sans eux, ils peuvent s'ajouter au simulateur | la bascule du premier club (étape 6) |
| 4 | Carburant : « configurable » ne facture pas les prises aux pompes, seul ACES le fait | Sans objet tant qu'ACES garde son module | la bascule d'ACES |

## 3. Étape 1 : grilles et moteur avion ✅

### Tâches

| # | Tâche | Exigences |
| :--- | :--- | :--- |
| 1.1 | Compléter la conception : modèle de données définitif, liste fermée des critères, des quantités et des éléments de libellé pour l'avion ; mettre à jour le diagramme des tables | EF1 à EF4 |
| 1.2 | Migration : configurations (domaine avion ou planeur, section facultative, version, statut, date d'effet), lignes de grille, critères des lignes ; version appliquée sur chaque achat. Champs d'audit, schéma initial régénéré | EF10, EF10a, EF10b |
| 1.3 | Modèle : choix de la configuration en vigueur pour une section et une date, à défaut la configuration commune | EF10a, EF10b |
| 1.4 | Moteur : évaluer les grilles pour un vol et produire des lignes de facturation, sans écrire | EF1 à EF4, ENF1 |
| 1.5 | Validation : références inconnues, cas non couverts, lignes contradictoires | EF8 |
| 1.6 | Brancher le moteur dans `Facturation_configurable` ; les achats sont créés par les fonctions communes de `Facturation` | EF6, EF22a |
| 1.7 | Mode sans écriture du module générique, pour le comparer | EF19 |
| 1.8 | Configuration avion équivalente au module générique, chargée en brouillon | EF18 |
| 1.9 | Comparateur en ligne de commande : produit, quantité, libellé et payeur, vol par vol, avec la liste des écarts | EF18a, EF19 |

### Règles du module générique à reproduire

| Composante | Cas | Résultat |
| :--- | :--- | :--- |
| Exceptions | découverte, essai, remorquage, BIA, porte ouverte, standardisation | rien n'est facturé |
| Heures de vol | vol propriétaire | durée, au tarif propriétaire de la machine ; à défaut, produit `hdv_proprio` |
| | convoyage | moitié de la durée, au tarif horaire de la machine |
| | autres cas | durée, au tarif horaire de la machine |
| Suppléments | double commande cochée, sauf remise en vol ; vol solo supervisé ; vol DC | durée, au tarif double commande de la machine, si son prix n'est pas nul |

Le libellé reprend le vol et une mention selon le type (« Convoyage », « Remise en vol »…). Celui du supplément est la description du tarif.

### Résultat

Comparaison du 2026-12-29 sur gvv.net, avec la configuration équivalente au module générique : 16 630 vols, 17 218 achats, **aucun écart**.

- 3 736 vols sont identiques avec les tarifs de leur date.
- 12 894 vols n'ont plus de tarif à leur date : les deux méthodes les refusent. Ils sont identiques avec les tarifs du jour.

La comparaison prend environ 45 secondes pour 59 000 facturations simulées, soit moins d'une milliseconde chacune en moyenne (ENF3).

### Validation

- Comparateur sans aucun écart sur tous les vols avion et ULM de gvv.net. Un vol que les deux méthodes refusent (tarif absent, par exemple) est compté à part, et non comme identique.
- Tests PHPUnit : une ligne par cas du tableau ci-dessus, partage avec un payeur, choix de la version par date et par section, refus d'une configuration invalide.
- Aucune écriture en base pendant une comparaison, vérifiée par un test.

## 4. Étape 2 : écrans

- Liste des configurations : version active, date d'effet, auteur, configuration appliquée à chaque section (EF9, EF10, EF10b).
- Éditeur par onglets, un par composante, selon le [prototype](../prototypes/configuration_facturation/prototype_tables.html) : lignes à ajouter, supprimer et ordonner.
- Signalement des cas oubliés et des contradictions pendant l'édition ; ils bloquent l'activation (EF8).
- Cycle brouillon, active, archivée ; restauration d'une version ancienne en brouillon.
- Droits : le trésorier modifie et active, les autres n'y ont pas accès (ENF2). Détail par section dans la [conception](../design_notes/configuration_facturation_design.md#31-versions-dates-deffet-et-sections).
- Textes en français, anglais et néerlandais (ENF4).

**Validation :** un parcours Playwright crée un brouillon, provoque un cas oublié, le corrige et active la configuration. Une saisie contenant du code est traitée comme du texte ou refusée.

### Résultat

- Accès : tableau de bord Trésorerie et menu Compta, « Grilles tarifaires ».
- Le parcours de validation est couvert par `facturation-grilles-ecrans.spec.js`, avec la copie d'une version, la modification simultanée et les droits.
- Un brouillon se prépare à partir du module générique ou d'une version existante. Il peut être enregistré incomplet.
- Une version active peut être retirée : elle est archivée et ne s'applique plus.

## 5. Étape 3 : simulateur et échange par tableur

- Simulateur avion : formulaire proche de la saisie d'un vol, lignes produites, payeur, et ligne de grille à l'origine de chaque résultat (CU2, EF11, EF12).
- Export et import d'une configuration complète ; différences affichées et confirmation avant remplacement ; références inconnues signalées (CU5, EF16, EF17).
- Cas de référence, s'ils sont retenus (EF26, EF27) : en attente de la question 3.

**Validation :** le simulateur donne le même résultat que la facturation du même vol. Un export réimporté donne une configuration identique.

### Résultat

- Un test compare le simulateur aux achats réellement créés pour le même vol, sans partage, à 50 % et à 100 %.
- Le simulateur montre aussi les lignes de grille qui correspondent au vol sans rien facturer.
- L'échange se fait en CSV. L'aller-retour est vérifié, y compris après réenregistrement par un tableur (encodage, séparateur, dates).
- Charger un fichier est réservé à l'administrateur (ENF2). Le chargement montre les différences, puis crée un brouillon ; il n'active rien.

## 6. Étape 4 : types de vol et catégories de membre

L'étape est faite en deux fois : les deux sujets sont indépendants, et le second modifie la fiche des membres.

### 4a – Types de vol (réalisée)

- Table `types_vol`, reprise de la configuration du club par la migration 204, sans modifier les vols (EF13).
- Écran « Types de vol » de la trésorerie. La suppression est refusée si un vol ou une version des grilles utilise le type, ou si GVV lui donne un sens particulier (EF14, EF15).
- Un type peut ne plus être proposé à la saisie ; il reste lisible sur les vols passés.
- « Remise en vol » (17 vols sur gvv.net) n'était plus dans la configuration : elle est reprise, non proposée, et ces vols affichent de nouveau leur type.

### 4b – Catégories de membre (réalisée)

- Écran « Catégories de facturation » de la trésorerie : gérer les catégories et les affecter aux membres. Une catégorie portée par un membre ne se supprime pas (CU3, EF13, EF14).
- C'est le seul endroit où la catégorie change. La fiche, réservée au conseil d'administration, la montre sans permettre de la modifier (EF20a, ENF2).
- Le module ACES, seul à lire la case, lit maintenant la catégorie. Les modules qui calculent l'âge ne changent pas.
- La colonne de l'ancienne case reste en base, inutilisée, pour pouvoir revenir en arrière. À supprimer par une migration une fois l'étape déployée.
- La catégorie de facturation remplace la case « moins de 25 ans » (EF20, EF20a). C'est un champ distinct de la catégorie actuelle du membre (Membre, Extérieur…), qui sert aux statistiques : des membres portent les deux.

**Validation :** le comparateur ne montre aucun écart avant et après, et les vols existants gardent leur type.

## 7. Étape 5 : planeur

### Analyse des modules

| Module | Ce qui manquait aux grilles | Traité à |
| :--- | :--- | :--- |
| ACCABS | rien d'autre que le socle planeur | 5a |
| ULM | forfait cherché dans l'année en cours | 5a |
| DAC | franchise de 30 min ; un produit par hauteur | 5c |
| CPTA | forfait de 15 ou 30 h puis tarif horaire ; propriétaire d'un planeur banalisé ; crédit au treuillard | 5c |
| Vichy | tranches d'heures cumulées ; 7 tickets contre une treuillée | avec le club, plus tard |
| ACES | barème de durée ; forfaits en minutes et de 10 vols ; chaque part d'un vol partagé suit la situation de celui qui la paie | avec le club, plus tard |

### 5a – Moteur et comparateur (réalisée)

- Grilles lancement et moteur ; critères de lancement, hauteur, terrain, propriété du planeur, âge, catégorie et forfait ; quantités plafonnées, en temps moteur ou par tranches ; paiement par ticket (EF3, EF5). Migration 206.
- Une facturation simulée ne touche plus aux tickets.
- Un vol modifié ou supprimé rend ses tickets, quel que soit le module. Avant, un ticket décompté ou crédité restait en place et la refacturation en ajoutait un second.
- Une catégorie citée par une version des grilles ne se supprime pas (EF14).
- Configurations équivalentes à ACCABS et ULM, comparées par `bin/gvv_facturation_comparer.php --module=accabs` ou `ulm`.

**Résultat** sur gvv.net : 8 892 vols, **aucun écart** avec ACCABS ni avec ULM. Pour ACCABS, 2 459 vols n'ont plus de tarif à leur date et sont comparés aux tarifs du jour. Les tickets ne sont pas éprouvés par ces vols (la base n'a plus de type « Remorqué ») : des tests les couvrent, avec les deux modules.

### 5b – Écrans (réalisée)

- Mêmes écrans que pour l'avion, avec un onglet par domaine : avion et ULM, planeur (CU1, EF9). Un brouillon planeur part de l'équivalent d'ACCABS, d'ULM, ou d'une version existante.
- Éditeur : les critères habituels d'une grille sont affichés, les autres s'ajoutent à la demande.
- Simulateur : les forfaits, l'âge, la catégorie et les tickets sont ceux du pilote choisi. Les tickets sont annoncés, pas décomptés (EF11, EF12).
- Tableur : catégories et tickets y sont écrits par leur nom, comme les types de vol (EF16, EF17).
- Les espaces au début et à la fin d'un libellé sont gardés par l'éditeur et le tableur : ils comptent pour une reprise à l'identique.

### 5c – CPTA et DAC (réalisée)

- Quantités : franchise en minutes, quota d'heures par an puis ligne suivante, plafond facultatif. Critère « à titre privé ». Grille des crédits de tickets. Libellés portés à 120 caractères. Migration 207.
- Les éditeur, simulateur et tableur de l'étape 5b proposent ces éléments.
- Configurations équivalentes à CPTA et DAC, proposées comme départ d'un brouillon et comparables par `bin/gvv_facturation_comparer.php --module=cpta` ou `dac`.
- DAC cherche un produit par hauteur de remorqué. Une hauteur sans produit est signalée comme un cas oublié : le trésorier en fixe le prix avant d'activer.

**Résultat** : aucun écart sur les cas construits par les tests (forfaits seuls ou cumulés, entamés ou épuisés, planeur banalisé, crédits, franchise, plafond). La comparaison sur les vols réels de CPTA est faite à l'étape 6 ; celle de DAC attend ses données. Les deux méthodes lisent les mêmes heures déjà achetées : le comparateur n'a donc pas besoin de rejouer les vols dans l'ordre.

## 8. Étape 6 : reprise des clubs et bascule

**Clubs concernés** : Abbeville et CPTA, les seuls dont les tarifs sont connus (décidé le 2026-12-30). ACES, DAC et Vichy gardent leur module historique ; leur reprise attend que ces clubs fournissent leurs données et leurs règles.

**Livrables** (EF18b), dans `install/grilles_tarifaires/` :

| Fichier | Contenu | Comparaison avec l'historique du club |
| :--- | :--- | :--- |
| `abbeville_planeur.csv` | module ACCABS | 8 892 vols, 0 écart |
| `abbeville_avion_ulm.csv` | module générique | 16 630 vols, 0 écart |
| `cpta_planeur.csv` | module CPTA | 9 425 vols, 0 écart ; 6 vols refusés par les deux méthodes |
| `cpta_avion.csv` | module générique | 984 vols, 0 écart |

Les fichiers contiennent des règles et des noms de produits, ni prix ni donnée personnelle. Chaque comparaison est faite avec la configuration **relue depuis le fichier**. CPTA est comparé sur sa sauvegarde du 14 décembre 2026.

Les 6 vols refusés utilisent le planeur F-0000, dont le produit « Heure de vol Abbeville » n'existe pas.

**Guide de bascule** (réalisé) : [chapitre Facturation](../users/fr/06_facturation.md#basculer-vers-la-facturation-configurable) du guide utilisateur, avec un lien depuis la page des grilles tarifaires.

Reste à faire :

- **Abbeville** : essais sur gvv.net, déploiement, puis comparaison refaite sur les données de production du jour avant la bascule.
- **CPTA** : confirmer le calcul du quota quand un vol est payé par un tiers ([revue](../reviews/pr191_facturation_reprise_clubs.md), point 4).
- Bascule d'un club seulement avec zéro écart, ou des écarts acceptés par son trésorier.
- Retour au module historique toujours possible (EF22).
- **CPTA doit d'abord mettre GVV à jour** : sa base est au niveau de migration 20. Essai fait sur une copie, par les fonctions de restauration et de migration de GVV : la base arrive au niveau 207 une fois départagées 6 adresses email partagées par plusieurs fiches, ce que propose la page de migration. Une sauvegarde de cette époque ne contient pas le calendrier : ses données sont perdues si la mise à jour part d'une sauvegarde.

L'étape 7 (agent IA) sera planifiée après les premières bascules.

## 9. Tests et livraison

- Une branche et une PR par étape. L'étape 1 peut être coupée en deux (1.1 à 1.6, puis 1.7 à 1.9) si la PR devient trop grosse à relire.
- À chaque étape : suites PHPUnit complètes, test Playwright de la fonctionnalité, scénarios Gherkin, documentation utilisateur à jour.
- « configurable » ne se choisit en production qu'en suivant le guide de bascule.

## 10. Estimation

Temps de réalisation par Claude Code, passages de tests compris (environ 11 minutes pour les suites PHPUnit complètes). Les relectures, les avis des trésoriers et l'accès aux données des clubs ne sont pas comptés : ce sont eux qui fixeront le calendrier.

| Étape | Estimation | Principale incertitude |
| :--- | :--- | :--- |
| 1 | 1 h à 1 h 30 | nombre d'écarts trouvés par le comparateur |
| 2 | 1 h à 1 h 30 | ergonomie de l'éditeur, à ajuster après essai |
| 3 | 1 h | format du tableur |
| 4 | 1 h à 1 h 30 | valeurs testées en dur dans le reste du code |
| 5 | 2 h à 3 h | tickets, forfaits et libellés |
| 6 | 30 min à 1 h par club | qualité des données du club |

## 11. Risques

| Risque | Réponse |
| :--- | :--- |
| Un cas n'entre pas dans les grilles | Ajouter un critère ou une quantité à la liste fermée, jamais du code de club |
| Des libellés diffèrent légèrement | Le comparateur les contrôle au caractère près |
| Une erreur de configuration facture mal des vols réels | Validation avant activation, simulateur, version enregistrée sur chaque achat, retour au module historique |
| La refacturation d'une saison ralentit (ENF3) | Mesurer dès le comparateur de l'étape 1, qui traite tout l'historique |
