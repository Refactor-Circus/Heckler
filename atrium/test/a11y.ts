import axe from 'axe-core'

/*
 * Accessibility helpers for the Heckler suites (criterion 87).
 *
 * - `axeViolations(root)` runs axe-core on a mounted tree at the WCAG 2.2 AA
 *   tag set and returns what it found, as `rule: target` lines.
 * - `tabbables(root)` lists what Tab reaches, in order.
 * - `await press(element, key)` is a key press as a browser performs it: keydown
 *   (and keyup) on the focused element, then, unless a handler prevented it,
 *   the element's activation behaviour (Enter or Space clicks a button, and
 *   Enter in a text field submits its form). happy-dom fires the events but
 *   performs no default action, so this does what the browser would.
 */

export const WCAG22AA = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']

export async function axeViolations(root: Element): Promise<string[]> {
  const results = await axe.run(root, { runOnly: { type: 'tag', values: WCAG22AA } })

  return results.violations.flatMap(violation => violation.nodes.map(node => `${violation.id}: ${node.target.join(' ')} (${node.failureSummary ?? violation.help})`))
}

const FOCUSABLE = 'a[href], button, input, select, textarea, [tabindex]'

/** What Tab reaches inside `root`, in order: enabled, not hidden, tabindex not negative. */
export function tabbables(root: Element): HTMLElement[] {
  const elements = [...root.querySelectorAll<HTMLElement>(FOCUSABLE)].filter((element) => {
    if (element.hasAttribute('disabled') || element.getAttribute('tabindex') === '-1' || element.closest('[inert], [hidden], [aria-hidden="true"]')) {
      return false
    }

    return !(element instanceof HTMLInputElement && element.type === 'hidden')
  })

  const positive = elements.filter(element => element.tabIndex > 0).sort((a, b) => a.tabIndex - b.tabIndex)

  return [...positive, ...elements.filter(element => element.tabIndex <= 0)]
}

/**
 * Presses `key` on `element` (focusing it first), with the browser's
 * default action. The key is held for two macrotasks before it is
 * released, as a person's key press is: Reka checks a radio that arrow keys
 * moved focus to only while the key is still down.
 */
export async function press(element: HTMLElement, key: string): Promise<void> {
  element.focus()

  const init = { key, code: key === ' ' ? 'Space' : key, bubbles: true, cancelable: true }
  const down = new KeyboardEvent('keydown', init)
  const proceed = element.dispatchEvent(down)

  await new Promise(resolve => setTimeout(resolve, 0))
  await new Promise(resolve => setTimeout(resolve, 0))

  const up = new KeyboardEvent('keyup', init)

  element.dispatchEvent(up)

  if (!proceed || down.defaultPrevented) {
    return
  }

  const isButton = element instanceof HTMLButtonElement || element.getAttribute('role') === 'button'

  if (isButton && (key === 'Enter' || (key === ' ' && !up.defaultPrevented))) {
    element.click()

    return
  }

  if (key === 'Enter' && element instanceof HTMLInputElement) {
    element.form?.requestSubmit()
  }
}

/** Types `text` into a field as keystrokes do: the value changes and `input` fires. */
export function type(element: HTMLInputElement | HTMLTextAreaElement, text: string): void {
  element.focus()
  element.value = text
  element.dispatchEvent(new Event('input', { bubbles: true }))
}
