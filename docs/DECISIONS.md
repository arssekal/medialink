# Décisions métier

Le sujet 4 laisse certains choix ouverts. Voici les réponses retenues et leur
raison.

## 2026-12-02 — Données de démonstration

- Le profil garde un prénom et un nom facultatifs. Les anciens profils restent
  valides et affichent leur adresse courriel si ces champs sont vides.

## 2026-12-01 — Les cinq questions du sujet

### 1. Deux éditions sont-elles la même œuvre ?

Oui, si elles présentent la même œuvre intellectuelle : elles partagent un
`Work`. Chaque publication, traduction, ISBN ou format a son propre
`Edition`. Cela regroupe les versions sans confondre leurs exemplaires.

### 2. Peut-on réserver un exemplaire dans l'autre site ?

Oui. La réservation vise une édition et l'adhérent choisit son site de retrait.
Si nécessaire, un transfert achemine l'exemplaire. Il devient retirable après
sa réception au site choisi.

### 3. Combien de temps garder une réservation ?

48 heures à partir du moment où l'exemplaire est prêt au site de retrait, pas
au départ du transfert. Ainsi, le trajet ne réduit pas le délai de l'adhérent.
À l'expiration, l'exemplaire est proposé à la personne suivante.

### 4. Comment représenter les contributeurs ?

`Contributor` représente une personne. `WorkAuthor` relie plusieurs auteurs à
une œuvre; `EditionCredit` relie un traducteur ou illustrateur à une édition.
Ces associations ont leur propre identifiant et des contraintes uniques.

### 5. Que faire des données Open Library ?

Les données sont d'abord comparées au catalogue. Le bibliothécaire choisit les
champs à importer. Les champs absents restent inchangés; les différences ne
sont jamais appliquées automatiquement. Si le titre manque, la fiche n'est pas
créée. Chaque ISBN d'un lot reçoit son propre résultat.

## 2026-12-01 — Autres règles retenues

- La file de réservation porte sur une édition et suit l'ordre de création;
  l'identifiant départage les demandes simultanées.
- Une réservation cible une édition précise, pas une œuvre ni un exemplaire.
- Une prolongation est refusée si une réservation attend cette édition. La
  durée accordée vient du plan de l'adhérent.
- Une pénalité vaut **2 MAD par jour calendaire de retard**, sans délai de
  grâce. Le jour après l'échéance est le premier jour facturé. Le montant est
  enregistré à la clôture du prêt.
- Une copie abîmée est indisponible jusqu'à sa restauration. Une copie perdue
  est indisponible et son prêt actif est fermé.
- Pour éviter les conflits, les opérations verrouillent d'abord l'édition,
  puis l'adhérent, la copie et enfin le prêt ou la réservation concernée.
  Création de réservation, attribution et prolongation utilisent le même
  verrou d'édition.
- Les prêts et autres historiques ne sont pas supprimés en cascade. Une
  erreur pendant une opération annule tous ses changements.

## 2026-12-01 — Statistiques : définitions

- **Taux de rotation** : prêts commencés durant la période divisés par les
  exemplaires actuellement catalogués.
- **Plus empruntés** : dix œuvres ayant le plus de prêts pendant la période.
- **Jamais empruntés** : œuvres avec des exemplaires catalogués et aucun prêt
  dans leur historique.
- L'activité mensuelle et les formats sont calculés à partir de la date de prêt.
  Les dates choisies couvrent une période inclusive, jusqu'à 60 mois.
- Les compteurs de situation décrivent l'état actuel et ne dépendent pas de la
  période choisie.
- Le modèle garde le site actuel de chaque exemplaire, pas son site lors d'un
  ancien prêt. Un rapport filtré par site peut donc attribuer un ancien prêt au
  site actuel après un transfert.
