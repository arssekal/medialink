# Audit final

**Vérifié le 2 décembre 2026** contre la démarche et le sujet 4 du challenge.

## Résultat par niveau

| Niveau | Résultat vérifié |
|---|---|
| 1 — Modèle | 14 entités, migration, administration et données de démonstration. |
| 2 — Règles | Prêts, file FIFO, pénalités, transferts et tests. |
| 3 — Produit | Catalogue, espace adhérent, rôles et statistiques. |
| 4 — API | Import Open Library par ISBN, à l'unité ou par lot. |
| 5 — Livraison | Docker, MySQL persistant, migrations et guide d'installation. |

## Vérifications réussies

- **Tests :** 68 tests et 248 assertions réussis sur une base de test isolée.
- **Base :** mappings et schéma synchronisés. Une nouvelle base a reçu les
  migrations et les données de démonstration.
- **Persistance :** après redémarrage, la base gardait 320 œuvres,
  360 éditions, 600 exemplaires et 1 500 adhérents. Les données n'ont pas été
  rechargées.
- **Rôles :** l'adhérent accède à son espace, le personnel à `/admin`; les
  accès interdits ont été vérifiés.
- **Pages :** accueil, catalogue et connexion répondent en HTTP 200; `/admin`
  renvoie vers la connexion sans session (HTTP 302). Mailpit répond aussi.
- **Open Library :** un vrai ISBN a reçu une réponse HTTP 200. Les cas d'erreur
  sont testés avec une API simulée.
- **Expiration :** les tests vérifient la fenêtre de 48 heures et le service
  FIFO; la commande a été exécutée et le planificateur vérifie toutes les
  15 minutes.
- **Docker :** un démarrage isolé a réussi. Le volume de développement est
  resté intact. Le conteneur exclut `requirements/`, `config/secrets/` et les
  fichiers d'environnement locaux.

## Sécurité et limites

- Le dépôt GitHub est public. `.env.local` est ignoré; `.env.example` ne
  contient pas de secret de production.
- L'historique de 42 révisions contient une ancienne valeur de développement
  `APP_SECRET` et une adresse d'auteur dans les métadonnées. Le secret courant
  a été remplacé par un texte factice. Aucune clé privée ni aucun jeton d'API
  n'a été détecté. L'historique n'a pas été réécrit.
- Le PDF de note conceptuelle, obligatoire pour la remise, manque. L'archive
  ZIP des traces IA est facultative et manque aussi.
- La concurrence a été vérifiée par un verrou MySQL, pas par un test complet
  de plusieurs opérations simultanées. Le second verrou a attendu 18,7 s.
- Les 8 000 documents du contexte n'ont pas fait l'objet d'un test de charge;
  les données de démonstration contiennent 600 exemplaires.
- La disponibilité réelle d'Open Library sous forte charge n'a pas été testée.
  Des avertissements de dépréciation Doctrine restent à traiter.

Les résultats et modifications d'audit n'ont pas été commités ni poussés.
