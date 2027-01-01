---
id: 0002
type: task
projet: glossarium
created: 2027-01-01
effort: M
status: resolved
---

# CI GitHub Actions + Dependabot pour l'app Nextcloud

Constat de l'audit sécurité 2027-01 (constat F14) : l'app Nextcloud n'a ni CI,
ni Dependabot, ni scan de dépendances. L'app Android (`glossarium-mobile`) a
déjà tout cela — s'en servir de modèle.

## Livrable

- `.github/workflows/ci.yml` sur `ubuntu-latest` :
  - job `test` : `npm ci`, `npm test`, `npm run typecheck`, `npm run lint`,
    `npm run build` ; PHP 8.2/8.3 + `composer install` + `composer test` ;
  - job `security` : `npm audit --audit-level=high`, `composer audit`,
    OSV sur les lockfiles.
- `.github/dependabot.yml` : npm, composer, github-actions (weekly).
- Actions épinglées par SHA (pas de tag mutable).
- Déclencheurs : push `public`/`main`, pull_request, workflow_dispatch ;
  permissions `contents: read`.

## À faire

- [x] Fichiers créés et validés localement (commandes du job `test` vertes,
      YAML valide) — `ab63a62`.
- [x] Commit sur `main` puis synchronisation sur la branche `public`.
- [x] Premier run GitHub Actions vert (`public` `cd542fa`, 2027-01-01) —
      correctif `composer audit --locked` (`fed83bb`). Dependabot actif :
      majeures ignorées (`f861a58`), 6 PR majeures fermées.
