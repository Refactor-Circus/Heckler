import createClient, { type Client, type ClientOptions } from 'openapi-fetch';

// `tsc` emits no output for the generated `schema.d.ts`, so the import goes
// through `../src/` and resolves the same way from `src/` and from `dist/`.
import type { components, paths } from '../src/schema.js';

export type { components, paths } from '../src/schema.js';

/** A typed fetch client for Heckler's JSON API. */
export type HecklerClient = Client<paths>;

/**
 * A feedback report, as `heckler.reports.*` answer it: the sender's fields
 * always, the inbox's (status, triage, issue, age) for `view-any` holders.
 */
export type Report = components['schemas']['ReportResource'];

/** A screenshot attached to a report. */
export type Attachment = NonNullable<Report['attachments']>[number];

/** The status a sender is shown. */
export type PublicStatus = components['schemas']['PublicStatus'];

/** The internal status, for the inbox. */
export type ReportStatus = components['schemas']['ReportStatus'];

/** What `heckler.reports.store` takes as JSON. */
export type SendFeedback = components['schemas']['StoreReportRequest'];

/** The overrides `heckler.reports.approve` takes. */
export type ApproveReport = components['schemas']['ApproveReportRequest'];

/** What `heckler.reports.dismiss` takes. */
export type DismissReport = components['schemas']['DismissReportRequest'];

/** The public statuses, in the order a report moves through them. */
export const PUBLIC_STATUSES: readonly PublicStatus[] = ['received', 'under_review', 'planned', 'in_progress', 'completed', 'closed'] as const satisfies readonly PublicStatus[];

/**
 * Create a client for Heckler's JSON API.
 *
 * `baseUrl` is the host's `heckler.routes.prefix` URL, for example
 * `https://app.test/api/heckler`: the client assumes no prefix.
 */
export function createHecklerClient(options: ClientOptions & { baseUrl: string }): HecklerClient {
  return createClient<paths>(options);
}
