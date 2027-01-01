---
statut: actif
prochaine_action: "Valider le cadrage v1 avec Lucas (périmètre, niveau du fils, import des Unit 1-3) puis lancer le développement"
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
  `notes/2027-01-01-etat-art-apps-nextcloud.md` — 2 candidats nets :
  **Recall** (AGPL-3.0, FSRS-6, partage parent→enfant, pas sur l'App Store) et
  **Vocabulary Trainer** (GPL-3.0, publiée App Store, pas de partage).
  Compatibilité NC 34 en cours de vérification.

## Références

- `~/projets/cave-a-vin/vinarium/` — modèle d'app Nextcloud.
- `~/projets/armarium/` — autre app Nextcloud récente (conventions).
- `~/lus-ops/docs/dev-projects/project-convention.md` — gabarit projet.
