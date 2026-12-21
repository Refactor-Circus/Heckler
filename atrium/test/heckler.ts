import type { AtriumIntegrationScreenData } from '@refactor-circus/atrium'
import { mockPackageApi, type PackageCall } from '@refactor-circus/atrium/testing'
import type { HecklerOptions, Report } from '../src/components/api'

/*
 * Payloads for the Heckler suites, typed against Heckler's generated schema
 * (`client/src/schema.d.ts`), and the `atrium.screens.show` answer each
 * Heckler page and the widget ask for.
 */

/** A report as its sender sees it. */
export function sent(overrides: Partial<Report> = {}): Report {
  return {
    reference: 'FR-01JFEEDBACK0001',
    type: 'bug',
    message: 'The export button does nothing on the orders page.',
    page: '/orders',
    public_status: 'under_review',
    public_note: null,
    submitted_at: '2026-12-17T10:00:00+00:00',
    contact_consent: false,
    attachments: [],
    ...overrides
  }
}

/** A report as a `view-any` holder sees it, with the inbox's fields. */
export function inboxed(overrides: Partial<Report> = {}): Report {
  return sent({
    status: 'awaiting_review',
    suggested_type: 'bug',
    sentiment: 'negative',
    priority: 'high',
    flag: null,
    summary: 'Export button on orders does nothing',
    reasoning: 'A reproducible defect with clear steps.',
    decision: { outcome: 'new', duplicate_of: null, related_to: null, by: 'triage' },
    redactions: 1,
    surface: 'api',
    server: null,
    metadata: null,
    attempts: 1,
    last_error: null,
    outcome: null,
    tracker: 'jira',
    issue_key: null,
    issue_url: null,
    related_key: null,
    issue_state: null,
    issue_resolution: null,
    reporter: { type: 'user', id: '7' },
    organization: null,
    reviewed_by: null,
    reviewed_at: null,
    triaged_at: '2026-12-17T10:01:00+00:00',
    filed_at: null,
    resolved_at: null,
    synced_at: null,
    age_hours: 30,
    overdue: false,
    ...overrides
  })
}

/** A cursor page, as `heckler.reports.index` answers. */
export function page<T>(data: T[], next: string | null = null): { data: T[], links: { first: null, last: null, prev: null, next: null }, meta: { path: string, per_page: number, next_cursor: string | null, prev_cursor: null } } {
  return { data, links: { first: null, last: null, prev: null, next: null }, meta: { path: '/api/heckler/reports', per_page: 25, next_cursor: next, prev_cursor: null } }
}

/** Mocks Heckler's API loosely: suites answer with the fixtures above. */
export function mockHeckler(routes: Record<string, unknown>): PackageCall[] {
  return mockPackageApi('heckler', routes as never)
}

/** The calls a mocked API received for one route. */
export function callsTo(calls: readonly PackageCall[], method: string, route: string): PackageCall[] {
  return calls.filter(call => call.method === method && call.route === route)
}

const SCREENS: Record<string, ['list' | 'detail', string]> = {
  'heckler.reports': ['list', '/heckler/reports'],
  'heckler.report': ['detail', '/heckler/reports/:report']
}

/** The options the `heckler.reports` screen carries, as integration.json's defaults give them. */
export function options(overrides: Partial<HecklerOptions> = {}): HecklerOptions {
  return {
    types: { bug: 'Bug', idea: 'Idea', question: 'Question', praise: 'Praise', other: 'Other' },
    default_type: 'other',
    message_min_length: 10,
    message_max_length: 5000,
    attachments: false,
    max_files: 3,
    ...overrides
  }
}

/** The Heckler screen `atrium.screens.show` would answer for `path` (`/screens/heckler.report`). */
export function screenFor(path: string, record: unknown, screenOptions: HecklerOptions = options()): { data: AtriumIntegrationScreenData } {
  const key = decodeURIComponent(path.replace(/^\/screens\//, ''))
  const [kind, route] = SCREENS[key] ?? ['list', '/heckler/reports']

  return {
    data: {
      key,
      kind,
      path: route,
      subject_type: null,
      record: typeof record === 'string' ? record : null,
      open_tab: 'overview',
      tabs: [{ key: 'overview', label: 'Overview', icon: null, built_in: true, component: null }],
      sections: { 'header.actions': [], 'before': [], 'after': [], 'aside': [] },
      rows: {},
      ...(key === 'heckler.reports' ? { options: screenOptions as never } : {})
    }
  }
}
