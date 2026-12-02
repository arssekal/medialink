# Audit final de soumission — MediaLink

**Date de vérification :** 2 décembre 2026  
**Référentiel :** `requirements/00-demarche.md` et `requirements/sujet-4-mediatheque.md`.

## Conclusion

Les cinq niveaux fonctionnels sont présents. Les contrôles effectués confirment
le démarrage d'une installation Docker vierge, la cohérence du schéma MySQL, la
conservation des données au redémarrage, les trois profils d'accès, l'appel
réel à Open Library et la réussite des tests automatisés (**68 tests,
248 assertions**).

La remise n'est toutefois pas entièrement prête : le PDF de note conceptuelle
obligatoire n'est pas dans le dépôt. L'audit d'historique relève aussi une
ancienne valeur `APP_SECRET` de développement et une adresse d'auteur dans les
métadonnées Git. Ces éléments historiques ne peuvent pas être supprimés sans
réécrire l'historique, ce qui était explicitement exclu.

## Exigences et preuves par niveau

| Niveau / exigence | Implémentation | Vérification et état |
|---|---|---|
| Socle technique | PHP 8.4, Symfony 7.4, Doctrine ORM et MySQL 8.4; configuration locale et Compose séparées; schéma initial versionné par migration. | `docker compose config --quiet`, migration de la base vierge et `doctrine:schema:validate --env=prod` réussis. Schéma déclaré synchronisé. **Conforme.** |
| Niveau 1 — modèle de données et back-office | Les 14 entités documentées, relations et contraintes; fixtures déterministes; EasyAdmin français, CRUD de catalogue et administration; circulation et historique protégés contre l'édition/suppression directe. | Migration appliquée; schéma validé; 320 œuvres, 360 éditions, 600 exemplaires et 1 500 profils membres. Cela satisfait le jeu de démonstration de quelques centaines de documents; la capacité/performance au volume indicatif de 8 000 documents n'a pas été mesurée. **Fonctionnellement conforme; échelle non éprouvée.** |
| Niveau 2 — circulation | Services transactionnels de prêt, retour, renouvellement, réservation FIFO, transfert, état perdu/endommagé et pénalités. Verrouillage des éditions suivant l'ordre documenté; exceptions de domaine et opérations hors contrôleurs. | Tests d'intégration pour limites, disponibilité, FIFO, expiration, fenêtres de retrait, pénalités, transferts et échecs. Commande d'expiration exécutée. **Conforme; stress concurrent de bout en bout non réalisé (voir limites).** |
| Niveau 3 — catalogue et espace membre | Catalogue public paginé avec recherche et filtres, pages de détail/disponibilité, espace membre, opérations via services, contrôles d'appartenance; statistiques agrégées dans EasyAdmin avec filtres temporels et de bibliothèque. | Tests fonctionnels de recherche, rôles, propriété des données et retrait d'une réservation; tests statistiques, jeu vide et autorisation. Routes d'accueil, catalogue et connexion répondent HTTP 200. **Conforme.** |
| Niveau 4 — import Open Library | Validation et normalisation ISBN-10/13, aperçu, comparaison, import sélectif confirmé, résultats par ISBN, cache et gestion d'erreurs; aucune création automatique de copie ni écrasement silencieux. | Tests avec `MockHttpClient`; un ISBN a également été recherché auprès de l'API réelle et a renvoyé HTTP 200 avec sa notice. **Conforme pour les contrôles réalisés.** |
| Niveau 5 — déploiement Docker | Image PHP/Apache, Compose avec MySQL persistant et Mailpit, initialisation par migrations et fixtures seulement sur base vierge, planificateur d'expiration, ports locaux et secrets d'exécution hors dépôt. | Projet Compose isolé et volume neuf : services sains, migration et fixtures initialisées; redémarrage/reconstruction sans rechargement des fixtures; 320 œuvres conservées. **Conforme pour le démarrage local vérifié.** |

### Accès des rôles

| Rôle de démonstration | Espace membre `/mon-espace` | Administration `/admin` | Résultat |
|---|---:|---:|---|
| Membre | Autorisé | Refusé | Vérifié par connexion réelle et tests d'autorisation. |
| Bibliothécaire | Refusé | Autorisé | Vérifié par connexion réelle et tests d'autorisation. |
| Administrateur | Refusé | Autorisé | Vérifié; la redirection de connexion vers l'administration est couverte par un test de régression. |

Les mutations sont soumises en POST avec protection CSRF. Les actions de
circulation réutilisent les services métier. Les mots de passe des comptes de
démonstration sont hachés et les empreintes ne sont pas exposées dans
l'interface.

## Vérifications d'exécution

- **Base et données :** MySQL 8.4 et l'application sont sains sur un projet
  Compose distinct de l'environnement de développement. Après redémarrage,
  les décomptes sont restés à 320 œuvres, 360 éditions, 600 exemplaires et
  1 500 profils membres. Les fixtures ne sont pas rejouées sur une base déjà
  initialisée.
- **Routes :** `/`, `/catalogue` et `/login` ont répondu HTTP 200; `/admin`
  sans session a répondu HTTP 302 vers l'authentification.
- **Schéma :** mappings corrects et schéma synchronisé; une migration exécutée,
  aucune migration en attente au moment du contrôle.
- **Tests :** suite PHPUnit du conteneur de test isolé réussie :
  **68 tests, 248 assertions**. La base de développement n'a pas été utilisée
  comme base de test.
- **Expiration :** la commande d'expiration a été exécutée; les tests couvrent
  la limite de 48 heures et la libération d'un exemplaire expiré pour le
  prochain membre FIFO. Le planificateur est configuré pour une vérification
  toutes les 900 secondes.
- **Verrouillage :** un essai à deux connexions MySQL a confirmé qu'un second
  verrou `FOR UPDATE` sur la même édition attend la libération du premier
  (attente observée : 18,7 secondes).
- **Open Library :** une requête réelle a répondu HTTP 200. Les scénarios
  d'erreur, de format et de limites sont couverts par des tests simulés; la
  disponibilité de l'API externe n'est pas une condition de la suite.
- **Contexte de construction :** le conteneur vérifié ne contient ni
  `requirements/`, ni `config/secrets/`, ni `.env.local`, ni `.env.dev`.
  `.env.local` est ignoré par Git. Le dépôt GitHub est public.

## Documentation et livrables

- `README.md` présente l'avancement et le résultat de tests vérifié.
- `INSTALL.md` décrit les prérequis, le démarrage, les comptes de démonstration,
  Open Library, les tests et le dépannage; les commandes Compose avec
  `.env.local` doivent réutiliser `--env-file .env.local`.
- `docs/MODELE.md` décrit le modèle et la couverture actuelle des cinq niveaux.
- `docs/DECISIONS.md` consigne les arbitrages métier, les règles de circulation
  et les formules statistiques.
- `tests/` contient les tests automatisés; `.env.example` fournit les
  variables sans secret de production.
- **Note conceptuelle PDF : absente du dépôt.** C'est un livrable obligatoire
  de la démarche; il reste à produire et à déposer selon les modalités du
  cours. L'archive des traces d'utilisation de l'IA, lorsqu'elle est demandée
  comme bonus, est également absente.

## Sécurité et historique Git

- `.env.example` ne contient pas de secret de production; `.env.local` est
  ignoré et les fichiers locaux `requirements/` et `config/secrets/` sont
  exclus du contexte Docker.
- Le fichier `.env.dev` de l'arbre courant ne contient plus que la valeur
  placeholder. L'analyse des 42 révisions accessibles a retrouvé **une valeur
  de développement à forte entropie**, répétée dans l'historique. Aucun
  indicateur de clé privée ou jeton d'API à forte confiance n'a été détecté
  dans le contenu suivi. Cette ancienne valeur ne doit pas être réutilisée;
  renouveler tout secret correspondant s'il a servi ailleurs. Elle n'est pas
  reproduite dans ce rapport.
- Une adresse d'auteur non `noreply` apparaît dans les métadonnées des commits.
  Aucun courriel personnel n'a été trouvé dans le contenu suivi; les adresses
  de démonstration sont synthétiques. La métadonnée historique est signalée
  sans reproduire l'adresse.
- L'historique n'a pas été réécrit. Les corrections de cet audit restent dans
  l'arbre de travail et n'ont été ni commitées ni poussées, conformément à la
  consigne.
- Le contrôle couvre les 42 révisions accessibles. Il ne constitue pas une
  validation indépendante de la fréquence des commits sur toute la période du
  challenge.

## Limites restantes

1. Produire et ajouter le PDF de note conceptuelle requis.
2. L'essai de concurrence confirme le verrouillage InnoDB, mais ne constitue
   pas un test de charge ou une simulation multi-processus complète de deux
   opérations métier concurrentes.
3. Les contrôles Open Library n'évaluent pas la disponibilité permanente ni
   le comportement réel de l'API sous limitation de débit; ces cas sont
   simulés dans les tests.
4. Des avertissements de dépréciation Doctrine subsistent (API du validateur
   de schéma, certaines opérations DDL et un usage de `orderBy`). Ils n'ont
   pas empêché la migration, la validation ni les tests, mais devront être
   traités avant les prochaines mises à niveau majeures.
5. La valeur de développement et l'adresse d'auteur présentes dans l'historique
   ne sont pas effaçables sans réécriture Git. Aucune réécriture n'a été faite.
6. La volumétrie de référence d'environ 8 000 documents n'a pas fait l'objet
   d'un essai de charge; les fixtures couvrent 600 exemplaires physiques.
