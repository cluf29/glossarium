# Installation et test sur nextcloud_home

Cible : `nextcloud_home` (Nextcloud 34.x, `nextcloud.my-vth.ch`, conteneur
`nextcloud_home-app-1` sur `pi-vth-docker`).
App : `glossarium`, version `0.1.0` (dépôt `cluf29/glossarium`).

## Paquet

Depuis le clone `~/projets/glossarium` (tag `v0.1.0`, ou `HEAD` une fois la
version commitée) :

```sh
mkdir -p /tmp/opencode/glossarium
git archive --format=tar.gz --prefix=glossarium/ \
  -o /tmp/opencode/glossarium/glossarium-0.1.0.tar.gz v0.1.0
```

`git archive` respecte `.gitattributes` (`export-ignore`) : ni `src/`,
`tests/`, `vendor/`, `node_modules/`, `dist/`, `scripts/`, ni les configs de
dev (`package*.json`, `composer.*`, `vite.config.*`, `vitest.config.*`,
`eslint.config.*`, `tsconfig.json`), ni les docs internes (`00-inbox/` …
`07-questions/`, `notes/`, `current/`, `deferred/`, `archived/`,
`05-runbooks/`, `AGENTS.md`, `_chantier.md`, `handoff*.md`) n'entrent dans
le tarball. Sont livrés : `appinfo/`, `lib/`, `templates/`, `js/`, `css/`,
`img/`, `README.md`, `CHANGELOG.md`, `LICENSE`.

## Installation / mise à jour

```sh
cd ~/lus-ops/infra/ansible/home-lab
SHA=$(sha256sum /tmp/opencode/glossarium/glossarium-0.1.0.tar.gz | cut -d' ' -f1)
ansible-playbook playbooks/nextcloud-glossarium-app.yml \
  -e glossarium_tarball=/tmp/opencode/glossarium/glossarium-0.1.0.tar.gz \
  -e glossarium_sha256=$SHA
```

Le playbook :
- vérifie le sha256 du tarball avant toute copie ;
- sauvegarde une app existante dans `/home/lus/backups/glossarium/` ;
- extrait le tarball dans un dossier temporaire du conteneur, vérifie
  l'extraction, puis seulement remplace `/var/www/html/custom_apps/glossarium`
  (chown www-data) — en cas d'échec, restaure la sauvegarde ;
- `occ app:enable glossarium` (installation) ou `occ upgrade` (mise à jour) ;
- affiche l'état `occ app:list`.

Vérification :

```sh
ansible pi-vth-docker -m shell -a \
  "docker exec -u www-data nextcloud_home-app-1 php occ app:list" | grep glossarium
```

Résultat attendu : `- glossarium: 0.1.0`. La migration initiale crée les six
tables `glossarium_lesson`, `glossarium_word`, `glossarium_share`,
`glossarium_progress`, `glossarium_session`, `glossarium_review`.

## Injection du programme

Le programme (lexique du manuel) reste hors dépôt dans
`99-sensitive/programme-more-8e.json`. Il s'injecte via l'API avec un mot de
passe d'application Nextcloud (Paramètres → Sécurité → Mots de passe
d'application), puis partage le carnet au compte du fils :

```sh
GLOSSARIUM_PASSWORD='<app-password>' python3 scripts/import-program.py \
  --base-url https://nextcloud.my-vth.ch \
  --user <compte-parent> \
  --password-env GLOSSARIUM_PASSWORD \
  --program 99-sensitive/programme-more-8e.json \
  --share-with toni.salamin
```

Le script est idempotent : il réutilise une leçon du même titre, ne réimporte
que les mots absents (comparaison `sourceText` + `targetText`) et ne recrée pas
un partage déjà existant (vérifié via `GET /shares`). Relancer la commande
après mise à jour du programme n'ajoute que les nouveautés.

## Rollback

```sh
# depuis ~/lus-ops/infra/ansible/home-lab
ansible pi-vth-docker -m shell -a \
  "docker exec -u www-data nextcloud_home-app-1 php occ app:disable glossarium"
# puis restaurer /home/lus/backups/glossarium/glossarium-<timestamp> dans custom_apps
```

Désactiver l'app ne supprime ni les tables `glossarium_*` ni la progression
des utilisateurs.

## Notes

- L'app est activée pour tous les utilisateurs de l'instance (comportement
  Nextcloud) : chaque compte voit l'entrée Glossarium dans son menu, mais le
  contenu et la progression restent limités au propriétaire et aux comptes
  partagés.
- Ne jamais committer le programme ni le lexique du manuel.
