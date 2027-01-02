# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/).

## 1.3.0 — 2027-01-02

Exam audio hint withheld until the answer is validated.

### Changed

- **Lesson exam without audio hint** — exam questions no longer show the
  Écouter button, and dictation no longer reads the English word
  automatically; the instruction becomes “Écris le mot en anglais.” Once the
  answer is validated, the correction still shows the expected answer and the
  Écouter button (feedback and missed-words list). Daily sessions are
  unchanged, and exams still offer no second chance.

## 1.2.1 — 2027-01-02

Documentation refresh.

### Changed

- README updated: documents lesson exams, dictation, gamification, the lesson
  gate and the full API; links the Android companion app.
- `package.json` version aligned with the app version.

## 1.2.0 — 2027-01-01

Dictation in the daily session, security hardening.

### Added

- **Dictation in daily sessions** — production boxes (3–5) on single words now
  alternate dictation (the English word is read aloud, never shown) and FR→EN
  typing, deterministically; phrases and boxes 0–2 stay QCM; exams unchanged.

### Security

- Share errors are generic (no account enumeration) and no longer return the
  target's display name.
- Shared lessons no longer expose the owner's user id.
- `scripts/import-program.py` requires `--base-url` (no private instance
  default).
- `@nextcloud/vue` bumped to 9.15.0 (range cap lifted after tests).

## 1.1.0 — 2027-01-01

Lesson gate: pass a lesson's exam to unlock the next one.

### Added

- **Lesson gate** — a lesson's new words are only offered once every earlier
  lesson of the same language pair has been validated by a passed exam. The
  daily revision (due words) is never blocked and still covers every lesson.
- **Home `gate`** — `/api/v1/home` exposes the lesson whose exam must be
  passed to continue (`lessonId`, `title`, `open`, `canRetry`, `retryFrom`);
  `currentLesson` and `newAvailable` only count open lessons.
- **Exam `locked`** — `/api/v1/progress` lesson exam status gains `locked`;
  `POST /api/v1/lessons/{id}/exam` returns 400 for a locked lesson.
- **Failed exam resets the lesson** — the progress of the lesson's words is
  cleared so the lesson can be learned again; the exam unlocks again once
  every word has been seen again. Review history is kept (no double XP).

### Changed

- The web UI shows the gate message on the home screen, marks locked lessons
  in “Mes leçons” and explains the failed-exam reset.
- CI (GitHub Actions: tests + security audit) and Dependabot added.

## 1.0.1 — 2027-01-01

Security hardening after the first security audit.

### Security

- Bounded thought-parenthesis expansion in the answer grader: a word with
  several `(...)` groups could grow exponentially; the expansion now stops at
  64 variants (and 8 groups).
- Rejected answers longer than 500 characters before normalisation.

### Changed

- Deduplicated `@nextcloud/l10n` (now 3.5.0 only, matching `@nextcloud/vue`).
- Hardened `.gitignore` with keystores, archives and database dumps.

## 1.0.0 — 2027-01-01

First complete release: lesson exam, dictation and gamification.

### Added

- **Lesson exam** — validate a lesson: every word of the lesson (up to 30),
  writing exercises only (dictation + FR→EN typing), pass at ≥ 80 % first
  try; a passed lesson is marked validated; a failed attempt can be retried
  the next day. Wrong words fall back to box 1 due tomorrow; correct ones
  keep their schedule.
- **Dictation** — the English word is read aloud (speech synthesis) and
  typed; never displayed; French hint; still playable without TTS.
- **Gamification** — XP, 12 levels, daily streak (best streak), badges,
  mascot Coco, varied encouragements, animations and an optional success
  sound; everything is derived server-side (no new table).
- **API additions** (backward compatible with 0.1.x):
  `POST /api/v1/lessons/{id}/exam`, exam sessions (`kind=exam`), `dictation`
  questions (`spokenText`), `gamification` and `examReady` on `/home`,
  `lesson.exam` on `/progress`, `xpGained` and `gamification` on session
  summaries; additive migration (`glossarium_session`: `kind`, `lesson_id`,
  `score_total`, `score_correct`, `passed`).

## 0.1.0 — 2027-01-01

First release: daily vocabulary practice with spaced repetition.

### Added

- **Lessons and words** — owner-scoped lessons (title, description, language
  pair, sort order) and words (source, translation, optional examples) stored
  in six `glossarium_*` tables and exposed through a REST API under
  `/api/v1/`.
- **Paste import** — bulk word import from TSV (`EN<TAB>FR`), `EN = FR` lines
  and Markdown table rows; skipped lines (header, Markdown separator,
  malformed rows) are reported with line number and reason; 256 KiB / 500
  lines limits.
- **Notebook sharing** — grant read-only access to a whole notebook (current
  and future lessons) to another Nextcloud user; revocable at any time;
  shared users cannot modify or delete content (`403`).
- **Daily quiz sessions** — 15 questions per session (up to 10 due reviews
  and up to 8 new words from the current lesson), server-side resumable
  queue; missed words are asked once more at the end of the session (at most
  30 questions).
- **Exercises** — multiple-choice EN→FR with distractors and typed FR→EN with
  normalization (case, accents, spacing, trailing punctuation), alternatives
  separated by `/`, `;`, `,` and optional parentheses.
- **Spaced repetition** — Leitner boxes with intervals 1 / 3 / 7 / 16 / 35
  days (box 5 cycles every 35 days); per-user mastery, due dates and review
  history.
- **Audio** — "Écouter" button using browser speech synthesis (`en-GB`) on
  questions, feedback and word lists; client-side only, never graded, hidden
  when the browser does not support it.
- **Child UI** — French, responsive: Home, Quiz, session summary, My lessons,
  My words.
- **Parent UI** — French: My lessons, lesson editor, paste import, sharing.
- **Tooling** — PHPUnit unit tests, Vitest component tests, Vite build, and
  `scripts/import-program.py` for idempotent bulk program import and notebook
  sharing.
