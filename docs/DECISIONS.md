# Décisions de conception MediaLink

Journal des hypothèses et décisions prises pour le sujet 4. Les exigences
originales décrivent le besoin; les décisions ci-dessous choisissent une
solution parmi plusieurs possibles. Elles ne doivent pas être présentées comme
des contraintes imposées par le sujet.

## 2026-12-01 — Modèle et questions obligatoires

### 1. Deux éditions d'un même roman sont-elles la même œuvre ?

**Décision :** oui, si elles représentent la même œuvre intellectuelle. Elles
partagent un `Work`, mais chaque publication, traduction, ISBN, éditeur ou
format possède son propre `Edition`.

**Justification :** le catalogue doit distinguer les exemplaires physiques et
leurs éditions tout en regroupant les éditions de la même œuvre. Les auteurs
sont liés à `Work`; les traducteurs et illustrateurs sont liés à `Edition`.
Une adaptation substantiellement différente pourra être modélisée comme un
`Work` distinct si le besoin se présente.

### 2. Peut-on réserver un document disponible uniquement dans l'autre site ?

**Décision :** oui, sur l'ensemble du réseau. La réservation cible une
`Edition`, et l'adhérent choisit le `Branch` de retrait. Si l'exemplaire libre
est dans l'autre site, il est affecté à la réservation et déplacé par un
`Transfer`.

**Justification :** le sujet demande explicitement la circulation d'exemplaires
entre les deux sites. La réservation réseau évite de traiter les deux
médiathèques comme des catalogues isolés. L'exemplaire n'est considéré
disponible au retrait qu'après réception au site choisi.

### 3. Combien de temps un document réservé est-il mis de côté ?

**Décision :** 48 heures. `readyAt` est fixé lorsque l'exemplaire est
physiquement présent et prêt au `pickupBranch`; `holdUntil` vaut `readyAt` plus
48 heures.

**Justification :** un délai fixe est simple à expliquer et à tester. Le
compte à rebours ne pénalise pas l'adhérent pendant le transfert. À l'expiration,
la réservation passe à `EXPIRED` et l'exemplaire est proposé au prochain
adhérent de la file.

### 4. Comment représenter auteurs, traducteurs et illustrateurs ?

**Décision :** utiliser `Contributor` pour une personne réutilisable;
`WorkAuthor` relie plusieurs auteurs à une œuvre, et `EditionCredit` relie
traducteurs et illustrateurs à une édition avec un rôle et un ordre
d'affichage.

**Justification :** les personnes et leurs rôles sont portés par des
associations explicites, sans colonnes répétées telles que `author1`,
`author2` ou des listes de noms séparées par des virgules. Les associations
ont un identifiant surrogate et une contrainte unique sur leurs clés métier.

### 5. Comment traiter les réponses Open Library incomplètes ou différentes ?

**Décision :** Open Library est une source de suggestions, pas une autorité qui
écrase le catalogue. Pour une nouvelle édition, importer les champs présents;
si le titre manque, ne pas créer la fiche et signaler l'ISBN concerné. Pour une
édition déjà connue, afficher les différences et laisser le bibliothécaire
choisir les champs à appliquer. Les champs absents restent inchangés. Un import
par lot rapporte séparément le résultat de chaque ISBN et continue après une
erreur de ligne.

**Justification :** cela permet l'import unitaire et en lot sans remplacer
silencieusement des corrections locales. ISBN est normalisé avant recherche et
unicité. Une fiche existante n'est jamais écrasée automatiquement.

## Décisions métier complémentaires

### Réservation et file d'attente

- Une réservation porte sur une `Edition`, jamais sur un `Work` ou un
  exemplaire précis au moment de sa création. Le format / ISBN choisi est ainsi
  explicite.
- La file est FIFO par `createdAt`, avec `id` comme départage stable.
- Un exemplaire libre et en bon état peut être affecté immédiatement; sinon,
  l'affectation se fait au retour d'un exemplaire, selon le premier adhérent en
  attente.
- Une réservation active affectée conserve `assignedCopy` uniquement dans les
  états `IN_TRANSIT` et `READY_FOR_PICKUP`. La contrainte unique sur cette
  colonne empêche deux réservations actives d'utiliser le même exemplaire.
  L'affectation est libérée à l'état terminal ou lors du retour à `WAITING`
  après un transfert annulé / un exemplaire devenu indisponible; la
  réservation conserve son historique d'édition, d'adhérent et de dates.
- La prolongation est refusée dès qu'une réservation est en état `WAITING` pour
  la même édition. Le nombre maximal de prolongations n'est pas fixé par le
  sujet; aucun plafond n'est ajouté.

### Retards et pénalités

- Le tarif choisi est **2 MAD par jour calendaire de retard, sans jour de
  grâce**.
- Le jour d'échéance est le dernier jour autorisé. Le premier jour facturé est
  le jour calendaire suivant l'échéance. Le montant est calculé à la clôture du
  prêt (retour ou déclaration de perte) et conservé dans `Penalty`.
- Il n'y a qu'une pénalité totale par prêt. Aucun mécanisme de paiement, frais
  de remplacement ou frais de réparation n'est ajouté, car le sujet ne les
  spécifie pas.

### Exemplaires endommagés ou perdus

- `DAMAGED` signifie indisponible pour emprunt et affectation jusqu'à ce qu'un
  bibliothécaire le restaure et le repasse à `GOOD`.
- `LOST` signifie indisponible. Si le prêt est encore `ACTIVE`, la transaction
  qui déclare la perte passe aussi le prêt à `LOST` et renseigne `lostAt`.
  L'ancien prêt ne peut pas être réactivé par une éventuelle remise en
  inventaire ultérieure.

### Comptes, abonnements et attribution

- `Account` porte les identifiants de connexion et rôles Symfony; `MemberProfile`
  contient les informations propres à l'adhérent. Les rôles bibliothécaire et
  administrateur ne nécessitent pas de profil adhérent.
- `MemberProfile` référence le plan courant. Aucun historique de formule,
  renouvellement d'abonnement ou paiement d'abonnement n'est ajouté, faute
  d'exigence sur ces sujets.
- Une prolongation avance l'échéance de la durée du plan courant et incrémente
  `renewalCount`. Une échéance de prêt déjà calculée n'est pas modifiée par un
  changement ultérieur de plan.

### Concurrence et intégrité

- L'allocation de réservation, la création de réservation, la prolongation et
  l'emprunt prennent le même verrou pessimiste sur la ligne `Edition`. Le
  verrouillage de l'édition empêche une réservation d'être créée entre la
  vérification de la file et l'acceptation d'une prolongation.
- Ordre de verrouillage : `Edition`, `MemberProfile` si concerné, `Copy`, puis
  le prêt ou la réservation concerné. Tous les chemins modifiant la
  disponibilité doivent suivre cet ordre.
- Les transactions regroupent les changements d'état qui forment une seule
  opération métier. Les contraintes `UNIQUE` protègent en base les valeurs
  d'identité, les associations et l'exclusivité de l'affectation active.
- Les prêts, transferts et pénalités historiques ne sont pas supprimés en
  cascade.

## 2026-12-01 — Définitions des statistiques

Le sujet demande un taux de rotation, les documents les plus empruntés et ceux
qui n'ont jamais été empruntés, sans fixer de formule ni de période. Les choix
suivants définissent les indicateurs du tableau de bord; ce sont des décisions
d'implémentation, pas des exigences chiffrées du sujet.

- **Taux de rotation** : nombre de prêts commencés pendant la période choisie,
  divisé par le nombre d'exemplaires actuellement catalogués dans le réseau ou
  dans la médiathèque sélectionnée. Le résultat est affiché en prêts par
  exemplaire, arrondi à deux décimales; s'il n'y a aucun exemplaire, il vaut
  `0`. Seuls les prêts dont `borrowedAt` est dans l'intervalle inclusif sont
  comptés, quel que soit leur état actuel.
- **Documents les plus empruntés** : les prêts de la période sont regroupés
  par `Work` (les éditions et formats d'une même œuvre sont réunis), triés par
  nombre décroissant, puis par titre et identifiant pour stabiliser les
  ex-aequo. Le tableau affiche les dix premières œuvres.
- **Documents jamais empruntés** : une œuvre a « jamais été empruntée » si
  aucun prêt n'existe dans son historique, sans limite de date, et qu'au moins
  un de ses exemplaires est actuellement catalogué. Avec un filtre de
  médiathèque, seules les œuvres possédant actuellement au moins un exemplaire
  dans cette médiathèque sont candidates; l'historique de prêt reste vérifié
  sur l'ensemble du réseau. Le tableau en montre au plus dix et indique le
  nombre total correspondant.
- **Activité mensuelle** : les prêts sont comptés par mois de `borrowedAt`
  dans la période et des mois sans emprunt sont affichés à zéro.
- **Répartition par format** : les mêmes prêts de la période sont regroupés
  par format de l'édition de l'exemplaire (`BOOK`, `COMIC`, `DVD`).
- **Compteurs de situation** : l'inventaire est le nombre de lignes `Copy`
  cataloguées (y compris les exemplaires endommagés ou déclarés perdus);
  l'effectif est le nombre de `MemberProfile`; les prêts en cours ont le statut
  `ACTIVE`; un prêt en cours est en retard si `dueAt` précède le début du jour
  courant. Ces indicateurs décrivent l'état courant et ne sont pas bornés par
  la période. Le filtre de médiathèque s'applique à l'inventaire et aux prêts
  en cours/en retard; l'effectif reste global, car le modèle ne rattache pas
  un adhérent à un site.
- Le tableau de bord propose par défaut les douze derniers mois calendaires et
  accepte une plage inclusive de dates allant jusqu'à 60 mois. Les rapports
  d'activité et de rotation sont bornés par cette période; le filtre de site
  est disponible pour chaque agrégat lié aux exemplaires.

**Limite historique du filtre de médiathèque :** `Loan` référence l'exemplaire,
mais ne conserve pas le site où le prêt a été enregistré. Les rapports
historiques filtrés par site joignent donc `Copy.branch`, qui représente le
site actuel de l'exemplaire. Après un transfert, un ancien prêt peut ainsi
apparaître sous le site actuel plutôt que sous son site d'origine. Le modèle ne
permet pas de reconstruire cette attribution passée.

## Points explicitement hors décision actuelle

- La durée de prêt est fournie par le plan. Le fuseau horaire métier et les
  règles de jours d'ouverture ne sont pas spécifiés; le premier développement
  utilisera des dates calendaires et le fuseau de l'application, sans calendrier
  de jours fériés.
- Aucun plafond de réservations, montant de pénalité pour perte/dommage, ou
  mécanisme de paiement n'est ajouté.
