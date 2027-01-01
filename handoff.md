# Handoff courant — glossarium

## 2027-01-01 — étape 1 livrée, étape 2 lancée

- **Contexte** : fils de Lucas en 8H (Valais), manuel MORE! Language Book 8e
  (Cambridge). Produit visé : « Babbel/Duolingo pour enfant » — leçons,
  exercices, rappels réguliers des mots passés (répétition espacée). Anglais
  d'abord, allemand plus tard (paires de langues dans le modèle).
- **Décisions Lucas** : compte du fils `toni.salamin` (vérifié sur
  `nextcloud_home`) ; UI web responsive, app mobile en v2 ; audio dès la v1
  (bouton Écouter, speechSynthesis).
- **Cadrage v1** : `06-decisions/2027-01-01-cadrage-v1.md`.
- **Étape 1 (socle installable) livrée** : commit `34a27f2` — app Nextcloud
  `glossarium` 0.1.0 (NC 34–35, PHP 8.2+), migration des 6 tables
  `glossarium_*`, PageController + template, build Vite, PHPUnit 6/26 verts,
  Vitest 1 vert, lint + typecheck + build verts.
- **Étape 2 (contenu et partage, back)** : lancée en sous-agent (mappers,
  services, import, partage, contrôleurs, tests PHPUnit).
- **Lexique MORE! Unit 1-3** : `99-sensitive/lexique-more-8e-unit1-3.md` —
  hors dépôt (contenu Cambridge) ; retiré de l'historique git avant push.
- **GitHub** : dépôt `cluf29/glossarium` créé le 2027-01-01 (public,
  AGPL-3.0, main) ; remote `github` + helper credential configurés dans le
  clone local ; le code sera poussé sur une branche `public` (sans docs
  internes).
- **En attente de Lucas** : photos des unités suivantes du manuel.

### Handoffs précédents

Voir `handoff_history.md`.
