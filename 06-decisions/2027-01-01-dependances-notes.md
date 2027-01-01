# Dépendances npm — notes internes (F13)

Date : 2027-01-01. Note interne (branche `main`, non publiée) qui documente deux
points relevés par l'audit sécurité (`notes/audit-securite-2027-01.md`, constat
F13) sans modifier `package.json` ni `package-lock.json`.

## 1. Cap `@nextcloud/vue`

`package.json` déclare :

```json
"@nextcloud/vue": ">=9.6.0 <9.12.0"
```

- **Constat** : la borne supérieure `<9.12.0` est présente depuis le commit
  initial (`34a27f2`). Le `package-lock.json` résout actuellement `9.11.0`.
  Dependabot propose la PR #3 (`@nextcloud/vue` 9.15.0).
- **Raison du cap : inconnue.** Aucun message de commit, aucune note et aucun
  commentaire du dépôt ne l'expliquent. Ne pas supposer une raison.
- **À faire** : investiguer (changelog et notes de version de
  `@nextcloud/vue` entre 9.11 et 9.15, composants utilisés par l'app :
  `NcDialog`, `NcButton`, etc.), puis tester la montée avec
  `npm test`, `npm run typecheck`, `npm run lint` et `npm run build`. Si tout
  est vert, lever le cap et fermer/remplacer la PR Dependabot. Sinon,
  documenter ici la raison exacte du blocage.

## 2. `overrides` npm

`package.json` force six versions transitives :

| Paquet | Contrainte | Version résolue au 2027-01-01 |
|---|---|---|
| `axios` | `^1.22.0` | `1.23.0` |
| `semver` | `^7.8.6` | `7.8.6` |
| `ws` | `^8.23.0` | `8.23.4` |
| `cross-spawn` | `^7.1.1` | `7.1.2` |
| `glob` | `^15.0.14` | `15.0.21` |
| `minimatch` | `^11.0.8` | `11.0.33` |

- **Nature** : overrides de sécurité. Ils remplacent les versions transitives
  tirées par l'outillage (Vite, ESLint, etc.) par des versions corrigées ;
  `npm audit` (prod et dev) est à 0 vulnérabilité à l'audit du 2027-01-01.
- **Avis neutralisés** : les identifiants d'avis (GHSA/CVE) n'ont pas été
  consignés lors de leur ajout et ne sont pas connus à ce jour. **Ne pas
  inventer de numéro de CVE.** À faire : retrouver chaque avis (via
  `npm audit`, OSV ou l'historique des avis GitHub/npm pour la version d'origine
  de chaque paquet) et compléter ce tableau avec la référence exacte. Une fois
  les overrides devenus inutiles (dépendances amont mises à jour), les retirer
  et le noter ici.
