# Handoff history — glossarium

- 2027-01-01 : création du projet (dossier, git init). Demande Lucas :
  app Nextcloud vocabulaire EN-FR pour son fils, progression par leçons +
  révision espacée des acquis.
- 2027-01-01 (suite) : veille apps Nextcloud (Recall / Vocabulary Trainer /
  Flashcards / Learning) → décision de développement propre. Contexte précisé :
  8H Valais, manuel MORE! 8e (Cambridge), anglais d'abord, allemand plus tard.
  Cadrage v1 écrit (`06-decisions/2027-01-01-cadrage-v1.md`). Lexique MORE!
  Unit 1-3 transcrit puis sorti du dépôt (99-sensitive, historique réécrit).
  Étape 1 (socle installable) lancée en sous-agent.
- 2027-01-01 (suite) : étapes 1-4 livrées et commitées (socle, API contenu,
  front père, SRS + sessions, UI enfant). Décisions Lucas : toni.salamin ;
  responsive + mobile v2 ; audio v1 ; programme créé par l'agent. Dépôt
  GitHub cluf29/glossarium créé. v0.1.0 déployée sur nextcloud_home,
  programme injecté (14 leçons, 143 mots) et partagé à toni.salamin.
- 2027-01-01 (v1.0.0) : cadrage v1.0 (examen de leçon, dictée, ludique) —
  étapes 1-3 livrées (402 tests PHPUnit), Android 1.0.0, release v1.0.0.
- 2027-01-01 (audit) : audit sécurité complet (code, dépendances, secrets) —
  rapport `notes/audit-securite-2027-01.md` ; 3 moyens corrigés (parenthèses
  2^N, note keystore et identifiants réels sortis du dépôt Android public,
  historique réécrit) ; v1.0.1 ; automation mensuelle créée.
- 2027-01-01 (v1.1.0) : verrou d'examen — réussir l'examen d'une leçon pour
  débloquer la suivante ; échec = leçon remise à zéro ; révision jamais
  bloquée. CI GitHub Actions + Dependabot (retiré le soir : zéro mail) ;
  runner self-hosted `glossarium-vth` sur agent-vth ; recette E2E 71 PASS.
- 2027-01-01 (v1.2.0) : dictée dans la session quotidienne (boîtes 3-5) +
  rappel quotidien Android (notification locale) + correctifs sécurité
  faibles ; @nextcloud/vue 9.15.0 ; APK 1,9 Mo (R8) publié par la CI ;
  recette E2E 95 PASS. Unit 4-5 importées (24 leçons, 251 mots).
  Automations : routine quotidienne 08:00, revue hebdo dim. 18:00, audit
  mensuel 1er 09:00. Cadrage « rappel obligatoire + blocage » abandonné.
- 2027-01-02 (v1.2.1) : routine quotidienne — rien d'ouvert (0 issue/PR, CI
  verte). Quick win KISS : README public à jour (examen, dictée, ludique,
  verrou, API complète, lien Android), `package.json` 1.2.1 + lockfile,
  assertion de version du test PHPUnit ; release complète v1.2.1 (main
  `db3222e`, public `b141bfb`, tag, release + tarball, déploiement
  `nextcloud_home` → `- glossarium: 1.2.1`, CI runs 15/16 vertes).
- 2027-01-02 (suite) : automations — routine quotidienne + revue hebdo
  rebindées sur la session dédiée `ses_d2a9e8665ffersnRx2qFXap5YI`
  « Glossarium — routine quotidienne » (comme Vinarium/Armarium) ; label
  GitHub `auto` créé sur les deux dépôts ; règle Zapstore documentée
  (glossarium-mobile AGENTS.md + docs/releases.md).
- 2027-01-02 (suite 2) : Zapstore — claim C1 signé par le wizard `zsp`
  (identité cluf29, `~/.config/glossarium/nostr.nsec`) ; `zsp check` →
  listed: true, proof cluf29 valide 2029-01-01, published_version_code 5
  (v1.2.0) ; `release_notes: ./CHANGELOG.md` + CHANGELOG Keep a Changelog
  (crochets, `[Unreleased]`) — commit Android `ae24658`.
- 2027-01-02 (suite 3) : **Nextcloud App Store** — compte cluf29, token API
  dans pass `infra/nextcloud-appstore/cluf29`, clé app
  `~/.nextcloud/certificates/glossarium.key` (0600, backup pass
  `glossarium.key.b64`) + CSR CN=glossarium. `POST /api/v1/apps/submit` →
  HTTP 500 (PR auto cassée côté store) → PR manuelle #1695
  `nextcloud/app-certificate-requests` depuis le fork cluf29 (commit
  `5c79909`, DCO), en attente review/workflows. Suite : .crt → POST
  /api/v1/apps → info.xml conforme (licence SPDX, catégorie, screenshots),
  CHANGELOG crochets, sign + upload release. Procédure transmise à Vinarium
  et Armarium. Issue cluf29/glossarium#8 « Publish on Nextcloud App Store ».
- 2027-01-02 (suite 4) : reset élève — demande Lucas, progression de toni.salamin remise à zéro après ses tests (56 lignes purgées : progress 22, session 6, review 28 en transaction ; contenu 24 leçons / 251 mots, partage et lucas.salamin intacts) ; sauvegarde ~/backups/glossarium/toni.salamin-reset-20270102T104402Z.sql ; runbook 05-runbooks/reset-glossarium-user.py (inspect/backup/reset --apply).
- 2027-01-02 (v1.3.0) : examen sans indice audio avant validation (demande Lucas) — en examen seulement, le bouton Écouter et la lecture auto de la dictée sont retirés de l'énoncé, consigne « Écris le mot en anglais. » ; feedback (bonne réponse + Écouter) et mots à revoir inchangés, quotidien inchangé, pas de seconde chance. Vitest 98 (17 QuizView), PHPUnit 408, lint/typecheck/build verts. Release complète : main `4e2cc9e`, public `5f0f80d`, tag/release `v1.3.0` + tarball `glossarium-1.3.0.tar.gz` (sha256 a204a39c…), déploiement `nextcloud_home` → `- glossarium: 1.3.0`, CI main/public vertes. E2E inchangée (recette API, ne vérifie pas le bouton).
