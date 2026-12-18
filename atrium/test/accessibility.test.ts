import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { VueWrapper } from '@vue/test-utils'
import HecklerSend from '../src/components/HecklerSend.vue'
import ReportPage from '../src/pages/reports/[report].vue'
import ReportsPage from '../src/pages/reports/index.vue'
import { clearAtriumData, mockAtriumApi, mountIntegration, reply, resetPackageApis, settle, useRouter, type PackageCall } from '@refactor-circus/atrium/testing'
import { axeViolations, press, tabbables } from './a11y'
import { inboxed, mockHeckler, options, page, screenFor, sent } from './heckler'

/*
 * WCAG 2.2 AA (criterion 87): axe-core finds nothing at the wcag2a, wcag2aa,
 * wcag21a, wcag21aa and wcag22aa tags on the widget and on both screens, in
 * each of their states; status is said in words; every screen has its
 * polite live region; and a dialog takes focus, closes on Esc and gives
 * focus back to the button that opened it.
 *
 * axe-core in happy-dom has no layout: contrast (1.4.3, 1.4.11), target
 * size (2.5.8), reflow (1.4.10), text spacing (1.4.12) and focus not
 * obscured (2.4.11) are checked by hand; build.md lists them.
 */

const { api } = vi.hoisted(() => ({
  api: vi.fn<(path: string, options?: { query?: Record<string, unknown> }) => Promise<unknown>>()
}))

mockAtriumApi(api)

let mounted: VueWrapper | null = null

beforeEach(() => {
  clearAtriumData()
  api.mockReset()
  api.mockImplementation(async (path, query) => screenFor(path, query?.query?.record, options({ attachments: true })))
})

afterEach(async () => {
  mounted?.unmount()
  mounted = null
  resetPackageApis()
  await useRouter().replace('/')
})

async function mount(component: unknown, route: string): Promise<VueWrapper> {
  mounted = await mountIntegration(component, 'heckler', { route, attachTo: document.body, props: component === HecklerSend ? { data: {}, settings: {} } : {} })
  await settle()

  return mounted
}

describe('axe-core at WCAG 2.2 AA', () => {
  it('finds nothing on the widget, blank, with screenshots on', async () => {
    const wrapper = await mount(HecklerSend, '/')

    expect(wrapper.find('[data-testid="heckler-send-screenshots"]').exists()).toBe(true)
    expect(await axeViolations(wrapper.element as Element)).toEqual([])
  })

  it('finds nothing on the widget showing its errors', async () => {
    mockHeckler({ 'POST /reports': reply(422, { message: 'Invalid.', errors: { type: ['The selected type is invalid.'], attachments: ['Choose at most 3 screenshots.'] } }) })
    const wrapper = await mount(HecklerSend, '/')

    await wrapper.find('[data-testid="heckler-send-form"]').trigger('submit')
    await settle()
    expect(wrapper.text()).toContain('Write at least 10 characters')
    expect(await axeViolations(wrapper.element as Element)).toEqual([])

    const textarea = wrapper.find('textarea').element as HTMLTextAreaElement

    textarea.value = 'The export button does nothing.'
    textarea.dispatchEvent(new Event('input', { bubbles: true }))
    await wrapper.find('[data-testid="heckler-send-form"]').trigger('submit')
    await settle()
    expect(wrapper.text()).toContain('The selected type is invalid.')
    expect(wrapper.text()).toContain('Choose at most 3 screenshots.')
    expect(await axeViolations(wrapper.element as Element)).toEqual([])
  })

  it('finds nothing on the widget once sent', async () => {
    mockHeckler({ 'POST /reports': reply(201, { data: sent() }) })
    const wrapper = await mount(HecklerSend, '/')
    const textarea = wrapper.find('textarea').element as HTMLTextAreaElement

    textarea.value = 'The export button does nothing.'
    textarea.dispatchEvent(new Event('input', { bubbles: true }))
    await wrapper.find('[data-testid="heckler-send-form"]').trigger('submit')
    await settle()

    expect(wrapper.find('[data-testid="heckler-send-sent"]').exists()).toBe(true)
    expect(await axeViolations(wrapper.element as Element)).toEqual([])
  })

  it('finds nothing on the inbox', async () => {
    mockHeckler({ 'GET /reports': page([inboxed(), inboxed({ reference: 'FR-OLD', status: 'flagged', flag: 'abuse', overdue: true, age_hours: 90 })]) })
    const wrapper = await mount(ReportsPage, '/heckler/reports')

    expect(wrapper.find('[data-testid="heckler-inbox"]').exists()).toBe(true)
    expect(await axeViolations(document.body)).toEqual([])
  })

  it('finds nothing on My reports', async () => {
    mockHeckler({ 'GET /reports': (call: PackageCall) => call.query.all === '1' ? reply(403) : page([sent(), sent({ reference: 'FR-2', public_status: 'completed' })]) })
    const wrapper = await mount(ReportsPage, '/heckler/reports')

    expect(wrapper.find('[data-testid="heckler-mine"]').exists()).toBe(true)
    expect(await axeViolations(document.body)).toEqual([])
  })

  it('finds nothing on a report as its sender sees it', async () => {
    mockHeckler({ 'GET /reports/{report}': { data: sent({ public_note: 'Fixed in the next release.', attachments: [{ id: '01J', name: 'screen.png', mime: 'image/png', size: 1200, scan_status: 'clean' }] }) } })
    const wrapper = await mount(ReportPage, '/heckler/reports/FR-01JFEEDBACK0001')

    expect(wrapper.find('[data-testid="heckler-report-consent"]').exists()).toBe(true)
    expect(await axeViolations(document.body)).toEqual([])
  })

  it('finds nothing on a report as a reviewer sees it, nor in its open dialog', async () => {
    mockHeckler({ 'GET /reports/{report}': { data: inboxed({ issue_key: 'PROJ-1', issue_url: 'https://example.test/PROJ-1', overdue: true, last_error: 'Rate limited' }) } })
    const wrapper = await mount(ReportPage, '/heckler/reports/FR-01JFEEDBACK0001')

    expect(wrapper.find('[data-testid="heckler-report-triage"]').exists()).toBe(true)
    expect(await axeViolations(document.body)).toEqual([])

    await wrapper.find('[data-testid="heckler-report-approve"]').trigger('click')
    await settle()

    expect(document.querySelector('[role="dialog"]')).not.toBeNull()
    expect(await axeViolations(document.querySelector('[role="dialog"]')!)).toEqual([])
  })
})

describe('status in words, and the live region', () => {
  it('says every status and the overdue badge in text, not only colour', async () => {
    mockHeckler({ 'GET /reports': page([inboxed({ reference: 'FR-OLD', overdue: true })]) })
    const wrapper = await mount(ReportsPage, '/heckler/reports')

    expect(wrapper.find('[data-testid="heckler-overdue-FR-OLD"]').text()).toBe('Overdue')
    expect(wrapper.find('[data-testid="heckler-inbox"]').text()).toContain('Awaiting review')
  })

  it.each([
    ['the widget', HecklerSend, '/'],
    ['the reports screen', ReportsPage, '/heckler/reports'],
    ['the report screen', ReportPage, '/heckler/reports/FR-01JFEEDBACK0001']
  ])('gives %s a polite live region', async (_, component, route) => {
    mockHeckler({ 'GET /reports': page([]), 'GET /reports/{report}': { data: sent() } })
    const wrapper = await mount(component, route)
    const region = wrapper.find('[data-testid="heckler-live"]')

    expect(region.attributes('role')).toBe('status')
    expect(region.attributes('aria-live')).toBe('polite')
  })
})

describe('dialogs', () => {
  it('take focus, close on Esc and give focus back to the button that opened them', async () => {
    mockHeckler({ 'GET /reports/{report}': { data: inboxed() } })
    const wrapper = await mount(ReportPage, '/heckler/reports/FR-01JFEEDBACK0001')
    const trigger = wrapper.find('[data-testid="heckler-report-dismiss"]').element as HTMLButtonElement

    await press(trigger, 'Enter')
    await settle()

    const dialog = document.querySelector<HTMLElement>('[role="dialog"]')!

    expect(dialog).not.toBeNull()
    expect(dialog.contains(document.activeElement)).toBe(true)
    expect(tabbables(dialog).length).toBeGreaterThan(0)

    await press(document.activeElement as HTMLElement, 'Escape')
    await settle()
    await new Promise(resolve => setTimeout(resolve, 50))

    expect(document.querySelector('[role="dialog"]')).toBeNull()
    expect(document.activeElement).toBe(trigger)
  })
})
