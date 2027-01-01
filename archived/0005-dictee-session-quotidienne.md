---
id: 0005
type: task
projet: glossarium
created: 2027-01-01
effort: M
status: resolved
---

# Dictée dans la session quotidienne

Reporté de la v1.0 (« dictée réservée à l'examen »). La dictée (mot anglais lu
par le TTS, jamais affiché, saisi) entre dans la **session quotidienne** pour
les mots en boîtes de production.

Livré dans la **release commune 1.2.0** avec 0004 (rappel notification) et
0006 (sécurité).

## Règles

- Boîtes 3–5, mot **éligible à la dictée** (même règle que l'examen :
  `ExamComposer::isDictationEligible` — un seul token, ≥ 2 caractères, pas
  d'alternative ni de parenthèses) → **dictée** ou **saisie FR→EN**,
  alternance déterministe (ex. `(wordId + box) % 2`).
- Phrases et boîtes 0–2 : inchangé (QCM EN→FR).
- Session d'examen : inchangée (dictée pour tout mot éligible).
- Le serveur envoie `exercise: dictation` + `spokenText` (déjà géré par
  `SessionService::buildQuestion`) ; web et Android savent déjà afficher une
  dictation (mode examen) — à vérifier hors examen (pas de mention « examen »).
- Réponse graduée par `AnswerGrader` comme aujourd'hui (accent/tiret/casse).
- Aucune migration, pas de nouvelle dépendance.

## À faire

- [x] Serveur : `ExerciseSelector` (ou `QuizComposer`) + tests PHPUnit.
- [x] Web : vérifier l'affichage hors examen + tests Vitest.
- [x] Android : vérifier l'affichage hors examen + tests JVM.
- [x] Version 1.2.0 (serveur + Android), CHANGELOG, deploy, releases.
