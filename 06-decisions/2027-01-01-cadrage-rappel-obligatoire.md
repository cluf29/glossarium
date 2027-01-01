# Cadrage — rappel obligatoire de leçon et blocage du smartphone

Date : 2027-01-01. Demande Lucas : « est-ce possible de faire en sorte qu'il y ait
une sorte de rappel obligatoire de leçon et que tant que la leçon n'est pas
faite, interdiction de faire autre chose sur le smartphone ? »

Statut : **abandonné** — décision Lucas du 2027-01-01 (« on laisse tomber
l'idée »). Le coût (reset usine + Device Owner) n'en valait pas la peine ;
rien n'a été implémenté. Le document reste pour la trace : si l'idée revient,
le seul mécanisme fiable est le Device Owner (§3).

## 1. Réponse courte

Oui, c'est possible — mais **sur Android seulement**, et par un seul mécanisme
qui tienne vraiment : faire de l'app Glossarium un **Device Owner** du
téléphone (DPC). Tout le reste est contournable en trois gestes par l'enfant.

Coût : un **reset usine** (ou au minimum la suppression de tous les comptes) et
une commande `adb` une fois ; ensuite c'est permanent. La signature de l'APK
doit rester la même à vie.

## 2. Pourquoi pas les autres pistes

| Piste | Ce qu'elle donne | Pourquoi non |
|---|---|---|
| Accessibility Service + overlay | détecte l'app au premier plan, recouvre un écran bloquant | sideload → « restricted settings » à autoriser à la main ; l'enfant peut désactiver le service ; politique Play l'interdit comme bloqueur |
| `SYSTEM_ALERT_WINDOW` seul | bulle plein écran | ne couvre pas Home/Réglages, révocable dans Paramètres |
| UsageStats | lire le temps d'écran | lecture seule, accès révocable |
| Google Family Link | limite par app, « coucher », « school time » | **aucune** notion de « quiz fait » : pas de blocage conditionnel, aucune API tierce |
| iOS | Screen Time / FamilyControls existe | Glossarium Android n'y tourne pas ; il faudrait une app iOS |

## 3. Ce que le Device Owner permet

- `setLockTaskPackages` + `startLockTask()` → **mode kiosque** : l'écran reste
  collé sur Glossarium, impossible d'aller au launcher, aux récents ou à une
  autre app tant que l'app n'appelle pas `stopLockTask()`. (Sans Device Owner,
  `startLockTask()` retombe sur le « screen pinning » que l'enfant défait.)
- `setPackagesSuspended()` / `setApplicationHidden()` → **suspendre des apps**
  au niveau de l'OS : plus d'icône/notif/lancement.
- Le Device Owner est **exempté des restrictions de démarrage d'activité en
  arrière-plan** (Android 14+), donc un broadcast d'alarme peut ouvrir l'écran
  de quiz, même téléphone verrouillé (`showWhenLocked` + `TurnScreenOn`).
- `setUninstallBlocked`, `setUserControlDisabledPackages` (pas de « forcer
  l'arrêt »), `setPermissionGrantState` (alarme exacte sans dialogue),
  `DISALLOW_SAFE_BOOT`.
- Les politiques sont appliquées par l'OS même app tuée ; et elles survivent
  aux redémarrages (`BOOT_COMPLETED` pour réarmer).

Limites : les appels d'urgence doivent rester joignables (dialer hors
blocage) ; le reset usine/recovery n'est pas empêché ; un Device Owner ne
s'enlève qu'avec `dpm remove-active-admin` (via adb) ou un reset.

Risque de distribution 2027 : la **vérification développeur Android** bloque
l'installation par APK GitHub sur appareil certifié si le développeur n'est pas
enregistré (compte gratuit, 20 appareils) ; `adb install` reste possible.

## 4. Proposition de conception (KISS)

**Brique serveur** — le « devoir du jour » est déjà presque là : une session
quotidienne terminée. Ajout additif à `GET /api/v1/home` :
`today.done: bool` (une session `daily` terminée aujourd'hui, date locale) et
`today.required: int` (nombre de questions à faire = session du jour). Rien
d'autre : l'obligation est une politique de l'app Android, pas du serveur.

**Brique Android** (app étudiante, + rôle Device Owner) :
1. **Réglages parent** (derrière un code PIN, jamais exposés à l'élève) :
   heure du rappel (ex. 18:00), jours actifs (lun-ven), durée maximale,
   liste des apps autorisées pendant le blocage (dialer, SMS…), bouton
   « pause vacances ».
2. **Alarme quotidienne** (AlarmManager exact, permission accordée par le DO) :
   - à H−10 min : notification « Ta leçon t'attend » ;
   - à H : ouvre l'activité quiz en **mode kiosque** (lock task) ;
   - l'écran reste sur Glossarium tant que la session du jour n'est pas
     terminée (vérifié serveur : `today.done`), puis `stopLockTask()` et
     retour à la vie normale.
3. **Option « dur »** (si Lucas la veut) : pendant le blocage, suspendre en
   plus les apps distrayantes (`setPackagesSuspended`) pour qu'elles
   disparaissent même après un redémarrage, et réarmer au boot.
4. **Échappatoire** : code PIN parent (arrêt de l'obligation pour la journée /
   mode vacances) ; le dialer et les appels d'urgence ne sont jamais bloqués ;
   l'app reste désinstallable uniquement par le code PIN ou adb.
5. **Hors ligne** : si le serveur est injoignable, le blocage tient tant que
   `today.done` n'est pas confirmé ? → décision : plutôt laisser passer après
   une tentative prouvée (session terminée localement, resynchronisée plus tard).

**Mise en place (une fois, par Lucas)** :
```
adb install glossarium-vX.apk
adb shell dpm set-device-owner ch.cluf.glossarium/.admin.GlossariumDeviceAdminReceiver
```
sur un téléphone **sans compte** (reset usine ou suppression de tous les
comptes, y compris comptes cachés/eSIM). Documenter la désinstallation
(`adb shell dpm remove-active-admin …`).

## 5. Ce que ça change dans le produit

- L'élève ne peut plus « zapper » sa session : le téléphone la lui impose à
  l'heure dite.
- La révision (mots dus) et le verrou d'examen (v1.1) restent inchangés : le
  « devoir du jour » = la session quotidienne (15 questions max, 10 dus + 8
  nouveaux).
- Le ludique (série 🔥) devient la récompense naturelle du rituel.

## 6. Questions à trancher (avant toute mise en place)

1. **Téléphone de Toni** : modèle et version Android ? Est-ce un Android ?
   Acceptes-tu un **reset usine** pour le passer en Device Owner ?
2. **Déclencheur** : heure fixe (laquelle) ? tous les jours ou lun-ven ?
   Vacances = pause ?
3. **Ce qui libère** : la **session quotidienne** terminée (proposition) ?
   ou faut-il en plus l'examen de la leçon réussi quand il est prêt ?
4. **Pendant le blocage** : kiosque sur Glossarium seul (proposition), ou
   suspension des autres apps aussi ?
5. **Échappatoire** : code PIN parent OK ? Qui le détient (toi) ?
6. **Durée** : bloqué jusqu'à ce que ce soit fait, ou plafonné (ex. max 20 min
   de blocage puis on rend la main) ?
