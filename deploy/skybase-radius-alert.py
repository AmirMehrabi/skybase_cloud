#!/usr/bin/env python3
"""Deliver rate-limited RADIUS incidents to the production operations webhook."""

import json
import os
import pwd
from pathlib import Path
import socket
import subprocess
import time
import urllib.request

MARKER = "SKYBASE_RADIUS_EVENT "
STATE = Path("/var/lib/skybase-radius-alert/state.json")


def collect(state):
    command = ["journalctl", "--no-pager", "--output=json", "--grep=" + MARKER]
    if state.get("cursor"):
        command += ["--after-cursor", state["cursor"]]
    else:
        command += ["--since", "15 minutes ago"]

    for username in ("freerad", "www-data"):
        command.append("_UID=" + str(pwd.getpwnam(username).pw_uid))

    result = subprocess.run(command, capture_output=True, text=True)
    if result.returncode and (result.returncode != 1 or result.stderr.strip()):
        raise RuntimeError("Unable to read the operations journal")

    for line in result.stdout.splitlines():
        if line.startswith("--"):
            continue
        entry = json.loads(line)
        state["cursor"] = entry["__CURSOR"]
        payload = entry.get("MESSAGE", "").partition(MARKER)[2]
        try:
            event, _ = json.JSONDecoder().raw_decode(payload)
        except ValueError:
            continue
        if not isinstance(event, dict) or event.get("operation") not in {"accounting", "reconciliation"} or not event.get("reason"):
            continue
        yield int(entry["__REALTIME_TIMESTAMP"]) // 1_000_000, event


def evaluate(groups, records, now):
    for timestamp, event in records:
        key = json.dumps([event.get(field) for field in
                          ("tenant_id", "router_id", "operation", "reason", "subscription_id")])
        group = groups.setdefault(key, {"events": [], "open": False})
        group["event"] = event
        group["last"] = timestamp
        group["events"].append(timestamp)

    alerts = []
    for key, group in list(groups.items()):
        group["events"] = [timestamp for timestamp in group["events"] if timestamp > now - 600]
        if now - group["last"] >= 900:
            if group["open"] and group["event"]["operation"] == "accounting":
                alerts.append({"state": "recovered", **group["event"], "incident": group["incident"]})
            del groups[key]
            continue

        minimum = 1 if group["event"]["operation"] == "reconciliation" else 5
        if not group["open"] and len(group["events"]) >= minimum:
            group["open"] = True
            group["incident"] = key + ":" + str(group["events"][0])
            alerts.append({"state": "open", **group["event"], "incident": group["incident"]})
    return alerts


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, request, fp, code, msg, headers, newurl):
        return None


def send(url, alert):
    body = json.dumps({"host": socket.gethostname(), **alert}).encode()
    request = urllib.request.Request(url, data=body, headers={"Content-Type": "application/json"})
    with urllib.request.build_opener(NoRedirect()).open(request, timeout=5):
        pass


def save(state):
    temporary = STATE.with_suffix(".tmp")
    temporary.write_text(json.dumps(state))
    temporary.replace(STATE)


def main():
    endpoint = os.environ.get("RADIUS_OPERATIONS_WEBHOOK", "")
    if not endpoint.startswith("https://"):
        raise RuntimeError("RADIUS_OPERATIONS_WEBHOOK must be configured with HTTPS")

    state = json.loads(STATE.read_text()) if STATE.exists() else {"groups": {}, "outbox": []}
    state["outbox"].extend(evaluate(state["groups"], collect(state), int(time.time())))
    save(state)
    while state["outbox"]:
        try:
            send(endpoint, state["outbox"][0])
        except (OSError, ValueError):
            raise RuntimeError("RADIUS operations webhook delivery failed") from None
        state["outbox"].pop(0)
        save(state)


if __name__ == "__main__":
    main()
