---
id: 0001
type: task
projet: glossarium
created: 2027-01-01
effort: L
status: resolved
---

# Verrou d'examen : réussir une leçon pour continuer (v1.1)

Demande Lucas (2027-01-01) : « forcer le user à faire l'examen pour continuer
et bien sûr de le réussir pour pouvoir continuer », et « si l'examen est raté,
de relaisser faire les unités ratées ».

## Règles retenues

- Par paire de langues, les leçons forment une séquence (sortOrder, id).
  Une leçon est **validée** s'il existe un examen terminé `passed=1`.
- Une leçon est **ouverte aux nouveaux mots** ssi toutes les leçons précédentes
  de la même paire sont validées. Les mots **dus** restent servis (révision
  jamais bloquée).
- `POST /lessons/{id}/exam` → 400 `locked` si une leçon précédente n'est pas
  validée. Statut examen : nouveau champ `locked`.
- `/home` : `currentLesson` = première leçon à mots non vus **ouverte** ;
  `newAvailable` compte ses seuls mots ; nouveau champ `gate`
  (`lessonId`, `title`, `open`, `canRetry`, `retryFrom`). `examReady` inchangé.
- **Échec d'un examen** : la leçon est remise à zéro pour l'utilisateur
  (suppression des lignes `progress` de ses mots) → la session quotidienne
  repose les mots comme nouveaux (plafond 8/jour), l'examen se redéverrouille
  quand tous les mots sont revus. Journal `review` conservé (pas de double XP).
- Refus « déjà passé aujourd'hui » conservé.
- Aucune migration DB : tout est dérivé.

## Découpage

- [x] Serveur : `ExamGate`, `QuizComposer`, `SessionService`, `ExamService`,
      `ProgressService` + tests PHPUnit (`fd4917f`, 403 tests).
- [x] Web : Accueil (carte verrou / `gate`, « Réessaie demain »),
      MyLessonsView (leçon verrouillée), écran de résultat d'examen (échec =
      refaire la leçon) + Vitest (`911536c`, 95 tests → 96 avec la règle
      « la révision reste lançable sous verrou »).
- [x] Android : mêmes écrans (`gate`, `locked`, échec = refaire la leçon),
      parses tolérants + tests JVM, version 1.1.0 (versionCode 4)
      (`d7420c9`, 143 tests).
- [x] Version serveur 1.1.0 (`f03d63f`), CHANGELOG, déploiement
      `nextcloud_home`, release GitHub `v1.1.0` + APK Android `v1.1.0`.
- [x] Recette E2E du parcours verrouillé sur `nextcloud_home` :
      `05-runbooks/test-glossarium-e2e.py` étendu (verrou, 400 examen
      verrouillé, réussite → L2 déverrouillée, échec → reset, revue →
      re-déverrouillé mais `canRetry=false`), **71 PASS / 0 FAIL**.
