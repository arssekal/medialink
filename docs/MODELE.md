# Modèle de données de MediaLink

## Portée et vocabulaire

MediaLink gère un réseau de deux médiathèques et distingue trois niveaux du
catalogue :

- **Work** : l'œuvre intellectuelle, par exemple un roman.
- **Edition** : une publication précise de cette œuvre, identifiée notamment
  par son ISBN et son format.
- **Copy** : un exemplaire physique d'une édition, détenu par un site.

Les noms d'entités et d'attributs ci-dessous correspondent au code
Symfony/Doctrine livré. Les 14 entités, leurs migrations et les flux de domaine
sont implémentés; les niveaux et leurs limites réelles sont récapitulés à la
fin du document.

### Exigences originales

Le sujet demande de gérer le catalogue et les exemplaires des deux sites, les
adhérents et formules d'abonnement, les prêts, retours, prolongations,
réservations, pénalités de retard et transferts intersites. Les niveaux
ultérieurs ajoutent les règles métier et leurs tests, les comptes et rôles, la
recherche et les statistiques, l'import unitaire et par lot via Open Library,
puis un environnement Docker complet et son guide d'installation.

### Décisions de conception

Les décisions suivantes précisent les ambiguïtés du sujet; elles ne sont pas
des exigences imposées par celui-ci :

- Une réservation cible une `Edition`, jamais un `Work` ou un `Copy`.
- Une édition disponible dans l'autre site peut être réservée et transférée
  vers le site de retrait choisi.
- Une réservation prête au retrait expire 48 heures après que l'exemplaire est
  prêt dans ce site.
- Une pénalité de retard est de 2 MAD par jour calendaire de retard, sans jour
  de grâce.
- Un exemplaire `DAMAGED` est indisponible jusqu'à sa remise en état. Un
  exemplaire `LOST` est indisponible et son prêt actif est clôturé.
- Toutes les entités, y compris les associations, utilisent une clé primaire
  surrogate simple; les associations sont protégées par des contraintes
  `UNIQUE`.

Les réponses justifiées aux cinq questions obligatoires sont consignées dans
[`DECISIONS.md`](./DECISIONS.md).

## Entités

Le modèle comporte 14 entités.

| Entité | Attributs principaux | Rôle et relations |
|---|---|---|
| `Branch` | `id`, `code`, `name`, `address` | Un site. Détient des `Copy` et intervient comme site de retrait, origine ou destination d'un `Transfer`. |
| `Work` | `id`, `title`, `description?` | Une œuvre pouvant regrouper plusieurs `Edition` et des auteurs via `WorkAuthor`. |
| `Edition` | `id`, `work`, `isbn?`, `publisher?`, `publicationYear?`, `format`, `coverUrl?` | Une publication d'un `Work`; peut être reliée à des exemplaires et réservations. |
| `Contributor` | `id`, `displayName` | Personne réutilisable comme auteur, traducteur ou illustrateur. |
| `WorkAuthor` | `id`, `work`, `contributor`, `displayOrder` | Association entre une œuvre et un auteur. |
| `EditionCredit` | `id`, `edition`, `contributor`, `role`, `displayOrder` | Association entre une édition et un traducteur ou illustrateur. |
| `Copy` | `id`, `edition`, `branch`, `inventoryCode`, `condition` | Exemplaire matériel d'une édition, localisé dans un site. |
| `SubscriptionPlan` | `id`, `code`, `name`, `maxActiveLoans`, `loanDurationDays` | Formule qui fixe le maximum de prêts simultanés et leur durée. |
| `Account` | `id`, `email`, `passwordHash`, `roles`, `isActive` | Compte authentifié; ses rôles Symfony sont `ROLE_MEMBER`, `ROLE_LIBRARIAN` ou `ROLE_ADMIN`. |
| `MemberProfile` | `id`, `account`, `subscriptionPlan`, `memberNumber` | Profil adhérent associé à un compte et à sa formule courante. |
| `Loan` | `id`, `copy`, `memberProfile`, `status`, `borrowedAt`, `dueAt`, `returnedAt?`, `lostAt?`, `renewalCount` | Prêt et historique de sa clôture, par retour ou déclaration de perte. |
| `Reservation` | `id`, `edition`, `memberProfile`, `pickupBranch`, `assignedCopy?`, `status`, `createdAt`, `readyAt?`, `holdUntil?` | Demande en file pour une édition, éventuellement affectée à un exemplaire. |
| `Transfer` | `id`, `copy`, `sourceBranch`, `destinationBranch`, `status`, `startedAt`, `receivedAt?` | Mouvement d'un exemplaire entre deux sites. |
| `Penalty` | `id`, `loan`, `amount`, `assessedAt` | Montant de pénalité de retard évalué à la clôture du prêt. |

`MemberProfile` porte la formule courante. L'exigence ne spécifie ni périodes
d'abonnement, ni facturation, ni historique de formules; aucun objet distinct
`Subscription` n'est donc ajouté.

## Cardinalités

- `Work` 1 — 0..n `Edition`; chaque `Edition` appartient à un `Work`.
- `Work` 1 — 0..n `WorkAuthor`; chaque association référence exactement un
  `Contributor`.
- `Edition` 1 — 0..n `EditionCredit`; chaque association référence exactement
  un `Contributor`.
- `Edition` 1 — 0..n `Copy`; chaque exemplaire appartient à une édition.
- `Branch` 1 — 0..n `Copy`; chaque exemplaire a un site courant.
- `Account` 1 — 0..1 `MemberProfile`; chaque profil appartient à un compte.
- `SubscriptionPlan` 1 — 0..n `MemberProfile`.
- `MemberProfile` 1 — 0..n `Loan` et 0..n `Reservation`.
- `Copy` 1 — 0..n `Loan` historiques; chaque prêt référence exactement un
  exemplaire.
- `Edition` 1 — 0..n `Reservation`; chaque réservation cible une édition.
- `Branch` 1 — 0..n `Reservation` comme site de retrait.
- `Reservation` et `Copy` sont liés de façon optionnelle pendant l'affectation :
  une réservation en attente n'a pas d'exemplaire.
- `Copy` 1 — 0..n `Transfer` historiques; chaque transfert relie deux sites
  distincts.
- `Loan` 1 — 0..1 `Penalty`; une pénalité référence exactement un prêt.

## Diagramme ER

```mermaid
erDiagram
    BRANCH {
        bigint id PK
        string code UK
        string name
        string address
    }

    WORK {
        bigint id PK
        string title
        text description "Nullable"
    }

    EDITION {
        bigint id PK
        bigint work_id FK
        string isbn UK "Nullable"
        string publisher "Nullable"
        int publication_year "Nullable"
        string format
        string cover_url "Nullable"
    }

    CONTRIBUTOR {
        bigint id PK
        string display_name
    }

    WORK_AUTHOR {
        bigint id PK
        bigint work_id FK
        bigint contributor_id FK
        int display_order
    }

    EDITION_CREDIT {
        bigint id PK
        bigint edition_id FK
        bigint contributor_id FK
        string role
        int display_order
    }

    COPY {
        bigint id PK
        bigint edition_id FK
        bigint branch_id FK
        string inventory_code UK
        string condition
    }

    SUBSCRIPTION_PLAN {
        bigint id PK
        string code UK
        string name
        int max_active_loans
        int loan_duration_days
    }

    ACCOUNT {
        bigint id PK
        string email UK
        string password_hash
        json roles
        boolean is_active
    }

    MEMBER_PROFILE {
        bigint id PK
        bigint account_id FK "Unique"
        bigint subscription_plan_id FK
        string member_number UK
    }

    LOAN {
        bigint id PK
        bigint copy_id FK
        bigint member_profile_id FK
        string status
        datetime borrowed_at
        datetime due_at
        datetime returned_at "Nullable"
        datetime lost_at "Nullable"
        int renewal_count
    }

    RESERVATION {
        bigint id PK
        bigint edition_id FK
        bigint member_profile_id FK
        bigint pickup_branch_id FK
        bigint assigned_copy_id FK "Nullable, unique"
        string status
        datetime created_at
        datetime ready_at "Nullable"
        datetime hold_until "Nullable"
    }

    TRANSFER {
        bigint id PK
        bigint copy_id FK
        bigint source_branch_id FK
        bigint destination_branch_id FK
        string status
        datetime started_at
        datetime received_at "Nullable"
    }

    PENALTY {
        bigint id PK
        bigint loan_id FK "Unique"
        decimal amount
        datetime assessed_at
    }

    WORK ||--o{ EDITION : has
    WORK ||--o{ WORK_AUTHOR : credits
    CONTRIBUTOR ||--o{ WORK_AUTHOR : authors
    EDITION ||--o{ EDITION_CREDIT : credits
    CONTRIBUTOR ||--o{ EDITION_CREDIT : contributes
    EDITION ||--o{ COPY : has
    BRANCH ||--o{ COPY : stores
    ACCOUNT ||--o| MEMBER_PROFILE : has
    SUBSCRIPTION_PLAN ||--o{ MEMBER_PROFILE : assigned_to
    MEMBER_PROFILE ||--o{ LOAN : borrows
    COPY ||--o{ LOAN : loan_history
    MEMBER_PROFILE ||--o{ RESERVATION : places
    EDITION ||--o{ RESERVATION : requested
    BRANCH ||--o{ RESERVATION : pickup
    COPY o|--o| RESERVATION : assigned_copy
    COPY ||--o{ TRANSFER : moved
    BRANCH ||--o{ TRANSFER : source
    BRANCH ||--o{ TRANSFER : destination
    LOAN ||--o| PENALTY : may_assess
```

Le diagramme montre les clés et relations principales. Les contraintes
composites et règles conditionnelles sont détaillées ci-dessous.

## Contraintes et index

### Clés et unicité

- Toutes les entités ont une clé primaire surrogate `BIGINT` générée par MySQL.
- `Branch.code`, `Account.email`, `SubscriptionPlan.code`,
  `MemberProfile.memberNumber` et `Copy.inventoryCode` sont uniques.
- `MemberProfile.account` est unique : au plus un profil par compte.
- `Edition.isbn` est nullable et unique lorsqu'il est renseigné; les valeurs
  ISBN sont normalisées avant comparaison.
- `WorkAuthor` a une contrainte unique `(work_id, contributor_id)`.
- `EditionCredit` a une contrainte unique
  `(edition_id, contributor_id, role)`.
- `Penalty.loan` est unique : un seul montant total évalué par prêt.
- `Reservation.assignedCopy` est nullable et soumis à une contrainte unique.
  Elle reste renseignée uniquement pendant `IN_TRANSIT` ou
  `READY_FOR_PICKUP`, puis est libérée à la clôture ou au retour à `WAITING`.
  MySQL autorise plusieurs valeurs `NULL` dans un index unique; les
  affectations actives d'un exemplaire restent donc exclusives sans index
  partiel.

### Intégrité référentielle et valeurs

- Les suppressions de `Work`, `Edition`, `Copy`, `MemberProfile`, `Account`,
  `Loan` ou `Transfer` référencés sont restreintes afin de préserver le
  catalogue et l'historique. Une désactivation/remise en état est préférée à
  une suppression d'enregistrements métier.
- `SubscriptionPlan.maxActiveLoans` et `loanDurationDays` sont strictement
  positifs; `Loan.renewalCount` est positif ou nul.
- `Penalty.amount` est stocké en `DECIMAL(8,2)` en MAD et est strictement
  positif.
- `Transfer.sourceBranch` et `destinationBranch` doivent être différents.
- `Loan.dueAt` est postérieur à `borrowedAt`.
- États et dates doivent être cohérents : un prêt `RETURNED` a `returnedAt`,
  un prêt `LOST` a `lostAt`, et un prêt `ACTIVE` n'a ni l'un ni l'autre;
  `returnedAt` et `lostAt` ne peuvent pas être renseignés ensemble.
- Une réservation `WAITING` n'a pas d'exemplaire affecté. Une réservation
  `IN_TRANSIT` ou `READY_FOR_PICKUP` en a un. `READY_FOR_PICKUP` exige
  `readyAt` et `holdUntil`, avec `holdUntil > readyAt`.
- Les états terminaux `FULFILLED`, `CANCELLED` et `EXPIRED` n'ont pas
  d'exemplaire affecté. Un retour à `WAITING` après un transfert annulé libère
  aussi l'affectation.
- Les comptes ayant le rôle `ROLE_MEMBER` doivent avoir un `MemberProfile`;
  cette cohérence entre le tableau de rôles et le profil est validée au niveau
  applicatif.

Les clés étrangères, contraintes `UNIQUE` et `CHECK` sont à matérialiser dans
les migrations Doctrine. Les tables métier utilisent InnoDB. Des index
complémentaires sont prévus sur les colonnes utilisées pour la recherche
(titre, ISBN), le calcul des prêts actifs, les files d'attente et les rapports
statistiques.

## Énumérations

| Énumération | Valeurs | Signification |
|---|---|---|
| `EditionFormat` | `BOOK`, `COMIC`, `DVD` | Format catalogué de l'édition. |
| `EditionCreditRole` | `TRANSLATOR`, `ILLUSTRATOR` | Rôle d'un contributeur propre à une édition. |
| `CopyCondition` | `GOOD`, `DAMAGED`, `LOST` | État matériel de l'exemplaire. |
| `LoanStatus` | `ACTIVE`, `RETURNED`, `LOST` | Cycle de vie du prêt. |
| `ReservationStatus` | `WAITING`, `IN_TRANSIT`, `READY_FOR_PICKUP`, `FULFILLED`, `CANCELLED`, `EXPIRED` | État de la demande. |
| `TransferStatus` | `IN_TRANSIT`, `RECEIVED`, `CANCELLED` | État du déplacement. |

Les rôles de sécurité restent des rôles Symfony (`ROLE_MEMBER`,
`ROLE_LIBRARIAN`, `ROLE_ADMIN`) plutôt qu'une énumération métier supplémentaire.

## Cycles de vie

### Loan

```text
ACTIVE ──retour──> RETURNED
ACTIVE ──déclaration de perte──> LOST
```

Les états terminaux ne sont pas réouverts. `returnedAt` consigne le retour
physique; `lostAt` consigne la déclaration de perte et clôture le prêt actif.
La perte ferme le prêt même si l'exemplaire n'a pas été rendu.

### Reservation

```text
WAITING ──exemplaire au site de retrait──> READY_FOR_PICKUP
WAITING ──exemplaire à transférer──> IN_TRANSIT
IN_TRANSIT ──transfert reçu──> READY_FOR_PICKUP
IN_TRANSIT ──transfert annulé / exemplaire indisponible──> WAITING
READY_FOR_PICKUP ──emprunt──> FULFILLED
READY_FOR_PICKUP ──délai expiré──> EXPIRED
WAITING | IN_TRANSIT | READY_FOR_PICKUP ──annulation──> CANCELLED
```

`assignedCopy` est libéré lors du passage à un état terminal ou lors du retour
à `WAITING` après un transfert annulé ou un exemplaire devenu indisponible. À
l'expiration, l'exemplaire est proposé à la réservation `WAITING` suivante.

### Copy

- `GOOD` est empruntable si aucun prêt, transfert ou retrait réservé actif ne
  l'occupe.
- `DAMAGED` rend l'exemplaire indisponible jusqu'à ce qu'un bibliothécaire le
  restaure et le repasse à `GOOD`.
- `LOST` rend l'exemplaire indisponible. Si un prêt est actif, il passe à
  `LOST` dans la même transaction. Une éventuelle récupération ultérieure
  exige une action explicite de remise en inventaire; elle ne réactive pas
  l'ancien prêt.
- L'état du déplacement est porté par `Transfer`, et non dupliqué dans un
  second état de circulation de `Copy`.

### Transfer

```text
IN_TRANSIT ──réception au site destinataire──> RECEIVED
IN_TRANSIT ──annulation──> CANCELLED
```

Le site courant de `Copy` ne change qu'à la réception. Un transfert actif
empêche l'emprunt de l'exemplaire.

## Règles métier et transactions

### Prêt et retour

1. Une transaction d'emprunt vérifie que le compte a un profil et un plan
   valide, que le nombre de prêts `ACTIVE` est inférieur à
   `maxActiveLoans`, et que l'exemplaire est `GOOD` et disponible.
2. `dueAt` est calculé à partir de `loanDurationDays` au moment de l'emprunt;
   le délai est ainsi conservé même si le plan change ensuite.
3. Le retour clôt le prêt. Pour une copie endommagée, la condition passe à
   `DAMAGED`; elle ne peut pas être empruntée ni affectée à une réservation
   avant restauration.
4. Si l'exemplaire est déclaré perdu pendant un prêt, la même transaction
   passe la copie à `LOST`, clôt le prêt en `LOST` et l'exclut des prêts actifs.

### Prolongation

- Une prolongation est permise uniquement pour un prêt `ACTIVE` et si aucune
  réservation n'est en attente pour la même `Edition`.
- À chaque prolongation, `dueAt` est avancé de la durée du plan courant et
  `renewalCount` est incrémenté. Le sujet ne fixe pas de nombre maximal de
  prolongations; aucun plafond n'est donc ajouté.

### Réservation et pénalité

- La file est propre à une `Edition`, ordonnée par `createdAt`, puis par `id`
  pour départager les demandes simultanées.
- Si un exemplaire `GOOD` libre existe au moment de la demande, il est affecté
  immédiatement. Sinon, le premier en attente reçoit l'exemplaire libéré au
  retour.
- Si l'exemplaire est dans l'autre site, un `Transfer` l'achemine au site de
  retrait. La fenêtre de retrait commence seulement à son arrivée et à son
  passage à `READY_FOR_PICKUP`.
- Le montant de retard est calculé à la clôture (retour ou déclaration de
  perte) : `2 MAD × jours calendaires de retard`. Le jour d'échéance est le
  dernier jour autorisé; un jour de retard commence le jour calendaire suivant,
  sans jour de grâce. Seul le retard est facturé; aucun frais de remplacement
  ou de réparation n'est inféré du sujet.

### Verrouillage et cohérence concurrente

- Les opérations de création/affectation de réservation, de prolongation et
  d'emprunt verrouillent la ligne `Edition` avec `PESSIMISTIC_WRITE`. La
  création de réservation et la prolongation emploient ainsi le même verrou :
  une réservation concurrente ne peut pas être ajoutée entre la vérification
  de la file et la validation de la prolongation.
- Ordre de verrouillage commun : `Edition`, puis `MemberProfile` si nécessaire,
  puis `Copy`, puis le `Loan` ou la `Reservation` concerné. Les traitements de
  retour et de transfert respectent également cet ordre.
- Le verrou `Edition` sérialise l'allocation FIFO pour l'édition; un verrou
  `MemberProfile` protège la limite simultanée de prêts contre deux emprunts
  concurrents d'un même adhérent.
- La contrainte `UNIQUE` sur `Reservation.assignedCopy` protège en base
  l'affectation exclusive d'un exemplaire à une réservation active. Les
  contrôles d'état sont faits dans la même transaction que les changements.
- Le verrou `Copy` et une vérification transactionnelle empêchent plusieurs
  transferts `IN_TRANSIT` simultanés pour le même exemplaire.
- Retour, pénalité, affectation à la réservation et création éventuelle du
  transfert sont atomiques. Une erreur annule l'ensemble, sans laisser un
  exemplaire dans un état partiel.
- L'évaluation du montant et l'enregistrement de `Penalty` sont atomiques;
  une pénalité par prêt est garantie par `UNIQUE(loan_id)`.

## Couverture des niveaux

- **Niveau 1 :** 14 entités et 6 enums Doctrine, migration initiale exécutée,
  contraintes relationnelles, fixtures reproductibles (320 œuvres, 360
  éditions, 600 exemplaires et 1 500 adhérents), et back-office EasyAdmin.
- **Niveau 2 :** `LoanService`, `ReservationService`, `TransferService` et
  `PenaltyService` appliquent les règles transactionnelles documentées,
  notamment les verrouillages pessimistes. Les tests d'intégration ciblés
  couvrent les règles métier; ils ne constituent pas un test de charge ou une
  simulation de courses multi-processus.
- **Niveau 3 :** catalogue public, espace adhérent et tableau de bord
  statistique EasyAdmin avec filtres, agrégats et graphiques. Les contrôles
  d'accès et de propriété sont testés; les limites historiques des filtres de
  site sont décrites dans [`DECISIONS.md`](./DECISIONS.md).
- **Niveau 4 :** l'import Open Library unitaire et par lot, avec aperçu,
  comparaison, confirmation sélective, cache et limitation des requêtes, est
  implémenté. Les tests automatisés utilisent `MockHttpClient`; un appel réel
  dépend d'une adresse de contact valide et de la disponibilité du service.
- **Niveau 5 :** Docker fournit PHP 8.4/Apache, MySQL 8.4, Mailpit,
  migrations automatiques, fixtures initiales sans purge ultérieure et
  expiration périodique des réservations. Le guide est [`INSTALL.md`](../INSTALL.md);
  les vérifications et limites du déploiement sont consignées dans
  [`AUDIT.md`](./AUDIT.md).
