# Glossarium

[![CI](https://github.com/cluf29/glossarium/actions/workflows/ci.yml/badge.svg?branch=public)](https://github.com/cluf29/glossarium/actions/workflows/ci.yml)

Nextcloud app for learning English–French vocabulary with spaced repetition.
A parent builds lessons (typed by hand or pasted from a school vocabulary
list) and shares the notebook with a child's Nextcloud account; the child
practises a short daily quiz mixing new words with words due for review,
passes a lesson exam to unlock the next lesson, and earns XP, levels, streaks
and badges along the way.

An Android companion app (student mode) lives in
[cluf29/glossarium-android](https://github.com/cluf29/glossarium-android).

## Features

- **Lessons and words** — create, edit and delete lessons (title, description,
  language pair `en → fr`, sort order) and words (source, translation,
  optional examples).
- **Paste import** — accepts TSV (`EN<TAB>FR`), `EN = FR` lines and Markdown
  table rows; reports skipped lines with their line number and reason.
- **Notebook sharing** — share the whole notebook read-only with another
  Nextcloud user (present and future lessons); editing stays with the owner.
- **Daily quiz** — server-side session queue of at most 15 questions (up to
  10 due reviews + up to 8 new words from the current lesson), resumable
  after a page reload; missed words are asked once more at the end.
- **Exercise types** — multiple choice EN→FR (up to 4 options, deterministic
  distractors), typed FR→EN (case-, accent- and punctuation-insensitive,
  alternatives separated by `/`, `;`, `,`, optional parentheses) and
  dictation: in production boxes (3–5) on single words, dictation (the
  English word is read aloud, never shown) alternates deterministically with
  FR→EN typing.
- **Spaced repetition** — Leitner boxes with intervals 1 / 3 / 7 / 16 / 35
  days (box 5 cycles every 35 days); per-user mastery, due dates and review
  history.
- **Lesson exam** — once every word of a lesson has been seen, a writing-only
  exam (dictation and typed translation, up to 30 words) validates the
  lesson at 80 % first-try answers; a passed lesson unlocks the next lesson
  (revision of due words is never blocked). Exam questions give no audio
  hint: the English word is not read or offered before the answer; after
  validation the correction still has the “Écouter” button. A failed exam
  resets the lesson's words and can be retried the next day.
- **Gamification** — XP, 12 levels, daily streak, badges and a mascot;
  everything is derived server-side.
- **Audio** — an "Écouter" button reads English words aloud through speech
  synthesis (`en-GB`, browser on the web, Android TTS in the app; client-side
  only, never graded, hidden when unsupported); on exam questions it is
  withheld until the answer is validated.
- **French UI** — student views (Home, Quiz, exam, session summary, My
  lessons, My words) and parent views (My lessons, editor, import, sharing);
  responsive web layout.

## Requirements

- Nextcloud 34 or 35 (declared in `appinfo/info.xml`)
- PHP 8.2 or later
- A modern browser for the web UI

## Installation

Copy or extract the app directory into the Nextcloud `custom_apps` folder,
then enable it:

```sh
docker exec -u www-data <nextcloud-container> php occ app:enable glossarium
```

Enabling runs the migrations, which create the six `glossarium_*` tables. The
app entry is added to the Nextcloud navigation.

To update, replace the `custom_apps/glossarium` directory with the new release
and run `occ upgrade`.

## API

All routes live under `/index.php/apps/glossarium/api/v1/` (Nextcloud
AppFramework, JSON). The web UI uses the Nextcloud session and CSRF token;
scripts authenticate with a Nextcloud app password via HTTP Basic auth and an
`OCS-APIRequest: true` header (`scripts/import-program.py` implements this).
Errors are returned as `{"error": "..."}` with explicit HTTP status codes.

| Method | Path | Purpose |
|---|---|---|
| `GET` / `POST` | `/lessons` | List accessible lessons / create a lesson |
| `GET` / `PATCH` / `DELETE` | `/lessons/{id}` | Lesson detail with words / update / delete (owner) |
| `POST` | `/lessons/{id}/words` | Add a word (owner) |
| `PATCH` / `DELETE` | `/words/{id}` | Update / delete a word (owner) |
| `POST` | `/lessons/{id}/import` | Paste import (`{text}`) → `{imported, skipped}` (owner) |
| `POST` | `/lessons/{id}/exam` | Start or resume the lesson exam |
| `GET` / `POST` | `/shares` | List / grant notebook shares (`{userId}`) |
| `DELETE` | `/shares/{userId}` | Revoke a share |
| `GET` | `/home` | Today's summary (due, new, gate, gamification, exam status) |
| `POST` | `/sessions` | Start or resume a daily quiz session |
| `GET` | `/sessions/{id}` | Current question and progress |
| `POST` | `/sessions/{id}/answers` | Submit `{wordId, answer}` and get the next question |
| `GET` | `/progress` | Per-lesson mastery, exam and gamification summary |

Shared lessons are read-only (`403` on writes); inaccessible lessons return
`404`. Lesson and review progress is private to each user.

### Bulk import

`scripts/import-program.py` imports a JSON program (lessons and words) and
optionally shares the notebook:

```sh
python3 scripts/import-program.py \
  --base-url https://nextcloud.example.org --user parent \
  --password-env GLOSSARIUM_PASSWORD \
  --program program.json --share-with child
```

## Development

PHP 8.2+, Composer, Node 22.14+ / 24 / 26:

```sh
composer install
npm ci
npm run build   # rebuilds js/ and css/ (committed)
```

Checks:

```sh
composer test
npm test
npm run typecheck
npm run lint
npm run build
```

## License

AGPL-3.0-only — see `LICENSE`.
