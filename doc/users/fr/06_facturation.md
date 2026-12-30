# Facturation

Ce guide présente le système de facturation et de gestion des comptes clients dans GVV. Vous apprendrez à gérer les tarifs, émettre des factures et suivre les paiements.

## Table des matières

1. [Vue d'ensemble](#vue-ensemble)
2. [Comptes clients](#comptes-clients)
3. [Tarification](#tarification) et [grilles tarifaires](#grilles-tarifaires)
4. [Génération de factures](#factures)
5. [Suivi des paiements](#paiements)
6. [Gestion des avoirs](#avoirs)

## Vue d'ensemble {#vue-ensemble}

Le système de facturation GVV gère :
- **Comptes clients** individuels pour chaque membre
- **Tarification** flexible par activité et aéronef
- **Facturation** automatique des vols
- **Suivi** des paiements et impayés
- **Comptabilité** intégrée

### Principe de fonctionnement

1. **Vols** saisis et validés
2. **Facturation** automatique selon tarifs
3. **Émission** de factures périodiques
4. **Encaissement** et suivi des paiements
5. **Intégration** comptable automatique

## Comptes clients {#comptes-clients}

### Vue des comptes

![Liste des factures](../screenshots/06_billing/01_invoice_list.png)

### Structure des comptes

Chaque membre dispose d'un compte client comprenant :

#### Informations de facturation
- **Nom** et adresse de facturation
- **Email** pour l'envoi des factures
- **Conditions** de paiement spécifiques
- **Mode** de facturation (mensuel, trimestriel)

#### Solde et mouvements
- **Solde actuel** (débiteur/créditeur)
- **Historique** des factures
- **Détail** des vols facturés
- **Paiements** enregistrés

#### Paramètres spécifiques
- **Tarifs** particuliers (si négociés)
- **Remises** accordées
- **Blocage** en cas d'impayé
- **Limite** de crédit autorisée

### Gestion des soldes

#### Solde débiteur
- **Factures** en attente de paiement
- **Vols** non encore facturés
- **Frais** divers (adhésion, assurance)

#### Solde créditeur
- **Avoirs** constitués
- **Trop-perçu** à rembourser
- **Acomptes** versés d'avance

## Tarification {#tarification}

### Types de tarifs

#### Tarifs horaires
- **Vol planeur** : Tarif par heure de vol
- **Remorquage** : Tarif par remorquage ou hauteur
- **Instruction** : Supplément instructeur
- **Location** : Mise à disposition d'aéronef

#### Tarifs forfaitaires
- **Baptêmes** : Prix fixe par vol découverte
- **Stages** : Forfait formation complète
- **Adhésion** : Cotisation annuelle
- **Assurance** : Prime d'assurance

### Paramétrage des tarifs

#### Par aéronef
- **Tarif spécifique** pour chaque planeur/avion
- **Variations** selon la période (saison)
- **Remises** membres vs externes
- **Majorations** spéciales (compétition)

#### Par type de membre
- **Membres** : Tarif préférentiel
- **Stagiaires** : Tarif formation
- **Occasionnels** : Tarif standard
- **Invités** : Tarif externe

### Application automatique

Les tarifs sont appliqués automatiquement :
- **Lors de la saisie** des vols
- **Selon le pilote** et l'aéronef utilisé
- **En fonction** de la durée et du type de vol
- **Avec calcul** des taxes applicables

## Grilles tarifaires (facturation configurable) {#grilles-tarifaires}

Les grilles tarifaires disent quels produits facturer pour chaque vol avion, ULM ou planeur, et en quelle quantité. Les prix restent définis dans les tarifs. Elles ne facturent les vols que si la valeur « configurable » est choisie dans la [configuration](21_configuration.md), onglet Finances ; on peut les préparer avant. Un vol sans grille en vigueur est alors refusé : préparez les grilles de tous les vols du club, avion et planeur.

Accès : menu **Compta**, **Grilles tarifaires**, pour les trésoriers. Un onglet sert aux vols avion et ULM, l'autre aux vols planeur. Le trésorier d'une section gère les grilles de sa section. Pour les grilles communes à toutes les sections, il faut être trésorier de toutes les sections qui ont ces vols, ou super-trésorier.

1. **Créer un brouillon**, à partir de la facturation générique de GVV (avion), de l'équivalent du module « accabs », « cpta », « dac » ou « ulm » (planeur), ou d'une version existante. Le bouton **Copier** sert aussi à restaurer une ancienne version.
2. **Régler la date d'effet** : la version s'applique aux vols à partir de cette date. Un brouillon issu d'un module de facturation commence au 01/01/1900, donc pour tous les vols.
3. **Remplir les onglets** :
   - *Exceptions* : les vols qui ne sont pas facturés du tout ;
   - *Lancement* (planeur) : treuil, remorqué, autonome ou extérieur ; la première ligne qui correspond s'applique ;
   - *Heures de vol* : la première ligne qui correspond au vol s'applique ; les cas particuliers se placent donc avant le cas général ;
   - *Moteur* (planeur) : temps de moteur, avec la même règle ;
   - *Suppléments* : toutes les lignes qui correspondent s'ajoutent.
4. **Corriger les erreurs** signalées sous les grilles : cas oublié, lignes qui se contredisent, ligne jamais appliquée. Deux lignes se contredisent quand un même vol peut correspondre aux deux sans que l'une soit un cas particulier de l'autre : GVV donne un exemple de vol. Précisez les critères de l'une, ou ajoutez avant elles une ligne pour ce cas. Un brouillon incomplet peut être enregistré.
5. **Enregistrer et activer**, possible quand aucune erreur ne reste.

Une version active ne se modifie plus : pour la corriger, copiez-la, modifiez la copie et activez-la. À date d'effet égale, elle remplace la précédente. Les vols déjà facturés ne changent pas tant qu'on ne les modifie pas. **Retirer** une version active l'archive : elle ne s'applique plus.

### Particularités des vols planeur

- **Critères** : la liste « Ajouter un critère » ajoute une colonne à la grille : hauteur de largage, terrain, propriété du planeur, âge, catégorie du pilote, forfait acheté… Une colonne laissée à « tous », ou vide, ne limite rien.
- **Hauteur** : les bornes sont comprises. « de 351 à 500 » s'applique à 351 m comme à 500 m ; une borne vide est sans limite.
- **Par tranche de hauteur** : avec « au-delà de 500 » et « par tranche de 100 », un largage à 850 m compte 3 tranches.
- **Minutes non facturées** : avec 30, un vol de 45 minutes compte pour 15 minutes, et un vol de 30 minutes ou moins n'est pas facturé.
- **Heures par an, au plus** : pour un forfait limité, par exemple à 15 heures. Au-delà, le reste du vol va à la ligne suivante qui correspond ; prévoyez-la toujours. Pour un pilote qui a plusieurs forfaits, la première ligne qui correspond s'applique.
- **Crédits de tickets** : le dernier onglet donne des tickets au treuillard ou au pilote remorqueur indiqué sur le vol, par exemple 0,1 ticket par treuillée.
- **Tickets** : une ligne peut être payée avec un ticket. Si celui qui paie n'en a plus, elle est facturée au tarif.

### Essayer une version avec le simulateur

Le bouton **Simuler** ouvre un formulaire proche de la saisie d'un vol. Il affiche ce que ce vol coûterait avec la version choisie, même si c'est un brouillon : produits, quantités, prix, payeur, tickets, et la ligne de grille en cause. Aucune facturation n'est créée et aucun ticket n'est décompté. Le simulateur utilise la version enregistrée : enregistrez d'abord vos modifications. Pour les grilles propres à une section, choisissez cette section en haut de la page.

### Exporter et charger un fichier

Le bouton **Exporter** télécharge une version dans un fichier CSV, modifiable avec LibreOffice ou Excel. Gardez la première ligne et les titres des colonnes, et enregistrez au format CSV. Pour accepter plusieurs types de vol ou plusieurs machines, séparez-les par `|` ; une case vide les accepte tous.

L'administrateur du club peut **charger** ce fichier, dans le même club ou dans un autre. GVV montre les différences avec les grilles en place et signale ce qui n'existe pas dans le club (produit, type de vol, machine). Après confirmation, un brouillon est créé ; il reste à l'activer.

GVV est livré avec les grilles d'Abbeville et de CPTA, dans le dossier `install/grilles_tarifaires` : un fichier pour les vols planeur et un pour les vols avion et ULM. Elles peuvent servir de modèle à un autre club, qui remplacera les noms de produits par les siens. Le fichier planeur de CPTA demande un type de ticket nommé « treuillé ».

## Types de vol {#types-vol}

Menu **Compta**, **Types de vol**, pour les trésoriers. Cet écran définit les types proposés à la saisie des vols avion, ULM et planeur, sur lesquels s'appuie la facturation.

- **Ajouter un type** : donnez un nom et un abrégé, utilisé dans les tableaux. Pensez ensuite à vérifier que vos grilles tarifaires prévoient ce type.
- **Ne plus proposer un type** : décochez « Proposé à la saisie ». Il disparaît des nouveaux vols et reste visible sur les vols passés.
- **Supprimer un type** : possible seulement s'il n'est porté par aucun vol et cité dans aucune version des grilles. Les types marqués « type de GVV » ne se suppriment pas.

## Catégories de facturation {#categories-facturation}

Menu **Compta**, **Catégories de facturation**, pour les trésoriers. Une catégorie permet d'appliquer un tarif particulier à certains membres : moins de 25 ans, militaires… Un membre sans catégorie paie le tarif ordinaire.

- **Affecter une catégorie** : choisissez le membre, la catégorie, puis « Affecter ». Pour la retirer, choisissez « Aucune » sur la ligne du membre.
- **Moins de 25 ans** : cette catégorie remplace l'ancienne case de la fiche du membre. Les membres dont la case était cochée l'ont reçue. Elle ne s'enlève pas seule quand le membre vieillit : c'est à vous de la retirer. Elle ne sert qu'aux clubs qui facturent selon cette catégorie ; ceux qui facturent selon la date de naissance ne sont pas concernés.
- **Supprimer une catégorie** : possible seulement si aucun membre ne la porte et si aucune version des grilles, en service ou en préparation, ne la cite.

La catégorie est visible sur la fiche par le conseil d'administration, les trésoriers et le membre lui-même.

## Génération de factures {#factures}

### Facturation périodique

#### Processus automatique
1. **Sélection** de la période (mois, trimestre)
2. **Calcul** des montants dus par membre
3. **Génération** des factures PDF
4. **Envoi** automatique par email
5. **Mise à jour** des comptes clients

#### Facturation manuelle
- **Facture** individuelle pour un membre
- **Correction** d'erreurs de facturation
- **Ajout** de prestations ponctuelles
- **Avoir** ou remboursement

### Contenu des factures

#### En-tête
- **Informations** du club émetteur
- **Coordonnées** du client
- **Numéro** de facture unique
- **Dates** d'émission et d'échéance

#### Détail des prestations
- **Liste** des vols effectués
- **Détail** : date, aéronef, durée, tarif
- **Calculs** : sous-totaux, taxes, remises
- **Total** à payer

#### Conditions
- **Mode** de paiement accepté
- **Délai** de paiement
- **Pénalités** de retard
- **Coordonnées** pour questions

### Formats et envoi

#### Formats disponibles
- **PDF** : Format standard pour l'envoi
- **Email** : Envoi automatique avec accusé
- **Papier** : Impression pour archives
- **Export** : Intégration comptable

#### Personnalisation
- **Logo** du club
- **Mentions** légales spécifiques
- **Conditions** particulières
- **Design** adapté à l'image du club

## Suivi des paiements {#paiements}

### Enregistrement des paiements

#### Modes de paiement
- **Espèces** : Encaissement direct
- **Chèque** : Suivi des remises en banque
- **Virement** : Rapprochement bancaire
- **Carte bancaire** : Paiement en ligne
- **Prélèvement** : Automatisation

#### Saisie des règlements
1. **Sélection** de la facture payée
2. **Montant** et mode de paiement
3. **Date** d'encaissement
4. **Référence** (numéro de chèque, virement)
5. **Validation** et mise à jour du solde

### Relances et impayés

#### Relances automatiques
- **1ère relance** : J+10 après échéance
- **2ème relance** : J+30 avec majoration
- **Mise en demeure** : J+60 procédure
- **Blocage** du compte si nécessaire

#### Gestion des impayés
- **Suspension** des droits de vol
- **Négociation** d'échéanciers
- **Procédures** de recouvrement
- **Provisions** pour créances douteuses

### Tableaux de bord

#### Suivi financier
- **Chiffre d'affaires** par période
- **En-cours** client total
- **Taux** de recouvrement
- **Délai** moyen de paiement

#### Analyses
- **CA** par type d'activité
- **Rentabilité** par aéronef
- **Évolution** des tarifs
- **Comparaisons** inter-périodes

## Gestion des avoirs {#avoirs}

### Création d'avoirs

#### Cas d'usage
- **Annulation** de vol pour météo
- **Erreur** de facturation
- **Geste commercial** du club
- **Remboursement** de prestations

#### Processus
1. **Identification** du motif d'avoir
2. **Calcul** du montant à créditer
3. **Génération** de l'avoir
4. **Notification** au client
5. **Imputation** sur le compte

### Utilisation des avoirs

#### Compensation
- **Imputation** automatique sur factures suivantes
- **Déduction** lors de nouveaux achats
- **Report** sur la période suivante

#### Remboursement
- **Demande** explicite du client
- **Virement** ou chèque de remboursement
- **Clôture** de l'avoir

## Intégration comptable

### Écritures automatiques

GVV génère automatiquement :
- **Ventes** : Comptabilisation des factures
- **Encaissements** : Mouvements de trésorerie
- **TVA** : Déclarations fiscales
- **Créances** : Suivi des impayés

### Export comptable

#### Formats standards
- **FEC** : Fichier des écritures comptables
- **CSV** : Import dans logiciels comptables
- **Balance** : États de synthèse
- **Grand livre** : Détail par compte

## Bonnes pratiques

### Facturation régulière

- **Facturez** mensuellement pour le suivi
- **Validez** les vols rapidement
- **Vérifiez** les tarifs appliqués
- **Contrôlez** les calculs automatiques

### Communication client

- **Informez** des changements de tarifs
- **Expliquez** les factures détaillées
- **Répondez** rapidement aux questions
- **Facilitez** les modes de paiement

### Suivi financier

- **Surveillez** les impayés de près
- **Relancez** rapidement les retards
- **Négociez** les difficultés de paiement
- **Provisionnez** les créances douteuses

## Cas d'usage spécifiques

### Nouveau membre

1. **Création** du compte client
2. **Configuration** des tarifs applicables
3. **Information** sur les conditions
4. **Première** facturation

### Membre occasionnel

1. **Facturation** immédiate après vol
2. **Paiement** comptant ou carte
3. **Pas** de compte en cours
4. **Tarif** externe appliqué

### Stage de formation

1. **Facturation** forfaitaire du stage
2. **Acompte** à l'inscription
3. **Solde** en fin de formation
4. **Détail** des vols inclus

## Dépannage

### Problèmes fréquents

#### "Tarif incorrect appliqué"
- Vérifiez la configuration des tarifs
- Contrôlez les dates de validité
- Recalculez si nécessaire

#### "Facture non envoyée"
- Vérifiez l'adresse email du client
- Contrôlez les paramètres SMTP
- Consultez les logs d'envoi

#### "Solde client incorrect"
- Vérifiez les paiements saisis
- Contrôlez les avoir émis
- Recalculez le solde

---

**Guide GVV** - Gestion Vol à Voile  
*Facturation - Version française*  
*Mis à jour en décembre 2024*

[◀ Calendrier des vols](05_calendrier.md) | [Retour à l'index](README.md) | [Comptabilité ▶](07_comptabilite.md)