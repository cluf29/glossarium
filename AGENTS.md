# glossarium

Application Nextcloud d'apprentissage du vocabulaire anglais-français pour un
enfant : leçons de mots, entraînement, et révision qui vérifie que les mots des
leçons précédentes sont toujours sus (rétention). AGPL-3.0-only, id app
Nextcloud `glossarium`.

## Où sont les outils

- **Instance Nextcloud d'essai** : `nextcloud_home` sur `pi-vth-docker`
  (`nextcloud.my-vth.ch`, NC 34.x) — playbooks `~/lus-ops/infra/ansible/home-lab/`.
- **Modèle d'app Nextcloud** : `~/projets/cave-a-vin/vinarium/` (PHP 8.2+ /
  Vue 3, API REST `/api/v1/`, PHPUnit + Vitest).
- Identité dev : GitHub `cluf29`, licence AGPL-3.0-only, dépôt cible
  `cluf29/glossarium`.

## Règles

- Aucune donnée réelle (prénoms, résultats scolaires) ni secret dans le dépôt.
- Docs publiques en anglais, docs internes en français.
- **Avant de coder** : vérifier qu'aucune app Nextcloud existante ne couvre le
  besoin (recherche état de l'art dans `notes/`).
- La rétention est le point clé : chaque leçon se termine par un quiz qui
  inclut aussi les mots des leçons précédentes (répétition espacée), avec un
  état de maîtrise par mot.
