// Heckler's Atrium module: the Feedback screen (`heckler.reports.index`:
// the inbox for `view-any` holders, else the reporter's own reports), one
// report (`heckler.reports.show`, consent, approve, retry, dismiss) and the
// `heckler.send` widget (`heckler.reports.store`). Atrium has no shell-wide
// action slot (decision Q-5), so the widget and the nav item are the surface.
import './atrium.css'
import { defineAtriumModule } from '@refactor-circus/atrium'
import HecklerSend from './components/HecklerSend.vue'
import heckler_en from './locales/heckler.en.json'
import { routes } from './routes'

/** Each screen the integration manifest declares, and the page that renders it. */
export const screens: Record<string, string> = {
  'heckler.reports': 'heckler-reports',
  'heckler.report': 'heckler-reports-report'
}

/** Each widget the integration manifest declares, and its component. */
export const widgets = {
  'heckler.send': HecklerSend
}

/** Heckler's Atrium module, registered while the heckler integration is active. */
export default defineAtriumModule({
  key: 'heckler',
  routes,
  screens,
  widgets,
  messages: { en: heckler_en }
})
