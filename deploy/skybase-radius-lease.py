#!/usr/bin/env python3
"""Adapt FreeRADIUS exec input and reply pairs to the SkyBase lease API."""
import ipaddress
import json
import os
import pathlib
import re
import sys
import syslog
import urllib.error
import urllib.request

LEASE_CLASS = re.compile(r"skybase-lease:([0-9a-fA-F-]{36})\Z")


def allocation_pairs(reply):
    address = ipaddress.IPv4Address(reply["reply:Framed-IP-Address"]["value"])
    limit = int(reply["reply:Port-Limit"]["value"])
    interval = int(reply["reply:Acct-Interim-Interval"]["value"])
    lease_class = reply["reply:Class"]["value"]
    if not 2 <= limit <= 256 or not 1 <= interval <= 3600 or not LEASE_CLASS.fullmatch(lease_class):
        raise ValueError("Invalid allocation reply")
    return f'Framed-IP-Address := {address}, Port-Limit := {limit}, Acct-Interim-Interval := {interval}, Class += "{lease_class}"'


def allocation_denial(error):
    if error.code != 422:
        return None
    try:
        body = json.loads(error.read(16384))
    except (OSError, ValueError):
        return None
    errors = body.get("errors") if isinstance(body, dict) else None
    if isinstance(errors, dict) and "concurrent_devices" in errors:
        return "device_limit", "Device limit reached. Sign out on another device and try again."
    if isinstance(errors, dict) and "ip_pool_id" in errors:
        return "ip_unavailable", "A network address could not be assigned. Try again shortly."
    return None


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, request, fp, code, msg, headers, newurl):
        return None


class LeaseFailure(Exception):
    def __init__(self, reason, **details):
        self.reason = reason
        self.details = details


def radius_attribute(name):
    value = os.environ.get(name) or os.environ.get(name.upper().replace("-", "_"))
    if not value:
        raise LeaseFailure("missing_attribute", field=name)
    return value


def request_lease(action, source, event):
    config = json.loads(pathlib.Path("/etc/freeradius/skybase-leases.json").read_text())
    source_ip = str(ipaddress.ip_address(source))
    router = config["routers"].get(source_ip)
    if router is None:
        raise LeaseFailure("unknown_router", source_ip=source_ip)
    event["router_id"] = int(router["router_id"])
    event["tenant_id"] = str(router["tenant_id"])
    body = {"router_id": router["router_id"], "username": radius_attribute("User-Name")}

    if action == "allocate":
        session_id = radius_attribute("Acct-Session-Id")
        body["session_key"] = session_id
    elif action == "accounting":
        raw_class = radius_attribute("Class")
        try:
            if raw_class.startswith("0x"):
                raw_class = bytes.fromhex(raw_class[2:]).decode("ascii")
        except ValueError:
            raise LeaseFailure("malformed_lease_marker") from None
        lease = LEASE_CLASS.fullmatch(raw_class)
        if not lease:
            raise LeaseFailure("malformed_lease_marker")
        body["lease_token"] = lease.group(1)
        if "accounting_event" not in event:
            radius_attribute("Acct-Status-Type")
            raise LeaseFailure("unsupported_accounting_event")
        body["event"] = event["accounting_event"]
    else:
        raise ValueError("Unknown lease operation")

    request = urllib.request.Request(
        config["url"].rstrip("/") + "/" + router["tenant_id"] + "/" + action,
        data=json.dumps(body).encode(),
        headers={
            "Authorization": "Bearer " + router["token"],
            "Content-Type": "application/json",
            "Accept": "application/json",
        },
    )

    with urllib.request.build_opener(NoRedirect()).open(request, timeout=2) as response:
        reply = json.load(response)
    if action == "allocate":
        print(allocation_pairs(reply))


def main():
    action, source = sys.argv[1:]
    event = {"operation": action if action in {"allocate", "accounting"} else "unknown"}
    if action == "accounting":
        status = os.environ.get("Acct-Status-Type") or os.environ.get("ACCT_STATUS_TYPE")
        status = {"Start": "start", "Interim-Update": "interim", "Stop": "stop"}.get(status)
        if status:
            event["accounting_event"] = status
    denial = None
    try:
        request_lease(action, source, event)
    except LeaseFailure as error:
        event.update(reason=error.reason, **error.details)
    except urllib.error.HTTPError as error:
        event.update(reason="http_error", status=error.code)
        if action == "allocate":
            denial = allocation_denial(error)
            if denial:
                event["reason"] = denial[0]
    except urllib.error.URLError as error:
        event.update(reason="timeout" if isinstance(error.reason, TimeoutError) else "transport_error")
    except TimeoutError:
        event.update(reason="timeout")
    except (KeyError, TypeError, OSError, ValueError):
        event.update(reason="invalid_configuration_or_response")
    else:
        return 0

    syslog.openlog("skybase-radius-lease")
    syslog.syslog(syslog.LOG_WARNING, "SKYBASE_RADIUS_EVENT " + json.dumps(event))
    if denial:
        print(f'Reply-Message := "{denial[1]}"')
        return 0
    return 1


if __name__ == "__main__":
    sys.exit(main())
