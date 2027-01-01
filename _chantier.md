---
statut: actif
prochaine_action: "Décider avec Lucas : fork de Recall (AGPL-3.0, vérifié compatible NC 34) ou développement propre"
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
- Contenu de départ candidat : photos du manuel (Unit 1 école / heure /
  routines, Unit 2 sports / corps, Unit 3 skills / pays / langues / mots et
  phrases / instruments de musique).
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
