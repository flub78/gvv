# Comptabilité

Ce guide présente le système comptable intégré de GVV. Vous apprendrez à gérer le plan comptable, saisir des écritures et produire les états financiers de votre club.

## Table des matières

1. [Vue d'ensemble](#vue-densemble)
2. [Plan comptable](#plan-comptable)
3. [Saisie d'écritures](#saisie-décritures)
4. [Rapprochement bancaire](#rapprochement-bancaire)
5. [États financiers](#états-financiers)
6. [Clôture d'exercice](#clôture-dexercice)
7. [Gestion des éléments inactifs](#gestion-des-éléments-inactifs)

## Vue d'ensemble

GVV intègre un système comptable complet adapté aux associations :
- **Comptabilité** en partie double
- **Plan comptable** spécialisé aéroclub
- **Saisie** manuelle et automatique
- **États financiers** réglementaires
- **Gestion** multi-exercices

### Principe de fonctionnement

- **Intégration** : Les vols facturés génèrent automatiquement des écritures
- **Contrôle** : Chaque écriture est équilibrée (débit = crédit)
- **Suivi** : Suivi en temps réel de la situation financière
- **Reporting** : États financiers disponibles à tout moment

## Plan comptable

### Structure du plan

![Plan comptable](../screenshots/07_accounting/01_chart_of_accounts.png)

Le plan comptable suit la nomenclature française adaptée aux associations :

#### Classe 1 - Comptes de capitaux
- **10** : Capital associatif
- **11** : Réserves
- **12** : Résultats (bénéfices/pertes)
- **13** : Subventions d'investissement
- **16** : Emprunts et dettes assimilées

#### Classe 2 - Comptes d'immobilisations
- **21** : Immobilisations corporelles (aéronefs, bâtiments)
- **24** : Mobilier et matériel
- **28** : Amortissements des immobilisations

#### Classe 3 - Comptes de stocks
- **31** : Carburant et lubrifiants
- **32** : Pièces de rechange
- **37** : Stocks de marchandises

#### Classe 4 - Comptes de tiers
- **41** : Clients (membres, externes)
- **40** : Fournisseurs
- **44** : État et collectivités (TVA, subventions)
- **42** : Personnel

#### Classe 5 - Comptes financiers
- **51** : Banques
- **53** : Caisse
- **58** : Placements financiers

#### Classes 6 et 7 - Charges et produits
- **60** : Achats (carburant, pièces)
- **61** : Services extérieurs (maintenance, assurances)
- **62** : Autres services (communications, formations)
- **63** : Impôts et taxes
- **64** : Charges de personnel
- **65** : Autres charges
- **70** : Ventes (heures de vol, formations)
- **74** : Subventions d'exploitation
- **75** : Autres produits

### Personnalisation

Le plan peut être adapté selon :
- **Taille** du club (simplification possible)
- **Activités** spécifiques (ULM, parapente)
- **Obligations** légales locales
- **Besoins** de suivi particuliers

## Saisie d'écritures

### Interface de saisie

Choisissez le compte débité et le compte crédité, le montant et le libellé. Vous pouvez joindre un justificatif.

![Saisie d'écritures](../screenshots/07_accounting/02_journal_entries.png)

### Types d'écritures

#### Écritures automatiques
- **Ventes** : Factures clients générées
- **Encaissements** : Paiements des factures
- **Achats** : Factures fournisseurs
- **Salaires** : Paie du personnel

#### Écritures manuelles
- **Opérations diverses** (OD)
- **Corrections** d'erreurs
- **Écritures** de régularisation
- **Amortissements** et provisions

### Processus de saisie

#### Informations obligatoires
1. **Date** de l'opération
2. **Journal** (ventes, achats, banque, OD)
3. **Libellé** descriptif de l'opération
4. **Comptes** débités et crédités
5. **Montants** (équilibre obligatoire)

#### Contrôles automatiques
- **Équilibrage** débit/crédit
- **Cohérence** des dates
- **Existence** des comptes
- **Conformité** des montants

### Journaux comptables

#### Journal des ventes
- **Factures** clients
- **Avoirs** accordés
- **TVA** sur ventes
- **Remises** et escomptes

#### Journal des achats
- **Factures** fournisseurs
- **Notes** de frais
- **TVA** déductible
- **Immobilisations**

#### Journal de banque
- **Virements** reçus et émis
- **Prélèvements** automatiques
- **Frais** bancaires
- **Agios** et intérêts

#### Journal d'OD (Opérations Diverses)
- **Écritures** de correction
- **Provisions** et amortissements
- **Régularisations** fin d'exercice
- **Affectation** de résultat

## Rapprochement bancaire

### Principe

Le rapprochement consiste à vérifier la concordance entre :
- **Comptabilité** : Écritures de banque saisies
- **Relevé bancaire** : Mouvements réels du compte

### Processus de rapprochement

#### Préparation
1. **Import** ou saisie du relevé bancaire
2. **Identification** des opérations non rapprochées
3. **Recherche** de correspondances automatiques
4. **Validation** manuelle des incertitudes

#### Réconciliation
- **Pointage** des opérations identiques
- **Identification** des opérations manquantes
- **Saisie** des mouvements oubliés
- **Investigation** des écarts

#### Validation
- **Solde comptable** = Solde bancaire
- **Toutes opérations** rapprochées
- **Justification** des écarts temporaires
- **Clôture** du rapprochement

### Opérations courantes

#### Écarts fréquents
- **Chèques émis** non encore encaissés
- **Virements** en cours de traitement
- **Frais bancaires** non comptabilisés
- **Erreurs** de saisie

#### Régularisations
- **Correction** des erreurs identifiées
- **Comptabilisation** des frais bancaires
- **Annulation** des doublons
- **Ajustement** des soldes

## États financiers

### Bilan comptable

#### Structure du bilan

**ACTIF**
- **Immobilisations** : Aéronefs, bâtiments, matériel
- **Actif circulant** : Stocks, créances, disponibilités

**PASSIF**
- **Capitaux propres** : Fonds associatifs, réserves
- **Dettes** : Emprunts, fournisseurs, dettes diverses

#### Analyse financière
- **Fonds de roulement** : Capacité de financement
- **Besoin en fonds de roulement** : Décalages de trésorerie
- **Trésorerie nette** : Liquidités disponibles
- **Ratios** de structure financière

### Compte de résultat

#### Produits d'exploitation
- **Ventes** : Heures de vol, formations, services
- **Subventions** : Aides publiques et privées
- **Autres produits** : Manifestations, locations

#### Charges d'exploitation
- **Achats** : Carburant, pièces détachées
- **Services** : Maintenance, assurances, communications
- **Personnel** : Salaires et charges sociales
- **Amortissements** : Dépréciation des immobilisations

#### Résultat
- **Résultat d'exploitation** : Activité principale
- **Résultat financier** : Placements et emprunts
- **Résultat exceptionnel** : Opérations exceptionnelles
- **Résultat net** : Bénéfice ou perte de l'exercice

### Autres états

#### Balance générale
- **Liste** de tous les comptes
- **Soldes** débiteurs et créditeurs
- **Mouvements** de la période
- **Contrôle** d'équilibre

#### Grand livre
- **Détail** par compte
- **Chronologie** des écritures
- **Cumuls** progressifs
- **Justificatifs** attachés

#### Journaux
- **Écritures** par journal
- **Ordre chronologique**
- **Contrôles** d'équilibre
- **Références** des pièces

## Clôture d'exercice

### Préparation

#### Vérifications préalables
- **Tous les vols** facturés
- **Toutes les factures** saisies
- **Rapprochements** bancaires à jour
- **Inventaires** physiques réalisés

#### Écritures de régularisation
- **Charges à payer** : Factures non reçues
- **Produits à recevoir** : Ventes non facturées
- **Charges constatées d'avance** : Assurances, abonnements
- **Produits constatés d'avance** : Cotisations, stages

### Écritures de clôture

#### Amortissements
- **Calcul** des dotations annuelles
- **Comptabilisation** des amortissements
- **Mise à jour** des valeurs nettes
- **Contrôle** de cohérence

#### Provisions
- **Évaluation** des risques
- **Provision** pour créances douteuses
- **Provision** pour réparations
- **Provision** pour congés payés

#### Affectation du résultat
- **Calcul** du résultat définitif
- **Proposition** d'affectation
- **Vote** en assemblée générale
- **Comptabilisation** de l'affectation

### Clôturer un exercice

Le super-trésorier choisit la section active, puis **Clôture de l'exercice**
dans le menu de comptabilité. GVV propose le premier exercice terminé et encore
ouvert, et affiche les comptes qui seront soldés, avec leur solde au 31
décembre.

1. Choisissez le compte de fonds associatif ou de capital qui reçoit le
   résultat de l'exercice précédent.
2. Confirmez la clôture.

GVV passe les écritures de clôture au 31 décembre, remet à zéro les charges et
les produits, pose la date de gel et enregistre les soldes de tous les comptes.
Si une étape échoue, rien n'est modifié.

La clôture est refusée, avec son motif, si l'exercice n'est pas terminé ou déjà
clos, si l'exercice précédent est encore ouvert, s'il manque un compte 120 ou
129, ou si un exercice déjà clos a été altéré
(voir [Contrôle des exercices clos](#contrôle-des-exercices-clos)).

Il n'y a pas d'écriture d'ouverture : les soldes des comptes de bilan se
poursuivent d'une année sur l'autre.

### Rouvrir un exercice

Seul l'administrateur du club peut rouvrir un exercice, et seulement le dernier
exercice clos de la section. Ses comptes ont pu être approuvés en assemblée
générale : préférez une [écriture inverse](#corriger-une-erreur-dun-exercice-clos)
pour une erreur isolée.

La page **Décloture** affiche les écritures de clôture qui seront supprimées et
demande un motif. La date de gel précédente est rétablie. Les soldes de la
clôture restent consultables. À la nouvelle clôture, GVV affiche les comptes
dont le solde a changé, avec l'ancienne et la nouvelle valeur.

### Historique des clôtures

La page **Historique des clôtures** indique qui a clos ou rouvert un exercice,
changé une date de gel ou accepté un écart, quand et pour quel motif. L'année de
l'exercice donne accès aux soldes enregistrés à la clôture.

### Date de gel

La **date de gel** d'une section est le dernier jour de sa période close. Les
soldes sont calculés à partir de toutes les écritures depuis l'origine :
modifier une écriture ancienne changerait donc des bilans déjà approuvés.

Jusqu'à la date de gel comprise, GVV refuse :

- de créer, modifier ou supprimer une écriture, quel que soit l'écran : saisie,
  import, facturation d'un vol, achat, paiement en ligne, rapprochement ;
- de faire entrer une écriture dans la période close, ou de l'en sortir ;
- de changer le code comptable ou la section d'un compte qui a des écritures
  closes. Son nom reste modifiable.

Restent possibles : pointer une écriture, la rapprocher d'un relevé bancaire,
lui ajouter un justificatif.

Le message de refus indique la section et sa date de gel. C'est la section de
l'écriture qui compte, et non la section active. Quand une opération porte sur
plusieurs écritures et que l'une d'elles est refusée, aucune n'est enregistrée
ni supprimée. À l'import, les écritures closes sont signalées dès la
prévisualisation et ne peuvent pas être sélectionnées.

### Corriger une erreur d'un exercice clos

Une écriture close ne se modifie pas : on l'annule par une **écriture inverse**
dans l'exercice ouvert, puis on saisit l'écriture correcte.

Exemple : en 2026, exercice clos, une facture d'essence de 120 € a été saisie
pour 210 €.

| Date | Débit | Crédit | Montant |
|---|---|---|---|
| 15/06/2026, erronée | 606 Essence | 512 Banque | 210 € |
| 10/01/2027, écriture inverse | 512 Banque | 606 Essence | 210 € |
| 10/01/2027, écriture correcte | 606 Essence | 512 Banque | 120 € |

1. Dans le journal du compte, utilisez le bouton
   **Annuler par une écriture inverse** de l'écriture erronée. Il est aussi
   proposé sur sa fiche, et quand vous essayez de la supprimer.
2. Vérifiez la date et le libellé, puis confirmez.
3. Choisissez **Saisir l'écriture correcte** : le formulaire est prérempli. La
   section active doit être celle de l'écriture d'origine.

Le bilan de 2026 ne change pas. La correction améliore le résultat de 2027 de
90 € : GVV vous en avertit quand l'écriture touche une charge ou un produit.
Chaque écriture donne accès à l'autre. Une écriture ne peut être annulée qu'une
fois, et une écriture de clôture ne s'annule pas ainsi.

### Contrôle des exercices clos

La page **Contrôle des exercices clos** recalcule les soldes de chaque exercice
clos et les compare à ceux enregistrés à sa clôture. Elle ne modifie rien.

- **Conforme** : aucun solde n'a changé.
- **Écarts** : les comptes concernés sont affichés avec le solde attendu et le
  solde constaté. L'exercice a été altéré hors des écrans de GVV, par exemple
  par une intervention directe sur la base.

Un écart bloque la prochaine clôture de la section. Cherchez d'abord sa cause et
corrigez-la. Si le nouveau solde est le bon, l'administrateur du club accepte
l'écart avec un motif ; l'ancienne valeur reste dans l'historique.

Pour les exercices clos avant la mise en service de ce contrôle, les soldes ont
été « établis après coup » : comparez-les une fois aux bilans approuvés.

## Contrôles et audits

### Contrôles internes

#### Contrôles automatiques
- **Équilibrage** des écritures
- **Cohérence** des dates
- **Séquencement** des numéros
- **Totalisation** des journaux

#### Contrôles manuels
- **Révision** des comptes
- **Justification** des soldes
- **Validation** des écritures
- **Supervision** des clôtures

### Audits externes

#### Préparation
- **Dossier** de révision complet
- **Justificatifs** des écritures
- **Procédures** documentées
- **Contrôles** effectués

#### Suivi des recommandations
- **Plan d'action** sur les observations
- **Mise en œuvre** des améliorations
- **Suivi** des corrections
- **Reporting** aux dirigeants

## Bonnes pratiques

### Saisie quotidienne

- **Enregistrez** les opérations rapidement
- **Numérotez** et classez les pièces
- **Sauvegardez** régulièrement
- **Contrôlez** l'équilibre des écritures

### Organisation

- **Planifiez** les tâches comptables
- **Documentez** les procédures
- **Formez** les utilisateurs
- **Auditez** régulièrement

### Sécurité

- **Limitez** les accès aux fonctions sensibles
- **Sauvegardez** les données comptables
- **Archivez** les pièces justificatives
- **Respectez** les obligations légales

## Gestion des éléments inactifs

GVV permet de masquer les éléments qui ne sont plus utilisés sans perdre leur historique. Cette fonctionnalité s'applique aux **comptes**, **membres** et **aéronefs**.

### Principe général

Les éléments inactifs :
- ✅ **Restent dans la base de données** avec tout leur historique
- ✅ **N'apparaissent plus dans les listes** et sélecteurs par défaut
- ✅ **Peuvent être réactivés** à tout moment
- ✅ **Simplifient l'interface** en réduisant les options affichées

### Comptes masqués

#### Quand masquer un compte ?

Un compte peut être masqué lorsque :
- Son **solde est à 0 €** (condition obligatoire)
- Il n'est **plus utilisé** (ex : ancien compte bancaire, pilote parti)
- Vous souhaitez **alléger les listes** sans perdre l'historique

#### Comment masquer un compte

1. Accédez à **Compta → Balance détaillée**
2. Cliquez sur **Modifier** pour le compte souhaité
3. Vérifiez que le **solde est à 0 €**
4. Cochez la case **"Masqué"**
5. Cliquez sur **Valider**

**Note** : Si le solde n'est pas à 0 €, la case à cocher est désactivée avec un message d'avertissement.

#### Effet du masquage

Un compte masqué n'apparaît plus dans :
- Les **sélecteurs de comptes** (dropdowns)
- Les **listes de comptes** (Balance détaillée/générale)
- Le **journal comptable** pour la saisie
- Les **rapports** (par défaut)

#### Comment voir et démasquer un compte

1. Accédez à **Compta → Balance détaillée**
2. Ouvrez les **Filtres**
3. Dans la section **"Masqué"**, sélectionnez :
   - **"Tous les comptes"** → Voir masqués ET non masqués
   - **"Comptes masqués uniquement"** → Voir uniquement les masqués
4. Pour démasquer : **Modifier** le compte et **décocher** "Masqué"

#### Exemples d'utilisation

**Compte client 411 d'un pilote parti** :
- Solde à 0 € → Masquer le compte
- N'apparaît plus dans les sélecteurs de pilote
- Historique de vol conservé

**Ancien compte bancaire 512** :
- Fonds transférés → Solde à 0 €
- Masquer le compte
- N'encombre plus les saisies d'écritures

### Membres inactifs

#### Principe

Un membre inactif est un membre qui :
- A quitté le club
- N'est plus pilote
- Doit être conservé pour l'historique

#### Comment rendre un membre inactif

1. Accédez à **Membres → Liste des membres**
2. Cliquez sur **Modifier** pour le membre
3. Décochez la case **"Actif"**
4. Cliquez sur **Valider**

**Note** : Contrairement aux comptes, il n'y a pas de condition de solde pour désactiver un membre.

#### Effet

Un membre inactif n'apparaît plus dans :
- Les **sélecteurs de pilotes** pour la saisie de vols
- Les **listes de membres actifs**
- Les **statistiques des pilotes actifs**

#### Comment voir et réactiver un membre

1. Accédez à **Membres → Liste des membres**
2. Utilisez le **filtre "Actif"** pour afficher les inactifs
3. Pour réactiver : **Modifier** le membre et **cocher** "Actif"

### Aéronefs inactifs

#### Principe

Un aéronef inactif est un appareil :
- Vendu ou détruit
- En maintenance longue durée
- Immobilisé temporairement

#### Comment rendre un aéronef inactif

1. Accédez à **Aéronefs → Liste des aéronefs**
2. Cliquez sur **Modifier** pour l'aéronef
3. Décochez la case **"Actif"**
4. Cliquez sur **Valider**

#### Effet

Un aéronef inactif n'apparaît plus dans :
- Les **sélecteurs d'aéronefs** pour la saisie de vols
- Le **calendrier de réservation**
- Les **statistiques d'utilisation**

#### Comment voir et réactiver un aéronef

1. Accédez à **Aéronefs → Liste**
2. Utilisez le **filtre "Actif"** pour afficher les inactifs
3. Pour réactiver : **Modifier** l'aéronef et **cocher** "Actif"

### Comparaison des mécanismes

| Élément | Condition | Effet masquage | Réactivation |
|---------|-----------|----------------|--------------|
| **Compte** | Solde = 0 € | Invisible partout | Sans condition |
| **Membre** | Aucune | Invisible dans sélecteurs | Sans condition |
| **Aéronef** | Aucune | Invisible dans sélecteurs/calendrier | Sans condition |

### Bonnes pratiques

#### Pour les comptes
- ✅ Masquer régulièrement les comptes soldés
- ✅ Vérifier le solde avant de tenter de masquer
- ✅ Utiliser le filtre pour retrouver les masqués
- ❌ Ne pas supprimer, masquer plutôt

#### Pour les membres
- ✅ Désactiver les pilotes partis en fin de saison
- ✅ Conserver les inactifs pour l'historique des vols
- ✅ Documenter la raison (champ notes)
- ❌ Ne pas supprimer les membres avec des vols

#### Pour les aéronefs
- ✅ Désactiver les appareils vendus/détruits
- ✅ Désactiver temporairement si maintenance longue
- ✅ Réactiver après remise en service
- ❌ Ne pas supprimer (historique de vols)

### Cas particuliers

#### Membre avec compte client 411 non soldé

Si un membre doit partir mais son compte n'est pas à 0 :
1. **Régulariser le compte** en priorité
2. Une fois soldé, **masquer le compte**
3. Ensuite, **désactiver le membre**

#### Aéronef vendu avec solde d'amortissement

Si un aéronef est vendu :
1. Passer l'**écriture de cession** (compte 775)
2. **Solder les comptes** d'immobilisation et amortissement
3. **Masquer les comptes** d'immobilisation
4. **Désactiver l'aéronef**

---

**Guide GVV** - Gestion Vol à Voile  
*Comptabilité - Version française*  
*Mis à jour en octobre 2024*

[◀ Facturation](06_facturation.md) | [Retour à l'index](README.md) | [Rapports ▶](08_rapports.md)