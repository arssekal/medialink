# Installer et utiliser MediaLink

Ce guide Windows installe MediaLink et MySQL avec Docker. PHP et Composer ne
sont pas nécessaires sur votre ordinateur.

## 1. Cloner le projet et préparer Docker

Installez et démarrez Docker Desktop. Ouvrez l'invite de commandes dans le
dossier où vous voulez installer le projet, puis lancez :

```cmd
git clone https://github.com/arssekal/medialink.git
cd medialink
```

## 2. Démarrer l'application

Dans l'invite de commandes, lancez :

```cmd
docker compose up --build -d
docker compose ps
```

Au premier démarrage, Docker prépare l'application, crée la base, met sa
structure à jour et charge les données de démonstration. Attendez le statut
`healthy` pour `app` et `database`.

## 3. Ouvrir les pages

- Accueil : <http://localhost:8080> — catalogue : <http://localhost:8080/catalogue>
- Connexion : <http://localhost:8080/login> — espace : <http://localhost:8080/mon-espace>
- Personnel : <http://localhost:8080/admin> — courriels : <http://localhost:8025>

## 4. Se connecter

Ces comptes sont réservés aux essais locaux.

| Profil | Courriel | Mot de passe |
|---|---|---|
| Adhérent | `member@medialink.test` | `MediaLink-Membre-2026!` |
| Bibliothécaire | `librarian@medialink.test` | `MediaLink-Biblio-2026!` |
| Administrateur | `admin@medialink.test` | `MediaLink-Admin-2026!` |

Le personnel utilise `/admin`; un adhérent utilise `/mon-espace` et ne voit que
ses propres prêts et réservations.

## 5. Utiliser MediaLink

1. Cherchez un titre, auteur ou ISBN dans le catalogue et ouvrez sa fiche.
2. Connectez-vous comme adhérent pour réserver, choisir le site de retrait,
   consulter vos prêts ou demander une prolongation.
3. Le personnel gère les prêts, retours, réservations, transferts et
   statistiques dans `/admin`.
4. Pour importer un livre, le personnel choisit « Importer par ISBN » dans
   `/admin` et vérifie les informations avant de les enregistrer.

## 6. Configurer Open Library (facultatif)

L'import exige une adresse de contact valide. Pour personnaliser les réglages :

```cmd
copy .env.example .env.local
notepad .env.local
```

Renseignez `OPEN_LIBRARY_CONTACT_EMAIL`. Remplacez aussi les valeurs d'exemple
de `MYSQL_PASSWORD` et `MYSQL_ROOT_PASSWORD` si vous modifiez les identifiants.
`APP_SECRET` peut rester vide. Ce fichier est local : ne le partagez pas.
Enregistrez-le, puis démarrez avec :

```cmd
docker compose --env-file .env.local up --build -d
```

Avec `.env.local`, ajoutez `--env-file .env.local` à chaque commande Compose.
Changer le mot de passe ne modifie pas celui d'une base déjà créée.

## 7. Lancer les tests

La commande suivante construit un conteneur de test et utilise une base séparée :

```cmd
docker compose --profile test run --build --rm test-runner
```

Avec un fichier local, utilisez :

```cmd
docker compose --env-file .env.local --profile test run --build --rm test-runner
```

Résultat vérifié : **71 tests et 255 assertions réussis**. Les tests ne purgent
pas la base de démonstration.

## 8. Arrêter et reprendre

Pour arrêter sans supprimer les données :

```cmd
docker compose stop
```

Pour reprendre :

```cmd
docker compose up -d
```

MySQL conserve les données dans un volume Docker. N'utilisez pas `docker
compose down -v` : `-v` efface ce volume.

## En cas de problème

- Vérifiez que Docker Desktop fonctionne avec `docker compose ps`.
- Pour voir les erreurs de l'application : `docker compose logs app`.
- Pour voir celles de MySQL : `docker compose logs database`.
- Si un port est occupé, modifiez `APP_PORT`, `MYSQL_HOST_PORT`,
  `MAILPIT_SMTP_PORT` ou `MAILPIT_WEB_PORT` dans `.env.local`, puis relancez
  Docker avec `docker compose --env-file .env.local up --build -d`.
