# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/).

## Unreleased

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
