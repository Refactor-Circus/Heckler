# Standards for Keen 4 history and redaction

| Standard | File | Source | Why it applies |
| --- | --- | --- | --- |
| architecture/dependencies | vendor/refactor-circus/standards/standards/architecture/dependencies.md | refactor-circus/standards@dev-main | Keen is the history package Heckler requires; `^4.0` (AC 1). |
| architecture/configuration | vendor/refactor-circus/standards/standards/architecture/configuration.md | refactor-circus/standards@dev-main | New `keen` section with a banner, strict boolean flags, safe defaults (AC 2). |
| architecture/service-providers | vendor/refactor-circus/standards/standards/architecture/service-providers.md | refactor-circus/standards@dev-main | Audit hooks and history rule in the provider (AC 6, 7). Its `loadHistoryRoutes()` mention is stale (standards-feedback). |
| http/routes | vendor/refactor-circus/standards/standards/http/routes.md | refactor-circus/standards@dev-main | History route in Heckler's own group, `heckler.history.index` (AC 3, 4). |
| http/authorization | vendor/refactor-circus/standards/standards/http/authorization.md | refactor-circus/standards@dev-main | Heckler's history rule still decides; guests refused (AC 8). |
| testing/test-layers | vendor/refactor-circus/standards/standards/testing/test-layers.md | refactor-circus/standards@dev-main | Jira driver on `Http::fake`, no stray requests (AC 9–12). |
