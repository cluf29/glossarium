---
statut: actif
prochaine_action: "Suivre la PR certificat Nextcloud App Store #1695 (fusion → enregistrer l'app glossarium, release conforme signée + upload) ; faire tester la v1.3.0 par Lucas"
maj: 2027-01-02
session: ses_d2a9e8665ffersnRx2qFXap5YI
---

# Chantier glossarium

Application Nextcloud pour apprendre et réviser le vocabulaire anglais-français.
Projet dédié, dépôt public `cluf29/glossarium`, licence AGPL-3.0-only,
id app Nextcloud `glossarium`.

## Contexte

- Demande Lucas du 2027-01-01 : aider son fils à améliorer son vocabulaire
  anglais-français ; « le faire évoluer au fur et à mesure de son savoir » ;
  « après chaque leçon, s'assurer qu'il sache encore les mots ».
- Élève : **8H, Valais**, manuel **MORE! Language Book 8e (Cambridge)** +
  student book + workbook. Anglais d'abord ; l'allemand suivra (prévoir des
  paires de langues dans le modèle).
- Produit visé : « une sorte de Babbel ou de Duolingo pour enfant » — leçons,
  exercices, et surtout des **rappels réguliers des mots passés** (répétition
  espacée).
- Compte Nextcloud du fils : `toni.salamin` (existe sur `nextcloud_home`,
  vérifié le 2027-01-01). UI web responsive ; app mobile en **v2** ; audio
  (bouton Écouter, speechSynthesis) **dès la v1**.
- Lexique de départ transcrit des photos :
  `99-sensitive/lexique-more-8e-unit1-3.md` (Unit 1-3, à relire) — **hors
  dépôt** (contenu éditorial Cambridge, jamais publié ; entrée via l'écran
  Import de l'app).
- **Programme construit par l'agent** (décision Lucas) :
  `99-sensitive/programme-more-8e.json` — 14 leçons, ~150 mots (Unit 1-3 +
  Word tip transport), à injecter via l'API au déploiement. Lucas n'a rien à
  saisir.
- Décision 2027-01-01 : développement propre d'une app Nextcloud (le fork de
  Recall est écarté : UI sans français, pas de notion de leçon séquencée,
  code d'un mois, bus factor 1).
- Dépôt GitHub `cluf29/glossarium` (public, AGPL-3.0) : branche par défaut
  `public` (code + docs publiques, sans docs internes), tag `v0.1.0` et
  release `v0.1.0` avec l'asset `glossarium-0.1.0.tar.gz` ; remote local
  `github` + helper credential.
- Modèle d'app Nextcloud : `~/projets/cave-a-vin/vinarium/` (PHP 8.2+ /
  Vue 3, API REST `/api/v1/`, PHPUnit + Vitest).
- Instance d'essai : `nextcloud_home` (`nextcloud.my-vth.ch`, NC 34.x).
- État de l'art (app Nextcloud de vocabulaire / SRS) :
  `notes/2027-01-01-etat-art-apps-nextcloud.md` et
  `notes/2027-01-01-verification-candidats.md` — Recall (AGPL-3.0, FSRS-6)
  était le seul candidat crédible au fork ; écarté (UI sans français, pas de
  leçon séquencée, code d'un mois, bus factor 1). Vocabulary Trainer :
  licence contradictoire, pas de partage.
- Cadrage v1 (proposé, à valider) : `06-decisions/2027-01-01-cadrage-v1.md` —
  modèle 6 tables, Leitner 5 boîtes (1/3/7/16/35 j), session 15 questions
  (10 dus + 8 nouveaux), QCM EN→FR + saisie FR→EN, partage du carnet au fils,
  5 étapes.
- Avancement : **étape 1 (socle installable) livrée** le 2027-01-01 (commit
  `34a27f2`) — app Nextcloud `glossarium` 0.1.0, migration 6 tables, build
  Vite, PHPUnit 6 tests / Vitest 1 test verts. **Étape 2a (API contenu et
  partage) livrée** (`1736c90`, 111 tests PHPUnit). **Étape 2b (front père)
  livrée** (`9cbe9cd`, Vitest 33 tests : leçons, éditeur, import, partage).
  **Étape 3 (moteur SRS) livrée** (`a8cf0c7`, 233 tests PHPUnit : Leitner 5
  boîtes 1/3/7/16/35 j, sessions, /home, /progress). **Étape 4 (UI enfant)
  livrée** (`27d6aaf`, Vitest 55 tests : accueil, quiz, fin de session, mes
  leçons, mes mots, bouton Écouter). **Étape 5 (recette + livraison)
  terminée** : recette E2E 44/44 après correction du bug `box_before`
  (`caae2f2`, 242 tests PHPUnit) ; app 0.1.0 déployée sur `nextcloud_home` ;
  programme injecté dans `lucas.salamin` (14 leçons, 143 mots) et partagé à
  `toni.salamin` ; **v0.1.0 publiée** (branche `public`, tag, release GitHub
  avec tarball).
- **v1.0 (demande Lucas 2027-01-01)** : examen de leçon (valider la
  connaissance), exercices d'écriture (dictée), ludique (XP, série, mascotte…)
  — cadrage `06-decisions/2027-01-01-cadrage-v1.0.md` **validé** (carte
  blanche ; 5 étapes : serveur examen+dictée → serveur ludique → web →
  Android 1.0.0 → recette + releases). La 0.1.x livrée (Nextcloud 0.1.0 /
  Android 0.1.1) est le prototype ; la v1.0 est la cible « top ».
- **v1.0 avancement** : étape 1 (serveur examen + dictée) livrée (`ad54ddb`,
  325 tests PHPUnit) ; **étape 2 (serveur ludique dérivé) livrée** (`8d67fb3`,
  378 tests : XP, 12 niveaux, série, badges) ; **étape 3 (web) livrée**
  (`83cd556`, Vitest 89 tests : examen, dictée, ludique) ; **étape 4 (Android
  1.0.0) livrée** (`b0c950f`, 134 tests JVM) ; **étape 5 : v1.0.0 publiée** —
  Nextcloud 1.0.0 déployé sur `nextcloud_home` (migration additive), release
  GitHub `v1.0.0` + tarball ; Android 1.0.0 (APK signé
  `glossarium-v1.0.0.apk`, versionCode 3) sur `cluf29/glossarium-android`.
- **Programme étendu 2027-01-01** : Unit 4 et Unit 5 (photos Lucas) ajoutées
  à `99-sensitive/programme-more-8e.json` et importées — 24 leçons, 251 mots
  dans le carnet `lucas.salamin`, partagé à `toni.salamin`. Lexique :
  `99-sensitive/lexique-more-8e-unit4-5.md`.
- **Routine quotidienne** 7 j/7 08:00 Europe/Zurich
  (`aut_2d2df947a001slIEeHRKnJNPJR`, session dédiée
  `ses_d2a9e8665ffersnRx2qFXap5YI` « Glossarium — routine quotidienne »,
  modèle boil-my-egg / armarium) : point sur l'état + issues/PR/CI (priorité
  label `auto`), 1-3 quick wins, release complète si modification livrée.
- **Automation hebdo** : revue d'idées dimanche 18:00 Europe/Zurich
  (`aut_2d261455d0012sVocGIV2cMVEm`, même session dédiée) →
  `notes/revue-hebdo.md`.
- Labels GitHub `auto` créés sur `cluf29/glossarium` et
  `cluf29/glossarium-android` (quick wins traités en priorité par la routine).
- **Automation mensuelle** : audit sécurité le 1er du mois 09:00
  (`aut_2d2767e7a001syscnyPm7xGL9t`, sous-agent, même cadre que Vinarium) →
  `notes/audit-securite-<AAAA-MM>.md`.
- **Audit sécurité v1.0.0 (2027-01-01)** : rapport
  `notes/audit-securite-2027-01.md` — aucun critique/élevé ; 3 moyens
  corrigés (`AnswerGrader` 2^N + borne réponse `d1a85cc`, note keystore et
  identifiants réels sortis du dépôt Android public `10d65b5`) ; 15 faibles
  notés (dont 2 corrigés : `@nextcloud/l10n` dédupliqué, `.gitignore`
  durci) ; **v1.0.1** publiée. Historique du dépôt Android **réécrit** le
  2027-01-01 (note keystore et identifiants réels retirés, force-push, tags
  réécrits, releases intactes) ; CI/Dependabot → tâche `current/0002`.
- **v1.1.0 (2027-01-01)** : **verrou d'examen** — réussir l'examen d'une
  leçon pour débloquer la suivante ; échec = leçon remise à zéro à refaire ;
  la révision (mots dus) n'est jamais bloquée. Serveur `fd4917f`/`f03d63f`
  (403 tests PHPUnit, 96 Vitest), déployé sur `nextcloud_home`, release
  `v1.1.0` + tarball ; Android 1.1.0 (`d7420c9`, 143 tests JVM, versionCode
  4, `glossarium-v1.1.0.apk`). CI GitHub Actions + Dependabot en place
  (`ab63a62`, run vert sur `public`). **Recette E2E : 71 PASS / 0 FAIL** sur
  `nextcloud_home`. Tâches 0001 et 0002 archivées.
- **v1.2.0 (2027-01-01)** : **dictée dans la session quotidienne** (boîtes 3–5,
  alternance déterministe avec la saisie FR→EN) + **rappel quotidien** Android
  (notification locale à heure réglable) + correctifs sécurité faibles
  (partage générique, `ownerUserId` retiré des leçons partagées,
  `--base-url` obligatoire, `login_flow_token` chiffré, SecretCipher strict,
  R8, actions CI épinglées, `@nextcloud/vue` 9.15.0). Serveur `10cbec6`
  (408 tests PHPUnit, 97 Vitest), Android `58e38ec` (160 tests JVM,
  versionCode 5, release publiée par la CI sur `glossarium-vth`, APK 1,9 Mo
  grâce à R8). Dependabot retiré (zéro mail ; veille = job `security` CI +
  audit mensuel). **Recette E2E : 95 PASS / 0 FAIL**. Tâches 0004-0006
  archivées.
- **v1.2.1 (2027-01-02)** : documentation — README à jour (examen, dictée,
  ludique, verrou, API complète, lien app Android), version `package.json`
  alignée, test de version mis à jour ; aucun changement fonctionnel.
  Commit main `db3222e`, branche `public` `b141bfb`, tag/release `v1.2.1` +
  tarball, déployée sur `nextcloud_home` (`- glossarium: 1.2.1`), CI verte
  (runs 15/16).
- **Reset élève (2027-01-02)** : progression de `toni.salamin` remise à zéro
  (56 lignes : progress 22, session 6, review 28) ; sauvegarde
  `~/backups/glossarium/toni.salamin-reset-20270102T104402Z.sql` ; script
  `05-runbooks/reset-glossarium-user.py`.
- **v1.3.0 (2027-01-02)** : **examen sans indice audio avant validation**
  (demande Lucas) — en examen, plus de bouton Écouter sur l'énoncé, dictée
  plus lue automatiquement, consigne « Écris le mot en anglais. » ; le
  feedback (bonne réponse + Écouter) et les mots à revoir restent inchangés,
  session quotidienne inchangée, pas de seconde chance. Commit main `4e2cc9e`,
  branche `public` `5f0f80d`, tag/release `v1.3.0` + tarball, déployée sur
  `nextcloud_home` (`- glossarium: 1.3.0`), CI verte (main + public),
  408 tests PHPUnit, 98 Vitest, E2E inchangée (API).

## Nextcloud App Store (en cours, 2027-01-02)

- Compte `apps.nextcloud.com` cluf29 créé ; token API dans pass
  `infra/nextcloud-appstore/cluf29` (compte unique, toutes les apps).
- Clé + CSR : `~/.nextcloud/certificates/glossarium.key` (0600, hors dépôt) et
  `glossarium.csr` (CN=glossarium, RSA 4096).
- `POST /api/v1/apps/submit` renvoie HTTP 500 (« Could not create certificate
  request pull request », 4 essais) → PR manuelle depuis le fork
  `cluf29/app-certificate-requests`, branche `appstore-glossarium` (commit
  `5c79909`, DCO Lucas Salamin) :
  https://github.com/nextcloud/app-certificate-requests/pull/1695 — en
  attente : workflows à approuver par un mainteneur + review. Rien à faire
  d'ici là.
- Suite quand fusionnée : récupérer `glossarium/glossarium.crt` dans
  `~/.nextcloud/certificates/`, `POST /api/v1/apps` (certificate + signature
  SHA512 de `glossarium`), corriger `info.xml` (licence SPDX
  `AGPL-3.0-only`, catégorie valide — `education` absent du schéma —, auteur
  avec mail, screenshots), `CHANGELOG.md` Keep a Changelog (titres avec
  crochets), signer (`occ integrity:sign-app`) et uploader la release
  (`POST /api/v1/apps/releases`). Même procédure par app pour Armarium /
  Vinarium (compte et token partagés).

## Références

- `~/projets/cave-a-vin/vinarium/` — modèle d'app Nextcloud.
- `~/projets/armarium/` — autre app Nextcloud récente (conventions).
- `~/lus-ops/docs/dev-projects/project-convention.md` — gabarit projet.
