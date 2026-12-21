# Standards for Heckler v1

| Standard | File | Source | Why it applies |
| --- | --- | --- | --- |
| architecture/dependencies | vendor/refactor-circus/standards/standards/architecture/dependencies.md | refactor-circus/standards@dev-main | Requires Keystone, Keen, Cortex, Impex; `heckler.{integration}.enabled` switches; no Pennant, Foundry or `class_exists()` (AC 1). |
| architecture/domain-modules | vendor/refactor-circus/standards/standards/architecture/domain-modules.md | refactor-circus/standards@dev-main | Five domains with their providers, boundaries enforced by ArchTest (AC 3, 4). |
| architecture/service-providers | vendor/refactor-circus/standards/standards/architecture/service-providers.md | refactor-circus/standards@dev-main | `PackageServiceProvider`, publish tags, strict flags (AC 2). |
| architecture/configuration | vendor/refactor-circus/standards/standards/architecture/configuration.md | refactor-circus/standards@dev-main | One banner-documented config, safe defaults, fail fast (AC 80, 81). |
| architecture/container-bindings | vendor/refactor-circus/standards/standards/architecture/container-bindings.md | refactor-circus/standards@dev-main | `Tracker` contract returning plain values, manager singleton, per-run search tool, per-call hooks (AC 40, 46–50, 88). |
| architecture/naming | vendor/refactor-circus/standards/standards/architecture/naming.md | refactor-circus/standards@dev-main | `{Verb}{Entity}Action`, `{Entity}Model`, `*ActionEvent`, `*-tool` (all). |
| architecture/public-api | vendor/refactor-circus/standards/standards/architecture/public-api.md | refactor-circus/standards@dev-main | Facade hooks and the tracker contract with its capabilities; CHANGELOG (AC 46, 88, 91). |
| actions/actions-events | vendor/refactor-circus/standards/standards/actions/actions-events.md | refactor-circus/standards@dev-main | Every action dispatches its starting and finished events; Keen audits them (AC 13, 18, 21–24, 66, 73). |
| actions/domain-guards | vendor/refactor-circus/standards/standards/actions/domain-guards.md | refactor-circus/standards@dev-main | Rate, repeat, link and status guards as `ValidationException` keyed by field (AC 14, 18, 22, 23). |
| data/data-objects | vendor/refactor-circus/standards/standards/data/data-objects.md | refactor-circus/standards@dev-main | `SubmitReportData`, `ApproveReportData` with `rules()` (AC 13, 18). |
| data/value-objects | vendor/refactor-circus/standards/standards/data/value-objects.md | refactor-circus/standards@dev-main | Tracker values, `IssueBody`, `TriageDecision`, `ScanResult` (AC 42, 47, 49). |
| errors/exceptions | vendor/refactor-circus/standards/standards/errors/exceptions.md | refactor-circus/standards@dev-main | `HecklerException` base; tracker exceptions wrap vendor errors (AC 48). |
| http/routes | vendor/refactor-circus/standards/standards/http/routes.md | refactor-circus/standards@dev-main | One config-driven group, `heckler.*` names, `{report:reference}` (AC 26–31). |
| http/request-persist | vendor/refactor-circus/standards/standards/http/request-persist.md | refactor-circus/standards@dev-main | One request per operation with `persist()`; one-line controllers (AC 26–30). |
| http/authorization | vendor/refactor-circus/standards/standards/http/authorization.md | refactor-circus/standards@dev-main | `ReportPolicy` through abilities; history rule; strangers get 404 (AC 28, 82, 83). |
| http/resources | vendor/refactor-circus/standards/standards/http/resources.md | refactor-circus/standards@dev-main | `ReportResource` with owner and `view-any` field sets (AC 26–28). |
| models/models | vendor/refactor-circus/standards/standards/models/models.md | refactor-circus/standards@dev-main | `ReportModel`, `AttachmentModel` with `Tables`, connection, policies, docblocks (AC 5, 8). |
| models/migrations | vendor/refactor-circus/standards/standards/models/migrations.md | refactor-circus/standards@dev-main | One migration through `Tables` and `getConnection()` (AC 9). |
| models/lifecycle-events | vendor/refactor-circus/standards/standards/models/lifecycle-events.md | refactor-circus/standards@dev-main | `{Model}{Hook}Event` for each model hook (AC 5, 8). |
| models/stored-identifiers | vendor/refactor-circus/standards/standards/models/stored-identifiers.md | refactor-circus/standards@dev-main | `reference` is public; ULID and `idempotency_key` never exposed; plain morphs (AC 5, 28). |
| testing/test-layers | vendor/refactor-circus/standards/standards/testing/test-layers.md | refactor-circus/standards@dev-main | Drivers on `Http::fake`, pipeline on fakes, signed fixtures, routes by name (AC 92, 93). |
| testing/arch-tests | vendor/refactor-circus/standards/standards/testing/arch-tests.md | refactor-circus/standards@dev-main | Boundaries, requirement list, no literal tables, no default connection (AC 4, 9, 93). |
