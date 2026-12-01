# MediaLink

MediaLink est le projet du **sujet 4 — Gestion d'un réseau de médiathèques**
du challenge PFE EMC. Le besoin porte sur le catalogue d'œuvres, éditions et
exemplaires de deux sites, les adhérents, les prêts et réservations, les
pénalités, ainsi que les transferts entre sites.

## Stack prévue

- Symfony 7.4 et PHP 8.2 ou ultérieur.
- MySQL 8.4 avec Doctrine ORM et Doctrine Migrations.
- Interface à définir dans les niveaux produit; le front est libre selon le
  sujet.
- Open Library est l'API prévue pour l'import par ISBN au niveau 4.

## État actuel

Le dépôt contient le squelette Symfony et la configuration de la base MySQL
8.4 avec volume persistant, healthcheck, publication locale sur le port 3307 et
Mailpit. La configuration Compose a été validée avec `docker compose config`.
Les documents de conception sont maintenant présents dans `docs/`.

| Niveau | État réel |
|---|---|
| 1 — Modéliser | Modèle documenté dans [`docs/MODELE.md`](docs/MODELE.md); entités PHP, migrations, données de démonstration et back-office non implémentés. |
| 2 — Règles | Non implémenté : règles métier et tests automatisés restent à écrire. |
| 3 — Produit | Non implémenté : comptes applicatifs, rôles métier, interface, recherche et statistiques restent à réaliser. |
| 4 — API externe | Non implémenté : aucun import Open Library n'est présent. |
| 5 — Livrer | Partiel : Compose configure MySQL et Mailpit, mais ne lance pas encore l'application PHP ni un serveur web. `INSTALL.md`, migrations automatisées et test sur machine propre restent à réaliser. |

À ce stade, le dossier `src/` ne contient pas d'entités ou de contrôleurs
métier; `migrations/` ne contient pas de migrations et `tests/` ne contient
pas de cas de test. La configuration actuelle de `docker compose up` concerne
MySQL et Mailpit, pas une application complète accessible dans un navigateur.

## Documents du projet

- [`docs/MODELE.md`](docs/MODELE.md) — modèle, contraintes, états, règles et
  diagramme ER.
- [`docs/DECISIONS.md`](docs/DECISIONS.md) — réponses justifiées aux cinq
  questions du sujet et décisions de conception.

## Démarrage

Le démarrage complet de MediaLink n'est pas encore disponible. Le Compose
actuel configure les services MySQL et Mailpit; l'application web, ses
migrations et ses données de démonstration restent à intégrer. Les variables
d'environnement d'exemple sont dans [`.env.example`](.env.example); elles ne
doivent pas être utilisées comme identifiants de production.

## Prochaines étapes

1. Implémenter les entités du modèle et leurs migrations.
2. Ajouter des données de démonstration et les opérations principales de
   gestion du catalogue, des membres et des prêts.
3. Implémenter les transactions et tests des règles du niveau 2.
4. Ajouter les comptes, rôles, vues adhérent et bibliothécaire, recherche et
   statistiques.
5. Intégrer Open Library par ISBN, en import unitaire et par lot.
6. Ajouter l'application au Compose, puis rédiger `INSTALL.md` et valider
   l'installation sur une machine propre.

## Livrables du challenge

Le sujet demande également un historique Git complet et intact, les tests
automatisés, une note conceptuelle d'une page et l'envoi du dépôt public avant
la date limite du **2 décembre 2026 à 22 h (heure du Maroc)**. Les traces
d'utilisation de l'IA sont un bonus; elles doivent être exportées sans secrets
ni données personnelles.
