# Independent scheduler heartbeat

Probe code shipped in [#145](https://github.com/farresyh/nakhoda/pull/145). For the last verified activation state, see [current state](progress.md).

## What this answers

Can an operator be alerted when Laravel stops making progress even though the website still loads? The scheduler writes small private local markers. An **independent observer**, not Laravel, pulls `GET /api/ops/scheduler-health` and owns the timer and alert channel. A scheduler, queue, overall app or origin failure must not disable that observer. The existing `/up` check is separate; it is not proof of scheduled billing work.

| Lane | What `ok` proves | What it doesn't prove |
| --- | --- | --- |
| `scheduler` | The foreground schedule loop reached its final canary within 180s. | That every earlier event succeeded. |
| `renewals` | The registered period-application command completed with exit code 0 within 180s. This lane is always required, including when enrollment of new operations is OFF. | That every account has the correct individual entitlement, or that there were any due renewals. |
| `paid_expiry` | When expiry is enabled, the registered expiry reconciliation command completed with exit code 0 within 180s. | That there are no cases requiring operator review. Its existing batch and skip semantics are unchanged. |

A failed/overlap-skipped command does not refresh its marker. A later successful pass does. These are **freshness checks**, not an alert on each single failure or a proof that both commands succeeded in exactly the same pass. Laravel's runner exit code does not represent the success of every child; neither manual invocations nor reading the probe refresh any marker.

## Operational contract

- Default is **OFF**. No monitor token means no markers, no extra scheduled canary, no exposed health details and no network calls. Billing, backup, queue and enforcement settings are unchanged. When enabled, the only additional work in the scheduled process is best-effort metadata writes on a private **local** filesystem. A receiver, DNS, remote monitoring host or email provider is never on the billing path. Failed marker writes age out to an unhealthy probe.
- A valid authenticated probe uses only `Authorization: Bearer <dedicated-token>`. Return **200** when all required lanes are recent; **503** when a marker is absent, stale, malformed or in the future. Disabled expiry is explicitly `disabled` and is not a failure by itself. Missing/wrong credentials or a disabled probe return the same **404**. Responses are `no-store`; never include IDs, counts, names, dates, URLs, job output or credentials. No DB query or queue is needed to read markers.
- When paid expiry **should be ON**, require HTTP 200 **and** parsed `lanes.scheduler`, `lanes.renewals` and `lanes.paid_expiry` each equal to `ok`. Status 200 or `healthy: true` alone also permits intentionally disabled expiry. Match against the independently expected policy, not the response itself. A missing lane, invalid body, or `disabled` when `ok` is expected must not count as success. Prove that assertion on the isolated monitor before rollout.
- Markers live in `storage/framework/scheduler-heartbeat` on the backend, **outside the public directory**. Single scheduler-enabled origin only. Require the CLI and web workers to share the same persistent, private, local storage across releases with compatible ownership and synchronized clocks. Pin the monitor to that origin, not an arbitrary web replica. If billing tasks become distributed across scheduler nodes, don't enable this design unchanged: deploy node-aware monitoring or an independently verified aggregated store. Do not put the marker directory on a remote filesystem; a broken mount can stall a local write.
- A long-running or stuck foreground job can cause the end-of-pass probe to go stale; investigate that signal rather than labeling it a stopped machine. An overlap, slow batch, maintenance window, auth change, origin failure, local disk problem or clock jump can also cause a page. This probe does not establish backup, queue-worker, provider or per-customer health.

## Safe rollout (separate approval; none performed by the drill)

1. Deploy code with the token absent. Verify existing schedule and application endpoints are unchanged. Choose an independently hosted observer **and** approved destination/owner. Do not add an internal Laravel notification as the only reporter. Check that this observer can set authentication headers, validate JSON, detect an unreachable origin, de-duplicate incidents and send recovery notifications; ensure its own alert route is monitored.
2. Confirm the designated origin, read/write permissions of the private shared local storage, NTP, and normal upper duration of scheduled/backup tasks. Verify state still readable across a test release and no credential is logged. Generate a dedicated high-entropy secret (32 random bytes in lowercase hex) in the approved secret manager. Put it only in `SCHEDULER_MONITOR_TOKEN` on the app and the observer's encrypted HTTP header; never use an existing API/Forge/APP_KEY, URL/query parameter, screenshot, or repo file. Refresh cached configuration for the backend web and scheduler processes through the normal deploy procedure.
3. Arm only after seeing genuine successes from the actual scheduler, or set a bounded first-check deadline: **do not silently wait forever** for a first success. Example detector: poll every 30s from outside the app host, 3s request deadline; two consecutive failures open one incident, first good poll resolves it once. Expect exact HTTP 200 + `healthy:true` + the expected lanes. For Nakhoda's enabled paid-expiry policy require `paid_expiry:ok`; a status-only check cannot detect an unexpected policy disable. Treat auth/redirect/TLS/timeout/malformed/cached/non-JSON responses as unavailable, never “up”. Validate HTTPS certificates; don't follow redirects with credentials. Ensure origin/reverse proxy never serves an old healthy response.
4. Validate the *real* external route using a separate synthetic/staging monitor, not by stopping live scheduling or touching customer data. Record the incident opening, receipt by the agreed human channel, deduplication and recovery. From a last success, 180s stale + two 30s polls normally alerts in roughly 3–4 minutes before network/channel delays; use a 5-minute operational test target, not a customer SLA. Rate-limit repeat failures; honor planned maintenance windows.
5. On alert, check independent reachability and the three lane states; then review scheduler ticks, process health and the relevant job errors/locks. Do not run billing apply manually just to clear a red light; first verify the current ledger and idempotency policy. If the monitor is broken, repair its route, not customer data. To disable, mute/remove the external check first, unset the **monitor token only**, rebuild config, then verify 404. No rollback of billing settings is necessary.

## Reproduce privately

Use a temporary clean checkout with the pinned backend dependencies, PHP 8.4 and Python 3. No dotenv files, real tokens, provider calls or outside recipients. From the repository root:

```sh
python3 tools/ops/scheduler-heartbeat-drill.py
python3 tools/ops/scheduler-heartbeat-drill.py --scale 12
PYTHONDONTWRITEBYTECODE=1 python3 -m unittest discover -s tools/ops -p test_scheduler_observer.py
```

The drill refuses dotenv files, creates a fresh SQLite database, file cache/storage, loopback Laravel HTTP server, a real Artisan scheduler source and two other local processes (observer and alert sink). It authenticates with a random throwaway token. Only the source scheduler is stopped; the observer sees stale lanes through the still-live API, opens one incident, receives one recovery after a real successful resume and discards replay. The time scale is **only** a fixture mechanism; at 1× it uses the real 180-second deadline, with a safe synthetic day to avoid daily/weekly external jobs. No change to the running app, hosting configuration, no off-host outage or real inbox/pager test. The fixture observer/sink intentionally keep state in memory, are not deployable monitoring services and are not proof of persistent production alert routing. Incoming malformed responses/network errors and lost acknowledgement handling are separately covered in fixture contract tests. The full backend test path covers independent lane failure, missing/future/corrupt markers, unreadable storage, expiry OFF and skip/overlap.

### Result on 17 Dec 2026 (main baseline 73bf002)

- Wall-clock, local HTTP: after only the test scheduler stopped, the independent receiver received one DOWN after **209.533 s**. After a real scheduler pass resumed, one RECOVERY arrived after **27.318 s**. No duplicate notifications. Independent wall-clock replay produced **209.397 s** and **27.456 s**, also no duplicates.
- A 12× test-clock run also broke only the renewal lane in the disposable SQLite fixture: the actual period command failed; the probe returned **503** with scheduler and paid-expiry fresh and renewals stale. With the local observer and receiver stopped, fixing only the synthetic schema and rerunning scheduling restored all lanes. No customer data, production credential, real monitoring account or external network recipient.
- Full Laravel unit/feature regression: **1,376 passed / 6,438 assertions**, including 5 dedicated tests / 50 assertions. Two isolated observer contract tests passed (malformed response, network outage, retry/recovery).
- These are local results from different processes on one Mac. They do not establish production network independence, real pager delivery or a contractual detection time.
