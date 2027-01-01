---
statut: actif
prochaine_action: "Relire le cadrage v1 (06-decisions/2027-01-01-cadrage-v1.md) puis créer le squelette de l'app Nextcloud"
maj: 2027-01-01
session:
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
- Lexique de départ transcrit des photos :
  `01-context/2027-01-01-lexique-more-8e-unit1-3.md` (Unit 1-3, à relire).
- Décision 2027-01-01 : développement propre d'une app Nextcloud (le fork de
  Recall est écarté : UI sans français, pas de notion de leçon séquencée,
  code d'un mois, bus factor 1).
- Modèle d'app Nextcloud : `~/projets/cave-a-vin/vinarium/` (PHP 8.2+ /
  Vue 3, API REST `/api/v1/`, PHPUnit + Vitest).
- Instance d'essai : `nextcloud_home` (`nextcloud.my-vth.ch`, NC 34.x).
- État de l'art (app Nextcloud de vocabulaire / SRS) :
  `notes/2027-01-01-etat-art-apps-nextcloud.md` et
  `notes/2027-01-01-verification-candidats.md` — **Recall** (AGPL-3.0, FSRS-6,
  partage parent→enfant, import CSV/Anki, NC 31–35, publié) est la base la plus
  saine pour un fork ; manque l'i18n FR et une bibliothèque EN→FR.
  Vocabulary Trainer : licence GPL/AGPL contradictoire, pas de partage.

## Références

- `~/projets/cave-a-vin/vinarium/` — modèle d'app Nextcloud.
- `~/projets/armarium/` — autre app Nextcloud récente (conventions).
- `~/lus-ops/docs/dev-projects/project-convention.md` — gabarit projet.
