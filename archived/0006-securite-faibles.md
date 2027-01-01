---
id: 0006
type: task
projet: glossarium
created: 2027-01-01
effort: S
status: resolved
---

# Correctifs sécurité (constats faibles de l'audit 2027-01)

Suite de l'audit `notes/audit-securite-2027-01.md` (constats faibles restés
ouverts) — livrés dans la release commune **1.2.0**.

## À faire

### Serveur Nextcloud
- [x] `ShareService` : message d'erreur indifférencié quand l'utilisateur cible
      n'existe pas (F2, énumération de comptes).
- [x] `ownerUserId` retiré du JSON des leçons partagées (F5) — vérifier
      l'usage côté web avant (regroupement par carnet ?).
- [x] `scripts/import-program.py` : plus de défaut `nextcloud.my-vth.ch` sur la
      branche publique (F10) — `--base-url` obligatoire ou défaut neutre.
- [x] `package.json` : commenter les `overrides` (CVE/advisory neutralisés) et
      documenter le cap `@nextcloud/vue <9.12.0` (F13) ; évaluer PR
      Dependabot #3 (`@nextcloud/vue` 9.15.0).

### Android
- [x] `login_flow_token` chiffré dans `SharedPreferences` (F6).
- [x] `SecretCipher::decrypt` refuse une valeur sans préfixe `enc:v1:` (F7).
- [x] `isMinifyEnabled = true` en release (F8) — vérifier build + lint.
- [x] CI : épingler les 4 actions par SHA (F12).

## À faire (commun)

- [x] Tests verts (PHPUnit, Vitest, JVM), release commune 1.2.0.
