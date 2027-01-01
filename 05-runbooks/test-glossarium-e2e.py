#!/usr/bin/env python3
"""E2E acceptance test for Glossarium on nextcloud_home (incl. 1.2.0 dictation).

Usage:
  python3 05-runbooks/glossarium-test-users.py create
  python3 05-runbooks/glossarium-test-users.py real-token
  python3 05-runbooks/test-glossarium-e2e.py
  python3 05-runbooks/glossarium-test-users.py real-revoke
  python3 05-runbooks/glossarium-test-users.py delete

Reads the throwaway credentials from /tmp/opencode/glossarium_test_env.json
(or from GA_USER/GA_PASS/GB_USER/GB_PASS in the environment). A = owner,
B = sharee. Section 9 climbs a throwaway lesson's words to box 3 through real
daily sessions and checks the 1.2.0 dictation alternation; between those
sessions it pushes the throwaway rows' due_date into the past via ansible
(pi-vth-docker / mariadb) because a box needs several days otherwise. The
optional read-only check of the real notebook uses
GLOSSARIUM_REAL_USER/GLOSSARIUM_REAL_PASS (or REAL_USER/REAL_PASS from the
env file, default lucas.salamin); it only performs GET requests. Prints
PASS/FAIL lines and HTTP statuses; exits 1 on any failure.
"""
import base64
import json
import os
import shlex
import subprocess
import sys
import urllib.error
import urllib.parse
import urllib.request

BASE = os.environ.get("BASE_URL", "https://nextcloud.my-vth.ch").rstrip("/")
API_PREFIX = "/index.php/apps/glossarium/api/v1"
ENV_FILE = "/tmp/opencode/glossarium_test_env.json"
ANSIBLE_CWD = "/home/lus/lus-ops/infra/ansible/home-lab"
DB_CONTAINER = "nextcloud_home-db-1"

if "GA_USER" not in os.environ and os.path.exists(ENV_FILE):
    with open(ENV_FILE) as _f:
        os.environ.update(json.load(_f))
GA_USER = os.environ["GA_USER"]
GA_PASS = os.environ["GA_PASS"]
GB_USER = os.environ["GB_USER"]
GB_PASS = os.environ["GB_PASS"]

REAL_USER = (
    os.environ.get("GLOSSARIUM_REAL_USER")
    or os.environ.get("REAL_USER")
    or "lucas.salamin"
)
REAL_PASS = os.environ.get("GLOSSARIUM_REAL_PASS") or os.environ.get("REAL_PASS")
REAL_EXPECTED_LESSONS = 24
REAL_EXPECTED_WORDS = 251

passed = 0
failures = []


def check(name, cond, detail=""):
    global passed
    if cond:
        passed += 1
    line = ("PASS " if cond else "FAIL ") + name
    if not cond and detail != "":
        line += " — " + str(detail)[:400]
    print(line)
    if not cond:
        failures.append(name)


class Api:
    def __init__(self, user=None, password=None):
        self.auth_header = None
        if user is not None:
            token = base64.b64encode(f"{user}:{password}".encode("utf-8")).decode("ascii")
            self.auth_header = f"Basic {token}"

    def request(self, method, path, data=None):
        url = BASE + API_PREFIX + path
        headers = {
            "OCS-APIRequest": "true",
            "Accept": "application/json",
            "User-Agent": "glossarium-e2e",
        }
        if self.auth_header:
            headers["Authorization"] = self.auth_header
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
            raise RuntimeError(f"{method} {path} -> network error: {exc.reason}") from exc

        parsed = None
        if raw:
            try:
                parsed = json.loads(raw.decode("utf-8"))
            except (UnicodeDecodeError, json.JSONDecodeError):
                parsed = raw[:300].decode("utf-8", errors="replace")
            if status < 400 and "json" not in content_type.lower():
                raise RuntimeError(
                    f"{method} {path} -> non-JSON response (check credentials): {parsed!r}"
                )
        return status, parsed


def question_is_safe(question):
    """The question payload must expose no answer/expected/correct marker.

    A `dictation` question deliberately carries `spokenText` (the word read
    aloud by the UI, never displayed); every other exercise must not.
    """
    if not isinstance(question, dict):
        return False
    allowed = {"wordId", "exercise", "direction", "prompt", "options", "index", "total"}
    if question.get("exercise") == "dictation":
        spoken = question.get("spokenText")
        if not isinstance(spoken, str) or spoken.strip() == "":
            return False
        allowed.add("spokenText")
    elif "spokenText" in question:
        return False
    if not set(question).issubset(allowed):
        return False
    if question.get("exercise") == "qcm":
        if not question.get("options"):
            return False
    elif "options" in question:
        return False
    for option in question.get("options", []) or []:
        if not isinstance(option, dict) or not set(option).issubset({"wordId", "text"}):
            return False
    return True


def correct_answer(question, words_by_id):
    """Derive the expected answer from the lesson detail fetched via GET."""
    word = words_by_id[int(question["wordId"])]
    if question.get("exercise") == "qcm":
        for option in question.get("options", []) or []:
            if option.get("text") == word["targetText"]:
                return int(option["wordId"]), word["targetText"]
        raise RuntimeError(f"no option matches targetText for {question.get('wordId')}")
    if question.get("exercise") in ("typing", "dictation"):
        return word["sourceText"], word["sourceText"]
    raise RuntimeError(f"unknown exercise {question.get('exercise')!r}")


def wrong_answer(question, words_by_id):
    """Derive a wrong answer and the expected text for any question."""
    word = words_by_id[int(question["wordId"])]
    if question.get("exercise") == "qcm":
        options = [
            opt for opt in (question.get("options") or [])
            if int(opt.get("wordId")) != int(question["wordId"])
        ]
        return int(options[0]["wordId"]), word["targetText"]
    return "reponse-fausse-e2e", word["sourceText"]


def finish_session(api, session_id, question, words_by_id, correct=True, max_steps=40, questions=None):
    """Answer every question of a session; return (last response, finished, graded).

    When `questions` is a list, every question payload served is appended to it.
    """
    last = None
    finished = False
    graded = True
    steps = 0
    while question is not None and steps < max_steps:
        if questions is not None:
            questions.append(question)
        if correct:
            answer, expected = correct_answer(question, words_by_id)
        else:
            answer, expected = wrong_answer(question, words_by_id)
        st, res = api.request("POST", f"/sessions/{session_id}/answers", {
            "wordId": question["wordId"],
            "answer": answer,
        })
        if st != 200 or not isinstance(res, dict):
            last = res
            break
        if res.get("correct") is not correct or res.get("expected") != expected:
            graded = False
        last = res
        question = res.get("next")
        steps += 1
        if question is None:
            finished = True
    return last, finished, graded


def set_words_due(word_ids, due_date="2020-01-01"):
    """Test-only time travel: push throwaway words' due date into the past.

    A daily session only re-tests a word once its SRS due date is reached
    (box 1 -> +1 day, box 2 -> +3 days), so climbing to box 3 inside a single
    E2E run requires making the words due again between two daily sessions.
    Only rows of the throwaway test accounts for these exact word ids are
    touched. Returns True on ansible success.
    """
    ids = ",".join(str(int(word_id)) for word_id in word_ids)
    if not ids or not due_date.replace("-", "").isdigit():
        return False
    sql = (
        f"UPDATE oc_glossarium_progress SET due_date = '{due_date}' "
        f"WHERE word_id IN ({ids}) AND user_id LIKE 'glossarium-test%';"
    )
    inner = f'mariadb -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE" -e "{sql}"'
    command = f"docker exec {DB_CONTAINER} sh -c {shlex.quote(inner)}"
    try:
        result = subprocess.run(
            ["ansible", "pi-vth-docker", "-m", "shell", "-a", command],
            cwd=ANSIBLE_CWD,
            capture_output=True,
            text=True,
            timeout=120,
        )
    except (OSError, subprocess.SubprocessError):
        return False
    return result.returncode == 0


def progress_lessons(api):
    st, prog = api.request("GET", "/progress")
    lessons = prog.get("lessons", []) if isinstance(prog, dict) else []
    by_id = {
        int(entry["lessonId"]): entry
        for entry in lessons
        if isinstance(entry, dict) and entry.get("lessonId") is not None
    }
    return st, prog, by_id


def main():
    a = Api(GA_USER, GA_PASS)
    b = Api(GB_USER, GB_PASS)
    anon = Api()

    # --- anonymous access ---
    st, data = anon.request("GET", "/lessons")
    check("anon GET /lessons -> 401", st == 401, (st, data))

    # --- 1. owner creates a lesson, imports words, reads it, patches it ---
    st, data = a.request("GET", "/lessons")
    check("A GET /lessons initial -> 200 []", st == 200 and data == [], (st, data))

    st, data = a.request("POST", "/lessons", {
        "title": "Unit E2E — Leçon jetable",
        "description": "Créée par la recette E2E",
        "sourceLang": "en",
        "targetLang": "fr",
        "sortOrder": 1,
    })
    created_ok = (
        st == 201
        and isinstance(data, dict)
        and data.get("id") is not None
        and data.get("role") == "owner"
        and data.get("title") == "Unit E2E — Leçon jetable"
        and data.get("wordCount") == 0
    )
    check("A POST /lessons -> 201 owner lesson", created_ok, (st, data))
    if not created_ok:
        raise SystemExit("cannot continue without lesson id")
    lesson_id = int(data["id"])

    tsv = (
        "EN\tFR\n"
        "apple\tla pomme\n"
        "book\tle livre\n"
        "chair\tla chaise\n"
        "water\tl'eau\n"
        "school\tl'école\n"
        "teacher\tle professeur\n"
    )
    st, data = a.request("POST", f"/lessons/{lesson_id}/import", {"text": tsv})
    check(
        "A POST import TSV -> imported 6, header skipped",
        st == 200
        and isinstance(data, dict)
        and data.get("imported") == 6
        and len(data.get("skipped") or []) == 1
        and data["skipped"][0].get("line") == 1,
        (st, data),
    )

    st, detail = a.request("GET", f"/lessons/{lesson_id}")
    words = detail.get("words", []) if isinstance(detail, dict) else []
    check(
        "A GET lesson -> 6 words, all unseen, role owner",
        st == 200
        and isinstance(detail, dict)
        and detail.get("wordCount") == 6
        and len(words) == 6
        and detail.get("role") == "owner"
        and all(w.get("seen") is False and int(w.get("box") or 0) == 0 for w in words),
        (st, detail),
    )
    words_by_id = {int(w["id"]): w for w in words}
    if len(words_by_id) != 6:
        raise SystemExit("cannot continue without 6 words")

    new_title = "Unit E2E — Leçon modifiée"
    st, data = a.request("PATCH", f"/lessons/{lesson_id}", {
        "title": new_title,
        "description": "Description modifiée",
    })
    check(
        "A PATCH lesson -> 200 updated",
        st == 200
        and isinstance(data, dict)
        and data.get("title") == new_title
        and data.get("description") == "Description modifiée",
        (st, data),
    )
    st, listed = a.request("GET", "/lessons")
    check(
        "A GET /lessons lists updated lesson (owner, 6 words)",
        st == 200
        and isinstance(listed, list)
        and any(
            int(entry.get("id")) == lesson_id
            and entry.get("title") == new_title
            and entry.get("role") == "owner"
            and entry.get("wordCount") == 6
            for entry in listed
        ),
        (st, listed),
    )

    # --- 2. before sharing, B sees nothing ---
    st, data = b.request("GET", "/lessons")
    check("B GET /lessons before share -> 200 []", st == 200 and data == [], (st, data))
    st, data = b.request("GET", f"/lessons/{lesson_id}")
    check("B GET lesson before share -> 404", st == 404, (st, data))

    # --- 3. sharing ---
    st, data = a.request("POST", "/shares", {"userId": GB_USER})
    check(
        "A POST /shares {B} -> 201",
        st == 201 and isinstance(data, dict) and data.get("userId") == GB_USER,
        (st, data),
    )
    st, data = a.request("GET", "/shares")
    check(
        "A GET /shares contains B",
        st == 200 and any(s.get("userId") == GB_USER for s in (data or [])),
        (st, data),
    )
    st, data = a.request("POST", "/shares", {"userId": GA_USER})
    check("A POST /shares self -> 400", st == 400, (st, data))
    st, data = a.request("POST", "/shares", {"userId": "glossarium-nobody-zzz"})
    check("A POST /shares unknown user -> 400", st == 400, (st, data))

    st, listed = b.request("GET", "/lessons")
    check(
        "B GET /lessons -> shared lesson role=shared",
        st == 200
        and isinstance(listed, list)
        and len(listed) == 1
        and int(listed[0].get("id")) == lesson_id
        and listed[0].get("role") == "shared"
        and listed[0].get("wordCount") == 6,
        (st, listed),
    )

    # --- 4. B home, quiz session, grading, summary, progress ---
    st, home = b.request("GET", "/home")
    totals = home.get("totals", {}) if isinstance(home, dict) else {}
    current = home.get("currentLesson") if isinstance(home, dict) else None
    check(
        "B GET /home -> counters + current shared lesson",
        st == 200
        and totals.get("lessons") == 1
        and totals.get("words") == 6
        and totals.get("seen") == 0
        and home.get("dueToday") == 0
        and home.get("newAvailable") == 6
        and isinstance(current, dict)
        and int(current.get("id")) == lesson_id
        and current.get("role") == "shared"
        and current.get("seen") == 0
        and current.get("total") == 6
        and home.get("openSession") is None
        and home.get("upToDate") is False,
        (st, home),
    )

    st, sess = b.request("POST", "/sessions")
    question = sess.get("question") if isinstance(sess, dict) else None
    session_ok = (
        st == 200
        and isinstance(sess, dict)
        and sess.get("sessionId") is not None
        and isinstance(question, dict)
    )
    check("B POST /sessions -> sessionId + first question", session_ok, (st, sess))
    session_id = int(sess["sessionId"]) if session_ok else None
    wrong_word_id = None
    final_res = None

    if not session_ok:
        for name in (
            "B question 1 payload exposes no answer",
            "B question 1 is QCM EN->FR, 4 options, prompt from lesson",
            "B answer 1 correct -> correct=true + expected + next",
            "B question 2 payload exposes no answer",
            "B answer 2 wrong -> correct=false + expected + next",
            "B remaining question payloads expose no answer",
            "B remaining answers (new words + retry) all correct and HTTP 200",
        ):
            check(name, False, "blocked: session creation failed")
    else:
        check(
            "B question 1 payload exposes no answer",
            question_is_safe(question),
            question,
        )
        q1_ok = (
            question.get("exercise") == "qcm"
            and question.get("direction") == "en_fr"
            and len(question.get("options") or []) == 4
            and question.get("index") == 1
            and question.get("total") == 6
            and question.get("prompt") == words_by_id[int(question["wordId"])]["sourceText"]
        )
        check(
            "B question 1 is QCM EN->FR, 4 options, prompt from lesson",
            q1_ok,
            question,
        )

        res = None
        first_answer_ok = False
        if q1_ok:
            answer, expected = correct_answer(question, words_by_id)
            st1, res = b.request("POST", f"/sessions/{session_id}/answers", {
                "wordId": question["wordId"],
                "answer": answer,
            })
            first_answer_ok = (
                st1 == 200
                and isinstance(res, dict)
                and res.get("correct") is True
                and res.get("expected") == expected
                and isinstance(res.get("next"), dict)
            )
            check(
                "B answer 1 correct -> correct=true + expected + next",
                first_answer_ok,
                (st1, res),
            )
        else:
            check(
                "B answer 1 correct -> correct=true + expected + next",
                False,
                "blocked: invalid question 1",
            )

        q2 = res.get("next") if first_answer_ok and isinstance(res, dict) else None
        wrong_answer_ok = False
        if first_answer_ok:
            check("B question 2 payload exposes no answer", question_is_safe(q2), q2)
            wrong_word_id = int(q2["wordId"])
            if q2.get("exercise") == "qcm":
                wrong_options = [
                    opt for opt in (q2.get("options") or [])
                    if int(opt.get("wordId")) != wrong_word_id
                ]
                wrong_answer = int(wrong_options[0]["wordId"])
                expected2 = words_by_id[wrong_word_id]["targetText"]
            else:
                wrong_answer = "reponse-fausse-e2e"
                expected2 = words_by_id[wrong_word_id]["sourceText"]
            st2, res2 = b.request("POST", f"/sessions/{session_id}/answers", {
                "wordId": q2["wordId"],
                "answer": wrong_answer,
            })
            wrong_answer_ok = (
                st2 == 200
                and isinstance(res2, dict)
                and res2.get("correct") is False
                and res2.get("expected") == expected2
                and isinstance(res2.get("next"), dict)
            )
            check(
                "B answer 2 wrong -> correct=false + expected + next",
                wrong_answer_ok,
                (st2, res2),
            )
            final_res = res2
        else:
            check("B question 2 payload exposes no answer", False, "blocked: answer 1 failed")
            check(
                "B answer 2 wrong -> correct=false + expected + next",
                False,
                "blocked: answer 1 failed",
            )

        if wrong_answer_ok:
            next_question = final_res.get("next")
            remaining_safe = True
            remaining_answers = []
            steps = 2
            while next_question is not None and steps < 20:
                if not question_is_safe(next_question):
                    remaining_safe = False
                answer, expected = correct_answer(next_question, words_by_id)
                st3, r3 = b.request("POST", f"/sessions/{session_id}/answers", {
                    "wordId": next_question["wordId"],
                    "answer": answer,
                })
                remaining_answers.append((
                    st3,
                    r3.get("correct") if isinstance(r3, dict) else None,
                    r3.get("expected") if isinstance(r3, dict) else None,
                ))
                if (
                    st3 != 200
                    or not isinstance(r3, dict)
                    or r3.get("correct") is not True
                    or r3.get("expected") != expected
                ):
                    remaining_safe = False
                final_res = r3
                next_question = r3.get("next") if isinstance(r3, dict) else None
                steps += 1
            check("B remaining question payloads expose no answer", remaining_safe, remaining_answers)
            check(
                "B remaining answers (new words + retry) all correct and HTTP 200",
                all(st3 == 200 and ok is True for st3, ok, _ in remaining_answers)
                and len(remaining_answers) == 5,
                remaining_answers,
            )
        else:
            check("B remaining question payloads expose no answer", False, "blocked: answer 2 failed")
            check(
                "B remaining answers (new words + retry) all correct and HTTP 200",
                False,
                "blocked: answer 2 failed",
            )

    summary = final_res.get("summary") if isinstance(final_res, dict) else None
    summary_ok = (
        isinstance(final_res, dict)
        and final_res.get("next") is None
        and isinstance(summary, dict)
        and summary.get("total") == 6
        and summary.get("firstTryCorrect") == 5
        and len(summary.get("wrongWords") or []) == 1
        and wrong_word_id is not None
        and int(summary["wrongWords"][0].get("wordId")) == wrong_word_id
    )
    check(
        "B session ends with summary (total 6, firstTryCorrect 5, 1 wrong)",
        summary_ok,
        final_res,
    )

    if session_id is not None:
        st, state = b.request("GET", f"/sessions/{session_id}")
        check(
            "B GET /sessions/{id} -> finished with summary",
            st == 200
            and isinstance(state, dict)
            and state.get("finished") is True
            and state.get("question") is None
            and isinstance(state.get("summary"), dict),
            (st, state),
        )
    else:
        check("B GET /sessions/{id} -> finished with summary", False, "blocked: no session")

    st, prog = b.request("GET", "/progress")
    prog_totals = prog.get("totals", {}) if isinstance(prog, dict) else {}
    prog_lessons = prog.get("lessons", []) if isinstance(prog, dict) else []
    check(
        "B GET /progress -> seen=6 for shared lesson",
        st == 200
        and prog_totals.get("total") == 6
        and prog_totals.get("seen") == 6
        and len(prog_lessons) == 1
        and int(prog_lessons[0].get("lessonId")) == lesson_id
        and prog_lessons[0].get("seen") == 6,
        (st, prog),
    )

    st, b_detail = b.request("GET", f"/lessons/{lesson_id}")
    b_words = b_detail.get("words", []) if isinstance(b_detail, dict) else []
    check(
        "B GET lesson -> all words seen, box 1",
        st == 200
        and len(b_words) == 6
        and all(w.get("seen") is True and int(w.get("box")) == 1 for w in b_words),
        (st, b_detail),
    )

    st, home_after = b.request("GET", "/home")
    check(
        "B GET /home after session -> upToDate true, no open session",
        st == 200
        and isinstance(home_after, dict)
        and home_after.get("upToDate") is True
        and home_after.get("openSession") is None
        and home_after.get("dueToday") == 0
        and home_after.get("newAvailable") == 0
        and home_after.get("currentLesson") is None,
        (st, home_after),
    )

    # --- 5. B cannot modify content or shares ---
    st, data = b.request("PATCH", f"/lessons/{lesson_id}", {"title": "Hack"})
    check("B PATCH lesson -> 403", st == 403, (st, data))
    st, data = b.request("POST", f"/lessons/{lesson_id}/words", {
        "sourceText": "hack", "targetText": "pirate",
    })
    check("B POST lesson word -> 403", st == 403, (st, data))
    st, data = b.request("DELETE", f"/lessons/{lesson_id}")
    check("B DELETE lesson -> 403", st == 403, (st, data))
    st, data = b.request("POST", f"/lessons/{lesson_id}/import", {"text": "hack\tpirate"})
    check("B POST import -> 403", st == 403, (st, data))

    st1, data1 = b.request("DELETE", "/shares/" + urllib.parse.quote(GA_USER))
    st2, data2 = b.request("DELETE", "/shares/" + urllib.parse.quote(GB_USER))
    check(
        "B DELETE share -> not allowed (404)",
        st1 in (403, 404) and st2 in (403, 404),
        (st1, data1, st2, data2),
    )
    st, data = a.request("GET", "/shares")
    check(
        "A share to B still present after B attempt",
        st == 200 and any(s.get("userId") == GB_USER for s in (data or [])),
        (st, data),
    )
    st, data = b.request("GET", "/shares")
    check("B GET /shares -> [] (does not see A's shares)", st == 200 and data == [], (st, data))
    st, data = a.request("GET", f"/lessons/{lesson_id}")
    check(
        "A lesson unchanged after B write attempts",
        st == 200
        and isinstance(data, dict)
        and data.get("title") == new_title
        and data.get("wordCount") == 6,
        (st, data),
    )

    # --- 6. B's progress is invisible to A ---
    st, a_detail = a.request("GET", f"/lessons/{lesson_id}")
    a_words = a_detail.get("words", []) if isinstance(a_detail, dict) else []
    check(
        "A GET lesson -> B progress invisible (all seen=false, box=0)",
        st == 200
        and len(a_words) == 6
        and all(w.get("seen") is False and int(w.get("box") or 0) == 0 for w in a_words),
        (st, a_detail),
    )

    # --- 7. invalid accesses ---
    st, data = a.request("GET", "/lessons/99999999")
    check("A GET missing lesson -> 404", st == 404, (st, data))
    st, data = b.request("GET", "/lessons/99999999")
    check("B GET missing lesson -> 404", st == 404, (st, data))
    if session_id is not None:
        st, data = a.request("GET", f"/sessions/{session_id}")
        check("A GET B's session -> 404", st == 404, (st, data))
        probe_word = wrong_word_id if wrong_word_id is not None else int(question["wordId"])
        st, data = a.request("POST", f"/sessions/{session_id}/answers", {
            "wordId": probe_word,
            "answer": "x",
        })
        check("A answer B's session -> 404", st == 404, (st, data))
    else:
        check("A GET B's session -> 404", False, "blocked: no session")
        check("A answer B's session -> 404", False, "blocked: no session")

    # --- 8. exam lock path on A: L1 -> L2 -> L3, same pair en>fr ---
    st, data = a.request("DELETE", f"/lessons/{lesson_id}")
    check("A DELETE E2E lesson before exam lock scenario -> 204", st == 204, (st, data))

    lock_specs = [
        ("Verrou E2E — L1", 1, "EN\tFR\ncat\tle chat\ndog\tle chien\n"),
        ("Verrou E2E — L2", 2, "EN\tFR\nsun\tle soleil\nmoon\tla lune\n"),
        ("Verrou E2E — L3", 3, "EN\tFR\ntree\tl'arbre\nflower\tla fleur\n"),
    ]
    lock_ids = []
    lock_words = {}
    lock_words_by_lesson = {}
    lock_created = True
    for title, sort_order, words_tsv in lock_specs:
        st, data = a.request("POST", "/lessons", {
            "title": title,
            "sourceLang": "en",
            "targetLang": "fr",
            "sortOrder": sort_order,
        })
        if not (st == 201 and isinstance(data, dict) and data.get("id") is not None):
            lock_created = False
            break
        new_lesson_id = int(data["id"])
        st, data = a.request("POST", f"/lessons/{new_lesson_id}/import", {"text": words_tsv})
        if not (st == 200 and isinstance(data, dict) and data.get("imported") == 2):
            lock_created = False
            break
        st, detail = a.request("GET", f"/lessons/{new_lesson_id}")
        words = detail.get("words", []) if isinstance(detail, dict) else []
        if st != 200 or len(words) != 2:
            lock_created = False
            break
        lock_ids.append(new_lesson_id)
        lock_words_by_lesson[new_lesson_id] = {int(w["id"]): w for w in words}
        for word in words:
            lock_words[int(word["id"])] = word
    check(
        "A creates lock lessons L1/L2/L3 (2 words each, en>fr)",
        lock_created and len(lock_ids) == 3 and len(lock_words) == 6,
        (lock_created, lock_ids, len(lock_words)),
    )
    if not lock_created or len(lock_ids) != 3:
        raise SystemExit("cannot continue without exam lock lessons")
    l1_id, l2_id, l3_id = lock_ids
    l1_words = lock_words_by_lesson[l1_id]
    l2_words = lock_words_by_lesson[l2_id]

    st, prog, by_id = progress_lessons(a)
    l1_exam = by_id.get(l1_id, {}).get("exam") or {}
    l2_exam = by_id.get(l2_id, {}).get("exam") or {}
    l3_exam = by_id.get(l3_id, {}).get("exam") or {}
    check(
        "A /progress initial lock: L1 unlocked=false, L2/L3 locked=true",
        st == 200
        and l1_exam.get("unlocked") is False
        and l1_exam.get("locked") is False
        and l2_exam.get("locked") is True
        and l3_exam.get("locked") is True,
        (st, l1_exam, l2_exam, l3_exam),
    )

    st, data = a.request("POST", f"/lessons/{l2_id}/exam")
    check(
        "A POST exam L2 while locked -> 400 previous exam message",
        st == 400
        and isinstance(data, dict)
        and "Réussis d'abord l'examen de la leçon précédente" in str(data.get("error", "")),
        (st, data),
    )
    st, data = a.request("POST", f"/lessons/{l3_id}/exam")
    check("A POST exam L3 while locked -> 400", st == 400, (st, data))

    st, sess = a.request("POST", "/sessions")
    first_q = sess.get("question") if isinstance(sess, dict) else None
    sess_ok = (
        st == 200
        and isinstance(sess, dict)
        and sess.get("sessionId") is not None
        and isinstance(first_q, dict)
        and int(first_q.get("wordId")) in l1_words
        and first_q.get("index") == 1
        and first_q.get("total") == 2
    )
    check("A daily session discovers only L1 (2 new words)", sess_ok, (st, sess))
    if sess_ok:
        last, done, graded = finish_session(a, int(sess["sessionId"]), first_q, lock_words)
        summary = last.get("summary") if isinstance(last, dict) else None
        check(
            "A discovers L1 words correctly -> summary total 2, firstTryCorrect 2",
            done and graded
            and isinstance(last, dict) and last.get("next") is None
            and isinstance(summary, dict)
            and summary.get("total") == 2
            and summary.get("firstTryCorrect") == 2,
            last,
        )
    else:
        check("A discovers L1 words correctly -> summary total 2, firstTryCorrect 2", False, (st, sess))

    st, prog, by_id = progress_lessons(a)
    l1 = by_id.get(l1_id, {})
    l1_exam = l1.get("exam") or {}
    l2_exam = by_id.get(l2_id, {}).get("exam") or {}
    l3_exam = by_id.get(l3_id, {}).get("exam") or {}
    check(
        "A /progress after L1 discovery: L1 unlocked=true, L2/L3 locked=true",
        st == 200
        and l1.get("seen") == 2
        and l1_exam.get("unlocked") is True
        and l1_exam.get("locked") is False
        and l2_exam.get("locked") is True
        and l3_exam.get("locked") is True,
        (st, l1, l2_exam, l3_exam),
    )

    st, exam = a.request("POST", f"/lessons/{l1_id}/exam")
    exam_q = exam.get("question") if isinstance(exam, dict) else None
    exam_ok = (
        st == 200
        and isinstance(exam, dict)
        and exam.get("sessionId") is not None
        and exam.get("lessonId") == l1_id
        and isinstance(exam.get("exam"), dict)
        and exam["exam"].get("total") == 2
        and exam["exam"].get("required") == 2
        and isinstance(exam_q, dict)
        and int(exam_q.get("wordId")) in l1_words
    )
    check("A POST exam L1 -> 200 exam session (total 2, required 2)", exam_ok, (st, exam))
    if exam_ok:
        last, done, graded = finish_session(a, int(exam["sessionId"]), exam_q, lock_words)
        summary = last.get("summary") if isinstance(last, dict) else None
        exam_summary = summary.get("exam") if isinstance(summary, dict) else None
        check(
            "A exam L1 all correct -> passed=true, firstTryCorrect=2",
            done and graded
            and isinstance(last, dict) and last.get("next") is None
            and isinstance(summary, dict)
            and summary.get("total") == 2
            and summary.get("firstTryCorrect") == 2
            and isinstance(exam_summary, dict)
            and exam_summary.get("passed") is True,
            last,
        )
    else:
        check("A exam L1 all correct -> passed=true, firstTryCorrect=2", False, (st, exam))

    st, prog, by_id = progress_lessons(a)
    l1_exam = by_id.get(l1_id, {}).get("exam") or {}
    l2_exam = by_id.get(l2_id, {}).get("exam") or {}
    l3_exam = by_id.get(l3_id, {}).get("exam") or {}
    check(
        "A /progress after L1 pass: L1 validated, L2 locked=false, L3 locked=true",
        st == 200
        and l1_exam.get("validated") is True
        and l1_exam.get("attempts") == 1
        and l2_exam.get("locked") is False
        and l3_exam.get("locked") is True,
        (st, l1_exam, l2_exam, l3_exam),
    )

    st, home = a.request("GET", "/home")
    current = home.get("currentLesson") if isinstance(home, dict) else None
    check(
        "A GET /home after L1 pass -> currentLesson=L2 (seen 0/2), gate=null",
        st == 200
        and isinstance(home, dict)
        and isinstance(current, dict)
        and int(current.get("id")) == l2_id
        and current.get("seen") == 0
        and current.get("total") == 2
        and home.get("gate") is None,
        (st, home),
    )

    st, sess = a.request("POST", "/sessions")
    first_q = sess.get("question") if isinstance(sess, dict) else None
    sess_ok = (
        st == 200
        and isinstance(sess, dict)
        and sess.get("sessionId") is not None
        and isinstance(first_q, dict)
        and int(first_q.get("wordId")) in l2_words
        and first_q.get("total") == 2
    )
    check("A daily session discovers L2 (2 new words)", sess_ok, (st, sess))
    if sess_ok:
        last, done, graded = finish_session(a, int(sess["sessionId"]), first_q, lock_words)
        summary = last.get("summary") if isinstance(last, dict) else None
        check(
            "A discovers L2 words correctly -> summary total 2, firstTryCorrect 2",
            done and graded
            and isinstance(last, dict) and last.get("next") is None
            and isinstance(summary, dict)
            and summary.get("total") == 2
            and summary.get("firstTryCorrect") == 2,
            last,
        )
    else:
        check("A discovers L2 words correctly -> summary total 2, firstTryCorrect 2", False, (st, sess))

    st, prog, by_id = progress_lessons(a)
    l2 = by_id.get(l2_id, {})
    l2_exam = l2.get("exam") or {}
    check(
        "A /progress after L2 discovery: L2 seen=2 unlocked=true canRetry=true",
        st == 200
        and l2.get("seen") == 2
        and l2_exam.get("unlocked") is True
        and l2_exam.get("canRetry") is True,
        (st, l2),
    )

    st, exam = a.request("POST", f"/lessons/{l2_id}/exam")
    exam_q = exam.get("question") if isinstance(exam, dict) else None
    exam_ok = (
        st == 200
        and isinstance(exam, dict)
        and exam.get("sessionId") is not None
        and exam.get("lessonId") == l2_id
        and isinstance(exam_q, dict)
    )
    check("A POST exam L2 -> 200 exam session", exam_ok, (st, exam))
    if exam_ok:
        last, done, graded = finish_session(
            a, int(exam["sessionId"]), exam_q, lock_words, correct=False
        )
        summary = last.get("summary") if isinstance(last, dict) else None
        exam_summary = summary.get("exam") if isinstance(summary, dict) else None
        check(
            "A exam L2 all wrong -> passed=false, firstTryCorrect=0",
            done and graded
            and isinstance(last, dict) and last.get("next") is None
            and isinstance(summary, dict)
            and summary.get("total") == 2
            and summary.get("firstTryCorrect") == 0
            and isinstance(exam_summary, dict)
            and exam_summary.get("passed") is False,
            last,
        )
    else:
        check("A exam L2 all wrong -> passed=false, firstTryCorrect=0", False, (st, exam))

    st, prog, by_id = progress_lessons(a)
    l2 = by_id.get(l2_id, {})
    l2_exam = l2.get("exam") or {}
    l3_exam = by_id.get(l3_id, {}).get("exam") or {}
    check(
        "A /progress after failed L2 exam: reset seen=0 unlocked=false attempts=1 canRetry=false retryFrom=null",
        st == 200
        and l2.get("seen") == 0
        and l2_exam.get("unlocked") is False
        and l2_exam.get("locked") is False
        and l2_exam.get("attempts") == 1
        and l2_exam.get("canRetry") is False
        and l2_exam.get("retryFrom") is None
        and l2_exam.get("validated") is False,
        (st, l2),
    )
    check(
        "A /progress after failed L2 exam: L3 locked=true",
        st == 200 and l3_exam.get("locked") is True,
        (st, l3_exam),
    )

    st, home = a.request("GET", "/home")
    current = home.get("currentLesson") if isinstance(home, dict) else None
    check(
        "A GET /home after failed L2 exam -> currentLesson=L2 (seen 0/2), gate=null",
        st == 200
        and isinstance(home, dict)
        and isinstance(current, dict)
        and int(current.get("id")) == l2_id
        and current.get("seen") == 0
        and current.get("total") == 2
        and home.get("gate") is None,
        (st, home),
    )

    st, sess = a.request("POST", "/sessions")
    first_q = sess.get("question") if isinstance(sess, dict) else None
    sess_ok = (
        st == 200
        and isinstance(sess, dict)
        and sess.get("sessionId") is not None
        and isinstance(first_q, dict)
        and int(first_q.get("wordId")) in l2_words
        and first_q.get("total") == 2
    )
    check("A daily session re-discovers L2 after failed exam (2 words)", sess_ok, (st, sess))
    if sess_ok:
        last, done, graded = finish_session(a, int(sess["sessionId"]), first_q, lock_words)
        summary = last.get("summary") if isinstance(last, dict) else None
        check(
            "A re-discovers L2 words correctly -> summary total 2, firstTryCorrect 2",
            done and graded
            and isinstance(last, dict) and last.get("next") is None
            and isinstance(summary, dict)
            and summary.get("total") == 2
            and summary.get("firstTryCorrect") == 2,
            last,
        )
    else:
        check("A re-discovers L2 words correctly -> summary total 2, firstTryCorrect 2", False, (st, sess))

    st, prog, by_id = progress_lessons(a)
    l2 = by_id.get(l2_id, {})
    l2_exam = l2.get("exam") or {}
    l3_exam = by_id.get(l3_id, {}).get("exam") or {}
    check(
        "A /progress after L2 words seen again: unlocked=true, canRetry=false, retryFrom set",
        st == 200
        and l2.get("seen") == 2
        and l2_exam.get("unlocked") is True
        and l2_exam.get("locked") is False
        and l2_exam.get("attempts") == 1
        and l2_exam.get("canRetry") is False
        and isinstance(l2_exam.get("retryFrom"), str)
        and l2_exam.get("retryFrom") != "",
        (st, l2),
    )
    check(
        "A /progress after L2 words seen again: L3 still locked=true",
        st == 200 and l3_exam.get("locked") is True,
        (st, l3_exam),
    )

    st, data = a.request("POST", f"/lessons/{l2_id}/exam")
    check(
        "A POST exam L2 same day after failure -> 400 retry tomorrow message",
        st == 400
        and isinstance(data, dict)
        and "déjà passé cet examen aujourd'hui" in str(data.get("error", "")),
        (st, data),
    )

    st, home = a.request("GET", "/home")
    gate = home.get("gate") if isinstance(home, dict) else None
    check(
        "A GET /home with gate closed: gate=L2 canRetry=false, daily coherent",
        st == 200
        and isinstance(home, dict)
        and isinstance(gate, dict)
        and int(gate.get("lessonId")) == l2_id
        and gate.get("open") is False
        and gate.get("canRetry") is False
        and isinstance(gate.get("retryFrom"), str)
        and gate.get("retryFrom") != ""
        and home.get("dueToday") == 0
        and home.get("openSession") is None
        and home.get("currentLesson") is None
        and home.get("newAvailable") == 0
        and home.get("upToDate") is True,
        (st, home),
    )
    st, sess = a.request("POST", "/sessions")
    check(
        "A daily session callable when gate closed -> 200 nothing due",
        st == 200
        and isinstance(sess, dict)
        and sess.get("sessionId") is None
        and sess.get("question") is None,
        (st, sess),
    )

    # --- 9. dictation in the daily session (1.2.0): box 3 production ---
    st, data = a.request("DELETE", "/shares/" + urllib.parse.quote(GB_USER))
    check("A DELETE share to B before dictation scenario -> 204", st == 204, (st, data))
    st, data = b.request("GET", "/lessons")
    check(
        "B GET /lessons after share revoke -> 200 []",
        st == 200 and data == [],
        (st, data),
    )

    st, data = b.request("POST", "/lessons", {
        "title": "Dictée E2E — production",
        "sourceLang": "en",
        "targetLang": "fr",
        "sortOrder": 1,
    })
    dict_lesson_ok = st == 201 and isinstance(data, dict) and data.get("id") is not None
    check("B POST /lessons dictation lesson -> 201", dict_lesson_ok, (st, data))
    if not dict_lesson_ok:
        raise SystemExit("cannot continue without dictation lesson")
    dict_lesson_id = int(data["id"])

    dict_tsv = (
        "EN\tFR\n"
        "chair\tla chaise\n"
        "table\tla table\n"
        "window\tla fenêtre\n"
        "garden\tle jardin\n"
        "good morning\tbonjour\n"
    )
    st, data = b.request("POST", f"/lessons/{dict_lesson_id}/import", {"text": dict_tsv})
    check(
        "B POST import dictation words -> imported 5 (4 single + 1 phrase)",
        st == 200
        and isinstance(data, dict)
        and data.get("imported") == 5
        and len(data.get("skipped") or []) == 1,
        (st, data),
    )

    st, detail = b.request("GET", f"/lessons/{dict_lesson_id}")
    dict_words = detail.get("words", []) if isinstance(detail, dict) else []
    dict_words_by_id = {int(w["id"]): w for w in dict_words}
    check(
        "B GET dictation lesson -> 5 words unseen box 0",
        st == 200
        and len(dict_words_by_id) == 5
        and all(w.get("seen") is False and int(w.get("box") or 0) == 0 for w in dict_words),
        (st, detail),
    )
    if len(dict_words_by_id) != 5:
        raise SystemExit("cannot continue without 5 dictation words")

    def word_boxes():
        st_b, detail_b = b.request("GET", f"/lessons/{dict_lesson_id}")
        words_b = detail_b.get("words", []) if isinstance(detail_b, dict) else []
        return st_b, {int(w["id"]): int(w.get("box") or 0) for w in words_b}

    # Session 1: never-seen words (box 0) -> QCM EN->FR -> box 1.
    st, sess = b.request("POST", "/sessions")
    q = sess.get("question") if isinstance(sess, dict) else None
    started = (
        st == 200
        and isinstance(sess, dict)
        and sess.get("sessionId") is not None
        and isinstance(q, dict)
        and int(q.get("wordId")) in dict_words_by_id
        and q.get("total") == 5
    )
    check("B dictation lesson daily session 1 -> 5 new words", started, (st, sess))
    seen1 = []
    if started:
        last1, done1, graded1 = finish_session(
            b, int(sess["sessionId"]), q, dict_words_by_id, questions=seen1
        )
    else:
        last1, done1, graded1 = None, False, False
    check(
        "B session 1 (new, box 0) -> all QCM EN->FR, all correct, box 1",
        started
        and done1
        and graded1
        and len(seen1) == 5
        and all(
            q1.get("exercise") == "qcm"
            and q1.get("direction") == "en_fr"
            and len(q1.get("options") or []) == 4
            and question_is_safe(q1)
            for q1 in seen1
        ),
        seen1,
    )
    st_b, boxes_after1 = word_boxes()
    check(
        "B after session 1 -> all words box 1",
        st_b == 200 and all(boxes_after1.get(wid) == 1 for wid in dict_words_by_id),
        (st_b, boxes_after1),
    )

    # Sessions 2 (box 1) and 3 (box 2): QCM unchanged, boxes climb to 3.
    # Between sessions the due date of the throwaway words is pushed into the
    # past (see set_words_due) so the same day can play the next daily session.
    for step_no, box_before in ((2, 1), (3, 2)):
        check(
            f"DB time-travel before daily session {step_no} (box {box_before} due again)",
            set_words_due(list(dict_words_by_id)),
            "set_words_due (ansible/mariadb) failed",
        )
        st, sess = b.request("POST", "/sessions")
        q = sess.get("question") if isinstance(sess, dict) else None
        started = (
            st == 200
            and isinstance(sess, dict)
            and sess.get("sessionId") is not None
            and isinstance(q, dict)
            and int(q.get("wordId")) in dict_words_by_id
            and q.get("total") == 5
        )
        seen = []
        if started:
            last, done, graded = finish_session(
                b, int(sess["sessionId"]), q, dict_words_by_id, questions=seen
            )
        else:
            last, done, graded = None, False, False
        st_b, boxes_after = word_boxes()
        check(
            f"B session {step_no} (box {box_before}) -> all QCM EN->FR, all correct, box -> {box_before + 1}",
            started
            and done
            and graded
            and len(seen) == 5
            and all(
                q2.get("exercise") == "qcm"
                and q2.get("direction") == "en_fr"
                and question_is_safe(q2)
                for q2 in seen
            )
            and st_b == 200
            and all(boxes_after.get(wid) == box_before + 1 for wid in dict_words_by_id),
            (seen, st_b, boxes_after),
        )

    # Session 4: box 3 production. Eligible single words alternate dictation
    # ((wordId + box) % 2 === 0) and FR->EN typing; the phrase stays QCM.
    def box3_expected_exercise(word):
        source = str(word.get("sourceText") or "").strip()
        is_phrase = any(char.isspace() for char in source)
        if is_phrase:
            return "qcm"
        eligible = (
            len(source) >= 2
            and not any(char in source for char in "/;(),")
            and any(char.isalpha() for char in source)
        )
        if eligible and (int(word["id"]) + 3) % 2 == 0:
            return "dictation"
        return "typing"

    check(
        "DB time-travel before daily session 4 (box 3 due again)",
        set_words_due(list(dict_words_by_id)),
        "set_words_due (ansible/mariadb) failed",
    )
    st, sess = b.request("POST", "/sessions")
    q3 = sess.get("question") if isinstance(sess, dict) else None
    started4 = (
        st == 200
        and isinstance(sess, dict)
        and sess.get("sessionId") is not None
        and isinstance(q3, dict)
        and int(q3.get("wordId")) in dict_words_by_id
        and q3.get("total") == 5
    )
    check("B dictation lesson daily session 4 (box 3) starts", started4, (st, sess))
    seen4 = []
    answers4 = []
    last4 = None
    session4_ok = started4
    if started4:
        session_id4 = int(sess["sessionId"])
        question = q3
        steps = 0
        while question is not None and steps < 20:
            seen4.append(question)
            word = dict_words_by_id[int(question["wordId"])]
            if question.get("exercise") == "qcm":
                answer = None
                for option in question.get("options") or []:
                    if option.get("text") == word["targetText"]:
                        answer = int(option["wordId"])
                        break
                expected_text = word["targetText"]
            elif question.get("exercise") == "dictation":
                # The English word is accepted despite case/spacing noise.
                answer = "  " + word["sourceText"].upper() + " "
                expected_text = word["sourceText"]
            else:
                answer = word["sourceText"]
                expected_text = word["sourceText"]
            st_a, res_a = b.request("POST", f"/sessions/{session_id4}/answers", {
                "wordId": question["wordId"],
                "answer": answer,
            })
            answers4.append((
                question.get("exercise"),
                st_a,
                res_a.get("correct") if isinstance(res_a, dict) else None,
                res_a.get("expected") if isinstance(res_a, dict) else None,
            ))
            if (
                st_a != 200
                or not isinstance(res_a, dict)
                or res_a.get("correct") is not True
                or res_a.get("expected") != expected_text
            ):
                session4_ok = False
            last4 = res_a
            question = res_a.get("next") if isinstance(res_a, dict) else None
            steps += 1
        session4_ok = session4_ok and question is None and len(seen4) == 5
    by_word4 = {int(q4["wordId"]): q4 for q4 in seen4}
    check(
        "B box 3 session -> deterministic exercise per word (dictation/typing/QCM), safe payloads",
        started4
        and len(seen4) == 5
        and all(question_is_safe(q4) for q4 in seen4)
        and all(
            by_word4.get(wid, {}).get("exercise") == box3_expected_exercise(word)
            and by_word4.get(wid, {}).get("direction")
            == ("en_fr" if box3_expected_exercise(word) == "qcm" else "fr_en")
            and by_word4.get(wid, {}).get("prompt")
            == (
                word["sourceText"]
                if box3_expected_exercise(word) == "qcm"
                else word["targetText"]
            )
            for wid, word in dict_words_by_id.items()
        ),
        seen4,
    )
    dict_questions4 = [q4 for q4 in seen4 if q4.get("exercise") == "dictation"]
    check(
        "B box 3 session -> at least one dictation: FR prompt, spokenText EN, no options",
        len(dict_questions4) >= 1
        and all(
            q4.get("direction") == "fr_en"
            and q4.get("prompt") == dict_words_by_id[int(q4["wordId"])]["targetText"]
            and q4.get("spokenText") == dict_words_by_id[int(q4["wordId"])]["sourceText"]
            and "options" not in q4
            for q4 in dict_questions4
        ),
        dict_questions4,
    )
    typing4 = [q4 for q4 in seen4 if q4.get("exercise") == "typing"]
    check(
        "B box 3 session -> at least one typing FR->EN, no spokenText, no options",
        len(typing4) >= 1
        and all("spokenText" not in q4 and "options" not in q4 for q4 in typing4),
        typing4,
    )
    phrase_ids = [
        wid for wid, word in dict_words_by_id.items()
        if any(char.isspace() for char in str(word["sourceText"]).strip())
    ]
    phrase_q = by_word4.get(phrase_ids[0]) if phrase_ids else None
    check(
        "B box 3 session -> phrase stays QCM EN->FR (4 options, no spokenText)",
        len(phrase_ids) == 1
        and isinstance(phrase_q, dict)
        and phrase_q.get("exercise") == "qcm"
        and phrase_q.get("direction") == "en_fr"
        and phrase_q.get("prompt") == dict_words_by_id[phrase_ids[0]]["sourceText"]
        and len(phrase_q.get("options") or []) == 4
        and "spokenText" not in phrase_q,
        phrase_q,
    )
    check(
        "B box 3 answers (dictation EN word with case/spacing variant, typing, QCM) accepted",
        started4
        and len(answers4) == 5
        and all(
            st_a == 200 and ok_a is True and exp_a is not None
            for _, st_a, ok_a, exp_a in answers4
        )
        and any(ex == "dictation" for ex, _, _, _ in answers4),
        answers4,
    )
    summary4 = last4.get("summary") if isinstance(last4, dict) else None
    check(
        "B box 3 session ends with summary total 5, firstTryCorrect 5",
        session4_ok
        and isinstance(last4, dict)
        and last4.get("next") is None
        and isinstance(summary4, dict)
        and summary4.get("total") == 5
        and summary4.get("firstTryCorrect") == 5,
        last4,
    )
    st_b, boxes_after4 = word_boxes() if started4 else (None, {})
    check(
        "B after box 3 session -> all words box 4 (dictation graded like typing)",
        st_b == 200 and all(boxes_after4.get(wid) == 4 for wid in dict_words_by_id),
        (st_b, boxes_after4),
    )

    # Exam unchanged: writing-only on the whole lesson (dictation for eligible
    # single words, typing for the phrase, never QCM), boxes untouched.
    st, exam = b.request("POST", f"/lessons/{dict_lesson_id}/exam")
    exam_q = exam.get("question") if isinstance(exam, dict) else None
    exam_meta = exam.get("exam") if isinstance(exam, dict) else None
    exam_started = (
        st == 200
        and isinstance(exam, dict)
        and exam.get("sessionId") is not None
        and exam.get("lessonId") == dict_lesson_id
        and isinstance(exam_q, dict)
        and int(exam_q.get("wordId")) in dict_words_by_id
    )
    check(
        "B POST exam dictation lesson -> 200 exam session (total 5, required 4)",
        exam_started
        and isinstance(exam_meta, dict)
        and exam_meta.get("total") == 5
        and exam_meta.get("required") == 4,
        (st, exam),
    )
    exam_questions = []
    if exam_started:
        last_exam, done_exam, graded_exam = finish_session(
            b, int(exam["sessionId"]), exam_q, dict_words_by_id, questions=exam_questions
        )
    else:
        last_exam, done_exam, graded_exam = None, False, False
    exam_by_word = {int(qe["wordId"]): qe for qe in exam_questions}
    exam_series_ok = (
        exam_started
        and len(exam_questions) == 5
        and all(question_is_safe(qe) for qe in exam_questions)
        and all(
            exam_by_word.get(wid, {}).get("exercise")
            == (
                "typing"
                if any(char.isspace() for char in str(word["sourceText"]).strip())
                else "dictation"
            )
            and exam_by_word.get(wid, {}).get("direction") == "fr_en"
            and exam_by_word.get(wid, {}).get("prompt") == word["targetText"]
            for wid, word in dict_words_by_id.items()
        )
    )
    check(
        "B exam questions -> writing only (no QCM): dictation singles, typing phrase",
        exam_series_ok,
        exam_questions,
    )
    st_b, boxes_after_exam = word_boxes() if exam_started else (None, {})
    summary_exam = last_exam.get("summary") if isinstance(last_exam, dict) else None
    exam_summary = summary_exam.get("exam") if isinstance(summary_exam, dict) else None
    check(
        "B exam all correct -> passed=true, firstTryCorrect=5, boxes unchanged (4)",
        done_exam
        and graded_exam
        and isinstance(summary_exam, dict)
        and summary_exam.get("total") == 5
        and summary_exam.get("firstTryCorrect") == 5
        and isinstance(exam_summary, dict)
        and exam_summary.get("passed") is True
        and st_b == 200
        and all(boxes_after_exam.get(wid) == 4 for wid in dict_words_by_id),
        (last_exam, st_b, boxes_after_exam),
    )

    # --- 10. read-only check of the real notebook ---
    if REAL_PASS:
        real = Api(REAL_USER, REAL_PASS)
        st, lessons = real.request("GET", "/lessons")
        real_lessons = lessons if isinstance(lessons, list) else []
        total_words = sum(int(entry.get("wordCount") or 0) for entry in real_lessons)
        check(
            "real GET /lessons -> 24 lessons, 251 words",
            st == 200
            and len(real_lessons) == REAL_EXPECTED_LESSONS
            and total_words == REAL_EXPECTED_WORDS,
            (st, len(real_lessons), total_words),
        )
        st, shares = real.request("GET", "/shares")
        check(
            "real GET /shares -> toni.salamin",
            st == 200
            and isinstance(shares, list)
            and any(entry.get("userId") == "toni.salamin" for entry in shares),
            (st, shares),
        )
        st, real_home = real.request("GET", "/home")
        real_totals = real_home.get("totals", {}) if isinstance(real_home, dict) else {}
        real_plausible = (
            st == 200
            and isinstance(real_home, dict)
            and {"dueToday", "newAvailable", "currentLesson", "totals", "openSession", "upToDate"}
            <= set(real_home)
            and real_totals.get("lessons") == REAL_EXPECTED_LESSONS
            and real_totals.get("words") == REAL_EXPECTED_WORDS
            and isinstance(real_home.get("dueToday"), int)
            and 0 <= real_home.get("dueToday") <= int(real_totals.get("seen", 0))
            and isinstance(real_home.get("newAvailable"), int)
            and real_home.get("newAvailable") >= 0
            and isinstance(real_home.get("upToDate"), bool)
            and (real_home.get("currentLesson") is None or isinstance(real_home.get("currentLesson"), dict))
        )
        check("real GET /home plausible", real_plausible, (st, real_home))
    else:
        print("SKIP real notebook read-only checks (GLOSSARIUM_REAL_PASS not set)")

    print()
    print("%d passed, %d failed" % (passed, len(failures)))
    if failures:
        print("FAILURES:")
        for name in failures:
            print(" - " + name)
        sys.exit(1)
    print("ALL CHECKS PASSED")


if __name__ == "__main__":
    main()
