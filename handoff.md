# Handoff courant — glossarium

## 2027-01-01 — v0.1.0 publiée, app déployée, recette E2E 44/44

- **Contexte** : fils de Lucas en 8H (Valais), manuel MORE! Language Book 8e
  (Cambridge). Produit : « Babbel/Duolingo pour enfant » — leçons, exercices,
  rappels réguliers des mots passés (répétition espacée). Anglais d'abord.
- **Décisions Lucas** : compte du fils `toni.salamin` ; UI web responsive,
  app mobile en v2 ; audio dès la v1 (bouton Écouter, speechSynthesis) ;
  **le programme est construit par l'agent** (Lucas n'a rien à saisir).
- **Cadrage** : `06-decisions/2027-01-01-cadrage-v1.md`.
- **Code** : étapes 1 → 4 livrées ; correctif `box_before` (`caae2f2`) —
  242 tests PHPUnit, 55 tests Vitest, lint/typecheck/build verts.
- **Déploiement** : `nextcloud_home` → `glossarium: 0.1.0` (playbook
  `~/lus-ops/infra/ansible/home-lab/playbooks/nextcloud-glossarium-app.yml`,
  backups `/home/lus/backups/glossarium`). Programme injecté via
  `scripts/import-program.py` : 14 leçons, 143 mots, partagé à `toni.salamin`.
- **Recette E2E** : `05-runbooks/test-glossarium-e2e.py` — **44/44 PASS**
  (comptes jetables supprimés, token temporaire révoqué, 0 ligne résiduelle).
- **Publication** : GitHub `cluf29/glossarium` — branche par défaut `public`
  (sans docs internes), tag `v0.1.0`, release `v0.1.0` + asset
  `glossarium-0.1.0.tar.gz` (sha256 `c11e7cb7…8cc7b`).
- **Reste à faire** : premier usage réel par toni (Lucas) ; unités suivantes
  du manuel (photos) à ajouter au programme (`99-sensitive/programme-more-8e.json`)
  et à réimporter (script idempotent) ; app mobile en v2.
- **Hors dépôt** : `99-sensitive/lexique-more-8e-unit1-3.md`,
  `99-sensitive/programme-more-8e.json`.

### Handoffs précédents

Voir `handoff_history.md`.
