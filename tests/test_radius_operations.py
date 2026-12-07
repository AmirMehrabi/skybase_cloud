import contextlib
import importlib.util
import io
import json
import os
from pathlib import Path
import unittest
from unittest.mock import Mock, patch
from urllib.error import HTTPError, URLError


def load(filename):
    path = Path(__file__).resolve().parents[1] / "deploy" / filename
    spec = importlib.util.spec_from_file_location(path.stem, path)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


helper = load("skybase-radius-lease.py")
alerts = load("skybase-radius-alert.py")


class DiagnosticsTest(unittest.TestCase):
    def failure(self, attributes, error=None):
        config = {"routers": {"127.0.0.1": {"router_id": 3, "tenant_id": "tenant", "token": "private-bearer"}}, "url": "https://internal.invalid"}
        opener = Mock()
        opener.open.side_effect = error
        with (
            patch.dict(os.environ, attributes, clear=True),
            patch.object(helper.sys, "argv", ["lease", "accounting", "127.0.0.1"]),
            patch.object(helper.pathlib.Path, "read_text", return_value=json.dumps(config)),
            patch.object(helper.urllib.request, "build_opener", return_value=opener),
            patch.object(helper.syslog, "syslog") as logger,
        ):
            self.assertEqual(1, helper.main())
        _, message = logger.call_args.args
        for secret in ("private-bearer", "private-user", "private-class", "private-response", "0123456789ab"):
            self.assertNotIn(secret, message)
        return json.loads(message.split(" ", 1)[1])

    def test_unknown_router_records_its_canonical_packet_source(self):
        with (
            patch.object(helper.pathlib.Path, "read_text", return_value='{"routers": {}}'),
            patch.object(helper.sys, "argv", ["lease", "allocate", "2001:0db8:0:0:0:0:0:1"]),
            patch.object(helper.syslog, "syslog") as logger,
        ):
            self.assertEqual(1, helper.main())
        event = json.loads(logger.call_args.args[1].split(" ", 1)[1])
        self.assertEqual({"operation": "allocate", "reason": "unknown_router", "source_ip": "2001:db8::1"}, event)

    def test_fields_and_marker(self):
        attributes = {"USER_NAME": "private-user", "ACCT_STATUS_TYPE": "Stop"}
        event = self.failure(attributes)
        self.assertEqual(("missing_attribute", "Class", "stop", 3),
                         (event["reason"], event["field"], event["accounting_event"], event["router_id"]))
        self.assertEqual("malformed_lease_marker", self.failure({**attributes, "CLASS": "private-class"})["reason"])

    def test_http_status_and_timeout(self):
        attributes = {"USER_NAME": "private-user", "ACCT_STATUS_TYPE": "Start",
                      "CLASS": "skybase-lease:01234567-89ab-cdef-0123-0123456789ab"}
        for error, reason in [
            (HTTPError("https://internal.invalid", 422, "private-response", {}, io.BytesIO()), "http_error"),
            (URLError(TimeoutError("private-response")), "timeout"),
        ]:
            with self.subTest(reason=reason):
                event = self.failure(attributes, error)
                self.assertEqual(reason, event["reason"])
                if reason == "http_error":
                    self.assertEqual(422, event["status"])

    def test_allocation_reply_contains_only_fixed_customer_copy(self):
        config = {"routers": {"127.0.0.1": {"router_id": 3, "tenant_id": "tenant", "token": "secret"}}, "url": "https://internal.invalid"}
        for errors, status, expected in [
            ({"concurrent_devices": ["private upstream message"]}, 0,
             'Reply-Message := "Device limit reached. Sign out on another device and try again."'),
            ({"ip_pool_id": ["private upstream message"]}, 0,
             'Reply-Message := "A network address could not be assigned. Try again shortly."'),
            ({"username": ["private upstream message"]}, 1, ""),
        ]:
            with self.subTest(errors=errors):
                opener = Mock()
                opener.open.side_effect = HTTPError("", 422, "", {}, io.BytesIO(json.dumps({"errors": errors}).encode()))
                output = io.StringIO()
                with (
                    patch.dict(os.environ, {"USER_NAME": "guest", "ACCT_SESSION_ID": "session"}, clear=True),
                    patch.object(helper.sys, "argv", ["lease", "allocate", "127.0.0.1"]),
                    patch.object(helper.pathlib.Path, "read_text", return_value=json.dumps(config)),
                    patch.object(helper.urllib.request, "build_opener", return_value=opener),
                    patch.object(helper.syslog, "syslog"),
                    contextlib.redirect_stdout(output),
                ):
                    self.assertEqual(status, helper.main())
                self.assertEqual(expected, output.getvalue().strip())


class AlertTest(unittest.TestCase):
    def test_threshold_deduplication_and_recovery(self):
        groups = {}
        event = {"operation": "accounting", "reason": "missing_attribute", "router_id": 4}
        records = [(now, event) for now in range(1000, 1050, 10)]
        self.assertEqual([], alerts.evaluate(groups, records[:4], 1040))
        opened, = alerts.evaluate(groups, records[-1:], 1040)
        self.assertEqual("open", opened["state"])
        self.assertEqual([], alerts.evaluate(groups, [(1100, event)], 1100))
        self.assertEqual([], alerts.evaluate(groups, [], 1999))
        recovered, = alerts.evaluate(groups, [], 2000)
        self.assertEqual(("recovered", opened["incident"]), (recovered["state"], recovered["incident"]))
        self.assertEqual([], alerts.evaluate(groups, [], 2100))

    def test_full_subscription_alerts_immediately(self):
        event = {"operation": "reconciliation", "reason": "device_slots_full", "subscription_id": 42}
        result, = alerts.evaluate({}, [(1000, event)], 1000)
        self.assertEqual(("open", 42), (result["state"], result["subscription_id"]))

    def test_webhook_failure_preserves_the_outbox_for_retry(self):
        incident = {"state": "open", "operation": "accounting", "reason": "timeout"}
        state = {"groups": {}, "outbox": [incident]}
        with (
            patch.dict(os.environ, {"RADIUS_OPERATIONS_WEBHOOK": "https://ops.invalid"}),
            patch.object(alerts, "STATE") as state_file,
            patch.object(alerts, "collect", return_value=[]),
            patch.object(alerts, "save") as persist,
            patch.object(alerts, "send", side_effect=TimeoutError("private endpoint")) as send,
        ):
            state_file.exists.return_value = True
            state_file.read_text.return_value = json.dumps(state)
            with self.assertRaisesRegex(RuntimeError, "webhook delivery failed"):
                alerts.main()
            send.assert_called_once_with("https://ops.invalid", incident)
            self.assertEqual([incident], persist.call_args.args[0]["outbox"])


if __name__ == "__main__":
    unittest.main()
