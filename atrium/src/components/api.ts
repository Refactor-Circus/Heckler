import type { PublicStatus, Report, ReportStatus } from '../../../client/src/index'
import { AtriumIntegrationError } from '@refactor-circus/atrium'

/*
 * The shapes Heckler's API answers with (from @refactor-circus/heckler-client),
 * the options its screens read, and the small things every screen needs.
 */

export type { Attachment, PublicStatus, Report, ReportStatus } from '../../../client/src/index'

/** What the `heckler.reports` screen's options carry (integration.json), read by the pages and the widget. */
export interface HecklerOptions {
  /** The types a sender may pick, value to label */
  types: Record<string, string>
  default_type: string
  message_min_length: number
  message_max_length: number
  /** Whether screenshots may be attached (`heckler.attachments.enabled`) */
  attachments: boolean
  max_files: number
}

export const DEFAULT_OPTIONS: HecklerOptions = {
  types: { bug: 'Bug', idea: 'Idea', question: 'Question', praise: 'Praise', other: 'Other' },
  default_type: 'other',
  message_min_length: 10,
  message_max_length: 5000,
  attachments: false,
  max_files: 3
}

/** The screen's options over the defaults, ignoring anything of the wrong shape. */
export function hecklerOptions(raw: unknown): HecklerOptions {
  const options = typeof raw === 'object' && raw !== null ? raw as Record<string, unknown> : {}
  const positive = (value: unknown, fallback: number): number => typeof value === 'number' && Number.isInteger(value) && value > 0 ? value : fallback
  const types = typeof options.types === 'object' && options.types !== null && Object.keys(options.types).length > 0
    ? options.types as Record<string, string>
    : DEFAULT_OPTIONS.types

  return {
    types,
    default_type: typeof options.default_type === 'string' && options.default_type in types ? options.default_type : (Object.keys(types).includes(DEFAULT_OPTIONS.default_type) ? DEFAULT_OPTIONS.default_type : Object.keys(types)[0]!),
    message_min_length: positive(options.message_min_length, DEFAULT_OPTIONS.message_min_length),
    message_max_length: positive(options.message_max_length, DEFAULT_OPTIONS.message_max_length),
    attachments: options.attachments === true,
    max_files: positive(options.max_files, DEFAULT_OPTIONS.max_files)
  }
}

/** The public statuses, in the order a report moves through them. */
export const PUBLIC_STATUSES: PublicStatus[] = ['received', 'under_review', 'planned', 'in_progress', 'completed', 'closed']

/** The internal statuses, as the inbox filters by them. */
export const STATUSES: ReportStatus[] = ['received', 'triaging', 'awaiting_review', 'flagged', 'filing', 'filed', 'deferred', 'failed', 'dismissed', 'resolved']

export const PRIORITIES = ['low', 'normal', 'high', 'urgent'] as const

/** Statuses a reviewer may approve from. */
export const APPROVABLE: ReportStatus[] = ['awaiting_review', 'flagged', 'deferred', 'failed']

/** Statuses a reviewer may send back through the pipeline. */
export const RETRYABLE: ReportStatus[] = ['deferred', 'failed', 'triaging', 'filing']

/** Statuses that can still be dismissed. */
export const DISMISSABLE: ReportStatus[] = ['received', 'awaiting_review', 'flagged', 'deferred', 'failed']

/** The page of one report. */
export function reportPath(reference: string): string {
  return `/heckler/reports/${encodeURIComponent(reference)}`
}

/** Whether a report came with the inbox's fields, so the caller holds `view-any`. */
export function hasInternals(report: Report): boolean {
  return typeof report.status === 'string'
}

/** The badge color of a status: every badge also says its status in words (WCAG 1.4.1). */
export function statusColor(status: string | null | undefined): 'neutral' | 'info' | 'success' | 'warning' | 'error' {
  switch (status) {
    case 'completed':
    case 'filed':
    case 'resolved':
      return 'success'
    case 'failed':
    case 'flagged':
      return 'error'
    case 'awaiting_review':
    case 'deferred':
    case 'under_review':
      return 'warning'
    case 'in_progress':
    case 'planned':
    case 'triaging':
    case 'filing':
      return 'info'
    default:
      return 'neutral'
  }
}

/** The status code of a failed call, when it was an HTTP answer. */
export function statusOf(error: unknown): number | null {
  return error instanceof AtriumIntegrationError ? error.status : null
}

/** The field errors of a 422 from Heckler's API, by field; none for any other failure. */
export function fieldErrors(error: unknown): Record<string, string[]> {
  if (!(error instanceof AtriumIntegrationError) || error.status !== 422) {
    return {}
  }

  const errors = (error.body as { errors?: unknown } | null | undefined)?.errors

  return typeof errors === 'object' && errors !== null ? errors as Record<string, string[]> : {}
}

/** The first error of a field, or of the whole answer when `field` is left out. */
export function firstError(error: unknown, field?: string): string | null {
  const errors = fieldErrors(error)

  if (field !== undefined) {
    return errors[field]?.[0] ?? null
  }

  return Object.values(errors)[0]?.[0] ?? null
}

/** The `message` Heckler answered with (a 403 says why), when there is one. */
export function messageOf(error: unknown): string | null {
  if (!(error instanceof AtriumIntegrationError)) {
    return null
  }

  const message = (error.body as { message?: unknown } | null | undefined)?.message

  return typeof message === 'string' && message !== '' ? message : null
}
