---
id: 0006
type: task
projet: glossarium
created: 2027-01-01
effort: S
status: current
---

# Correctifs sécurité (constats faibles de l'audit 2027-01)

Suite de l'audit `notes/audit-securite-2027-01.md` (constats faibles restés
ouverts) — livrés dans la release commune **1.2.0**.

## À faire

### Serveur Nextcloud
- [ ] `ShareService` : message d'erreur indifférencié quand l'utilisateur cible
      n'existe pas (F2, énumération de comptes).
- [ ] `ownerUserId` retiré du JSON des leçons partagées (F5) — vérifier
      l'usage côté web avant (regroupement par carnet ?).
- [ ] `scripts/import-program.py` : plus de défaut `nextcloud.my-vth.ch` sur la
      branche publique (F10) — `--base-url` obligatoire ou défaut neutre.
- [ ] `package.json` : commenter les `overrides` (CVE/advisory neutralisés) et
      documenter le cap `@nextcloud/vue <9.12.0` (F13) ; évaluer PR
      Dependabot #3 (`@nextcloud/vue` 9.15.0).

### Android
- [ ] `login_flow_token` chiffré dans `SharedPreferences` (F6).
- [ ] `SecretCipher::decrypt` refuse une valeur sans préfixe `enc:v1:` (F7).
- [ ] `isMinifyEnabled = true` en release (F8) — vérifier build + lint.
- [ ] CI : épingler les 4 actions par SHA (F12).

## À faire (commun)

- [ ] Tests verts (PHPUnit, Vitest, JVM), release commune 1.2.0.
