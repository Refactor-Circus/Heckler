# Standards Feedback

Every time work has to break a standard, add a row. `/ring-master-discover-standards` reads this log, so changes to the shared standards are based on evidence.

| Date | Spec | Standard | Deviation | Why |
| --- | --- | --- | --- | --- |
| 2026-12-18 | 2026-12-18-1309-heckler-v1-capture-triage-file-and-sync | data/value-objects | Tracker values, `IssueBody`, `ScanResult`, `TriageDecision` are `final readonly` classes in `Values/` (Triage: `Data/`), not `public private(set)` in `Data/`. | The spec names those folders and immutable values; fluent `IssueBody` returns new instances. |
| 2026-12-18 | 2026-12-18-1309-heckler-v1-capture-triage-file-and-sync | actions/actions-events | Starting/finished events carry ids, the reference, enums and counts, never the Data object or model. | Spec AC 25 forbids report text and reporter identity in event properties. |
| 2026-12-18 | 2026-12-18-1309-heckler-v1-capture-triage-file-and-sync | actions/actions-events | `StoreAttachmentsAction`, `FileReportAction`, `DismissReportAction`, `RetryReportAction`, `SyncIssueAction`, `ApplyIssueSnapshotAction` take models, ids or scalars, not Data objects. | Signatures fixed by spec AC 21–23, 66; all but Dismiss/Retry are internal. |
| 2026-12-18 | 2026-12-18-1309-heckler-v1-capture-triage-file-and-sync | actions/actions-events | `ExportReporterAction` (a read) has a starting/finished event pair. | ArchTest requires one; an access request (GDPR Art. 15) should be audited. |
| 2026-12-18 | 2026-12-18-1309-heckler-v1-capture-triage-file-and-sync | models/models | Attachment files are deleted in an overridden `pruneAll()` and `purge()`, not `pruning()`. | `MassPrunable` never calls `pruning()` (as Impex does). |
| 2026-12-18 | 2026-12-18-1309-heckler-v1-capture-triage-file-and-sync | http/request-persist | The attachment download request streams the file without an action. | A read of a stored file; nothing to persist or audit beyond access. |
| 2026-12-18 | 2026-12-18-1309-heckler-v1-capture-triage-file-and-sync | http/resources | `ReportResource` has two field sets (owner, `withInternals()` for view-any). | Spec AC 28 requires the owner never sees internals. |
| 2026-12-18 | 2026-12-18-1803-keen-4-history-and-redaction | architecture/service-providers | History is served by calling `Keen::historyRoutes('heckler')` in the package's routes file and `Keen::historyTools('heckler')` in its server's `createContext()`, not by a `loadHistoryRoutes()` base helper. | The standard names `loadHistoryRoutes()`, which neither Keystone nor Keen 4 provides; Keen 4's UPGRADE guide prescribes the calls used. The standard is stale. |
