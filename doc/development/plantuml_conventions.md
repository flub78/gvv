# Conventions PlantUML

Cette page fixe les types de diagrammes utilisés dans GVV et le sens de leurs flèches. Elle s'applique à tout nouveau diagramme et à tout diagramme existant que l'on modifie. Les diagrammes antérieurs ne sont pas tous conformes : un diagramme est mis en conformité quand on le modifie.

Syntaxe complète : [documentation PlantUML](https://plantuml.com/fr/).

## Règles communes

* **Emplacement.** Chaque diagramme est un fichier `.puml` séparé, dans un sous-répertoire `diagrams/` à côté du document qui l'utilise. Le nom de fichier reprend le sujet du document (`multitenant_composants.puml`).
* **Génération.** `plantuml -tpng <fichier>.puml` produit le `.png` à côté du source. Le `.puml` et le `.png` sont commités ensemble ; l'image est régénérée à chaque modification du source.
* **Intégration.** Le document affiche l'image par un chemin relatif (`![Composants](diagrams/multitenant_composants.png)`), pour qu'elle apparaisse sur GitHub. Sous l'image, une ligne en italique renvoie à cette page :

  ```markdown
  *Conventions des diagrammes : [PlantUML dans GVV](../development/plantuml_conventions.md#séquence).*
  ```

* **Langue.** Les libellés sont en français. Les noms de tables, de colonnes, de classes et de fichiers restent tels qu'ils sont dans le code.
* **Légende.** Un diagramme suit la convention de son type. S'il doit s'en écarter, ou si son type n'en fixe pas pour un élément utilisé, il porte une légende (`legend … endlegend`) qui l'explique.
* **Sobriété.** Un diagramme montre une seule chose (structure, enchaînement ou échanges). Pas de couleurs ni de styles sans signification ; s'il y en a, la légende les explique.

## Types utilisés

| Type | Sert à | Exemple |
|---|---|---|
| [Composants](#composants) | Les briques d'une architecture et leurs relations | `doc/design_notes/diagrams/multitenant_composants.puml` |
| [Entité-association](#entité-association) | Le schéma de la base | `doc/design_notes/diagrams/gestion_documentaire_schema.puml` |
| [Séquence](#séquence) | Les échanges entre briques dans un scénario | `doc/design_notes/diagrams/multitenant_ajout_club.puml` |
| [Classes](#classes) | Les relations entre classes PHP | |
| [Activité](#activité) | Un algorithme ou une suite de décisions | `doc/design_notes/diagrams/multitenant_resolution.puml` |

Un autre type (états, déploiement…) peut être utilisé s'il est le plus clair ; il est alors ajouté à cette page avec sa convention.

## Composants

| Flèche | Syntaxe | Sens |
|---|---|---|
| Pleine | `A --> B` | A appelle B, lui transmet des données ou écrit dans B |
| Pointillés | `A ..> B` | A lit une configuration ou un secret dans B (dépendance) |

* Le libellé de la flèche dit ce qui est fait ou transmis (`écrit`, `lance`, `sauvegardes`).
* Les acteurs (`actor`) sont les personnes ; les tâches planifiées et les services externes sont des `node`, `cloud` ou `database`.
* Les `package` regroupent ce qui partage un emplacement ou une frontière de sécurité (code servi par le web, données hors web).

```plantuml
[Console opérateur] as console
[Registre des clubs] as registry
file "plateforme.php" as conf
console --> registry : ajoute un club
console ..> conf : authentification
```

## Entité-association

Notation « pattes de corbeau » de PlantUML.

| Syntaxe | Sens |
|---|---|
| `A \|\|--o{ B` | un A pour zéro ou plusieurs B (clé étrangère obligatoire dans B) |
| `A \|o--o{ B` | zéro ou un A pour zéro ou plusieurs B (clé étrangère facultative dans B) |
| `A \|\|--\|\| B` | un A pour exactement un B |
| `A \|\|--\|{ B` | un A pour au moins un B |

* Chaque table est une `entity` ; la clé primaire est au-dessus du séparateur `--`, les autres colonnes en dessous.
* Le libellé de la relation est le nom de la colonne de clé étrangère, ou le rôle de la relation si la colonne n'est pas parlante.
* Les colonnes d'audit (`created_at`, `updated_at`, `created_by`, `updated_by`) peuvent être omises ; une note le signale.

```plantuml
hide circle
entity document_types {
  * id
  --
  name
}
entity archived_documents {
  * id
  --
  document_type_id
}
document_types ||--o{ archived_documents : document_type_id
```

## Séquence

| Flèche | Syntaxe | Sens |
|---|---|---|
| Pleine | `A -> B : message` | A appelle B ou lui envoie un message |
| Pointillés | `B --> A : résultat` | B répond à A |

* Une réponse n'est dessinée que si elle porte une information utile au lecteur.
* Les variantes d'un scénario sont des blocs `alt` / `else` ; une étape facultative est un bloc `opt` ; une répétition est un bloc `loop`.
* Le premier participant est la personne ou le système qui déclenche le scénario.

```plantuml
actor "Opérateur" as op
participant "Console" as console
participant "Provisionneur" as prov
op -> console : ajoute un club
console -> prov : créer la base
prov --> console : identifiants
```

## Classes

Notation UML standard.

| Syntaxe | Sens |
|---|---|
| `A <\|-- B` | B hérite de A |
| `A <\|.. B` | B implémente l'interface A |
| `A *-- B` | A contient B, qui n'existe pas sans A (composition) |
| `A o-- B` | A référence B, qui existe sans A (agrégation) |
| `A --> B` | A connaît et utilise B (association) |
| `A ..> B` | A dépend de B ponctuellement (paramètre, création, appel statique) |

* Seuls les attributs et méthodes utiles à la compréhension sont montrés ; `hide empty members` masque les compartiments vides.
* Les cardinalités sont indiquées aux extrémités quand elles ne sont pas évidentes (`A "1" --> "0..*" B`).

```plantuml
hide empty members
class CI_Controller
class Gvv_Controller
class Membre
class Common_Model
class Membres_model
interface Provisionneur
class Provisionneur_hestia
CI_Controller <|-- Gvv_Controller
Gvv_Controller <|-- Membre
Common_Model <|-- Membres_model
Membre --> Membres_model
Provisionneur <|.. Provisionneur_hestia
```

## Activité

Syntaxe « nouvelle » de PlantUML (`start`, `:action;`, `if … then … else … endif`, `stop`).

* Les flèches, implicites, donnent l'ordre des étapes.
* Une condition est une question (`if (Club connu et actif ?) then (oui)`), et chaque branche est étiquetée.
* Une fin anormale (refus, erreur) se termine par `stop` après une action qui dit ce qui est renvoyé ou affiché.
* Les acteurs ou briques qui exécutent les étapes, s'il y en a plusieurs, sont séparés par des couloirs (`|Nom|`).

```plantuml
start
:Fichier demandé par un membre;
if (Membre connecté ?) then (non)
  :Redirection vers la connexion;
  stop
endif
if (Droit de lecture sur le document ?) then (non)
  :Page « accès refusé » (403);
  stop
endif
:Envoi du fichier;
stop
```
