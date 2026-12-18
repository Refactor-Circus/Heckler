# References

| Location | Relevance | Pattern to borrow |
| --- | --- | --- |
| `Keen--2026-12-18-1750-history-is-opt-in-per-package/UPGRADE.md` "Upgrading to 4.0 from 3.x" | The change being adopted | Strict `filter_var` flags; `Keen::historyRoutes()` in the routes file; `$this->tools = [...self::TOOLS, ...Keen::historyTools()]` in `createContext()`; `redact()` → `redactFor()` |
| `Keen--…/src/Keen.php` `servesHistory()`, `historyRoutes()`, `historyTools()` | Exact behaviour under test | `=== true` read; route named `history.index` with `defaults('package', key)` |
| `Keen--…/src/Audit/AuditHooks.php` `redactFor()`, `redactedFor()` | Scoped redaction | Assert with `redactedFor(ReportModel::class)` vs `redacted()` |
| `tests/Feature/Report/LogsTest.php` | AC 25 capture technique | `MessageLogged` listener, Heckler `*Event` listener, `Queue::createPayloadUsing` |
| `tests/Feature/Tracker/JiraTrackerTest.php` | AC 53 | `fakeJira()`, `apiRequests()` |
| `tests/Feature/Sync/WebhookSyncTest.php` | AC 25 sync flow | `deliverJiraWebhook()`, `syncedReport()` |
