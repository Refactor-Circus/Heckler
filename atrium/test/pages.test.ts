import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { VueWrapper } from '@vue/test-utils'
import ReportPage from '../src/pages/reports/[report].vue'
import ReportsPage from '../src/pages/reports/index.vue'
import { chooseOption, clearAtriumData, expectAccessible, hasTableRow, isChecked, mockAtriumApi, mountIntegration, reply, resetPackageApis, settle, tableCellText, tableHeaders, tableRow, toggle, type PackageCall, useRouter } from '@refactor-circus/atrium/testing'
import { callsTo, inboxed, mockHeckler, page, screenFor, sent } from './heckler'

/*
 * Heckler's two screens (criterion 86), each against the API it calls: the
 * Feedback screen (the inbox for `view-any`, else "My reports") and one
 * report (the sender's view, or the reviewer's with triage and review).
 */

const { api } = vi.hoisted(() => ({
  api: vi.fn<(path: string, options?: { query?: Record<string, unknown> }) => Promise<unknown>>()
}))

mockAtriumApi(api)

let mounted: VueWrapper | null = null

beforeEach(() => {
  clearAtriumData()
  api.mockReset()
  api.mockImplementation(async (path, options) => screenFor(path, options?.query?.record))
})

afterEach(async () => {
  mounted?.unmount()
  mounted = null
  resetPackageApis()
  await useRouter().replace('/')
})

async function mountReports(): Promise<VueWrapper> {
  mounted = await mountIntegration(ReportsPage, 'heckler', { route: '/heckler/reports', attachTo: document.body })
  await settle()

  return mounted
}

async function mountReport(reference = 'FR-01JFEEDBACK0001'): Promise<VueWrapper> {
  mounted = await mountIntegration(ReportPage, 'heckler', { route: `/heckler/reports/${reference}`, attachTo: document.body })
  await settle()

  return mounted
}

function live(wrapper: VueWrapper): string {
  return wrapper.find('[data-testid="heckler-live"]').text()
}

const OVERDUE = inboxed({ reference: 'FR-OLD', status: 'flagged', flag: 'spam', priority: null, age_hours: 80, overdue: true, summary: null })
const FRESH = inboxed({ reference: 'FR-NEW' })

describe('the heckler.reports screen, for view-any holders', () => {
  it('lists every report with its status, priority, age and an overdue badge in words', async () => {
    const calls = mockHeckler({ 'GET /reports': page([FRESH, OVERDUE]) })
    const wrapper = await mountReports()

    expect(callsTo(calls, 'GET', '/reports')[0]?.query).toEqual({ all: '1' })
    expect(wrapper.find('[data-testid="heckler-inbox-header"]').text()).toContain('Feedback inbox')
    expect(tableHeaders(wrapper, 'heckler-inbox')).toEqual(expect.arrayContaining(['Reference', 'Status', 'Priority', 'Age']))

    const fresh = tableRow(wrapper, 'heckler-report-row-FR-NEW')
    const old = tableRow(wrapper, 'heckler-report-row-FR-OLD')

    expect(tableCellText(fresh, 'Status')).toBe('Awaiting review')
    expect(tableCellText(fresh, 'Priority')).toBe('High')
    expect(tableCellText(fresh, 'Age')).toBe('30 h')
    expect(tableCellText(old, 'Status')).toContain('Flagged')
    expect(tableCellText(old, 'Status')).toContain('spam')
    expect(tableCellText(old, 'Age')).toBe('3 d Overdue')
    expect(wrapper.find('[data-testid="heckler-overdue-FR-NEW"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="heckler-report-row-FR-NEW"]').attributes('href')).toBe('/heckler/reports/FR-NEW')

    await expectAccessible(wrapper)
  })

  it('filters by status, type, priority and overdue', async () => {
    const calls = mockHeckler({ 'GET /reports': page([FRESH]) })
    const wrapper = await mountReports()

    await chooseOption(wrapper, 'heckler-filter-status', 'flagged')
    await chooseOption(wrapper, 'heckler-filter-type', 'bug')
    await chooseOption(wrapper, 'heckler-filter-priority', 'urgent')
    await toggle(wrapper, 'heckler-filter-overdue')
    await settle()

    expect(callsTo(calls, 'GET', '/reports').at(-1)?.query).toEqual({ all: '1', status: 'flagged', type: 'bug', priority: 'urgent', overdue: '1' })

    await expectAccessible(wrapper)
  })

  it('approves the selected reports, saying what was done and what was refused', async () => {
    const calls = mockHeckler({
      'GET /reports': page([FRESH, OVERDUE]),
      'POST /reports/{report}/approve': (call: PackageCall) => call.path.includes('FR-OLD') ? reply(403, { message: 'This action is unauthorized.' }) : reply(202, { data: FRESH })
    })
    const wrapper = await mountReports()

    await toggle(wrapper, 'heckler-select-FR-NEW')
    await toggle(wrapper, 'heckler-select-FR-OLD')
    expect(wrapper.find('[data-testid="heckler-selected"]').text()).toBe('2 selected')

    await wrapper.find('[data-testid="heckler-approve-selected"]').trigger('click')
    await settle()

    expect(callsTo(calls, 'POST', '/reports/{report}/approve').map(call => call.path)).toEqual(['/reports/FR-NEW/approve', '/reports/FR-OLD/approve'])
    expect(wrapper.find('[data-testid="heckler-bulk-outcome"]').text()).toBe('Approved 1 report for filing. These could not be: FR-OLD (You may not review reports.).')
    expect(live(wrapper)).toContain('FR-OLD (You may not review reports.)')

    await expectAccessible(wrapper)
  })

  it('dismisses the selected reports from a dialog, with the public note', async () => {
    const calls = mockHeckler({ 'GET /reports': page([FRESH]), 'POST /reports/{report}/dismiss': { data: inboxed({ status: 'dismissed' }) } })
    const wrapper = await mountReports()

    await toggle(wrapper, 'heckler-select-all')
    await wrapper.find('[data-testid="heckler-dismiss-selected"]').trigger('click')
    await settle()

    const note = document.querySelector<HTMLTextAreaElement>('[data-testid="heckler-bulk-dismiss-note"] textarea, textarea[data-testid="heckler-bulk-dismiss-note"]')!

    note.value = 'Thanks, this is how it is meant to work.'
    note.dispatchEvent(new Event('input', { bubbles: true }))
    document.querySelector<HTMLFormElement>('[data-testid="heckler-bulk-dismiss-form"]')!.requestSubmit()
    await settle()

    expect(callsTo(calls, 'POST', '/reports/{report}/dismiss')[0]?.body).toEqual({ public_note: 'Thanks, this is how it is meant to work.' })
    expect(wrapper.find('[data-testid="heckler-bulk-outcome"]').text()).toBe('Dismissed 1 report.')
    expect(document.querySelector('[data-testid="heckler-bulk-dismiss-form"]')).toBeNull()

    await expectAccessible(wrapper)
  })
})

describe('the heckler.reports screen, for everyone else', () => {
  it('falls back to My reports with their public statuses when the inbox is refused', async () => {
    const calls = mockHeckler({
      'GET /reports': (call: PackageCall) => call.query.all === '1' ? reply(403, { message: 'This action is unauthorized.' }) : page([sent(), sent({ reference: 'FR-DONE', public_status: 'completed', type: 'idea' })])
    })
    const wrapper = await mountReports()

    expect(callsTo(calls, 'GET', '/reports').map(call => call.query)).toEqual([{ all: '1' }, {}])
    expect(wrapper.find('[data-testid="heckler-mine-header"]').text()).toContain('My reports')
    expect(wrapper.find('[data-testid="heckler-mine-status-FR-01JFEEDBACK0001"]').text()).toBe('Under review')
    expect(wrapper.find('[data-testid="heckler-mine-status-FR-DONE"]').text()).toBe('Completed')
    expect(wrapper.find('[data-testid="heckler-mine-FR-DONE"]').text()).toContain('Idea')
    expect(wrapper.find('[data-testid="heckler-inbox-filters"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="heckler-bulk"]').exists()).toBe(false)
    expect(hasTableRow(wrapper, 'heckler-report-row-FR-DONE')).toBe(false)

    await expectAccessible(wrapper)
  })

  it('says so when nothing was sent', async () => {
    mockHeckler({ 'GET /reports': (call: PackageCall) => call.query.all === '1' ? reply(403) : page([]) })
    const wrapper = await mountReports()

    expect(wrapper.find('[data-testid="heckler-mine-empty"]').exists()).toBe(true)

    await expectAccessible(wrapper)
  })
})

describe('the heckler.report screen, for its sender', () => {
  it('shows their text, the public status and note, and no triage or review', async () => {
    mockHeckler({ 'GET /reports/{report}': { data: sent({ public_note: 'We are looking into it.' }) } })
    const wrapper = await mountReport()

    expect(wrapper.find('[data-testid="heckler-report-message"]').text()).toBe('The export button does nothing on the orders page.')
    expect(wrapper.find('[data-testid="heckler-report-status"]').text()).toBe('Under review')
    expect(wrapper.find('[data-testid="heckler-report-note"]').text()).toBe('We are looking into it.')
    expect(wrapper.find('[data-testid="heckler-report-triage"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="heckler-report-review"]').exists()).toBe(false)

    await expectAccessible(wrapper)
  })

  it('gives and withdraws consent, and says so', async () => {
    const calls = mockHeckler({
      'GET /reports/{report}': { data: sent() },
      'PATCH /reports/{report}/consent': (call: PackageCall) => ({ data: sent({ contact_consent: (call.body as { contact_consent: boolean }).contact_consent }) })
    })
    const wrapper = await mountReport()

    expect(isChecked(wrapper, 'heckler-report-consent')).toBe(false)

    await toggle(wrapper, 'heckler-report-consent')
    await settle()

    expect(callsTo(calls, 'PATCH', '/reports/{report}/consent')[0]?.body).toEqual({ contact_consent: true })
    expect(isChecked(wrapper, 'heckler-report-consent')).toBe(true)
    expect(live(wrapper)).toBe('You will be told when the status changes.')

    await expectAccessible(wrapper)
  })

  it('says a report it cannot see is not found', async () => {
    mockHeckler({ 'GET /reports/{report}': reply(404, { message: 'Not found.' }) })
    const wrapper = await mountReport('FR-NOPE')

    expect(wrapper.find('[data-testid="heckler-report-missing"]').text()).toContain('Report not found')

    await expectAccessible(wrapper)
  })
})

describe('the heckler.report screen, for reviewers', () => {
  const FILED = inboxed({ status: 'filed', issue_key: 'PROJ-42', issue_url: 'https://example.atlassian.net/browse/PROJ-42', overdue: true })

  it('shows the triage record, the overdue badge and the issue link', async () => {
    mockHeckler({ 'GET /reports/{report}': { data: FILED } })
    const wrapper = await mountReport()
    const triage = wrapper.find('[data-testid="heckler-report-triage"]').text()

    expect(triage).toContain('Filed')
    expect(triage).toContain('A reproducible defect with clear steps.')
    expect(triage).toContain('Export button on orders does nothing')
    expect(wrapper.find('[data-testid="heckler-report-overdue"]').text()).toBe('Overdue')
    expect(wrapper.find('[data-testid="heckler-report-issue-link"]').text()).toBe('PROJ-42')
    expect(wrapper.find('[data-testid="heckler-report-issue-link"]').attributes('href')).toBe('https://example.atlassian.net/browse/PROJ-42')
    expect(wrapper.find('[data-testid="heckler-report-consent-card"]').exists()).toBe(false)

    await expectAccessible(wrapper)
  })

  it('approves with only the overrides changed, from a dialog', async () => {
    const calls = mockHeckler({ 'GET /reports/{report}': { data: inboxed() }, 'POST /reports/{report}/approve': reply(202, { data: inboxed({ status: 'filing' }) }) })
    const wrapper = await mountReport()

    await wrapper.find('[data-testid="heckler-report-approve"]').trigger('click')
    await settle()

    const summary = document.querySelector<HTMLInputElement>('[data-testid="heckler-approve-summary"] input, input[data-testid="heckler-approve-summary"]')!

    summary.value = 'Export on orders is broken'
    summary.dispatchEvent(new Event('input', { bubbles: true }))
    document.querySelector<HTMLFormElement>('[data-testid="heckler-approve-form"]')!.requestSubmit()
    await settle()

    expect(callsTo(calls, 'POST', '/reports/{report}/approve')[0]?.body).toEqual({ summary: 'Export on orders is broken' })
    expect(wrapper.find('[data-testid="heckler-report-outcome"]').text()).toBe('FR-01JFEEDBACK0001 was approved and is being filed.')
    expect(live(wrapper)).toBe('FR-01JFEEDBACK0001 was approved and is being filed.')

    await expectAccessible(wrapper)
  })

  it('keeps the dialog open with the field error beside the field', async () => {
    mockHeckler({
      'GET /reports/{report}': { data: inboxed() },
      'POST /reports/{report}/approve': reply(422, { message: 'Invalid.', errors: { duplicate_of: ['The duplicate of field is required when decision is duplicate.'] } })
    })
    const wrapper = await mountReport()

    await wrapper.find('[data-testid="heckler-report-approve"]').trigger('click')
    await settle()
    document.querySelector<HTMLFormElement>('[data-testid="heckler-approve-form"]')!.requestSubmit()
    await settle()

    expect(document.querySelector('[data-testid="heckler-approve-form"]')).not.toBeNull()
    expect(live(wrapper)).toBe('The duplicate of field is required when decision is duplicate.')

    // The page behind the open dialog is hidden from assistive technology.
    await expectAccessible(document.querySelector('[role="dialog"]')!)
  })

  it('says a refusal in text', async () => {
    mockHeckler({ 'GET /reports/{report}': { data: inboxed({ status: 'failed' }) }, 'POST /reports/{report}/retry': reply(403, { message: 'This action is unauthorized.' }) })
    const wrapper = await mountReport()

    await wrapper.find('[data-testid="heckler-report-retry"]').trigger('click')
    await settle()

    expect(wrapper.find('[data-testid="heckler-report-outcome"]').text()).toBe('You may not review reports.')

    await expectAccessible(wrapper)
  })

  it('retries a failed report', async () => {
    const calls = mockHeckler({ 'GET /reports/{report}': { data: inboxed({ status: 'failed' }) }, 'POST /reports/{report}/retry': reply(202, { data: inboxed({ status: 'filing' }) }) })
    const wrapper = await mountReport()

    expect(wrapper.find('[data-testid="heckler-report-approve"]').attributes('disabled')).toBeUndefined()
    await wrapper.find('[data-testid="heckler-report-retry"]').trigger('click')
    await settle()

    expect(callsTo(calls, 'POST', '/reports/{report}/retry')).toHaveLength(1)
    expect(live(wrapper)).toBe('FR-01JFEEDBACK0001 was sent back through the pipeline.')

    await expectAccessible(wrapper)
  })

  it('dismisses with a reason and a public note, from a dialog', async () => {
    const calls = mockHeckler({ 'GET /reports/{report}': { data: inboxed() }, 'POST /reports/{report}/dismiss': { data: inboxed({ status: 'dismissed', public_status: 'closed', public_note: 'Works as designed.' }) } })
    const wrapper = await mountReport()

    await wrapper.find('[data-testid="heckler-report-dismiss"]').trigger('click')
    await settle()

    for (const [testid, value] of [['heckler-dismiss-reason', 'Not a defect'], ['heckler-dismiss-note', 'Works as designed.']] as const) {
      const field = document.querySelector<HTMLInputElement>(`[data-testid="${testid}"] input, [data-testid="${testid}"] textarea, input[data-testid="${testid}"], textarea[data-testid="${testid}"]`)!

      field.value = value
      field.dispatchEvent(new Event('input', { bubbles: true }))
    }

    document.querySelector<HTMLFormElement>('[data-testid="heckler-dismiss-form"]')!.requestSubmit()
    await settle()

    expect(callsTo(calls, 'POST', '/reports/{report}/dismiss')[0]?.body).toEqual({ reason: 'Not a defect', public_note: 'Works as designed.' })
    expect(wrapper.find('[data-testid="heckler-report-note"]').text()).toBe('Works as designed.')
    expect(wrapper.find('[data-testid="heckler-report-status"]').text()).toBe('Closed')

    await expectAccessible(wrapper)
  })
})
