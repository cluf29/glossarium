# Vérification candidats SRS — compatibilité NC 34 (2027-01-01)

| app | id | NC | App Store | tests | fichiers PHP | release | NC 34 |
|---|---|---|---|---|---|---|---|
| **Recall** | `recall` | 31–35, PHP ≥ 8.1 | oui, signée | runner maison (14 Domain + 8 Service, ~52) + e2e Python + front | 94 (21 ctrl, 3 migrations) | 1.7.0, 2026-12-30 (19 tags) | **oui** |
| Vocabulary Trainer | `vocabulary_trainer` | 34–35, PHP `*` | oui, signée | 1 test + script | 14 | 0.2.0, 2026-12-08 | oui |
| Flashcards | `flashcards` | 33–35 | **non** | 1 test | 12 | 0.1.0, aucun tag | incertain (pas de LICENSE) |
| Learning | `learning` | 33–35, PHP 8.2+ | oui, signée | 451 fichiers | 977 (120 migrations) | 5.26.1, 2026-12-25 | oui (hors cible) |

## Ce que couvre Recall (presque tout le besoin)

FSRS-6, decks, **partage deck → utilisateur ou groupe Nextcloud** (lecture
seule ou éditable), rôles prof/élève, classes + plan d'étude, **import CSV/TSV
+ Anki .apkg**, 183 decks (≈3 000 cartes, germanophones), jeux enfant (XP,
niveaux, mascotte), PWA offline, quiz imprimables, Live-Quiz.

Manques : UI **de/en/it seulement** (pas FR), bibliothèque germanophone
inutile pour EN→FR, pas de « leçon séquencée » distincte du deck (le plan
d'étude de classe en tient lieu), dépendance `zstd` pour les `.apkg` récents.

## Risques

- Recall : 1 contributeur, 41 commits, 1 ★, dépôt créé le 2026-12-01, 19 tags
  en 30 jours (rythme anormal, bus factor 1) ; tests hors framework Nextcloud
  (stubs maison) ; tarballs ≥ 1.4.0 hébergés sur `daniele-michelin.com/dl/`.
- Vocabulary Trainer : licence contradictoire (info.xml `agpl` + store AGPLv3+
  mais LICENSE = GPL-3.0) → à trancher avant tout fork ; 0 partage ; 1 test.
- Flashcards : aucun fichier LICENSE → pas de base pour forker.
- Learning : ~100 Mo, orienté certification IT → hors cible.

## Conclusion

Recall est la base la plus saine pour un fork AGPL-3.0 : le cœur fonctionnel
(partage parent→enfant, FSRS, import) existe déjà ; les vrais chantiers sont
l'i18n française et une bibliothèque EN→FR. À installer tel quel pour essayer
avant de forker.
