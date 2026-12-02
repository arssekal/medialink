# MediaLink

MediaLink gère deux médiathèques : catalogue, adhérents, prêts, réservations,
retards et transferts de documents.

## Technologies

- PHP 8.4 et Symfony 7.4.
- MySQL 8.4 et Doctrine.
- Pages publiques et espace adhérent en français.
- Administration du personnel avec EasyAdmin.

## Avancement

| Niveau | Résultat |
|---|---|
| 1 — Modéliser | 14 entités, base MySQL, données de démonstration et administration. |
| 2 — Règles | Prêts, file de réservation, retards, transferts et tests. |
| 3 — Produit | Catalogue public, espace adhérent et statistiques. |
| 4 — API | Import de livres depuis Open Library, par ISBN. |
| 5 — Livrer | Démarrage complet avec Docker et guide d'installation. |

## Démarrer

Installez et démarrez Docker Desktop. Ouvrez l'invite de commandes dans le
dossier du projet et lancez :

```cmd
docker compose up --build -d
```

Le guide [INSTALL.md](INSTALL.md) explique l'installation, la connexion et
l'utilisation de l'application.

## Utiliser l'application

- Accueil : <http://localhost:8080>
- Catalogue : <http://localhost:8080/catalogue>
- Connexion : <http://localhost:8080/login>
- Espace adhérent : <http://localhost:8080/mon-espace>
- Administration : <http://localhost:8080/admin>

Le catalogue se consulte sans compte. Un adhérent connecté peut réserver un
document et consulter ses prêts. Les bibliothécaires et administrateurs gèrent
le catalogue et les opérations à l'adresse `/admin`.

Les comptes de démonstration et leur mot de passe sont dans
[INSTALL.md](INSTALL.md).

## Vérification

La suite automatisée a réussi : **71 tests, 255 assertions**. Elle utilise une
base de test séparée. Les vérifications Docker et leurs limites sont dans
[docs/AUDIT.md](docs/AUDIT.md).

## Documentation

- [INSTALL.md](INSTALL.md) — installation et utilisation.
- [docs/MODELE.md](docs/MODELE.md) — données et diagramme complet.
- [docs/DECISIONS.md](docs/DECISIONS.md) — choix métier et réponses au sujet.
- [docs/AUDIT.md](docs/AUDIT.md) — vérifications et limites.
- [LISEZMOI.md](docs/LISEZMOI.md) — utilisation de l'IA et retours d'expérience.

## Remise du challenge

Le dépôt doit être public et son historique Git doit rester intact. Le dépôt
contient le code, les tests, `.env.example` sans secret, le modèle, les
décisions et ce guide.

La note conceptuelle obligatoire d'une page est disponible dans
[docs/NOTE_CONCEPTUELLE.pdf](docs/NOTE_CONCEPTUELLE.pdf). L'archive ZIP des traces
IA est facultative et rapporte des points bonus.

Date limite : **2 décembre 2026 à 22 h, heure du Maroc**. Envoyez le lien du
dépôt, le sujet et le PDF à `pfe@educationmedia.ma`. Le barème réserve
55 points aux cinq niveaux, 45 points à la méthode et jusqu'à 15 points bonus
aux traces IA.
