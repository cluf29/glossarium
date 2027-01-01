---
id: 0004
type: task
projet: glossarium
created: 2027-01-01
effort: S
status: resolved
---

# Rappel quotidien par notification locale (Android)

Version légère de l'idée « rappel obligatoire » (abandonnée : blocage du
téléphone, cf. `06-decisions/2027-01-01-cadrage-rappel-obligatoire.md`) :
une **notification locale** quotidienne, sans aucun blocage.

Livré dans la **release commune 1.2.0** avec 0005 (dictée quotidienne) et
0006 (sécurité).

## Design

- Réglage dans l'écran Réglages de l'app Android : activé/désactivé + heure
  (défaut 18:00), persisté en `SharedPreferences` (comme les autres réglages).
- Une notification par jour à l'heure choisie : « Ta leçon t'attend » (texte
  FR), tap → ouvre l'app.
- Aucune permission spéciale : pas d'alarme exacte (fenêtre glissante OK),
  Android 13+ demande `POST_NOTIFICATIONS` (demandée au premier activation).
- Reprogrammée au démarrage du téléphone ; annulée quand on désactive.
- KISS : WorkManager périodique quotidien ou AlarmManager inexact — au choix
  de l'implémentation, sans dépendance nouvelle si possible.
- Aucun changement serveur.

## À faire

- [x] Réglage + planification + notification + tests JVM.
- [x] `./gradlew test assembleDebug :app:lintDebug` vert.
- [x] Version Android 1.2.0 (versionCode 5), CHANGELOG, fastlane changelog 5.
