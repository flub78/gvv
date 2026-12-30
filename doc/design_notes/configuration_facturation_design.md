# Conception : Configuration de la facturation

*Statut : document de consultation — 2026-11-26. Le choix C1 est tranché depuis le 2026-12-29 : grilles tarifaires (option B). Le choix C2 l'est aussi : produits distincts. Les choix C3 et C4 restent ouverts (§2).*

Exigences : [configuration_facturation_prd.md](../prds/configuration_facturation_prd.md)

## 1. Problème de conception

Il faut remplacer les modules PHP de club (`application/libraries/Facturation_<club>.php`) par une configuration modifiable depuis l'interface. Cette configuration doit être :

* aussi expressive que les modules existants, pour que les résultats soient identiques à l'euro et au libellé près (EF19) ;
* compréhensible par un trésorier qui n'a jamais programmé (EF7) ;
* incapable d'exécuter du code (ENF1).

Ces trois contraintes tirent dans des directions opposées. Le choix d'architecture consiste à trouver le point d'équilibre.

**Constat sur l'existant.** Les modules de club ont tous le même squelette, par exemple `Facturation_accabs.php` dans `facture_vol_planeur()`, et de même Vichy, CPTA, ULM et DAC. Chacun facture successivement :

1. le lancement (remorqué selon la hauteur, ou treuillée) ;
2. les heures de vol (tarif de la machine, plafond, forfait) ;
3. le temps moteur.

Il applique ensuite des exceptions selon le type de vol et la catégorie du pilote. Les clubs diffèrent par le contenu de ces étapes, beaucoup moins par leur enchaînement. Ce constat pèse sur le choix C1 (§2.1). Il sera vérifié au lot 3 sur l'ensemble des modules.

## 2. Choix ouverts

| Choix | Options | Recommandation | Avis attendu |
| :--- | :--- | :--- | :--- |
| C1 – Forme de la configuration | A : règles libres et langage texte · B : composantes fixes et tables de décision | **Décidé le 2026-12-29 : B** | — |
| C2 – Réductions par catégorie | Produits distincts par catégorie · Prix du produit variant selon la catégorie | **Décidé le 2026-12-29 : produits distincts** | — |
| C3 – Cas de référence tenus par le trésorier | Oui · Non | Oui | Trésoriers |
| C4 – Génération des configurations historiques | Traduction des modules · Déduction à partir de l'historique · Les deux | Les deux | Mainteneurs |

### 2.1 C1 – Forme de la configuration

#### Option A : règles libres et langage texte (DSL) (non retenue)

Une configuration est découpée en blocs (lancement, heures de vol, moteur, suppléments). Chaque bloc est une suite de règles « si … sinon si … alors … » dont seule la première vraie s'applique, et tous les blocs s'appliquent l'un après l'autre. Le modèle a deux représentations équivalentes :

* une interface graphique, où chaque règle est construite avec des sélecteurs ;
* un texte en français, modifiable directement, qui sert aussi à l'import et à l'export.

La syntaxe et les mots-clés envisagés sont décrits en annexe A du PRD, avec la traduction complète du module ACCABS. Extrait :

```
lancement :
  si offert : rien
  sinon si lancement est treuil :
    facturer 1 "Treuillé" libellé " à {heure}{mention}"
  sinon si lancement est remorqué :
    décompter 1 ticket "Remorqué", sinon facturer 1 "Remorqué 500m"
```

![Modèle de données – option A](diagrams/configuration_facturation_donnees_regles.png)

* Avantages : c'est l'option la plus expressive, et elle n'impose aucune structure à la facturation d'un club. Le texte se prête bien à la comparaison entre versions et à la production par un agent IA.
* Inconvénients :
  * le trésorier doit raisonner en règles enchaînées : l'ordre des règles crée des interactions difficiles à voir ;
  * on ne peut pas vérifier automatiquement qu'un cas n'est couvert par aucune règle, ou par deux règles contradictoires ;
  * il faut concevoir, documenter et maintenir une grammaire et son analyseur, dans un langage qu'aucun trésorier n'aura rencontré ailleurs.

#### Option B : composantes fixes et tables de décision (retenue)

La structure de la facturation est fixée par GVV : lancement, heures de vol, temps moteur, suppléments, exceptions. Le trésorier configure le contenu de chaque **composante**, sous la forme d'une **table de décision**, c'est-à-dire une grille tarifaire :

| Type de vol | Catégorie | Machine | Hauteur | → Produit | Quantité |
| :--- | :--- | :--- | :--- | :--- | :--- |
| Découverte | * | * | * | *(rien)* | — |
| * | -25 ans | * | ≤ 500 m | Remorqué 500 m -25 ans | 1 |
| * | * | * | ≤ 500 m | Remorqué 500 m | 1 |

Chaque table a une **politique d'application** explicite : « première ligne qui correspond » ou « toutes les lignes qui correspondent ». Cette sémantique est reprise de la norme DMN (Decision Model and Notation), sans l'implémenter.

![Modèle de données – option B](diagrams/configuration_facturation_donnees_tables.png)

* Avantages :
  * c'est la forme sous laquelle les clubs publient déjà leurs tarifs ;
  * GVV peut **signaler automatiquement les trous et les chevauchements** : un cas qu'aucune ligne ne couvre, ou que deux lignes couvrent avec des résultats différents. C'est la principale source d'ambiguïté d'une configuration (EF8) ;
  * il n'y a pas d'interactions cachées : chaque composante se lit indépendamment des autres ;
  * l'import et l'export se font en tableur (CSV ou xlsx, que GVV produit déjà). Le trésorier peut préparer sa grille dans LibreOffice. Il n'y a ni grammaire ni analyseur de texte à écrire.
* Inconvénients :
  * un besoin qui ne rentre dans aucune composante oblige à faire évoluer GVV : une colonne ou une composante de plus, ajoutée pour tous les clubs ;
  * c'est moins compact qu'un texte quand une exception touche plusieurs composantes, par exemple « vol d'essai : rien n'est facturé » doit figurer dans chaque table concernée.

**Pourquoi B est retenue** : le constat du §1 indique que la souplesse supplémentaire de A ne sert pas aux clubs actuels, alors que sa difficulté est payée par chaque trésorier. Si l'analyse du lot 3 trouvait un module qui ne rentre pas dans des composantes, la question serait rouverte.

#### Couverture de l'inventaire des modules existants

Le PRD (§1.4) dresse l'inventaire des informations et des effets utilisés par les sept modules actuels. Chacun doit pouvoir être exprimé, faute de quoi la reprise à l'identique (EF19) serait impossible.

* **Option A** : tout est couvert. Le langage a la même puissance que les modules sur ce périmètre, avec une autre syntaxe : conditions, choix de produit, quantités calculées et effets. Il ne lui manque que ce qui n'est pas nécessaire (boucles, variables modifiables, accès libre aux données). Le vocabulaire est donné en annexe A du PRD.
* **Option B** : tout est couvert, à condition que la liste fermée des fonctions de quantité et des modes de paiement contienne les éléments marqués ci-dessous. Aucun élément n'exige de code propre à un club.

| Élément de l'inventaire | Option A (texte) | Option B (grilles) |
| :--- | :--- | :--- |
| Critères simples du vol, de la machine et du pilote (type de vol, lancement, terrain, DC, privée, catégorie, âge, passagers, ticket collé…) | condition `si` | colonne de critère |
| Hauteur par seuils (300 m, 500 m, demi-remorqué) | `hauteur ≤ 350 m` | colonne avec intervalles |
| Produit choisi machine par machine (ACES, Vichy) | `selon machine, … :` | colonne « Machine » : c'est la forme naturelle d'une grille |
| Produit -25 ans s'il a un tarif, sinon produit normal | `ou à défaut` | colonne « À défaut » |
| Nom de produit construit à partir de la hauteur (DAC) | une ligne par hauteur avec `selon hauteur` | une ligne par hauteur |
| Durée, moitié, plafond, franchise | quantités `plafonnée à`, `au-delà de`, `moitié de` | fonctions de quantité paramétrées |
| Barème dégressif de durée (ACES) | `barème de durée` | **fonction « barème »**, paramétrée par une petite grille de paliers |
| Tranches de 100 m au-delà de 500 m | `nombre de tranches de … au-delà de …` | **fonction « tranches »** |
| Tarif dégressif selon les heures cumulées dans l'année (Vichy) | critère `heures du pilote sur la machine dans l'année` | même critère en colonne |
| Forfait acheté dans l'année | `a acheté "…" dans l'année du vol` | colonne de critère |
| Forfait de N heures consommé puis reste au tarif (CPTA, ACES) | `consommer le forfait … puis` | **mode de paiement « forfait puis tarif »** |
| Ticket décompté, sinon facturé | `décompter …, sinon` | mode de paiement « ticket, sinon tarif » |
| 7 tickets échangés contre une treuillée (Vichy) | `décompter 7 tickets …, sinon` | mode de paiement « N tickets, sinon tarif » |
| Ligne facturée au compte d'un tiers | `au compte "…"` | colonne « Facturé à » |
| Crédit d'un ticket au treuillard | `créditer … au treuillard` | **composante « Crédits »** : une grille dont les lignes créditent au lieu de facturer |
| Ligne à quantité nulle conservée comme trace | `facturer 0 …` | quantité 0 autorisée |
| Libellés variables, dans la langue du club | `libellé "…{heure}…"` | colonne « Libellé » avec les mêmes éléments variables |
| Partage avec le payeur, compte d'un parent, tarif à la date | appliqués par le moteur, hors configuration | idem |

Les anomalies relevées dans le PRD (§1.4) se reproduisent de la même façon dans les deux options : par exemple, l'année du forfait est un paramètre du critère « a acheté », qui peut valoir « année du vol » ou « année en cours ». La décision de les reproduire ou non relève du PRD (§9.2, choix 4).

Le moteur doit aussi pouvoir créditer des tickets, pas seulement produire des lignes de facturation. ENF1 est respectée tant que ces crédits passent par le même moteur et restent limités aux tickets.

#### Éléments communs aux deux options

* Les critères disponibles forment une liste fermée :
  * vol : durée, lancement, hauteur ou durée de remorqué, type de vol, double commande, site de décollage ;
  * machine : type, privée, propriétaire, et tarifs propres à la machine ;
  * pilote : catégorie, âge à la date du vol, forfait valide, tickets disponibles. La catégorie est affectée par le trésorier ; l'âge est calculé à partir de la date de naissance. Les deux coexistent parce que les clubs n'ont pas la même pratique pour le tarif moins de 25 ans (EF20a).
* Les fonctions de quantité forment elles aussi une liste fermée : fixe, proportionnelle à la durée avec coefficient, plafonnée (seuil et franchise), par tranches pour la hauteur de remorqué.
* Chaque ligne facturée a un modèle de libellé et une source : tarif simple, ticket décompté s'il y en a un sinon tarif, ou forfait.
* Il n'y a ni boucles, ni variables, ni fonctions définies par l'utilisateur. L'évaluation se termine toujours et ne peut rien faire d'autre que produire des lignes de facturation (ENF1). Un format importé (texte en A, tableur en B) est toujours traduit vers le modèle et validé ; il n'est jamais exécuté.
* Une condition désigne un type de vol par son nom et son domaine (planeur ou avion), jamais par un numéro. La validation refuse un type planeur dans une configuration avion.

### 2.2 C2 – Réductions par catégorie

* **Produits distincts** (situation actuelle) : une réduction est un autre produit, par exemple « Remorqué 500m -25ans » dans `Facturation_ulm.php`. La configuration choisit le produit selon la catégorie.
  * Avantages : rien ne change dans les tarifs, et les libellés historiques sont conservés d'office.
  * Inconvénient : les tables, ou les règles, ont autant de lignes que de couples produit × catégorie.
* **Prix variant selon la catégorie** : le prix d'un produit dépend de la catégorie du membre, comme il dépend déjà de la date.
  * Avantage : une réduction devient une affaire de prix et non de configuration, ce qui divise environ par deux la taille de la configuration.
  * Inconvénients : il faut modifier les tarifs, qui servent aussi en dehors de la facturation des vols. Et il faut reprendre les produits en double existants en conservant leurs libellés (EF19).

### 2.3 C3 – Cas de référence tenus par le trésorier

Depuis le simulateur, le trésorier enregistre un **cas de référence** : un vol type avec les lignes de facturation qu'il attend. Avant l'activation d'une nouvelle version de la configuration, GVV rejoue tous les cas et signale chaque écart.

* Pour un trésorier, c'est l'équivalent d'une suite de tests de non-régression. Ça répond à la difficulté de tester une configuration, quelle que soit l'option retenue en C1.
* Les cas de référence d'un club peuvent être produits automatiquement à partir de son historique (C4).
* Avec un agent IA (lot 6), chaque réponse du trésorier peut devenir un cas de référence : la proposition de l'agent est alors jugée sur des exemples vérifiables.
* Coût : un écran et une table de plus, et le moteur de rejeu est le même que celui du comparateur (§3.6).

### 2.4 C4 – Génération des configurations historiques

Le PRD demande qu'une configuration soit générée automatiquement pour chaque module historique (EF18).

* **Traduction des modules** : un mainteneur, assisté d'un outil d'IA de code, traduit chaque module PHP vers le modèle retenu.
  * Avantage : on suit fidèlement la logique du module, y compris dans des cas rares.
  * Inconvénient : le travail est manuel pour chaque club, et le résultat n'est fiable qu'après comparaison.
* **Déduction à partir de l'historique** : chaque club a des milliers de vols déjà facturés. Un outil propose une configuration qui reproduit ces exemples, puis la vérifie contre eux.
  * Avantages : c'est automatique, et la vérification porte sur les données réelles du club.
  * Inconvénient : un cas qui n'est jamais arrivé ne peut pas être déduit.
* **Les deux** (recommandé) : on traduit le module pour la logique, et l'historique sert de juge (§3.6). C'est aussi un premier usage de l'IA, au service des mainteneurs, bien avant le lot 6.

### 2.5 Options écartées

| Option | Raison |
| :--- | :--- |
| Statu quo : un module PHP par club | C'est le problème à résoudre : il faut un informaticien et un accès au serveur, et le comportement des clubs reste codé en dur. |
| Chargement de modules PHP depuis l'interface | Il faut toujours savoir écrire du PHP. Surtout, un accès même temporaire à un compte trésorier ou administrateur suffirait pour exécuter du code arbitraire : effacer la base, ou y introduire des incohérences difficiles à détecter. Contredit ENF1. |
| Modules PHP avec de meilleurs outils (bibliothèque de briques, tests par club, déploiement par git) | Avec un assistant de code, écrire un module coûte moins cher qu'avant, mais le trésorier reste dépendant d'un développeur. C'est le coût de référence : la solution retenue doit être nettement plus simple pour le trésorier. |
| Langage de script embarqué (Lua, JavaScript) | Il faut une extension PHP (ext-lua, v8js) qu'on ne trouve pas sur les hébergements des clubs, et il faut toujours savoir programmer. |
| Moteur d'expressions tiers (JSONLogic, Symfony ExpressionLanguage) | Le format est fait pour des développeurs, GVV n'utilise pas Composer, et ces moteurs ne savent rien des produits, des tarifs datés, des tickets ni des forfaits, qui forment l'essentiel du travail. |
| Interface graphique seule, sans format d'échange | On ne pourrait ni exporter (EF16), ni comparer deux versions, ni faire produire une configuration par un outil ou un agent. |
| Tableur comme seule interface | Sans écran dans GVV, on perd la validation au fil de la saisie et la gestion des versions. Le tableur reste un format d'échange dans l'option B. |

### 2.6 Agent IA (lot 6)

Un agent dialogue avec le trésorier, lui pose des questions en cas de doute ou d'ambiguïté, et rédige la configuration (CU6). Les trésoriers savent précisément ce qu'ils veulent, même quand ils ont du mal à le formaliser. Interrogés en langage naturel, ils répondront très probablement avec précision.

C'est un complément, pas une fondation. Une IA est non déterministe, dépend d'un service externe et peut se tromper. Elle n'est sûre que si :

* elle produit une configuration dans le format d'échange du modèle retenu : texte en option A, tableau en option B ;
* cette configuration passe par la même validation, le même simulateur et, si C3 est retenu, les mêmes cas de référence qu'une saisie humaine ;
* c'est un humain qui l'active.

L'agent fonctionne avec l'une ou l'autre option de C1.

## 3. Architecture

![Composants](diagrams/configuration_facturation_composants.png)

### 3.1 Versions, dates d'effet et sections

Chaque version d'une configuration est conservée, avec son statut (brouillon, active, archivée), son auteur et sa **date d'effet** (EF9, EF10, EF10a). Une configuration est **commune** au club ou propre à une **section** (EF10b). Pour un vol, le moteur retient la configuration de la section du vol en vigueur à la date du vol, et à défaut la configuration commune.

Plusieurs versions sont donc actives en même temps, chacune pour sa période. Activer une version archive celle de même section et de même date d'effet. Une version activée ne change plus : une correction passe par un nouveau brouillon. Une version qui a facturé au moins un achat ne peut pas être supprimée.

![Schéma des grilles tarifaires](diagrams/configuration_facturation_schema.png)

*Conventions des diagrammes : [PlantUML dans GVV](../development/plantuml_conventions.md#entité-association).*

**Modification.** Seul un brouillon se modifie. Restaurer une ancienne version, c'est la copier en brouillon. Un enregistrement est refusé si le brouillon a changé depuis son affichage : la saisie reste à l'écran.

**Droits.** Le trésorier d'une section gère les grilles propres à cette section et consulte les autres. Les grilles communes s'appliquent à plusieurs sections : il faut être trésorier de toutes celles qui ont ces vols (avions ou planeurs), ou super-trésorier.

**Contrôle pendant la saisie.** L'éditeur envoie les lignes au serveur après chaque modification. Les règles de validation ne sont donc écrites qu'une fois, et ce sont celles de l'activation. Une saisie hors du vocabulaire est refusée en entier.

### 3.2 Moteur

Le moteur ne remplace que la **décision**, c'est-à-dire quoi facturer et combien. Il réutilise les primitives communes de la classe `Facturation` existante : création d'un achat au tarif en vigueur à la date du vol, partage avec un payeur (EF6), décompte de ticket, annulation de la facturation d'un vol. Les montants restent donc calculés comme aujourd'hui.

La décision elle-même ne lit pas la base et n'écrit rien : elle reçoit le vol, la fiche de la machine et les tarifs, et renvoie des lignes. Le mode « sans écriture » se situe à la création des achats, qui sont collectés au lieu d'être enregistrés. Il vaut ainsi pour toutes les méthodes de facturation, y compris les modules historiques, sans les modifier. Chaque achat enregistre la version de configuration appliquée.

#### Vocabulaire de l'avion

Ces listes sont fermées. Un besoin nouveau leur ajoute un élément, disponible pour tous les clubs.

| Grille | Application | Rôle |
| :--- | :--- | :--- |
| Exceptions | première ligne | vols pour lesquels rien n'est facturé ; les autres grilles sont alors ignorées |
| Heures de vol | première ligne | facturation principale ; chaque cas doit être prévu |
| Suppléments | toutes les lignes | s'ajoutent aux heures de vol |

| Élément d'une ligne | Valeurs |
| :--- | :--- |
| Critères | type de vol, double commande, machine |
| Produit | aucun ; un produit nommé ; le tarif horaire, double commande ou propriétaire de la machine, avec un produit à défaut |
| Quantité | fixe ; durée du vol multipliée par un coefficient |
| Libellé | texte, avec `{vol}` (date, horamètre et machine) et `{description}` (celle du produit) |
| Facturé à | payeur (partage habituel) ; pilote seulement |
| Prix nul | la ligne peut être ignorée si le tarif est nul ou absent |

#### Vocabulaire du planeur

| Grille | Application | Rôle |
| :--- | :--- | :--- |
| Crédits de tickets | toutes les lignes | tickets donnés au treuillard ou au pilote remorqueur, y compris pour un vol non facturé |
| Exceptions | première ligne | comme pour l'avion |
| Lancement | première ligne | remorqué ou treuillée ; chaque cas doit être prévu, y compris « ne rien facturer » |
| Suppléments | toutes les lignes | par exemple la hauteur au-delà de 500 m |
| Heures de vol | première ligne | chaque cas doit être prévu |
| Moteur | première ligne | temps moteur ; chaque cas doit être prévu |

| Élément d'une ligne | Valeurs, en plus de celles de l'avion |
| :--- | :--- |
| Critères | lancement ; hauteur (intervalle) ; terrain ; planeur du club, privé ou extérieur ; vol à titre privé (planeur privé non banalisé, ou banalisé et piloté par son propriétaire) ; moins de 25 ans ; catégorie de facturation ; forfait acheté dans l'année du vol, ou dans l'année en cours |
| Produit | tarif horaire, forfait ou moteur de la machine ; un produit nommé peut avoir un remplaçant, utilisé s'il n'a pas de tarif à la date du vol |
| Quantité | durée plafonnée par la machine ; franchise en minutes ; quota d'heures par an ; temps moteur ; tranches entières au-delà d'un seuil |
| Libellé | `{heure}` (14h05), `{uur}` (14u05) et `{machine}` à la place de `{vol}` |
| Facturé à | payeur, sans que le libellé cite le pilote |
| Paiement | tarif ; ou un ticket de celui qui paie, et le tarif s'il n'en a plus |

Un ticket ne tient qu'au vol, pas à un achat : modifier ou supprimer le vol le rend. En mode « sans écriture », les mouvements de tickets sont collectés comme les achats, et le comparateur les compare aussi.

**Quota.** Une ligne à quota facture au plus N heures par an d'un même produit au pilote ; ce qu'il a déjà acheté dans l'année du vol est déduit. Le reste du vol va à la ligne suivante qui correspond. Une seule ligne à quota sert par vol. C'est ainsi que s'exprime un forfait de 15 ou 30 heures. Comme avec le module historique, corriger un vol ancien ne refait pas le partage des vols suivants.

**Plusieurs forfaits.** Quand un pilote en a plusieurs, la première ligne qui correspond s'applique : ce recouvrement n'est pas signalé comme une contradiction.

#### Destinataire et prix nul

Le « facturé à » permet d'exprimer l'anomalie du supplément double commande, toujours facturé au pilote (PRD §1.4), comme un choix de la configuration et non du code.

#### Validation

Une configuration n'est activée que si elle est valide. Les contrôles portent sur :

* les éléments inconnus : produit, machine, type de vol, critère, élément de libellé ;
* les cas oubliés : toutes les combinaisons de critères sont énumérées, et chacune doit être une exception ou avoir une ligne dans chaque grille qui l'exige. Une ligne à quota ne suffit pas, puisqu'il s'épuise. Une grille dont les critères forment trop de combinaisons est refusée ;
* les contradictions : deux lignes qui se recouvrent en partie avec des résultats différents, hors des cas déjà traités par une ligne placée avant elles. Une ligne particulière placée avant une ligne générale n'en est pas une : c'est la façon normale d'écrire un cas particulier ;
* les lignes jamais appliquées, et les suppléments facturés deux fois.

Un produit qu'une section n'a pas, dans une configuration commune, est signalé sans bloquer l'activation : la ligne peut ne viser que les vols d'une autre section.

Si un cas non prévu survient malgré tout, le vol est refusé avec un message : il n'est jamais enregistré sans être facturé. Avant de modifier un vol, sa nouvelle facturation est donc simulée, avec le module choisi quel qu'il soit : si elle échoue, faute de grille ou de tarif, le vol et sa facturation restent en place.

### 3.3 Simulateur

Le simulateur appelle le moteur en mode sans écriture sur un vol fictif. Il peut viser une configuration en brouillon (EF11, EF12). Le formulaire reprend la saisie de vol planeur ou avion. L'âge, la catégorie, les forfaits et les tickets sont ceux du pilote choisi.

Il exécute le module « configurable » lui-même, dont les achats et les mouvements de tickets sont collectés au lieu d'être enregistrés : il ne peut donc pas s'écarter de la facturation. Chaque achat collecté porte la ligne de grille qui l'a produit. Les tarifs étant propres à une section, la version essayée doit s'appliquer à la section affichée.

#### Échange par tableur

Une version s'exporte en **CSV**, qu'un tableur ouvre et enregistre et que GVV relit sans bibliothèque supplémentaire. Le fichier contient la date d'effet, le commentaire, puis une ligne par ligne de grille, avec les mots du vocabulaire (§3.2).

* **Types de vol, catégories et tickets par leur nom** : leurs numéros peuvent avoir un autre sens dans un autre club. Un type ou une catégorie inconnus sont gardés dans le brouillon, où la validation les signale et bloque l'activation (EF17). Un ticket inconnu fait refuser la ligne.
* **Tout ou rien** : une valeur hors du vocabulaire fait refuser le fichier, avec le numéro de la ligne.
* **Pas de formule** : un texte qui commence comme une formule est précédé d'une apostrophe à l'export, retirée à la lecture.
* **Rien n'est écrit avant confirmation** : le chargement montre les différences avec la version en vigueur à la date d'effet, puis crée un brouillon. L'activation suit la voie normale.

### 3.4 Types de vol et catégories de membre

Ils passent de `config/program.php` à des tables de référence gérées depuis l'interface. Les types planeur et avion restent deux listes distinctes : le même numéro n'y a pas le même sens (3 = Concours en planeur, Remorquage en avion). Les identifiants existants sont conservés dans chaque domaine, pour que les vols et les membres restent valides sans migration de données.

**Types de vol.** Le numéro d'un type est enregistré dans les vols et ne change jamais. Certains numéros ont un sens pour GVV (EF15) :

* le vol d'essai, modifiable par un mécanicien ;
* le vol de découverte, le vol propriétaire, les vols porte ouverte et BIA ;
* le remorquage avion ;
* les types connus des modules de facturation historiques (convoyage, remise en vol…).

Ces **types système** peuvent être renommés ou ne plus être proposés, mais pas supprimés. Le numéro suffit donc à les reconnaître, sans attribut supplémentaire. La nouvelle facturation n'en teste aucun : seules ses grilles citent des types. Un type ajouté par le club reçoit un numéro jamais utilisé et suit les droits de saisie du vol standard.

La table remplace, au début de chaque requête, les listes lues par les écrans de vols. Tant que la migration n'est pas faite, les listes du fichier de configuration restent en place.

**Catégories de facturation.** Un membre a au plus une catégorie de facturation. Elle est distincte de la catégorie existante du membre (Membre, Extérieur…), qui sert aux filtres et aux statistiques : des membres portent les deux. Seul l'écran du trésorier la modifie ; la fiche du membre la montre au conseil d'administration, aux trésoriers et au membre lui-même. La catégorie « moins de 25 ans », reprise de l'ancienne case, porte un rôle qui permet au module ACES de la reconnaître quel que soit son nom.

La suppression d'un type ou d'une catégorie déjà utilisé est refusée (EF14). Le contrôle porte sur les membres, les vols, toutes les versions de configuration et les achats. Pour ne plus proposer un élément qui ne sert plus, le trésorier le désactive : il disparaît des sélecteurs et reste lisible dans l'historique.

### 3.5 Coexistence et bascule

La facturation se choisit par le réglage existant « Module de facturation » (paramètres, onglet Finances). La valeur `configurable` désigne la nouvelle facturation ; les autres (`accabs`, `cpta`…) désignent les modules historiques. L'administrateur passe de l'une à l'autre dans les deux sens, à tout moment (EF21, EF22).

Le réglage s'applique à tous les vols facturés ou refacturés tant qu'il est en place, quelle que soit leur date. Pour refacturer un ancien vol avec l'ancienne méthode, l'administrateur rebascule sur le module du club. Changer le réglage ne refacture rien par lui-même. La date d'effet (§3.1) ne départage que les versions de la configuration, pas les méthodes.

La facturation configurable est la classe `Facturation_configurable`, au même niveau que les modules historiques : les vols appellent l'une ou les autres de la même façon. Si aucune configuration ne s'applique, elle refuse le vol avec un message, avant toute modification : un vol existant garde sa facturation.

Le même réglage choisit aussi le menu « Aide » du club : la valeur `configurable` a un menu sans lien propre à un club.

Les modules historiques restent en place, pour permettre le retour en arrière. La facturation du carburant est hors périmètre : `configurable` ne facture pas les prises aux pompes. Seul le module ACES le fait aujourd'hui ; ce point est à résoudre avant de basculer ce club.

### 3.6 Non-régression

Le **comparateur** refacture en mode sans écriture tous les vols d'un déploiement, une fois avec le module historique et une fois avec la configuration générée (C4). Il compare ensuite produits, quantités, montants, libellés et payeurs, et liste chaque écart.

Un vol que les deux méthodes refusent ne prouve rien. C'est le cas quand les tarifs de l'époque ne sont plus en base. Le comparateur le rejoue alors avec les tarifs du jour, et le compte à part.

Pour les vols avion, il se lance par `bin/gvv_facturation_comparer.php`, qui peut aussi enregistrer en brouillon la configuration équivalente au module générique.

Une configuration de club n'est activée qu'avec un écart nul sur l'historique complet du club (EF19, critère d'acceptation 1).

Les catégories affectées aux membres lors de la reprise (EF20) sont déduites de ce que les modules historiques testent aujourd'hui. Le comparateur vérifie qu'elles sont correctes.

## 4. Risques

* **Expressivité** : un module historique peut contenir un cas que le modèle ne sait pas exprimer. On le découvrira au comparateur. La réponse est d'ajouter un critère, une fonction de quantité ou une composante à la liste fermée, jamais une échappatoire vers du code.
* **Libellés** : les libellés historiques sont parfois construits de façon ad hoc. Les modèles de libellé doivent offrir assez d'éléments variables pour les reproduire à l'identique.
* **Complexité perçue** : la configuration doit rester lisible pour le club le plus complexe. Ce point est à valider sur la plus complexe des configurations reprises, quelle que soit l'option C1.

## 5. Découpage en lots

L'ordre de réalisation, qui commence par la partie avion des lots 4 et 5, figure dans le [plan](../plans/configuration_facturation_plan.md).

| Lot | Composants de cette conception |
| :--- | :--- |
| 1 | Table des catégories de membre (§3.4) et catégorie de facturation du membre, qui remplace la case à cocher « moins de 25 ans ». Seul le module qui lit cette case est modifié ; les modules qui calculent l'âge ne changent pas |
| 2 | Table des types de vol et rôles système (§3.4) |
| 3 | Analyse des modules existants (composantes, critères, fonctions de quantité, formes de libellé) ; décision sur C2 à C4 après avis des trésoriers |
| 4 | Grilles tarifaires (C1), éditeur et format d'échange, moteur en mode sans écriture, simulateur, cas de référence si C3 est retenu (§2.1 à §2.3, §3.1 à §3.3) |
| 5 | Moteur en écriture, génération des configurations historiques et comparateur (§2.4, §3.5, §3.6) |
| 6 | Agent IA (§2.6) |

Les lots 1 et 2 obligent les modules historiques à lire les catégories et les types dans les nouvelles tables. Le comparateur du §3.6 est donc utile dès ces lots pour vérifier qu'ils ne changent aucune facturation.
