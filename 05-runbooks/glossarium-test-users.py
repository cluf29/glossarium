#!/usr/bin/env python3
"""Create or delete the two throwaway Nextcloud users used by the Glossarium E2E test.

Usage:
  python3 05-runbooks/glossarium-test-users.py create
  python3 05-runbooks/glossarium-test-users.py real-token
  python3 05-runbooks/test-glossarium-e2e.py
  python3 05-runbooks/glossarium-test-users.py real-revoke
  python3 05-runbooks/glossarium-test-users.py delete

Create writes /tmp/opencode/glossarium_test_env.json (0600) with the user ids
and app passwords used by test-glossarium-e2e.py. real-token adds a temporary
app password to lucas.salamin for the read-only checks (GET only), stored in
the env file as REAL_USER/REAL_PASS; real-revoke deletes it. Delete removes
both throwaway accounts and the env file.
"""
import json
import os
import re
import secrets
import shlex
import subprocess
import sys

ENV_FILE = "/tmp/opencode/glossarium_test_env.json"
ANSIBLE_CWD = "/home/lus/lus-ops/infra/ansible/home-lab"
CONTAINER = "nextcloud_home-app-1"
DB_CONTAINER = "nextcloud_home-db-1"
USERS = [
    ("glossarium-testa", "Glossarium Test A", "GA"),
    ("glossarium-testb", "Glossarium Test B", "GB"),
]
APP_PW_NAME = "glossarium-e2e"
REAL_USER = "lucas.salamin"
REAL_TOKEN_NAME = "glossarium-e2e-readonly"


def run_occ(command):
    cmd = ["ansible", "pi-vth-docker", "-m", "shell", "-a", command]
    r = subprocess.run(cmd, cwd=ANSIBLE_CWD, capture_output=True, text=True)
    return r.returncode, (r.stdout + r.stderr)


def mask(text, secret):
    if secret:
        text = text.replace(secret, "***")
    return re.sub(r"[A-Za-z0-9]{72}", "***", text)


def cleanup_app_data():
    """Delete any Glossarium rows belonging to the throwaway accounts."""
    uids = ", ".join('\\"%s\\"' % uid for uid, _, _ in USERS)
    sql = (
        f"DELETE FROM oc_glossarium_review WHERE user_id IN ({uids}); "
        f"DELETE FROM oc_glossarium_progress WHERE user_id IN ({uids}); "
        f"DELETE FROM oc_glossarium_session WHERE user_id IN ({uids}); "
        f"DELETE FROM oc_glossarium_share WHERE owner_user_id IN ({uids}) "
        f"OR shared_user_id IN ({uids}); "
        f"DELETE FROM oc_glossarium_word WHERE lesson_id IN "
        f"(SELECT id FROM oc_glossarium_lesson WHERE owner_user_id IN ({uids})); "
        f"DELETE FROM oc_glossarium_lesson WHERE owner_user_id IN ({uids})"
    )
    inner = f'mariadb -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE" -e "{sql}"'
    command = f"docker exec {DB_CONTAINER} sh -c {shlex.quote(inner)}"
    rc, out = run_occ(command)
    print("app data cleanup rc=", rc, out.strip()[-160:])


def create_app_password(uid, login_password):
    """Create an app password for uid through occ; return it or None."""
    command = (
        f"docker exec -u www-data -e OC_PASS={shlex.quote(login_password)} "
        f"{CONTAINER} php occ user:auth-tokens:add --no-interaction "
        f"--password-from-env --name={shlex.quote(APP_PW_NAME)} {shlex.quote(uid)}"
    )
    rc, out = run_occ(command)
    token_match = re.search(r"(?m)^([A-Za-z0-9]{72})", out)
    if rc == 0 and token_match:
        return token_match.group(1)
    print(
        f"{uid}: app password creation failed (rc={rc}): "
        f"{mask(out, login_password).strip()[-200:]}"
    )
    return None


def main():
    action = sys.argv[1] if len(sys.argv) > 1 else "create"
    if action == "create":
        cleanup_app_data()
        env = {}
        for uid, name, prefix in USERS:
            # Re-runnable: drop a leftover throwaway user before creating it.
            run_occ(
                f"docker exec -u www-data {CONTAINER} php occ user:delete {shlex.quote(uid)}"
            )
            pw = secrets.token_urlsafe(24)
            command = (
                f"docker exec -u www-data -e OC_PASS={shlex.quote(pw)} "
                f"{CONTAINER} php occ user:add --password-from-env "
                f"--display-name={shlex.quote(name)} {shlex.quote(uid)}"
            )
            rc, out = run_occ(command)
            print(uid, "rc=", rc, mask(out, pw).strip()[-200:])
            if rc != 0:
                raise SystemExit(f"cannot create user {uid}")
            app_pw = create_app_password(uid, pw)
            env[prefix + "_USER"] = uid
            env[prefix + "_PASS"] = app_pw or pw
        with open(ENV_FILE, "w") as f:
            json.dump(env, f)
        os.chmod(ENV_FILE, 0o600)
        print("env saved", ENV_FILE)
    elif action == "real-token":
        command = (
            f"docker exec -u www-data {CONTAINER} php occ user:auth-tokens:add "
            f"--no-interaction --name={shlex.quote(REAL_TOKEN_NAME)} {shlex.quote(REAL_USER)}"
        )
        rc, out = run_occ(command)
        token_match = re.search(r"(?m)^([A-Za-z0-9]{72})", out)
        if rc != 0 or not token_match:
            print(f"real read-only app password creation failed (rc={rc}): {mask(out, None).strip()[-200:]}")
            raise SystemExit(1)
        env = {}
        if os.path.exists(ENV_FILE):
            with open(ENV_FILE) as f:
                env = json.load(f)
        env["REAL_USER"] = REAL_USER
        env["REAL_PASS"] = token_match.group(1)
        with open(ENV_FILE, "w") as f:
            json.dump(env, f)
        os.chmod(ENV_FILE, 0o600)
        print(f"read-only app password created for {REAL_USER} (saved in {ENV_FILE})")
    elif action == "real-revoke":
        command = (
            f"docker exec -u www-data {CONTAINER} php occ user:auth-tokens:list "
            f"{shlex.quote(REAL_USER)}"
        )
        rc, out = run_occ(command)
        ids = []
        if rc == 0:
            ids = re.findall(
                r"(?m)^\|\s*(\d+)\s*\|\s*" + re.escape(REAL_TOKEN_NAME) + r"\s*\|",
                out,
            )
        for token_id in ids:
            delete_command = (
                f"docker exec -u www-data {CONTAINER} php occ user:auth-tokens:delete "
                f"{shlex.quote(REAL_USER)} {shlex.quote(token_id)}"
            )
            rc_del, out_del = run_occ(delete_command)
            print(f"{REAL_USER} token {token_id} delete rc={rc_del} {out_del.strip()[-120:]}")
        if not ids:
            print(f"{REAL_USER}: no {REAL_TOKEN_NAME} token to revoke")
        if os.path.exists(ENV_FILE):
            with open(ENV_FILE) as f:
                env = json.load(f)
            env.pop("REAL_PASS", None)
            env.pop("REAL_USER", None)
            with open(ENV_FILE, "w") as f:
                json.dump(env, f)
            os.chmod(ENV_FILE, 0o600)
    elif action == "delete":
        for uid, _, _ in USERS:
            command = (
                f"docker exec -u www-data {CONTAINER} php occ user:delete "
                f"{shlex.quote(uid)}"
            )
            rc, out = run_occ(command)
            print(uid, "delete rc=", rc, out.strip()[-160:])
        cleanup_app_data()
        try:
            os.unlink(ENV_FILE)
            print("env removed", ENV_FILE)
        except FileNotFoundError:
            print("env already absent", ENV_FILE)
    else:
        raise SystemExit("usage: create|delete|real-token|real-revoke")


if __name__ == "__main__":
    main()
