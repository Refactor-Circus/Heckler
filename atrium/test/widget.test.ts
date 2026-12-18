import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { VueWrapper } from '@vue/test-utils'
import HecklerSend from '../src/components/HecklerSend.vue'
import HecklerSendAction from '../src/components/HecklerSendAction.vue'
import { useAtrium } from '@refactor-circus/atrium'
import { clearAtriumData, expectAccessible, isChecked, mockAtriumApi, mountIntegration, reply, resetPackageApis, settle, type PackageCall, withSetup } from '@refactor-circus/atrium/testing'
import { press, tabbables, type } from './a11y'
import { callsTo, mockHeckler, options, screenFor, sent } from './heckler'
import type { HecklerOptions } from '../src/components/api'

/*
 * The `heckler.send` widget (criteria 86, 87): the type, the message, the
 * consent checkbox (unticked, its purpose said), and the screenshot picker
 * only while attachments are on. It sends through `heckler.reports.store`
 * and says the outcome in text and through the polite live region.
 */

const { api } = vi.hoisted(() => ({
  api: vi.fn<(path: string, options?: { query?: Record<string, unknown> }) => Promise<unknown>>()
}))

mockAtriumApi(api)

let mounted: VueWrapper | null = null

async function mountWidget(screenOptions: Partial<HecklerOptions> = {}): Promise<VueWrapper> {
  api.mockImplementation(async (path, query) => screenFor(path, query?.query?.record, options(screenOptions)))

  mounted = await mountIntegration(HecklerSend, 'heckler', { attachTo: document.body, props: { data: {}, settings: {} }, route: '/dashboards/home' })
  await settle()

  return mounted
}

function checkedType(wrapper: VueWrapper): string | null {
  return wrapper.find('[data-testid="heckler-send-type"] [role="radio"][aria-checked="true"]').attributes('value') ?? null
}

function live(wrapper: VueWrapper): string {
  return wrapper.find('[data-testid="heckler-live"]').text()
}

function message(wrapper: VueWrapper): HTMLTextAreaElement {
  return wrapper.find('[data-testid="heckler-send-message"] textarea, textarea[data-testid="heckler-send-message"]').element as HTMLTextAreaElement
}

beforeEach(() => {
  clearAtriumData()
  api.mockReset()
})

afterEach(() => {
  mounted?.unmount()
  mounted = null
  resetPackageApis()
})

describe('registration', () => {
  it('registers the widget under heckler.send', async () => {
    const atrium = await withSetup(() => useAtrium())

    expect(atrium.widgets.get('heckler.send')).toBe(HecklerSend)
  })

  it('registers the shell action under heckler.send', async () => {
    const atrium = await withSetup(() => useAtrium())

    expect(atrium.shellActions.get('heckler.send')).toBe(HecklerSendAction)
  })
})

describe('the heckler.send widget', () => {
  it('asks for the type, the message and the consent, unticked with its purpose said', async () => {
    const wrapper = await mountWidget()

    expect(wrapper.find('legend').text()).toBe('What kind of feedback is it?')
    expect(wrapper.findAll('[data-testid="heckler-send-type"] [role="radio"]').map(radio => radio.attributes('value'))).toEqual(['bug', 'idea', 'question', 'praise', 'other'])
    expect(checkedType(wrapper)).toBe('other')
    expect(wrapper.find(`label[for="${message(wrapper).id}"]`).text()).toBe('Your message')
    expect(isChecked(wrapper, 'heckler-send-consent')).toBe(false)
    expect(wrapper.text()).toContain('Tell me when the status of this report changes')
    expect(wrapper.text()).toContain('We use your account\'s contact details only for these updates')
    expect(wrapper.find('[data-testid="heckler-send-screenshots"]').exists()).toBe(false)

    await expectAccessible(wrapper)
  })

  it('offers a screenshot picker only while attachments are on', async () => {
    const wrapper = await mountWidget({ attachments: true, max_files: 2 })
    const picker = wrapper.find('[data-testid="heckler-send-screenshots"]')
    const input = (picker.element.tagName === 'INPUT' ? picker.element : picker.element.querySelector('input')) as HTMLInputElement

    expect(input.type).toBe('file')
    expect(input.accept).toBe('image/png,image/jpeg,image/webp')
    expect(wrapper.find(`label[for="${input.id}"]`).text()).toBe('Screenshots (optional)')
    expect(wrapper.text()).toContain('Up to 2 PNG, JPEG or WebP images.')

    await expectAccessible(wrapper)
  })

  it('sends the type, message, consent and page, then says the reference and resets', async () => {
    const calls = mockHeckler({ 'POST /reports': reply(201, { data: sent({ reference: 'FR-NEW', contact_consent: true }) }) })
    const wrapper = await mountWidget()

    await wrapper.find('[data-testid="heckler-send-type"] [role="radio"][value="bug"]').trigger('click')
    type(message(wrapper), 'The export button does nothing.')
    await wrapper.find('[data-testid="heckler-send-consent"]').trigger('click')
    await wrapper.find('[data-testid="heckler-send-form"]').trigger('submit')
    await settle()

    expect(callsTo(calls, 'POST', '/reports')[0]?.body).toEqual({ type: 'bug', message: 'The export button does nothing.', contact_consent: true, page: '/dashboards/home' })
    expect(wrapper.find('[data-testid="heckler-send-sent"]').text()).toContain('Your feedback was sent as FR-NEW.')
    expect(wrapper.find('[data-testid="heckler-send-view"]').attributes('href')).toBe('/heckler/reports/FR-NEW')
    expect(live(wrapper)).toBe('Thank you. Your feedback was sent as FR-NEW.')
    expect(message(wrapper).value).toBe('')
    expect(isChecked(wrapper, 'heckler-send-consent')).toBe(false)

    await expectAccessible(wrapper)
  })

  it('sends screenshots as multipart', async () => {
    const calls = mockHeckler({ 'POST /reports': reply(201, { data: sent() }) })
    const wrapper = await mountWidget({ attachments: true })
    const input = wrapper.find('[data-testid="heckler-send-screenshots"]')
    const file = new File(['png'], 'screen.png', { type: 'image/png' })
    const element = (input.element.tagName === 'INPUT' ? input.element : input.element.querySelector('input')) as HTMLInputElement

    Object.defineProperty(element, 'files', { value: [file] })
    element.dispatchEvent(new Event('change', { bubbles: true }))
    type(message(wrapper), 'Here is what I see on the page.')
    await wrapper.find('[data-testid="heckler-send-form"]').trigger('submit')
    await settle()

    const call = callsTo(calls, 'POST', '/reports')[0] as PackageCall

    expect(call.headers.get('content-type')).toContain('multipart/form-data')
    expect(String(call.body)).toContain('name="attachments[]"; filename="screen.png"')
    expect(String(call.body)).toContain('Here is what I see on the page.')

    await expectAccessible(wrapper)
  })

  it('says a message that is too short beside the field, and sends nothing', async () => {
    const calls = mockHeckler({ 'POST /reports': reply(201, { data: sent() }) })
    const wrapper = await mountWidget({ message_min_length: 20 })

    type(message(wrapper), 'Too short')
    await wrapper.find('[data-testid="heckler-send-form"]').trigger('submit')
    await settle()

    const textarea = message(wrapper)
    const described = (textarea.getAttribute('aria-describedby') ?? '').split(' ').map(id => document.getElementById(id)?.textContent ?? '').join(' ')

    expect(calls).toHaveLength(0)
    expect(textarea.getAttribute('aria-invalid')).toBe('true')
    expect(described).toContain('Write at least 20 characters, so the team can act on it.')
    expect(live(wrapper)).toBe('Your feedback could not be sent. Check the fields marked and try again.')

    await expectAccessible(wrapper)
  })

  it('puts the server\'s field errors beside their fields', async () => {
    mockHeckler({ 'POST /reports': reply(422, { message: 'Invalid.', errors: { message: ['That message is already logged as FR-OLD.'] } }) })
    const wrapper = await mountWidget()

    type(message(wrapper), 'The export button does nothing.')
    await wrapper.find('[data-testid="heckler-send-form"]').trigger('submit')
    await settle()

    expect(wrapper.text()).toContain('That message is already logged as FR-OLD.')
    expect(message(wrapper).getAttribute('aria-invalid')).toBe('true')
    expect(wrapper.find('[data-testid="heckler-send-failed"]').text()).toContain('Check the fields marked')

    await expectAccessible(wrapper)
  })

  it.each([
    [403, { message: 'Sending feedback is turned off right now.' }, 'Sending feedback is turned off right now.'],
    [429, { message: 'Too Many Attempts.' }, 'You have sent a lot of feedback recently. Please try again in a minute.']
  ])('says why a %i was refused', async (status, body, said) => {
    mockHeckler({ 'POST /reports': reply(status, body) })
    const wrapper = await mountWidget()

    type(message(wrapper), 'The export button does nothing.')
    await wrapper.find('[data-testid="heckler-send-form"]').trigger('submit')
    await settle()

    expect(wrapper.find('[data-testid="heckler-send-failed"]').text()).toBe(said)
    expect(live(wrapper)).toBe(said)
  })
})

describe('the heckler.send widget by keyboard alone', () => {
  it('reaches every control with Tab, in order, and sends with Enter', async () => {
    const calls = mockHeckler({ 'POST /reports': reply(201, { data: sent({ reference: 'FR-KEYS' }) }) })
    const wrapper = await mountWidget()
    const root = wrapper.element as HTMLElement
    const order = tabbables(root)

    expect(order.map(element => element.getAttribute('data-testid') ?? element.tagName.toLowerCase())).toEqual(['heckler-send-type', 'heckler-send-message', 'heckler-send-consent', 'heckler-send-submit'])

    // The type: the group passes focus to its checked radio; an arrow key picks the next.
    const checked = root.querySelector<HTMLElement>('[role="radio"][aria-checked="true"]')!

    await press(checked, 'ArrowRight')
    await settle()
    expect(checkedType(wrapper)).toBe('bug')

    type(order[1] as HTMLTextAreaElement, 'Keyboard only, this still reaches the team.')

    await press(order[2]!, ' ')
    await settle()
    expect(isChecked(wrapper, 'heckler-send-consent')).toBe(true)

    await press(order[3]!, 'Enter')
    await settle()

    expect(callsTo(calls, 'POST', '/reports')[0]?.body).toEqual({ type: 'bug', message: 'Keyboard only, this still reaches the team.', contact_consent: true, page: '/dashboards/home' })
    expect(live(wrapper)).toBe('Thank you. Your feedback was sent as FR-KEYS.')

    await expectAccessible(wrapper)
  })
})

describe('the heckler.send shell action', () => {
  async function mountAction(): Promise<VueWrapper> {
    api.mockImplementation(async (path, query) => screenFor(path, query?.query?.record, options()))

    mounted = await mountIntegration(HecklerSendAction, 'heckler', {
      attachTo: document.body,
      props: { action: { key: 'heckler.send', label: 'Send feedback' } },
      route: '/heckler/reports'
    })
    await settle()

    return mounted
  }

  it('sends through the same form, and keeps the outcome on screen', async () => {
    const calls = mockHeckler({ 'POST /reports': reply(201, { data: sent({ reference: 'FR-TOP' }) }) })
    const wrapper = await mountAction()

    type(message(wrapper), 'The export button does nothing.')
    await wrapper.find('[data-testid="heckler-send-form"]').trigger('submit')
    await settle()

    expect(callsTo(calls, 'POST', '/reports')[0]?.body).toEqual({ type: 'other', message: 'The export button does nothing.', contact_consent: false, page: '/heckler/reports' })
    expect(wrapper.find('[data-testid="heckler-send-sent"]').text()).toContain('Your feedback was sent as FR-TOP.')
    expect(wrapper.emitted('close')).toBeUndefined()

    await expectAccessible(wrapper)
  })

  it('emits close when the reporter closes it', async () => {
    const wrapper = await mountAction()

    await wrapper.find('[data-testid="heckler-send-action-close"]').trigger('click')

    expect(wrapper.find('[data-testid="heckler-send-action-close"]').text()).toBe('Close')
    expect(wrapper.emitted('close')).toHaveLength(1)

    await expectAccessible(wrapper)
  })
})
