# Modèle de données

MediaLink distingue :

- `Work` : l'œuvre, par exemple un roman.
- `Edition` : une publication précise, avec son ISBN et son format.
- `Copy` : un exemplaire physique présent dans une médiathèque.

Le sujet exige le catalogue, les adhérents, la circulation et les pénalités.
Le diagramme montre les 14 entités du modèle livré. Les choix ajoutés pour
préciser le sujet sont expliqués dans [DECISIONS.md](DECISIONS.md).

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
        string first_name "Nullable"
        string last_name "Nullable"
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

## Contraintes essentielles

- Toutes les entités ont un identifiant `BIGINT` généré par MySQL.
- Codes de site et de formule, courriels, numéros d'adhérent et codes
  d'inventaire sont uniques. L'ISBN est unique s'il est renseigné.
- `MemberProfile.account`, `Penalty.loan` et
  `Reservation.assignedCopy` sont uniques. L'affectation d'une copie est
  libérée quand la réservation se termine.
- Les associations ont un identifiant propre. Sont uniques :
  `WorkAuthor(work, contributor)` et
  `EditionCredit(edition, contributor, role)`.
- Les clés étrangères protègent l'historique. On ne supprime pas en cascade
  les prêts, transferts ou pénalités.
- Le plan impose un nombre maximal de prêts et une durée positive;
  `renewalCount` ne peut pas être négatif. L'échéance suit l'emprunt et les
  deux sites d'un transfert doivent être différents.
- Une pénalité positive est enregistrée en `DECIMAL(8,2)` en MAD, jamais en
  nombre décimal flottant.
- Les états et dates doivent rester cohérents : un prêt actif n'a pas de date
  de retour ou de perte; un prêt fermé a la date correspondante, jamais les
  deux. Une réservation en attente n'a pas de copie; une réservation en
  transit ou prête en a une. Pour une réservation prête,
  `holdUntil > readyAt`.
- Une réservation terminée (`FULFILLED`, `CANCELLED` ou `EXPIRED`) ne garde
  pas de copie affectée.
- Seuls les comptes `ROLE_MEMBER` doivent avoir un profil membre; cette règle
  est vérifiée par l'application.
- Des index couvrent le catalogue, les prêts actifs, la file d'attente et les
  statistiques.

## États

| Objet | États et transitions |
|---|---|
| Prêt | `ACTIVE` → `RETURNED` ou `LOST`. Un prêt fermé n'est pas réactivé. |
| Réservation | `WAITING` → `IN_TRANSIT` ou `READY_FOR_PICKUP`; arrivée → `READY_FOR_PICKUP`; puis `FULFILLED` ou `EXPIRED`. Annulation possible avant la fin; transfert annulé → `WAITING`. |
| Exemplaire | `GOOD` est disponible si libre; `DAMAGED` attend sa restauration; `LOST` est indisponible. |
| Transfert | `IN_TRANSIT` → `RECEIVED` ou `CANCELLED`. Le site de l'exemplaire change à la réception. |

## Règles et transactions

- Le plan limite le nombre de prêts simultanés et fixe leur durée.
- Une réservation en attente est servie dans l'ordre FIFO. Une copie affectée
  ne peut pas servir une autre réservation.
- À l'expiration ou à l'annulation, la copie libérée peut être affectée à la
  personne suivante.
- Une prolongation est refusée si quelqu'un attend la même édition.
- Déclarer une copie perdue ferme son prêt actif. Une copie abîmée reste
  indisponible jusqu'à sa restauration.
- Les opérations de circulation sont atomiques : une erreur annule tous les
  changements de l'opération.
- Les opérations verrouillent dans cet ordre : édition, adhérent si nécessaire,
  exemplaire, puis prêt ou réservation. Les opérations d'une même édition
  utilisent le même verrou.

Les rôles de compte sont `ROLE_MEMBER`, `ROLE_LIBRARIAN` et `ROLE_ADMIN`.
Les six enums du code sont `EditionFormat` (`BOOK`, `COMIC`, `DVD`),
`EditionCreditRole` (`TRANSLATOR`, `ILLUSTRATOR`), `CopyCondition`
(`GOOD`, `DAMAGED`, `LOST`), `LoanStatus`, `ReservationStatus` et
`TransferStatus`. Les valeurs des trois derniers sont données dans le tableau
des états ci-dessus et dans les étapes détaillées du cycle de réservation.
