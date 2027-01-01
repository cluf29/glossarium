#!/usr/bin/env python3
"""Import a Glossarium vocabulary program into a Nextcloud instance.

The program is a JSON file with this shape:

    {
      "lessons": [
        {
          "sortOrder": 1,
          "title": "Unit 1 - School subjects",
          "description": "Optional text",
          "sourceLang": "en",
          "targetLang": "fr",
          "words": [
            {"sourceText": "maths", "targetText": "les maths"}
          ]
        }
      ]
    }

For each lesson the script creates it when missing (matched by title among
the lessons owned by the authenticated user), updates its metadata when it
differs, and imports only the words not already present in the lesson
(matched by sourceText + targetText). Running the script again is therefore
idempotent. When --share-with is given, the notebook is shared with that
Nextcloud user (an existing share is left as-is, so re-running stays
idempotent). The Nextcloud base URL is mandatory via --base-url.

Authentication: Nextcloud app password through HTTP Basic auth, with the
`OCS-APIRequest: true` header required by Nextcloud for non-session clients.
"""

from __future__ import annotations

import argparse
import base64
import json
import os
import re
import sys
import urllib.error
import urllib.request

API_PREFIX = "/index.php/apps/glossarium/api/v1"
LANG_PATTERN = re.compile(r"^[a-z]{2}$")
WHITESPACE_PATTERN = re.compile(r"\s+")


class ApiError(RuntimeError):
    """Non-2xx or unexpected HTTP response from the Glossarium API."""

    def __init__(self, method: str, path: str, status: int, detail: object):
        self.method = method
        self.path = path
        self.status = status
        self.detail = detail
        if isinstance(detail, dict) and "error" in detail:
            detail = detail["error"]
        super().__init__(f"{method} {path} -> HTTP {status}: {detail}")


class Api:
    def __init__(self, base_url: str, user: str, password: str):
        self.base_url = base_url.rstrip("/")
        token = base64.b64encode(f"{user}:{password}".encode("utf-8")).decode("ascii")
        self.auth_header = f"Basic {token}"

    def request(self, method: str, path: str, data: object | None = None) -> object:
        url = self.base_url + API_PREFIX + path
        headers = {
            "Authorization": self.auth_header,
            "OCS-APIRequest": "true",
            "Accept": "application/json",
            "User-Agent": "glossarium-import-program",
        }
        body = None
        if data is not None:
            body = json.dumps(data).encode("utf-8")
            headers["Content-Type"] = "application/json"
        req = urllib.request.Request(url, data=body, headers=headers, method=method)
        try:
            with urllib.request.urlopen(req, timeout=60) as response:
                status = response.status
                raw = response.read()
                content_type = response.headers.get("Content-Type", "")
        except urllib.error.HTTPError as exc:
            status = exc.code
            raw = exc.read()
            content_type = exc.headers.get("Content-Type", "") if exc.headers else ""
        except urllib.error.URLError as exc:
            raise ApiError(method, path, 0, str(exc.reason)) from exc

        parsed: object = None
        if raw:
            try:
                parsed = json.loads(raw.decode("utf-8"))
            except (UnicodeDecodeError, json.JSONDecodeError):
                parsed = raw[:300].decode("utf-8", errors="replace")

        if status >= 400:
            raise ApiError(method, path, status, parsed)
        if raw and "json" not in content_type.lower():
            # Typically a redirect to the login page (bad credentials or URL).
            raise ApiError(
                method,
                path,
                status,
                f"unexpected non-JSON response (check URL and credentials): {parsed!r}",
            )
        return parsed


def clean_cell(value: str) -> str:
    """Make a word safe for a single TSV cell."""
    return WHITESPACE_PATTERN.sub(" ", value).strip()


def clean_optional_text(value: object, label: str) -> str | None:
    if value is None:
        return None
    if not isinstance(value, str):
        raise ValueError(f"{label}: expected a string or null")
    trimmed = value.strip()
    return trimmed or None


def clean_lang(value: object, default: str, label: str) -> str:
    if value is None:
        return default
    if not isinstance(value, str) or LANG_PATTERN.match(value.strip()) is None:
        raise ValueError(f"{label}: expected a two-letter lowercase code (e.g. en)")
    return value.strip()


def load_program(path: str) -> list[dict]:
    with open(path, encoding="utf-8") as handle:
        data = json.load(handle)
    if not isinstance(data, dict) or not isinstance(data.get("lessons"), list):
        raise ValueError("program must be a JSON object with a 'lessons' array")

    lessons: list[dict] = []
    seen_titles: set[str] = set()
    for index, raw in enumerate(data["lessons"], start=1):
        if not isinstance(raw, dict):
            raise ValueError(f"lesson #{index}: expected an object")
        title = raw.get("title")
        if not isinstance(title, str) or not title.strip():
            raise ValueError(f"lesson #{index}: 'title' is required")
        title = title.strip()
        if title in seen_titles:
            raise ValueError(f"lesson #{index}: duplicate title {title!r}")
        seen_titles.add(title)

        sort_order = raw.get("sortOrder")
        if sort_order is not None and (
            isinstance(sort_order, bool) or not isinstance(sort_order, int)
        ):
            raise ValueError(f"lesson {title!r}: 'sortOrder' must be an integer")

        raw_words = raw.get("words", [])
        if not isinstance(raw_words, list):
            raise ValueError(f"lesson {title!r}: 'words' must be an array")
        words: list[dict[str, str]] = []
        for word_index, word in enumerate(raw_words, start=1):
            if not isinstance(word, dict):
                raise ValueError(f"lesson {title!r} word #{word_index}: expected an object")
            source = word.get("sourceText")
            target = word.get("targetText")
            if not isinstance(source, str) or not source.strip():
                raise ValueError(f"lesson {title!r} word #{word_index}: 'sourceText' is required")
            if not isinstance(target, str) or not target.strip():
                raise ValueError(f"lesson {title!r} word #{word_index}: 'targetText' is required")
            words.append(
                {
                    "sourceText": clean_cell(source),
                    "targetText": clean_cell(target),
                }
            )

        lessons.append(
            {
                "sortOrder": sort_order,
                "title": title,
                "description": clean_optional_text(
                    raw.get("description"), f"lesson {title!r} 'description'"
                ),
                "sourceLang": clean_lang(
                    raw.get("sourceLang"), "en", f"lesson {title!r} 'sourceLang'"
                ),
                "targetLang": clean_lang(
                    raw.get("targetLang"), "fr", f"lesson {title!r} 'targetLang'"
                ),
                "words": words,
            }
        )
    return lessons


def lesson_update_payload(lesson: dict, existing: dict) -> dict:
    payload: dict = {}
    existing_description = existing.get("description") or None
    if lesson["description"] != existing_description:
        payload["description"] = lesson["description"]
    if lesson["sourceLang"] != existing.get("sourceLang"):
        payload["sourceLang"] = lesson["sourceLang"]
    if lesson["targetLang"] != existing.get("targetLang"):
        payload["targetLang"] = lesson["targetLang"]
    if lesson["sortOrder"] is not None and lesson["sortOrder"] != existing.get("sortOrder"):
        payload["sortOrder"] = lesson["sortOrder"]
    return payload


def lesson_create_payload(lesson: dict) -> dict:
    payload: dict = {
        "title": lesson["title"],
        "sourceLang": lesson["sourceLang"],
        "targetLang": lesson["targetLang"],
    }
    if lesson["description"] is not None:
        payload["description"] = lesson["description"]
    if lesson["sortOrder"] is not None:
        payload["sortOrder"] = lesson["sortOrder"]
    return payload


def import_lesson(api: Api, lesson: dict, existing: dict | None, position: int) -> dict:
    stats = {"action": "kept", "imported": 0, "already": 0, "skipped": 0}
    if existing is None:
        detail = api.request("POST", "/lessons", lesson_create_payload(lesson))
        stats["action"] = "created"
    else:
        payload = lesson_update_payload(lesson, existing)
        if payload:
            detail = api.request("PATCH", f"/lessons/{existing['id']}", payload)
            stats["action"] = "updated"
        else:
            detail = api.request("GET", f"/lessons/{existing['id']}")
    if not isinstance(detail, dict) or "id" not in detail:
        raise ApiError("POST", "/lessons", 200, f"unexpected lesson response: {detail!r}")

    lesson_id = detail["id"]
    existing_words = detail.get("words") or []
    seen = {
        (word.get("sourceText"), word.get("targetText"))
        for word in existing_words
        if isinstance(word, dict)
    }
    new_words: list[dict[str, str]] = []
    for word in lesson["words"]:
        pair = (word["sourceText"], word["targetText"])
        if pair in seen:
            stats["already"] += 1
            continue
        seen.add(pair)
        new_words.append(word)

    skipped_lines: list[dict] = []
    if new_words:
        text = "\n".join(f"{w['sourceText']}\t{w['targetText']}" for w in new_words)
        result = api.request("POST", f"/lessons/{lesson_id}/import", {"text": text})
        if not isinstance(result, dict):
            raise ApiError("POST", f"/lessons/{lesson_id}/import", 200, f"unexpected response: {result!r}")
        stats["imported"] = int(result.get("imported", 0))
        skipped_lines = list(result.get("skipped") or [])
        stats["skipped"] = len(skipped_lines)

    stats["lessonId"] = lesson_id
    stats["skippedLines"] = skipped_lines
    stats["title"] = lesson["title"]
    stats["position"] = position
    return stats


def build_parser() -> argparse.ArgumentParser:
    parser = argparse.ArgumentParser(
        description="Import a JSON vocabulary program into Glossarium and optionally share the notebook."
    )
    parser.add_argument(
        "--base-url",
        required=True,
        help="Nextcloud base URL (e.g. https://nextcloud.example.org)",
    )
    parser.add_argument("--user", required=True, help="Nextcloud user id owning the notebook")
    credentials = parser.add_mutually_exclusive_group()
    credentials.add_argument(
        "--password",
        help="Nextcloud password or app password (prefer --password-env)",
    )
    credentials.add_argument(
        "--password-env",
        metavar="VAR",
        help="name of the environment variable holding the password",
    )
    parser.add_argument("--program", required=True, help="path to the JSON program file")
    parser.add_argument(
        "--share-with",
        metavar="USER",
        help="share the notebook read-only with this Nextcloud user id",
    )
    return parser


def resolve_password(args: argparse.Namespace, parser: argparse.ArgumentParser) -> str:
    if args.password is not None:
        password = args.password
    elif args.password_env:
        password = os.environ.get(args.password_env)
        if password is None:
            parser.error(f"environment variable {args.password_env} is not set")
    else:
        password = os.environ.get("GLOSSARIUM_PASSWORD")
        if password is None:
            parser.error("provide --password, --password-env VAR, or set GLOSSARIUM_PASSWORD")
    if not password:
        parser.error("password is empty")
    return password


def main(argv: list[str] | None = None) -> int:
    parser = build_parser()
    args = parser.parse_args(argv)
    password = resolve_password(args, parser)

    try:
        lessons = load_program(args.program)
    except (OSError, ValueError, json.JSONDecodeError) as exc:
        print(f"error: cannot read program {args.program!r}: {exc}", file=sys.stderr)
        return 1

    api = Api(args.base_url, args.user, password)
    print(f"API: {api.base_url}{API_PREFIX}")
    try:
        listed = api.request("GET", "/lessons")
        if not isinstance(listed, list):
            raise ApiError("GET", "/lessons", 200, f"unexpected response: {listed!r}")
        owned = {
            entry["title"]: entry
            for entry in listed
            if isinstance(entry, dict) and entry.get("role") == "owner" and "title" in entry
        }
        print(f"Lessons: {len(owned)} owned already, {len(lessons)} in program")

        totals = {"created": 0, "updated": 0, "kept": 0, "imported": 0, "already": 0, "skipped": 0}
        for position, lesson in enumerate(lessons, start=1):
            stats = import_lesson(api, lesson, owned.get(lesson["title"]), position)
            totals[stats["action"]] += 1
            totals["imported"] += stats["imported"]
            totals["already"] += stats["already"]
            totals["skipped"] += stats["skipped"]
            print(
                f"[{stats['action']:<7}] {position:>2}. {stats['title']} "
                f"(id={stats['lessonId']}): {stats['imported']} imported, "
                f"{stats['already']} already present, {stats['skipped']} skipped"
            )
            for skipped in stats["skippedLines"]:
                if isinstance(skipped, dict):
                    print(f"           skipped line {skipped.get('line', '?')}: {skipped.get('reason', '?')}")

        if args.share_with:
            shares = api.request("GET", "/shares")
            already_shared = isinstance(shares, list) and any(
                isinstance(entry, dict) and entry.get("userId") == args.share_with
                for entry in shares
            )
            if already_shared:
                print(f"[share  ] notebook already shared with {args.share_with}")
            else:
                share = api.request("POST", "/shares", {"userId": args.share_with})
                if isinstance(share, dict):
                    print(f"[share  ] notebook shared with {share.get('userId', args.share_with)}")
                else:
                    print(f"[share  ] notebook shared with {args.share_with}")

        print(
            f"Done: {len(lessons)} lessons ({totals['created']} created, "
            f"{totals['updated']} updated, {totals['kept']} unchanged), "
            f"{totals['imported']} words imported, {totals['already']} already present, "
            f"{totals['skipped']} skipped."
        )
    except ApiError as exc:
        print(f"error: {exc}", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
