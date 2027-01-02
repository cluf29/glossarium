# Handoff courant — glossarium

## 2027-01-02 — v1.2.1 (docs) en ligne, v1.2.0 à tester par Lucas

- **État** : v1.2.1 déployée sur `nextcloud_home` (README à jour, version
  `package.json` alignée — aucun changement fonctionnel ; release GitHub
  `v1.2.1` + tarball, CI verte). Android reste en v1.2.0 (`glossarium-v1.2.0.apk`,
  1,9 Mo). Tâches `current/` vides (0001-0006 archivées). 408 tests PHPUnit,
  97 Vitest, 160 tests JVM, recette E2E **95 PASS / 0 FAIL** (v1.2.0).
- **Ce qui est en place** :
  - v1.0 : examen de leçon (écriture, ≥ 80 %, retry lendemain), dictée,
    ludique (XP, 12 niveaux, série, Coco, badges) ;
  - v1.1 : **verrou d'examen** — réussir l'examen d'une leçon débloque la
    suivante ; échec = leçon remise à zéro ; la révision (mots dus) n'est
    jamais bloquée ;
  - v1.2 : **dictée dans la session quotidienne** (boîtes 3-5, alternance
    déterministe avec la saisie FR→EN) + **rappel quotidien** Android
    (notification locale à heure réglable, 18:00 par défaut) + correctifs
    sécurité faibles.
- **Programme** : 24 leçons, 251 mots (`99-sensitive/programme-more-8e.json`,
  Unit 1-5 — photos Lucas), partagé à `toni.salamin`. Unit 6+ à importer
  quand Lucas envoie les photos (`scripts/import-program.py --base-url …`).
- **Dépôts** : `cluf29/glossarium` (branche publiée `public`, trunk interne
  `main`) et `cluf29/glossarium-android` (`main` = publiée). CI GitHub Actions
  (tests + sécurité) ; runner self-hosted `glossarium-vth` sur agent-vth
  (publié la release Android) ; Dependabot retiré (zéro mail).
- **Automations** : routine quotidienne 7 j/7 08:00
  (`aut_2d2df947a001slIEeHRKnJNPJR`), revue d'idées dim. 18:00
  (`aut_2d261455d0012sVocGIV2cMVEm`), audit sécurité mensuel 1er 09:00
  (`aut_2d2767e7a001syscnyPm7xGL9t`).
- **Prochaine action** : faire tester la v1.2.0 à Lucas (dictée en session
  quotidienne + rappel dans Réglages) ; retours d'usage.
- **Décisions / traces** : cadrage v1.0 (`06-decisions/2027-01-01-cadrage-v1.0.md`),
  rappel obligatoire abandonné
  (`06-decisions/2027-01-01-cadrage-rappel-obligatoire.md`), audit
  (`notes/audit-securite-2027-01.md`), dépendances
  (`06-decisions/2027-01-01-dependances-notes.md`).

### Handoffs précédents

Voir `handoff_history.md`.
