# Installation Docker — MediaLink

Ce guide lance Symfony, Apache, MySQL 8.4 et Mailpit avec Docker Compose. Les
services applicatifs et MySQL communiquent sur le réseau interne Compose; seul
le port HTTP et les ports de développement configurés sont publiés sur
`127.0.0.1`.

> Les valeurs de connexion par défaut et les comptes de démonstration sont
> réservés au développement local. Ne publiez pas cette configuration telle
> quelle sur Internet et remplacez les identifiants avant tout déploiement
> partagé.

## Prérequis

- Docker Desktop récent, avec Docker Compose v2.
- Environ 4 Go de mémoire disponibles pour construire l’image PHP et lancer
  MySQL.
- Les ports locaux 8080, 3307, 1025 et 8025 disponibles (ou des ports différents
  définis dans votre fichier d’environnement).

PHP, Composer, Node.js et un serveur web installés sur l’hôte ne sont pas
nécessaires.

## Démarrage rapide

Depuis la racine du dépôt, lancez la commande unique :

```powershell
docker compose up --build
```

Le premier démarrage construit l’image, installe les dépendances Composer,
compile les assets AssetMapper, attend MySQL, applique les migrations et charge
les fixtures si la base ne contenait aucune table avant les migrations.
Apache ne démarre qu’après la réussite de l’initialisation. Les démarrages
suivants appliquent toute nouvelle migration mais ne rechargent ni ne purgent
les fixtures. Les données MySQL sont conservées dans le volume nommé
`database_data`.

Pour exécuter Compose en arrière-plan :

```powershell
docker compose up --build -d
docker compose ps
docker compose logs -f app
```

Ouvrez :

- Application : <http://localhost:8080>
- Administration : <http://localhost:8080/admin>
- Mailpit : <http://localhost:8025>

Les connexions à MySQL depuis l’hôte, pour les outils de développement, passent
par `127.0.0.1:3307`. L’application utilise le nom de service `database` et le
port interne `3306`, sans dépendre de la publication de port locale.

## Environnement et mots de passe

Compose fonctionne avec des identifiants de développement par défaut. Pour
les remplacer, copiez le modèle ignoré par Git puis démarrez Compose avec ce
fichier :

```powershell
Copy-Item .env.example .env.local
docker compose --env-file .env.local up --build
```

Renseignez au minimum `MYSQL_PASSWORD` et `MYSQL_ROOT_PASSWORD` par des valeurs
locales uniques. Le mot de passe MySQL d’un volume existant ne change pas si
vous modifiez ces variables après son initialisation. `APP_SECRET` peut rester
vide : le conteneur génère une clé aléatoire et la conserve dans le volume
applicatif. Ne commitez aucun fichier d’environnement local ni secret.

Si vous démarrez avec `--env-file .env.local`, ajoutez aussi cette option à
toutes les commandes Compose suivantes, notamment celles des tests, afin de
conserver le même nom de projet, les mêmes ports et les mêmes identifiants.

Les valeurs de démonstration des variables ne sont pas des secrets de
production. Pour un déploiement public, utilisez un gestionnaire de secrets,
des mots de passe forts, TLS, une politique de sauvegarde et une configuration
de proxy adaptée.

## Comptes de démonstration

| Rôle | Identifiant | Mot de passe |
|---|---|---|
| Adhérent | `member@medialink.test` | `MediaLink-Membre-2026!` |
| Bibliothécaire | `librarian@medialink.test` | `MediaLink-Biblio-2026!` |
| Administrateur | `admin@medialink.test` | `MediaLink-Admin-2026!` |

Les comptes sont créés uniquement au premier démarrage d’une base sans aucune
table. L’import des fixtures utilise `--append` et n’efface donc pas les
données. Ne chargez pas manuellement `doctrine:fixtures:load` sur une base
contenant des données à conserver : cette commande Doctrine purge par défaut.

## Open Library et courriels

Pour activer l’import Open Library, définissez `OPEN_LIBRARY_CONTACT_EMAIL`
dans `.env.local` avec une adresse de contact valide. Sans adresse valide,
l’application bloque les requêtes externes et affiche une erreur de
configuration. Les appels API utilisent le réseau sortant du conteneur.

Les courriels de développement sont capturés par Mailpit, accessible sur le
port 8025. Le SMTP est joignable depuis l’application à `mailer:1025`; aucun
courriel de démonstration n’est envoyé vers un serveur externe.

## Tests

La suite PHPUnit s’exécute dans un conteneur de test avec les dépendances de
développement. Elle utilise une base MySQL séparée nommée `medialink_test` :

```powershell
docker compose --profile test run --build --rm test-runner
```

Si vous utilisez `.env.local`, lancez plutôt
`docker compose --env-file .env.local --profile test run --build --rm test-runner`.

Le conteneur de test crée cette base, lui applique les migrations, puis lance
la suite complète. Il ne charge pas les fixtures de démonstration dans la base
de développement et les tests annulent leurs transactions. La suite actuelle
est décrite dans le README.

## Dépannage

- **Le port est déjà utilisé** : définissez `APP_PORT`, `MYSQL_HOST_PORT`,
  `MAILPIT_SMTP_PORT` ou `MAILPIT_WEB_PORT` dans `.env.local`, puis relancez
  Compose. Les ports restent liés à `127.0.0.1`.
- **L’application attend MySQL** : inspectez `docker compose ps` et
  `docker compose logs database`. L’API web est retenue jusqu’au healthcheck
  MySQL, puis jusqu’à la fin des migrations et de l’initialisation.
- **Échec de connexion après modification des mots de passe** : les variables
  `MYSQL_*` de l’image MySQL ne réinitialisent pas un volume existant. Gardez
  les anciens identifiants ou migrez explicitement les credentials; ne
  supprimez pas un volume qui contient des données utiles.
- **Erreur de migration** : consultez `docker compose logs app`. Le conteneur
  applicatif s’arrête au lieu de démarrer avec un schéma incomplet.
- **Import Open Library indisponible** : vérifiez la valeur
  `OPEN_LIBRARY_CONTACT_EMAIL`, l’accès réseau sortant et les messages affichés
  dans la page d’import.
- **L’interface ne répond pas** : vérifiez l’état `healthy` de `app`, puis
  consultez `docker compose logs app`; reconstruisez après changement du code
  avec `docker compose up --build`.

Le volume `database_data` est persistant. N’utilisez pas `docker compose down
-v` pour un arrêt ordinaire : l’option `-v` efface les volumes et leurs
données.
