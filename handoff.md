# Handoff courant — glossarium

## 2027-01-01 — v0.1.0 déployée sur nextcloud_home, recette E2E en cours

- **Contexte** : fils de Lucas en 8H (Valais), manuel MORE! Language Book 8e
  (Cambridge). Produit : « Babbel/Duolingo pour enfant » — leçons, exercices,
  rappels réguliers des mots passés (répétition espacée). Anglais d'abord.
- **Décisions Lucas** : compte du fils `toni.salamin` ; UI web responsive,
  app mobile en v2 ; audio dès la v1 (bouton Écouter, speechSynthesis) ;
  **le programme est construit par l'agent** (Lucas n'a rien à saisir).
- **Cadrage** : `06-decisions/2027-01-01-cadrage-v1.md`.
- **Code** : étapes 1 → 4 livrées (commits `34a27f2`, `1736c90`, `9cbe9cd`,
  `a8cf0c7`, `27d6aaf`, `b6fadb7`) — PHPUnit 233 tests, Vitest 55 tests.
- **Déploiement** : tag `v0.1.0`, tarball `git archive`, playbook
  `~/lus-ops/infra/ansible/home-lab/playbooks/nextcloud-glossarium-app.yml`
  → `occ app:list` : `glossarium: 0.1.0`. Programme injecté via
  `scripts/import-program.py` : 14 leçons, 143 mots, partagé à `toni.salamin`.
- **Recette E2E** : en cours (comptes jetables, voir `05-runbooks/`).
- **Reste à faire** : branche `public` + push GitHub `cluf29/glossarium` +
  release v0.1.0 ; faire tester à Lucas/toni ; unités suivantes du manuel
  (photos à venir) à ajouter au programme.
- **Lexique / programme** (hors dépôt) : `99-sensitive/lexique-more-8e-unit1-3.md`,
  `99-sensitive/programme-more-8e.json`.

### Handoffs précédents

Voir `handoff_history.md`.
