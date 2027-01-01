# Handoff courant — glossarium

## 2027-01-01 — cadrage v1 et lancement de l'étape 1

- **Contexte** : fils de Lucas en 8H (Valais), manuel MORE! Language Book 8e
  (Cambridge). Produit visé : « Babbel/Duolingo pour enfant » — leçons,
  exercices, rappels réguliers des mots passés (répétition espacée). Anglais
  d'abord, allemand plus tard (paires de langues dans le modèle).
- **Décision** : développement propre (pas de fork Recall — UI sans français,
  pas de leçon séquencée, code d'un mois).
- **Cadrage v1** : `06-decisions/2027-01-01-cadrage-v1.md` (statut proposé) —
  6 tables `glossarium_*`, Leitner 5 boîtes (1/3/7/16/35 j), session 15
  questions (10 dus + 8 nouveaux), QCM EN→FR + saisie FR→EN, partage du carnet
  au compte du fils, 5 étapes.
- **Lexique MORE! Unit 1-3** : `99-sensitive/lexique-more-8e-unit1-3.md` —
  hors dépôt (contenu Cambridge) ; retiré de l'historique git avant push.
- **Étape 1 (socle installable)** : lancée en sous-agent (appinfo, migration 6
  tables, build Vite, PHPUnit/Vitest).
- **Questions en attente de Lucas** : compte Nextcloud du fils (existant ou à
  créer), support d'usage (ordinateur/tablette/téléphone), audio dès la v1 ou
  v1.1, photos des unités suivantes du manuel.

### Handoffs précédents

Voir `handoff_history.md`.
