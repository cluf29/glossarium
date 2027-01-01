# État de l'art — apps Nextcloud vocabulaire / SRS (2027-01-01)

Recherche web (App Store API, GitHub Search, README/info.xml). Rien installé.

| App | URL | Licence | Dernière activité | NC | Ce qu'elle fait / manque |
|---|---|---|---|---|---|
| Vocabulary Trainer (dontinelli) — seule publiée App Store | github.com/dontinelli/vocabulary-trainer | GPL-3.0 | v0.2.0, 2026-12-08 (repo nov. 2026, 0 ★) | à vérifier | collections par paire de langues, paires de mots, QCM/sessions, boîtes Leitner 2–10, stats, client Android. Pas de partage. |
| Recall (Mikweb2025-design) | github.com/Mikweb2025-design/recall | AGPL-3.0 | push 2026-12-30 (v1.7), 1 ★ | badge 33–35 à confirmer | FSRS-6 (Anki), decks partagés groupe/utilisateur, PWA offline, gamification enfant (XP, mascotte, mini-jeux). Pas sur l'App Store. |
| Learning (andremadstop) | github.com/andremadstop/learning-nc | AGPL-3.0 | push 2026-12-28, 6 ★ | 33–35, PHP 8.2+ | e-learning complet (cours, Open Badges, examens, flashcards Leitner/FSRS-5). Surdimensionné (~100 Mo). |
| Flashcards (elzody) | github.com/elzody/flashcards | AGPL-3.0 | v0.1.0, 2026-10-25, 3 ★ | 33–35 | flashcards + import, rétention. Stade 0.1.0, README 1 ligne, pas de partage. |
| ~~nextrepetition (DreamThemeGH)~~ | — | aucune licence | 2026-06-09 | — | écarté (pas de licence, collision id `flashcards`). |

Hors Nextcloud (non réutilisable) : Anki, Quizlet, Mochi, RemNote.

## Points de décision

- **Licence** : Vocabulary Trainer est GPL-3.0 → un fork reste GPL-3.0 (pas de
  relicenciement AGPL-3.0 sans accord de l'auteur). Recall est déjà AGPL-3.0.
- **Partage** (parent prépare, enfant s'entraîne) : Recall oui, Vocabulary
  Trainer non.
- **App Store** : seul Vocabulary Trainer est publié.
- Tous ces projets sont très jeunes (nov.–déc. 2026) : lire le code avant de
  s'engager.

## À vérifier

- compatibilité NC 34.x (`appinfo/info.xml`), état du code (taille, tests,
  releases) pour Recall et Vocabulary Trainer ;
- présence App Store de Recall/Flashcards/Learning.
