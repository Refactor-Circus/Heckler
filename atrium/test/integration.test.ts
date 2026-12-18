import { describe, expect, it } from 'vitest'
import Heckler, { screens, shellActions, widgets } from '../src/atrium'
import HecklerSend from '../src/components/HecklerSend.vue'
import HecklerSendAction from '../src/components/HecklerSendAction.vue'
import { routes } from '../src/routes'
import { expectIntegrationManifest, missingI18nKeys } from '@refactor-circus/atrium/testing'

/*
 * Heckler's integration manifest (`src/integration.json`, built to
 * `dist/atrium/integration.json`): valid as Atrium checks it, the Feedback
 * nav item, the two screens, the `heckler.send` widget and the
 * `heckler.send` shell action (the top-bar "Send feedback" button).
 */

const manifest = expectIntegrationManifest('src/integration.json', 'heckler')

type Navigation = { label: string, path?: string }

describe('the Heckler integration manifest', () => {
  it('declares the heckler integration, version 1', () => {
    expect(manifest.key).toBe('heckler')
    expect(manifest.version).toBe(1)
    expect(Heckler.key).toBe('heckler')
  })

  it('puts Feedback in the nav, opening the reports screen', () => {
    expect((manifest.navigation ?? []) as Navigation[]).toEqual([expect.objectContaining({ label: 'Feedback', path: '/heckler/reports' })])
  })

  it('maps every declared screen to a module page, and no other', () => {
    expect(Object.keys(screens).sort()).toEqual((manifest.screens ?? []).map(screen => screen.key).sort())

    const names = routes.map(route => route.name)

    for (const name of Object.values(screens)) {
      expect(names, name).toContain(name)
    }
  })

  it('serves every declared screen and navigation path from a route', () => {
    const paths = routes.map(route => route.path)

    for (const screen of manifest.screens ?? []) {
      expect(paths, screen.key).toContain(screen.path)
    }

    for (const item of (manifest.navigation ?? []) as Navigation[]) {
      expect(paths).toContain(item.path)
    }
  })

  it('offers the heckler.send widget, registered under its key', () => {
    expect((manifest.widgets ?? []).map(widget => widget.key)).toEqual(['heckler.send'])
    expect(widgets['heckler.send']).toBe(HecklerSend)
  })

  it('offers the heckler.send shell action, its component registered under its key', () => {
    expect(manifest.actions).toEqual([{ key: 'heckler.send', label: 'Send feedback', icon: 'i-lucide-message-square-plus' }])
    expect(shellActions['heckler.send']).toBe(HecklerSendAction)
  })

  it('reads what the widget needs from config, attachments off by default', () => {
    const reports = (manifest.screens ?? []).find(screen => screen.key === 'heckler.reports')
    const read = reports?.options as Record<string, { $config: string, default: unknown }>

    expect(read.attachments).toEqual(expect.objectContaining({ $config: 'heckler.attachments.enabled', default: false }))
    expect(read.default_type).toEqual(expect.objectContaining({ $config: 'heckler.submissions.default_type' }))
    expect(Object.keys(read.types?.default as Record<string, string>)).toEqual(['bug', 'idea', 'question', 'praise', 'other'])
  })

  it('declares no settings panel, search source or hooks', () => {
    expect(manifest.settings).toBeUndefined()
    expect(manifest.search_sources).toBeUndefined()
    expect(manifest.hooks).toBeUndefined()
  })

  it('has a string for every key its sources use', () => {
    expect(missingI18nKeys('heckler')).toEqual([])
  })
})
