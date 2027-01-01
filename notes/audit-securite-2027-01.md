# Audit sécurité Glossarium — 2027-01

- **Date** : 2027-01-01
- **Périmètre** : app Nextcloud `/home/lus/projets/glossarium` (v1.0.0) et app
  Android `/home/lus/projets/glossarium-mobile` (v1.0.0)
- **Méthode** : trois sous-agents spécialisés (`security-code`, `security-deps`,
  `security-secrets`) + vérifications en session principale (`composer audit`,
  `npm ls`).
- **Premier audit** : aucun rapport précédent (l'automation mensuelle démarre
  le 2027-02-01, `aut_2d2767e7a001syscnyPm7xGL9t`).

## Constats

### Critique

Aucun.

### Élevé

Aucun.

### Moyen

| # | Où | Constat | État |
|---|---|---|---|
| M1 | `lib/Service/AnswerGrader.php:138-156` (appelé par `SessionService:202`) | `expandParentheses()` se récurse deux fois par groupe parenthésé : complexité 2^N. Un mot de 255 caractères avec ~120 `()` = ~2^120 appels → worker PHP-FPM bloqué / OOM. Atteignable par tout exercice `typing`/`dictation`. | **Corrigé** `d1a85cc` — plafond 8 groupes / 64 variantes, au-delà développement abandonné ; régression testée (30 groupes). |
| M2 | `glossarium-mobile` branche publique : `notes/release-keystore.md` | Dépôt `cluf29/glossarium-android` public ; la note « interne » était publiée : chemin du keystore, alias, DN, empreintes SHA-256/SHA-1, entrées `pass`, chemin du `gradle.properties`. Aucune valeur de mot de passe. | **Corrigé** `10d65b5` (+ `89ce9ba`) — fichier sorti du dépôt, déplacé en `99-sensitive/`, `.gitignore` protège le chemin. |
| M3 | `glossarium-mobile` branche publique : `AGENTS.md:15-16`, `06-decisions/2027-01-01-cadrage-v2.md` | Comptes réels `lucas.salamin` (propriétaire) et `toni.salamin` (élève, mineur) + URL de l'instance publiés. | **Corrigé** `10d65b5` — remplacés par des rôles neutres. |

### Faible

| # | Où | Constat | État |
|---|---|---|---|
| F1 | `lib/Service/SessionService.php:183-203` | Aucune borne de taille sur `answer` (plusieurs Mo → `mb_strtolower` + `preg_replace`). | **Corrigé** `d1a85cc` — 500 caractères max, `ValidationException` (400). |
| F2 | `lib/Service/ShareService.php:70-72` | Énumération d'utilisateurs Nextcloud (message distinct « Utilisateur introuvable »). | Noté. |
| F3 | `lib/Db/WordMapper.php:114-125` + `LessonService:187` | `deleteProgressByWordIds()` sans filtre `user_id` : le propriétaire qui supprime un mot efface la progression du carnet partagé. | Noté (décision produit). |
| F4 | `lib/Service/SessionService.php:380-382` | `spokenText` = réponse attendue envoyée au client pour la dictée (nécessaire au TTS local). Notation côté serveur, pas de bypass réseau. | Noté (inherent). |
| F5 | `lib/Db/Lesson.php` via `LessonService` | `ownerUserId` exposé dans le JSON des leçons partagées. | Noté. |
| F6 | `glossarium-mobile` `settings/AppPrefs.kt:70-72` | `login_flow_token` en clair dans `SharedPreferences` (fenêtre ≤ 120 s). | Noté. |
| F7 | `glossarium-mobile` `settings/SecretCipher.kt:39` | `decrypt()` accepte une valeur sans préfixe `enc:v1:` (migration legacy). | Noté. |
| F8 | `glossarium-mobile` `app/build.gradle.kts:46` | `isMinifyEnabled = false` en release. | Noté. |
| F9 | `.gitignore` glossarium | Manquait `*.p12`, `*.pfx`, `*.jks`, `*.keystore`, `*.sql`, `*.dump`, `*.zip`, `*.tar.gz`, `credentials*`. | **Corrigé** `9917e9a`. |
| F10 | `scripts/import-program.py:44` (branche `public`) | `DEFAULT_BASE_URL = "https://nextcloud.my-vth.ch"` publié (URL de l'instance privée) ; `SrsScheduler.php:36` cite `nextcloud_home`. | Noté — à décider (garder un défaut neutre ?). |
| F11 | docs internes (branche `main`, non publiée) | Identifiants réels dans `AGENTS.md`, `_chantier.md`, `handoff.md`, cadrage. | Noté (non publié). |
| F12 | `glossarium-mobile` CI | Actions GitHub épinglées par tag mutable (sauf `osv-scanner-action`) ; job `release` en `contents: write` sur runner self-hosted. | Noté. |
| F13 | `package.json` | `@nextcloud/vue: ">=9.6.0 <9.12.0"` non documenté ; `overrides` (axios, semver…) sans référence aux avis neutralisés. | Noté. |
| F14 | App Nextcloud | Aucune CI, aucun Dependabot, aucun scan de dépendances. | Noté — à créer (le CI mobile sert de modèle). |
| F15 | `@nextcloud/l10n` | Version 1.6.0 en direct, doublonnée avec 3.5.0 (nested sous `@nextcloud/vue`). | **Corrigé** `8f9426e` — 3.5.0 seule. |

## Vérifié sans anomalie

- **AuthZ** : chaque contrôleur vérifie `userId` puis le service revérifie la
  propriété (`LessonService::resolveLessonAccess`, `SessionService::findOwnedSession`) ;
  partages lecture-seule → 403.
- **SQL** : 100 % `QueryBuilder` + `createNamedParameter` ; aucune concaténation.
- **CSRF** : aucun `#[NoCSRFRequired]` sur les endpoints mutables.
- **XSS** : aucun `v-html`/`innerHTML` ; Vue échappe par défaut ; `spokenText`
  Android jamais rendu (TTS seulement).
- **SSRF / fichiers** : aucun accès fichier ni appel sortant côté PHP ; Android
  `requireSameHttpsOrigin` sur les réponses Login Flow.
- **TLS Android** : `usesCleartextTraffic="false"`, HTTPS only, pas de
  TrustManager custom, redirections désactivées, corps plafonné.
- **Crypto Android** : AES-256-GCM, clé Android Keystore non exportable.
- **Secrets** : aucun secret dans l'historique des deux dépôts
  (aucun `ghp_`/`BEGIN … PRIVATE KEY`/`storePassword=` réel) ; `99-sensitive/`
  n'a jamais été suivi ; le **lexique MORE! n'est pas sur la branche publique**
  (vérifié par l'API GitHub) ; aucun keystore/APK commité.
- **Dépendances** : `npm audit` prod et dev **0 vulnérabilité** ; OSV sur les
  109 artefacts Gradle **0** ; `composer audit` (40 paquets dev) **0** ;
  aucune version flottante côté Android, lockfiles commités, wrapper Gradle
  avec SHA-256.

## Corrections appliquées (commits)

- `d1a85cc` — `glossarium` : borne du développement des parenthèses + borne de
  500 caractères sur les réponses (+ tests, 383 tests verts).
- `8f9426e` — `glossarium` : `@nextcloud/l10n` 3.5.0 seule.
- `9917e9a` — `glossarium` : `.gitignore` durci.
- `2eae440` — `glossarium` : version 1.0.1 (correctifs de sécurité).
- `10d65b5`, `89ce9ba` — `glossarium-mobile` : note keystore sortie du dépôt
  public, identifiants réels retirés des docs.

## Résiduel / suites

1. **Historique de `cluf29/glossarium-android`** — **réécrit le 2027-01-01**
   (`git filter-branch`, décision Lucas) : `notes/release-keystore.md` supprimé
   de tous les commits, identifiants réels remplacés partout
   (`proprietaire`, `eleve`, `nextcloud.example.test`, `instance-nextcloud`,
   `~`), tags `v0.1.0`, `v0.1.1`, `v1.0.0` réécrits et force-poussés, releases
   intactes. Les anciens commits restent accessibles par SHA direct jusqu'au
   ramassage (GC) côté GitHub — sans référence de branche ni de tag.
2. **CI / Dependabot sur l'app Nextcloud** (F14) — tâche `current/0002`.
3. F2, F3, F5-F8, F10, F12-F13 — constats faibles notés sans correction.
4. `.github/workflows/ci.yml` + `dependabot.yml` en place (tâche
   `current/0002`, `ab63a62`) ; premier run vert sur `public` le 2027-01-01.

## Conclusion (3 lignes)

1. État global **sain** : aucun constat critique ni élevé ; authz, CSRF, SQL,
   TLS et chiffrement Android sont correctement traités ; zéro vulnérabilité
   connue dans les dépendances des trois écosystèmes.
2. Les trois constats **moyens** (blowup 2^N du correcteur, note keystore et
   identifiants réels publiés dans `glossarium-android`) sont corrigés et
   commités ; 1.0.1 déployée côté Nextcloud.
3. Points ouverts : historique du dépôt Android (décision Lucas), CI/Dependabot
   sur l'app Nextcloud, et 10 constats faibles documentés ci-dessus.
