"""Fixture contract: the independent watcher fails closed and de-duplicates delivery."""
import importlib.util
import json
from pathlib import Path
from threading import Event
import unittest
from unittest.mock import patch

spec = importlib.util.spec_from_file_location("heartbeat", Path(__file__).with_name("scheduler-heartbeat-drill.py"))
drill = importlib.util.module_from_spec(spec)
spec.loader.exec_module(drill)
GOOD = (200, {'healthy': True, 'lanes': {k: 'ok' for k in drill.KIND}})


class ObserverTests(unittest.TestCase):
    def test_wrong_status_redirect_malformed_or_partial_json_is_not_healthy(self):
        for value in [[], None, "OK", {}, {'healthy': True, 'lanes': []},
                      {'healthy': True, 'lanes': {'scheduler': 'ok'}},
                      {'healthy': True, 'lanes': {**GOOD[1]['lanes'], 'paid_expiry': 'disabled'}}]:
            with self.subTest(value=value):
                self.assertFalse(drill.accepted(200, value))
        for status in (302, 401, 404, 500, 503):
            self.assertFalse(drill.accepted(status, GOOD[1]))
        self.assertTrue(drill.accepted(*GOOD))

    def test_initial_outage_delivery_retry_then_recovery(self):
        stop, started, posted = Event(), Event(), []
        reads = iter([ConnectionRefusedError(), TimeoutError(), (200, []),
                      (503, {}), GOOD, GOOD])
        def isolated_call(port, method, *args):
            if method == 'GET':
                data = next(reads)
                if isinstance(data, Exception):
                    raise data
                return data
            posted.append(json.loads(args[-1]))
            if len(posted) == 1:
                raise TimeoutError('simulated lost acknowledgement')
            if len(posted) == 3:
                stop.set()
            return 204, {}
        with patch.object(drill, 'call', side_effect=isolated_call):
            drill.observer(1, 2, 'synthetic', 0, stop, started)
        self.assertEqual(posted, [{'seq': 1, 'state': 'down'}, {'seq': 1, 'state': 'down'},
                                  {'seq': 2, 'state': 'recovery'}])
