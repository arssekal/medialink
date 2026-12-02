# MediaLink

MediaLink est le projet du **sujet 4 — Gestion d'un réseau de médiathèques**
du challenge PFE EMC. Le besoin porte sur le catalogue d'œuvres, éditions et
exemplaires de deux sites, les adhérents, les prêts et réservations, les
pénalités, ainsi que les transferts entre sites.

## Stack

- Symfony 7.4 et PHP 8.4.
- MySQL 8.4 avec Doctrine ORM et Doctrine Migrations.
- Back-office EasyAdmin pour le personnel et catalogue public/espace adhérent
  réalisés avec Twig, Bootstrap 5 et AssetMapper.
- Open Library Books API pour l'import par ISBN au niveau 4.

## État actuel

Le projet utilise Symfony 7.4, PHP 8.4 et MySQL 8.4. Compose configure MySQL
avec un volume persistant, un healthcheck et une publication locale sur le port
3307, ainsi que Mailpit. La configuration Compose a été validée.

Le niveau 1 dispose maintenant de 14 entités Doctrine, 6 enums, leurs
repositories, une migration initiale exécutée et un jeu de fixtures
reproductibles. Un back-office EasyAdmin est accessible à `/admin` aux
bibliothécaires et administrateurs connectés. Les œuvres, éditions,
exemplaires, contributeurs, crédits, médiathèques, formules et profils
d'adhérents disposent de formulaires d'administration. Les prêts,
réservations et transferts disposent d'actions de circulation qui passent par
les services transactionnels; les pénalités et les historiques restent en
lecture seule. Les actions sont limitées aux états compatibles, utilisent des
formulaires POST avec protection CSRF et sont réservées au personnel. La
suppression des enregistrements est désactivée. La migration crée les tables
métier et la table d'infrastructure `messenger_messages`, avec clés étrangères,
index, contraintes d'unicité et contraintes `CHECK`. La validation Doctrine
confirme que les mappings et le schéma MySQL sont synchronisés.

| Niveau | État réel |
|---|---|
| 1 — Modéliser | Modèle documenté, 14 entités Doctrine, 6 enums, repositories, migration initiale exécutée, fixtures chargées et back-office EasyAdmin avec connexion du personnel. |
| 2 — Règles | Services transactionnels de prêts, réservations, transferts et pénalités implémentés; règles de disponibilité, limites, FIFO, prolongation, pertes, dommages et échéances vérifiées par les tests PHPUnit sur MySQL isolé. |
| 3 — Produit | Catalogue public, espace adhérent et tableau de bord EasyAdmin avec indicateurs, rapports filtrables, tableaux et graphiques. |
| 4 — API externe | Import unitaire et par lot Open Library, aperçu comparatif, confirmation sélective, contrôle des doublons et tests automatisés réussis. L’API réelle n’est pas sollicitée par les tests. |
| 5 — Livrer | Image PHP 8.4/Apache, Compose complet avec MySQL 8.4, Mailpit et expiration périodique des réservations. Migrations automatiques et fixtures au premier démarrage uniquement; guide `INSTALL.md` et validation isolée réalisés. |

Le back-office couvre les opérations de catalogue et de gestion de base, ainsi
que l'emprunt, le retour, le renouvellement, la déclaration de perte, la
création et l'annulation de réservations, les transferts, et la mise en
réparation ou restauration d'exemplaires. Les pénalités et enregistrements
historiques restent non modifiables directement. La commande
`app:reservations:expire` expire les réservations dont la fenêtre de retrait
est arrivée à échéance.

Le niveau 3 comprend une page d'accueil, un catalogue public paginé avec
recherche par titre/auteur/ISBN, filtres de format, médiathèque et disponibilité,
ainsi qu'une fiche œuvre affichant les éditions et les exemplaires disponibles
par site. Les adhérents connectés disposent d'un tableau de bord présentant
leurs prêts en cours, échéances, historique, réservations et pénalités. Ils
peuvent réserver une édition, annuler leurs réservations actives et prolonger
leurs prêts quand la file de réservation le permet. Toutes les opérations de
circulation passent par les services métier; les mutations adhérent sont
limitées à leurs propres dossiers et protégées par POST et CSRF. Les comptes
adhérents sont redirigés vers leur espace et le personnel vers `/admin` après
connexion. Le tableau de bord `/admin` fournit les compteurs d'inventaire,
d'adhérents, de prêts actifs et en retard, le taux de rotation, les œuvres les
plus empruntées, celles jamais empruntées, l'activité mensuelle et les prêts
par format. Les filtres de dates et de médiathèque s'appliquent aux agrégats
historiques; les formules et limites, notamment l'absence de site historique
sur les prêts, sont précisées dans [`docs/DECISIONS.md`](docs/DECISIONS.md).
Compose démarre l'application, MySQL et Mailpit; l'application et la base
communiquent sur le réseau interne Compose. Les migrations sont appliquées au
démarrage et les fixtures ne sont chargées qu'avant la première migration
d'une base sans tables. Le service planificateur expire les réservations toutes
les 15 minutes.

Avec Docker, l'application est accessible sur <http://localhost:8080> :
accueil `/`, catalogue `/catalogue`, connexion `/login`, espace adhérent
`/mon-espace` et administration du personnel `/admin`.

## Documents du projet

- [`docs/MODELE.md`](docs/MODELE.md) — modèle, contraintes, états, règles et
  diagramme ER.
- [`docs/DECISIONS.md`](docs/DECISIONS.md) — réponses justifiées aux cinq
  questions du sujet et décisions de conception.
- [`docs/AUDIT.md`](docs/AUDIT.md) — preuves de vérification finale et limites
  connues.

## Import Open Library (niveau 4)

L’accès à l’import est réservé aux bibliothécaires et administrateurs dans
`/admin` → « Importer par ISBN ». Le formulaire accepte les ISBN-10 et ISBN-13
valides, unitairement ou par lots de 50 maximum. Les réponses sont présentées
avant toute écriture; chaque champ doit être sélectionné et confirmé. Pour une
nouvelle édition, il faut explicitement choisir une œuvre correspondante ou
confirmer la création d’une œuvre. Les auteurs existants ne sont jamais
supprimés et aucun exemplaire n’est créé.

Configurez `OPEN_LIBRARY_CONTACT_EMAIL` avec une adresse de contact valide
avant d’utiliser l’API; sans cette valeur, aucune requête externe n’est émise.
Les réponses réussies et les ISBN absents sont
mises en cache pendant 24 heures; les appels non cachés sont limités à un par
seconde par processus PHP. Les workers distincts n’utilisent pas de limiteur
distribué; gardez les imports modérés si l’application est exécutée avec
plusieurs workers. Les imports en masse destinés à la récolte de données ne
sont pas pris en charge.

## Données de démonstration

Les fixtures utilisent Faker en français (`fr_FR`) avec la graine fixe
`20261201`. Elles créent 320 œuvres, 360 éditions, 600 exemplaires, 1 500
adhérents, des prêts actifs/en retard/retournés/perdus, des pénalités, des
réservations FIFO et des transferts entre les deux sites. La date de référence
des états de prêt est le 1 décembre 2026.

`doctrine:fixtures:load` supprime d'abord les lignes des entités avant de les
recréer. Utilisez cette commande uniquement sur une base de développement
vide ou dont les données peuvent être remplacées; ne l'exécutez pas sur une
base contenant des données à conserver.

## Comptes de démonstration

Ces comptes sont créés par les fixtures et leurs mots de passe sont hachés via
le hasher Symfony. Ils sont réservés au développement :

| Rôle | Identifiant | Mot de passe |
|---|---|---|
| Adhérent | `member@medialink.test` | `MediaLink-Membre-2026!` |
| Bibliothécaire | `librarian@medialink.test` | `MediaLink-Biblio-2026!` |
| Administrateur | `admin@medialink.test` | `MediaLink-Admin-2026!` |

Les comptes bibliothécaire et administrateur permettent de se connecter au
back-office à [`/admin`](http://localhost:8080/admin) avec Docker. Le compte
adhérent ne dispose pas d'accès à cette interface. Ces identifiants sont
réservés au développement et ne doivent pas être réutilisés en production.

Pour démarrer l'interface en local après le démarrage de MySQL et l'installation
des dépendances, lancez le serveur PHP intégré depuis la racine du projet :

```powershell
php -S 127.0.0.1:8000 -t public public/index.php
```

## Démarrage Docker

Le niveau 5 fournit un démarrage complet sans PHP ni Composer sur l'hôte :

```powershell
docker compose up --build
```

Le guide [INSTALL.md](INSTALL.md) décrit les prérequis, la configuration
locale, les comptes de démonstration, l'import Open Library, les tests et le
dépannage. Les ports publiés sont limités à `127.0.0.1`; MySQL est joignable
depuis l'hôte sur le port 3307 et Mailpit sur le port 8025. Les valeurs
d'identifiants Compose par défaut sont réservées au développement et doivent
être remplacées avant tout déploiement partagé.

Les volumes nommés conservent les données entre les redémarrages. Au démarrage,
les migrations sont exécutées; les fixtures `--append` ne sont lancées que si
la base était vide avant migration. Les redémarrages avec une base existante
n'effacent ni ne rechargent les données.

Pour le Compose de développement, vérifiez l'état ou appliquez une migration
avec `docker compose exec app php bin/console doctrine:migrations:status` et
`docker compose exec app php bin/console doctrine:migrations:migrate`. La base
de développement existante est distincte de la base utilisée pour la
validation isolée du déploiement.

Pour valider puis charger les fixtures dans une base de développement vide :

```powershell
php bin/console doctrine:fixtures:load --dry-run --no-interaction
php bin/console doctrine:fixtures:load --no-interaction
```

## Tests automatisés

Depuis Docker, le profil de test construit un conteneur avec les dépendances de
développement, crée la base suffixée `_test`, applique les migrations et lance
la suite complète :

```powershell
docker compose --profile test run --build --rm test-runner
```

`phpunit.dist.xml` force `APP_ENV=test`; Doctrine ajoute le suffixe `_test` au
nom de la base (soit `medialink_test` lorsque `TEST_TOKEN` n'est pas défini).
La base de test est distincte de `medialink` et ne reçoit pas les fixtures de
démonstration. Avec Compose, le compte applicatif doit avoir des droits sur
cette seule base de test. Depuis un terminal, ouvrez le client MySQL en tant
qu'administrateur :

```powershell
docker compose exec database mysql --protocol=socket -uroot -p
```

Puis créez la base et accordez les droits à l'utilisateur applicatif :

```sql
CREATE DATABASE IF NOT EXISTS medialink_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON medialink_test.* TO 'medialink'@'%';
```

Appliquez-y la migration, vérifiez le schéma et lancez les tests :

```powershell
php bin/console doctrine:migrations:migrate --env=test --no-interaction
php bin/console doctrine:schema:validate --env=test
php vendor/bin/phpunit --configuration phpunit.dist.xml
```

La validation Docker isolée a réussi : les routes d'accueil, catalogue et
connexion ont répondu HTTP 200, `/admin` a redirigé vers la connexion (302) et
Mailpit a répondu. Après redémarrage du conteneur applicatif, la base a conservé
320 œuvres et le journal a confirmé la conservation des données, sans recharger
les fixtures. La suite PHPUnit dans le conteneur de test a réussi avec 68 tests
et 248 assertions.

Les 68 tests vérifiés (248 assertions) couvrent les règles de circulation,
les actions back-office, la recherche et les filtres du catalogue, les
redirections de connexion par rôle, l'accès et la propriété des dossiers
adhérents, le retrait d'une réservation attribuée, les calculs statistiques,
les plages de dates, les jeux de données vides, l'accès réservé au personnel et
le rejet d'un formulaire sans jeton CSRF. Le niveau 4 teste également les
sommes de contrôle ISBN, la normalisation ISBN-10/13, le mapping et cache API,
les erreurs HTTP, délais dépassés et limite de requêtes, les confirmations
sélectives, la non-création d'exemplaires, l’autorisation du personnel et la
protection CSRF. Les réponses API sont simulées avec `MockHttpClient`; aucune
disponibilité externe n’est requise. Les tests ouvrent une transaction
par test et l'annulent; ils ne
chargent ni ne modifient la base de développement. Vérifiez la base affichée par
`php bin/console doctrine:migrations:status --env=test` avant tout test si la
configuration locale a été personnalisée.

Pour traiter périodiquement les réservations expirées, exécutez la commande
depuis la racine du projet (par exemple avec une tâche planifiée) :

```powershell
php bin/console app:reservations:expire
```

## Limites et prochaines étapes

La configuration fournie vise le développement local : avant toute exposition
publique, définir des secrets uniques via un gestionnaire adapté et mettre en
place TLS, sauvegardes et configuration de proxy. Les tests de déploiement ont
été réalisés dans un projet Compose et un volume dédiés; ils ne constituent pas
un déploiement de production.

## Livrables du challenge

Le sujet demande également un historique Git complet et intact, les tests
automatisés, une note conceptuelle d'une page et l'envoi du dépôt public avant
la date limite du **2 décembre 2026 à 22 h (heure du Maroc)**. Les traces
d'utilisation de l'IA sont un bonus; elles doivent être exportées sans secrets
ni données personnelles.
