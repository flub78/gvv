# PRD - Intégrité des exercices clos

Statut : validé. Date : 2027-01-02.
Conception : [note de conception](../design_notes/integrite_exercices_clos_design.md).
Plan : [plan de développement](../plans/integrite_exercices_clos_plan.md).

## 1. Problème

Les soldes sont calculés à partir de toutes les écritures depuis l'origine. Ce
principe est conservé : il est exact et son coût est négligeable. Il a une
conséquence : modifier une écriture ancienne change les soldes de toutes les
années suivantes, y compris ceux des bilans déjà approuvés.

La date de gel doit l'empêcher, mais :

- elle est contrôlée par certains écrans seulement. L'import d'écritures, par
  exemple, accepte une écriture datée d'un exercice clos ;
- à la suppression, c'est la date de gel de la section active qui est
  vérifiée, pas celle de la section de l'écriture ;
- une clôture ou une réouverture interrompue par une panne peut rester à
  moitié faite ;
- si un exercice clos est malgré tout altéré, rien ne le signale ;
- le trésorier qui découvre une erreur dans un exercice clos reçoit un refus,
  sans indication sur la façon de la corriger.

## 2. Objectifs

1. Aucune opération de GVV ne change les soldes d'un exercice clos.
2. Une clôture ou une réouverture est faite entièrement, ou pas du tout.
3. Toute altération des soldes d'un exercice clos est détectée, quelle qu'en
   soit la cause, y compris une intervention directe sur la base.
4. Une erreur dans un exercice clos se corrige simplement, dans l'exercice
   ouvert, en gardant la trace de l'écriture d'origine.

## 3. Périmètre

**Inclus** : les écritures, la clôture, la réouverture et les dates de gel,
pour chaque section, et toutes les fonctions qui créent, modifient ou
suppriment des écritures.

**Hors périmètre** :

- changer le mode de calcul des soldes ou générer des à-nouveaux annuels ;
- améliorer les performances de la comptabilité ;
- supprimer les cumuls débit et crédit enregistrés dans les comptes, qui ne
  servent pas au calcul des soldes affichés ;
- exercices ne suivant pas l'année civile ;
- certification, signature ou chaînage des écritures ;
- export légal des écritures (FEC).

## 4. Définitions

- **Date de gel** : dernier jour de la période close d'une section. Une
  écriture datée de ce jour ou d'un jour antérieur est close.
- **Écriture pointée** : écriture marquée comme vérifiée. Ce marquage est
  indépendant de la clôture.
- **Photographie** : soldes de tous les comptes d'une section, enregistrés à
  sa date de gel.
- **Écriture inverse** : écriture qui annule une autre écriture en échangeant
  le compte débité et le compte crédité, pour le même montant.

## 5. Utilisateurs concernés

| Profil | Besoin |
|---|---|
| Trésorier | Saisir sans risque pour le passé ; corriger une ancienne erreur |
| Super-trésorier | Clôturer un exercice en confiance |
| Administrateur du club | Rouvrir un exercice ; être averti d'une altération |

Les droits actuels de clôture et de réouverture ne changent pas.

## 6. Exigences fonctionnelles

### 6.1 Verrou des exercices clos

- EF-01 : Créer, modifier ou supprimer une écriture close est refusé, quelle
  que soit la fonction utilisée : saisie, import, facturation d'un vol ou
  d'un achat, paiement en ligne, rapprochement ou outil d'administration.
- EF-02 : Une modification est refusée si l'ancienne date ou la nouvelle date
  est dans la période close.
- EF-03 : La date de gel appliquée est celle de la section de l'écriture, et
  non celle de la section active.
- EF-04 : Aucun rôle ne permet de contourner le verrou. La seule façon de
  modifier un exercice clos est de le rouvrir (6.3). Seule exception,
  temporaire : le mode RAN (6.7).
- EF-05 : Chaque refus indique la date de gel et la section concernée. Si une
  écriture existante est visée, il propose l'écriture inverse (6.5).
- EF-06 : Une opération portant sur plusieurs écritures, dont une au moins est
  refusée, n'en enregistre aucune. La liste des écritures refusées et le motif
  sont affichés. À l'import, l'utilisateur voit les écritures closes dès la
  prévisualisation et peut les écarter.
- EF-07 : Restent possibles sur une écriture close, car sans effet sur les
  soldes : le pointage, le rapprochement bancaire et l'ajout d'un
  justificatif.
- EF-08 : Le code comptable et la section d'un compte ne peuvent plus être
  changés si ce compte a des écritures closes. Son nom reste modifiable.
- EF-09 : La fusion de deux membres reste possible. Elle déplace des écritures
  closes d'un compte du membre vers l'autre, sans changer le total par code
  comptable et par section. Les photographies sont adaptées dans la même
  opération.

### 6.2 Clôture

- EF-10 : Une clôture comprend les écritures de clôture, la nouvelle date de
  gel et la photographie. En cas d'erreur, rien n'est enregistré et
  l'utilisateur en est informé.
- EF-11 : Les écritures de clôture sont datées du dernier jour de l'exercice,
  quelle que soit la date d'affichage de la balance. Les montants présentés
  avant confirmation sont calculés à cette même date.
- EF-12 : La clôture se fait section par section. Elle est refusée sans
  section active, pour un exercice déjà clos, pour un exercice non terminé, ou
  s'il manque un compte nécessaire. Les exercices se clôturent dans l'ordre :
  elle est aussi refusée si un exercice précédent est encore ouvert. La
  première clôture d'une section peut porter sur n'importe quel exercice
  terminé.
- EF-13 : Après la clôture, les comptes de charges et de produits de la
  section ont un solde nul à la date de gel. Sinon, la clôture est annulée.
- EF-14 : Deux demandes simultanées ou répétées ne produisent qu'une seule
  clôture.
- EF-15 : Les écritures de clôture sont rattachées à leur clôture de façon
  certaine, sans dépendre de leur libellé.

### 6.3 Réouverture

- EF-16 : Seul le dernier exercice clos d'une section peut être rouvert.
- EF-17 : La réouverture supprime les écritures de clôture et rétablit la date
  de gel précédente. En cas d'erreur, rien n'est modifié.
- EF-18 : Un motif est obligatoire. Avant confirmation, l'écran rappelle que
  les comptes de cet exercice ont pu être approuvés.
- EF-19 : La photographie de l'exercice rouvert est conservée. À la nouvelle
  clôture, GVV affiche les comptes dont le solde a changé, avec l'ancienne et
  la nouvelle valeur.
- EF-20 : Avancer, reculer ou supprimer une date de gel depuis l'écran des
  dates de gel suit les mêmes règles : motif obligatoire, historique et
  photographie à la nouvelle date. Cet écran ne permet pas de supprimer le gel
  d'une clôture en laissant ses écritures en place.
- EF-21 : Un historique consultable indique, pour chaque clôture, réouverture
  ou changement de date de gel : l'auteur, la date, la section, l'exercice et
  le motif.

### 6.4 Photographie et contrôle

- EF-22 : La photographie contient, pour chaque compte de la section, son code
  comptable, son nom et ses totaux débit et crédit à la date de gel, écritures
  de clôture comprises.
- EF-23 : Elle sert uniquement de témoin. Les soldes affichés restent calculés
  à partir des écritures.
- EF-24 : Aucun écran ne permet de modifier une photographie.
- EF-25 : Un contrôle compare chaque photographie en vigueur aux soldes
  recalculés. Il affiche « conforme » ou la liste des écarts : section,
  exercice, compte, valeur attendue, valeur constatée.
- EF-26 : Le contrôle est lancé à la demande depuis les vérifications de la
  base, et automatiquement avant chaque clôture. Un écart bloque la clôture
  tant qu'il n'est pas corrigé ou accepté.
- EF-27 : Seul l'administrateur du club peut accepter un écart, avec un motif.
  L'acceptation figure dans l'historique et la photographie d'origine reste
  consultable.
- EF-28 : Le contrôle ne corrige jamais rien de lui-même.

### 6.5 Correction par écriture inverse

- EF-29 : Depuis une écriture close, un trésorier autorisé sur sa section peut
  demander une écriture inverse. Elle est préremplie et n'est enregistrée
  qu'après confirmation.
- EF-30 : Elle est datée du jour. La date peut être changée, mais doit rester
  dans la période ouverte.
- EF-31 : Son libellé cite l'écriture d'origine. Chacune des deux écritures
  donne accès à l'autre.
- EF-32 : GVV propose ensuite de saisir l'écriture correcte, préremplie avec
  les valeurs d'origine.
- EF-33 : Si l'écriture touche un compte de charge ou de produit, l'écran
  avertit que la correction modifie le résultat de l'exercice en cours.
- EF-34 : Une écriture déjà annulée ne peut pas l'être une seconde fois, sauf
  si son écriture inverse a été supprimée.
- EF-35 : Une écriture de clôture ne peut pas être annulée par une écriture
  inverse : il faut rouvrir l'exercice.

### 6.6 Mise en service

- EF-36 : Aucune écriture existante n'est modifiée.
- EF-37 : La dernière date de gel de chaque section reçoit une photographie,
  signalée comme « établie après coup » : elle décrit l'état à la mise en
  service, pas celui du jour de la clôture.
- EF-38 : Les clôtures antérieures peuvent toujours être rouvertes dans
  l'ordre, même si leurs écritures ne sont reconnaissables que par leur
  libellé. Les écritures concernées sont affichées avant confirmation.

### 6.7 Exception temporaire : mode RAN

Le mode RAN permet à l'administrateur du club de saisir des écritures
rétrospectives de 2024, compensées automatiquement. Il est désactivé par
défaut.

- EF-39 : Le mode RAN est conservé pendant l'exercice 2027, puis supprimé.
- EF-40 : Ses conditions ne changent pas : activation dans la configuration,
  administrateur du club, écritures datées de 2024 uniquement. Il ne lève le
  verrou pour aucune autre opération ni aucune autre date.
- EF-41 : Chaque saisie en mode RAN figure dans l'historique (EF-21). Les
  photographies concernées sont adaptées dans la même opération, pour que le
  contrôle reste conforme. L'historique indique les comptes dont le solde
  photographié a changé, avec l'ancienne et la nouvelle valeur.

## 7. Exigences non fonctionnelles

- ENF-01 : Une nouvelle fonction de GVV ne peut pas contourner le verrou par
  oubli : un test automatique le garantit.
- ENF-02 : Le verrou ne ralentit pas la saisie de façon perceptible.
- ENF-03 : Le contrôle de toutes les photographies d'un club prend moins de
  5 secondes pour 50 000 écritures.
- ENF-04 : Les textes sont disponibles en français, anglais et néerlandais.
- ENF-05 : En hébergement commun, clôtures, photographies et historique sont
  propres à chaque club.
- ENF-06 : Les photographies et l'historique sont inclus dans les sauvegardes
  et les restaurations.

## 8. Critères de succès

1. Pour chaque fonction qui écrit en comptabilité, un essai dans un exercice
   clos est refusé avec un message clair et laisse les soldes inchangés.
2. Un utilisateur actif dans la section A ne peut pas supprimer une écriture
   close de la section B, même si A n'a aucune date de gel.
3. Une panne provoquée à chaque étape de la clôture ou de la réouverture
   laisse la comptabilité dans son état initial.
4. Clôturer puis rouvrir un exercice redonne exactement les soldes de départ.
5. Une écriture close modifiée directement dans la base est signalée par le
   contrôle, avec les comptes concernés et l'écart exact.
6. Une écriture close est annulée puis remplacée sans rouvrir l'exercice, et
   le bilan de cet exercice reste identique.
7. Après une fusion de membres, le contrôle est conforme.
8. Les bilans et résultats des exercices passés sont identiques avant et après
   la mise en service.

## 9. Limites acceptées

- Une personne ayant accès à la base peut modifier à la fois les écritures et
  la photographie. Le contrôle vise les erreurs et les défauts du logiciel,
  pas la fraude d'un administrateur technique.
- Deux altérations qui se compensent sur un même compte, ou un changement de
  libellé ou de date à l'intérieur de la période close, ne changent pas les
  soldes à la date de gel et ne sont pas détectés.

## 10. Décisions prises (2027-01-02)

| N° | Sujet | Décision |
|---|---|---|
| D1 | Mode RAN, qui contourne le verrou | Conservé encore un exercice (2027), puis supprimé (6.7) |
| D2 | Écart constaté avant une clôture | Clôture bloquée, sauf acceptation motivée (EF-26, EF-27) |
| D3 | Code comptable d'un compte ayant des écritures closes | Changement interdit (EF-08) |
| D4 | Import OpenFlyers, inutilisé | Soumis au verrou, sans autre évolution |
