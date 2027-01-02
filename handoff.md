# Handoff courant — glossarium

## 2027-01-02 — v1.2.1 en ligne, Zapstore listé, Nextcloud App Store en cours (PR #1695)

- **État** : serveur 1.2.1 sur `nextcloud_home` (docs ; 408 tests PHPUnit,
  97 Vitest), Android 1.2.0 (`glossarium-v1.2.0.apk`, versionCode 5, 160
  tests JVM), E2E 95 PASS (v1.2.0). Tâches `current/` vides.
- **En cours — Nextcloud App Store** (détail : `_chantier.md` § Nextcloud
  App Store) : compte `apps.nextcloud.com` cluf29, token API dans pass
  `infra/nextcloud-appstore/cluf29` ; clé + CSR
  `~/.nextcloud/certificates/glossarium.{key,csr}` (clé sauvegardée dans
  pass `glossarium.key.b64`) ; PR de certificat
  https://github.com/nextcloud/app-certificate-requests/pull/1695 ouverte
  (attente review + workflows mainteneur). À la fusion : récupérer
  `glossarium.crt`, `POST /api/v1/apps` (cert + signature SHA512 de
  `glossarium`), corriger `info.xml` (licence SPDX `AGPL-3.0-only`,
  catégorie valide — `education` absent du schéma —, auteur avec mail,
  screenshots), `CHANGELOG.md` Keep a Changelog (crochets), signer
  (`occ integrity:sign-app`) et uploader la release. La routine quotidienne
  surveille la PR.
- **Zapstore** : fiche listée (claim C1 cluf29, preuve valide jusqu'au
  2029-01-01, `published_version_code` 5) ; `release_notes: ./CHANGELOG.md`
  + CHANGELOG Keep a Changelog. Publier chaque release Android à la main :
  `SIGN_WITH="$(cat ~/.config/glossarium/nostr.nsec)" zsp publish
  --skip-preview` puis `zsp check` (l'indexer ne reprend pas de façon fiable).
- **Automations** : routine quotidienne 7 j/7 08:00 et revue d'idées dim.
  18:00 tournent dans la session dédiée `ses_d2a9e8665ffersnRx2qFXap5YI`
  « Glossarium — routine quotidienne » (session de référence depuis la
  suppression de la session de travail) ; audit sécurité mensuel 1er 09:00
  en sous-agent. Label `auto` sur `cluf29/glossarium` et
  `cluf29/glossarium-android`.
- **Programme** : 24 leçons, 251 mots (`99-sensitive/programme-more-8e.json`,
  Unit 1-5), partagé à `toni.salamin`. Unit 6+ quand Lucas envoie les photos.
- **Dépôts** : `cluf29/glossarium` (`public` publiée, `main` interne) et
  `cluf29/glossarium-android` (`main` publiée) ; CI + runner
  `glossarium-vth` ; Dependabot retiré (zéro mail).
- **Prochaine action** : suivre PR #1695 ; faire tester v1.2.0/1.2.1 par
  Lucas (dictée quotidienne, rappel).
- **Décisions / traces** : cadrage v1.0
  (`06-decisions/2027-01-01-cadrage-v1.0.md`), audit
  (`notes/audit-securite-2027-01.md`), issue « Publish on Nextcloud App
  Store » cluf29/glossarium#8.

### Handoffs précédents

Voir `handoff_history.md`.
