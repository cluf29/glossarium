---
id: 0003
type: task
projet: glossarium
created: 2027-01-01
effort: M
status: resolved
---

# Audit sécurité 2027-01 (app Nextcloud + Android)

Premier audit complet : sous-agents `security-code`, `security-deps`,
`security-secrets`, plus vérifications en session principale. Rapport :
`notes/audit-securite-2027-01.md`. Automation mensuelle créée le même jour
(`aut_2d2767e7a001syscnyPm7xGL9t`).

## Résultat

- 0 critique, 0 élevé, 3 moyens corrigés, 15 faibles notés (2 corrigés).
- Serveur : parenthèses `expandParentheses` bornées (2^N) + réponse ≤ 500
  caractères (`d1a85cc`) → v1.0.1 déployée.
- Android public : `notes/release-keystore.md` sorti du dépôt, identifiants
  réels retirés des docs (`10d65b5`) ; **historique réécrit** (filter-branch)
  et force-poussé — note et comptes absents des commits, tags `v0.1.0`,
  `v0.1.1`, `v1.0.0` réécrits, releases intactes.
- Dépendances : `@nextcloud/l10n` dédupliqué (`8f9426e`), `.gitignore` durci
  (`9917e9a`). 0 vulnérabilité npm/OSV/Composer.

## Reste ouvert

- CI + Dependabot sur l'app Nextcloud → tâche 0002.
- Constats faibles non corrigés (énumération d'utilisateurs, `ownerUserId`
  exposé, `login_flow_token` en clair côté Android, etc.) : documentés dans le
  rapport.
