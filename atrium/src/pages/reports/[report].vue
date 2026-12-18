<script setup lang="ts">
import { integrationData, useAtriumIntegration, useAtriumScreen } from '@refactor-circus/atrium'
import HecklerLive from '../../components/HecklerLive.vue'
import { APPROVABLE, DISMISSABLE, PRIORITIES, RETRYABLE, firstError, hasInternals, hecklerOptions, messageOf, statusColor, statusOf, type Report } from '../../components/api'

/**
 * The `heckler.report` screen (`heckler.reports.show`). Its sender sees
 * their text, the public status and note, and the consent toggle
 * (`heckler.reports.consent`). A `view-any` holder sees the triage record,
 * the issue link, and the review: approve with overrides, retry, dismiss,
 * each with the public note (`heckler.reports.approve|retry|dismiss`, which
 * need `manage`: a refusal is said in text). Approve and dismiss open a
 * dialog, which keeps focus while open, closes on Esc and gives focus back
 * to the button that opened it.
 */
const route = useRoute()
const { t, locale } = useI18n()
const { client } = useAtriumIntegration('heckler')
const { data: screen } = useAtriumScreen('heckler.reports')

const options = computed(() => hecklerOptions(screen.value?.data?.options))
const reference = computed(() => String(route.params.report))
const report = shallowRef<Report | null>(null)
const error = shallowRef<unknown>(null)
const pending = ref(true)
const announcement = ref('')
const outcome = ref<{ color: 'success' | 'error', text: string } | null>(null)
const working = ref(false)

const consentError = ref<string | null>(null)

const approveOpen = ref(false)
const approve = reactive({ type: '', priority: '', summary: '', decision: '', duplicate_of: '', public_note: '' })
const approveErrors = ref<Record<string, string>>({})

const dismissOpen = ref(false)
const dismiss = reactive({ reason: '', public_note: '' })
const dismissErrors = ref<Record<string, string>>({})

const status = computed(() => statusOf(error.value))
const admin = computed(() => report.value !== null && hasInternals(report.value))
const title = computed(() => t('heckler.report.title', { reference: reference.value }))

const typeItems = computed(() => Object.entries(options.value.types).map(([value, label]) => ({ value, label })))
const priorityItems = computed(() => PRIORITIES.map(value => ({ value, label: t(`heckler.priority.${value}`) })))
const decisionItems = computed(() => (['new', 'duplicate'] as const).map(value => ({ value, label: t(`heckler.outcome.${value}`) })))

const typeLabel = (type: string | null | undefined): string => type ? (options.value.types[type] ?? type) : t('heckler.none')
const when = (iso: string | null | undefined): string => iso ? new Date(iso).toLocaleString(locale.value) : t('heckler.none')

const facts = computed(() => {
  const value = report.value

  if (value === null) {
    return []
  }

  return [
    { key: 'type', label: t('heckler.report.type'), value: typeLabel(value.type) },
    { key: 'public_status', label: t('heckler.report.status'), value: t(`heckler.public_status.${value.public_status}`) },
    { key: 'submitted', label: t('heckler.report.submitted'), value: when(value.submitted_at) },
    { key: 'page', label: t('heckler.report.page'), value: value.page ?? t('heckler.none'), mono: true }
  ]
})

const triage = computed(() => {
  const value = report.value

  if (value === null || !admin.value) {
    return []
  }

  const decision = value.decision as { outcome?: string, duplicate_of?: string | null, by?: string } | null | undefined

  return [
    { key: 'status', label: t('heckler.report.internal_status'), value: t(`heckler.status.${value.status}`) },
    { key: 'age', label: t('heckler.report.age'), value: value.age_hours === undefined ? '' : (value.age_hours < 48 ? t('heckler.age.hours', { count: value.age_hours }) : t('heckler.age.days', { count: Math.floor(value.age_hours / 24) })) },
    { key: 'suggested_type', label: t('heckler.report.suggested_type'), value: typeLabel(value.suggested_type) },
    { key: 'priority', label: t('heckler.report.priority'), value: value.priority ? t(`heckler.priority.${value.priority}`) : t('heckler.none') },
    { key: 'sentiment', label: t('heckler.report.sentiment'), value: value.sentiment ?? t('heckler.none') },
    { key: 'flag', label: t('heckler.report.flag'), value: value.flag ?? t('heckler.none') },
    { key: 'decision', label: t('heckler.report.decision'), value: decision?.outcome ? `${t(`heckler.outcome.${decision.outcome}`)}${decision.duplicate_of ? ` ${decision.duplicate_of}` : ''}${decision.by ? ` (${decision.by})` : ''}` : t('heckler.none') },
    { key: 'redactions', label: t('heckler.report.redactions'), value: String(value.redactions ?? 0) },
    { key: 'attempts', label: t('heckler.report.attempts'), value: String(value.attempts ?? 0) },
    { key: 'summary', label: t('heckler.report.summary'), value: value.summary ?? t('heckler.none'), wide: true },
    { key: 'reasoning', label: t('heckler.report.reasoning'), value: value.reasoning ?? t('heckler.none'), wide: true },
    ...(value.last_error ? [{ key: 'last_error', label: t('heckler.report.last_error'), value: value.last_error, wide: true, mono: true }] : [])
  ]
})

async function load(): Promise<void> {
  if (!client) {
    return
  }

  pending.value = true
  error.value = null

  try {
    report.value = integrationData(await client.GET('/reports/{report}', { params: { path: { report: reference.value } } })).data
  } catch (e) {
    report.value = null
    error.value = e
  } finally {
    pending.value = false
  }
}

function say(color: 'success' | 'error', text: string): void {
  outcome.value = { color, text }
  announcement.value = text
}

function refusal(e: unknown): string {
  return statusOf(e) === 403 ? t('heckler.report.forbidden') : t('heckler.report.action_failed', { reason: firstError(e) ?? messageOf(e) ?? String(statusOf(e) ?? '') })
}

async function setConsent(value: boolean | 'indeterminate'): Promise<void> {
  if (!client || report.value === null) {
    return
  }

  consentError.value = null

  try {
    report.value = integrationData(await client.PATCH('/reports/{report}/consent', { params: { path: { report: reference.value } }, body: { contact_consent: value === true } })).data
    announcement.value = report.value.contact_consent ? t('heckler.report.consent_on') : t('heckler.report.consent_off')
  } catch (e) {
    consentError.value = firstError(e, 'contact_consent') ?? t('heckler.report.consent_failed')
    announcement.value = consentError.value
  }
}

/** The approve body: only what the reviewer changed, so the rest stays triage's. */
function approveBody(): Record<string, string> {
  return Object.fromEntries(Object.entries(approve).map(([key, value]) => [key, value.trim()]).filter(([, value]) => value !== ''))
}

async function submitApprove(): Promise<void> {
  if (!client) {
    return
  }

  working.value = true
  approveErrors.value = {}

  try {
    report.value = integrationData(await client.POST('/reports/{report}/approve', { params: { path: { report: reference.value } }, body: approveBody() as never })).data
    approveOpen.value = false
    Object.assign(approve, { type: '', priority: '', summary: '', decision: '', duplicate_of: '', public_note: '' })
    say('success', t('heckler.report.approved', { reference: reference.value }))
  } catch (e) {
    if (statusOf(e) === 422) {
      approveErrors.value = Object.fromEntries(Object.keys(approve).map(field => [field, firstError(e, field) ?? '']).filter(([, message]) => message !== ''))
    }

    if (Object.keys(approveErrors.value).length === 0) {
      approveOpen.value = false
      say('error', refusal(e))
    } else {
      announcement.value = Object.values(approveErrors.value)[0]!
    }
  } finally {
    working.value = false
  }
}

async function retry(): Promise<void> {
  if (!client) {
    return
  }

  working.value = true

  try {
    report.value = integrationData(await client.POST('/reports/{report}/retry', { params: { path: { report: reference.value } } })).data
    say('success', t('heckler.report.retried', { reference: reference.value }))
  } catch (e) {
    say('error', refusal(e))
  } finally {
    working.value = false
  }
}

async function submitDismiss(): Promise<void> {
  if (!client) {
    return
  }

  working.value = true
  dismissErrors.value = {}

  const body = Object.fromEntries(Object.entries(dismiss).map(([key, value]) => [key, value.trim()]).filter(([, value]) => value !== ''))

  try {
    report.value = integrationData(await client.POST('/reports/{report}/dismiss', { params: { path: { report: reference.value } }, body })).data
    dismissOpen.value = false
    Object.assign(dismiss, { reason: '', public_note: '' })
    say('success', t('heckler.report.dismissed', { reference: reference.value }))
  } catch (e) {
    if (statusOf(e) === 422) {
      dismissErrors.value = Object.fromEntries(['reason', 'public_note'].map(field => [field, firstError(e, field) ?? '']).filter(([, message]) => message !== ''))
    }

    if (Object.keys(dismissErrors.value).length === 0) {
      dismissOpen.value = false
      say('error', refusal(e))
    } else {
      announcement.value = Object.values(dismissErrors.value)[0]!
    }
  } finally {
    working.value = false
  }
}

watch(reference, () => void load(), { immediate: true })

useHead({ title: () => title.value })

defineExpose({ load })
</script>

<template>
  <UDashboardPanel>
    <template #header>
      <UDashboardNavbar :title="title">
        <template #leading>
          <UButton to="/heckler/reports" icon="i-lucide-arrow-left" color="neutral" variant="ghost" :aria-label="t('heckler.back')" data-testid="heckler-report-back" />
        </template>
      </UDashboardNavbar>
    </template>
    <template #body>
      <AtriumIntegrationScreen screen-key="heckler.report" :record="reference">
        <div class="space-y-4" data-testid="heckler-report-page">
          <HecklerLive :message="announcement" />

          <AtriumNoAccess v-if="status === 403" />
          <UEmpty v-else-if="status === 404" icon="i-lucide-message-square-x" :title="t('heckler.report.not_found')" :description="t('heckler.report.not_found_description')" data-testid="heckler-report-missing" />
          <UAlert v-else-if="error" color="error" icon="i-lucide-circle-alert" :title="t('heckler.report.load_failed')" data-testid="heckler-report-failed" />
          <USkeleton v-else-if="pending && !report" class="h-24" />
          <template v-else-if="report">
            <AtriumPageHeader :title="title" data-testid="heckler-report-header">
              <template #title>
                <UBadge :color="statusColor(report.public_status)" variant="subtle" :label="t(`heckler.public_status.${report.public_status}`)" data-testid="heckler-report-status" />
              </template>
            </AtriumPageHeader>

            <UAlert v-if="outcome" :color="outcome.color" variant="subtle" :title="outcome.text" data-testid="heckler-report-outcome" />

            <UCard>
              <h2 class="font-medium">{{ admin ? t('heckler.report.message_admin') : t('heckler.report.message') }}</h2>
              <p class="mt-2 whitespace-pre-wrap break-words" data-testid="heckler-report-message">{{ report.message }}</p>
              <AtriumDetails class="mt-4" :items="facts" :columns="2" />
              <div v-if="report.attachments.length > 0" class="mt-4">
                <h3 class="text-sm font-medium">{{ t('heckler.report.attachments') }}</h3>
                <ul class="mt-1 text-sm" data-testid="heckler-report-attachments">
                  <li v-for="attachment in report.attachments" :key="attachment.id">{{ attachment.name }}</li>
                </ul>
              </div>
            </UCard>

            <UCard>
              <h2 class="font-medium">{{ t('heckler.report.note') }}</h2>
              <p class="mt-2 whitespace-pre-wrap break-words" data-testid="heckler-report-note">{{ report.public_note ?? t('heckler.report.no_note') }}</p>
            </UCard>

            <UCard v-if="!admin" data-testid="heckler-report-consent-card">
              <UCheckbox
                :model-value="report.contact_consent"
                :label="t('heckler.report.consent')"
                :description="t('heckler.report.consent_help')"
                :ui="{ container: 'h-6', base: 'size-6' }"
                data-testid="heckler-report-consent"
                @update:model-value="setConsent"
              />
              <p v-if="consentError" class="mt-2 text-sm text-error" data-testid="heckler-report-consent-error">{{ consentError }}</p>
            </UCard>

            <template v-if="admin">
              <UCard data-testid="heckler-report-triage">
                <h2 class="font-medium">{{ t('heckler.report.triage') }}</h2>
                <p v-if="report.overdue" class="mt-2">
                  <UBadge color="warning" variant="solid" icon="i-lucide-clock-alert" :label="t('heckler.overdue')" data-testid="heckler-report-overdue" />
                </p>
                <AtriumDetails class="mt-3" :items="triage" :columns="2" />
              </UCard>

              <UCard data-testid="heckler-report-issue">
                <h2 class="font-medium">{{ t('heckler.report.issue') }}</h2>
                <p class="mt-2">
                  <AtriumLink v-if="report.issue_url" :to="report.issue_url" external target="_blank" class="inline-flex min-h-6 items-center underline underline-offset-2" data-testid="heckler-report-issue-link">
                    {{ report.issue_key ?? report.issue_url }}
                  </AtriumLink>
                  <span v-else-if="report.issue_key" data-testid="heckler-report-issue-key">{{ report.issue_key }}</span>
                  <span v-else class="text-muted">{{ t('heckler.report.no_issue') }}</span>
                </p>
                <p v-if="report.related_key" class="mt-1 text-sm">{{ t('heckler.report.related') }}: {{ report.related_key }}</p>
              </UCard>

              <UCard data-testid="heckler-report-review">
                <h2 class="font-medium">{{ t('heckler.report.actions') }}</h2>
                <div class="mt-3 flex flex-wrap gap-3">
                  <UModal v-model:open="approveOpen" :title="t('heckler.report.approve_title', { reference })" :description="t('heckler.report.approve_description')">
                    <UButton icon="i-lucide-check" :disabled="!APPROVABLE.includes(report.status!) || working" data-testid="heckler-report-approve">
                      {{ t('heckler.report.approve') }}
                    </UButton>
                    <template #body>
                      <form id="heckler-approve" class="flex flex-col gap-4" data-testid="heckler-approve-form" @submit.prevent="submitApprove">
                        <div class="flex flex-wrap items-start gap-3">
                          <UFormField :label="t('heckler.report.override_type')" name="type" :error="approveErrors.type || undefined">
                            <AtriumSelect v-model="approve.type" :items="typeItems" :blank="t('heckler.report.keep')" class="w-44" data-testid="heckler-approve-type" />
                          </UFormField>
                          <UFormField :label="t('heckler.report.override_priority')" name="priority" :error="approveErrors.priority || undefined">
                            <AtriumSelect v-model="approve.priority" :items="priorityItems" :blank="t('heckler.report.keep')" class="w-44" data-testid="heckler-approve-priority" />
                          </UFormField>
                          <UFormField :label="t('heckler.report.override_decision')" name="decision" :error="approveErrors.decision || undefined">
                            <AtriumSelect v-model="approve.decision" :items="decisionItems" :blank="t('heckler.report.keep')" class="w-56" data-testid="heckler-approve-decision" />
                          </UFormField>
                        </div>
                        <UFormField v-if="approve.decision === 'duplicate'" :label="t('heckler.report.duplicate_of')" :help="approveErrors.duplicate_of ? undefined : t('heckler.report.duplicate_of_help')" name="duplicate_of" :error="approveErrors.duplicate_of || undefined" required>
                          <UInput v-model="approve.duplicate_of" class="w-full" data-testid="heckler-approve-duplicate-of" />
                        </UFormField>
                        <UFormField :label="t('heckler.report.override_summary')" name="summary" :error="approveErrors.summary || undefined">
                          <UInput v-model="approve.summary" class="w-full" data-testid="heckler-approve-summary" />
                        </UFormField>
                        <UFormField :label="t('heckler.report.public_note')" :help="approveErrors.public_note ? undefined : t('heckler.report.public_note_help')" name="public_note" :error="approveErrors.public_note || undefined">
                          <UTextarea v-model="approve.public_note" :rows="3" class="w-full" data-testid="heckler-approve-note" />
                        </UFormField>
                      </form>
                    </template>
                    <template #footer="{ close }">
                      <UButton color="neutral" variant="ghost" data-testid="heckler-approve-cancel" @click="close">{{ t('heckler.cancel') }}</UButton>
                      <UButton type="submit" form="heckler-approve" :loading="working" data-testid="heckler-approve-confirm">{{ t('heckler.report.approve') }}</UButton>
                    </template>
                  </UModal>

                  <UButton color="neutral" variant="outline" icon="i-lucide-rotate-cw" :disabled="!RETRYABLE.includes(report.status!) || working" data-testid="heckler-report-retry" @click="retry">
                    {{ t('heckler.report.retry') }}
                  </UButton>

                  <UModal v-model:open="dismissOpen" :title="t('heckler.report.dismiss_title', { reference })" :description="t('heckler.report.dismiss_description')">
                    <UButton color="neutral" variant="outline" icon="i-lucide-x" :disabled="!DISMISSABLE.includes(report.status!) || working" data-testid="heckler-report-dismiss">
                      {{ t('heckler.report.dismiss') }}
                    </UButton>
                    <template #body>
                      <form id="heckler-dismiss" class="flex flex-col gap-4" data-testid="heckler-dismiss-form" @submit.prevent="submitDismiss">
                        <UFormField :label="t('heckler.report.reason')" name="reason" :error="dismissErrors.reason || undefined">
                          <UInput v-model="dismiss.reason" class="w-full" data-testid="heckler-dismiss-reason" />
                        </UFormField>
                        <UFormField :label="t('heckler.report.public_note')" :help="dismissErrors.public_note ? undefined : t('heckler.report.public_note_help')" name="public_note" :error="dismissErrors.public_note || undefined">
                          <UTextarea v-model="dismiss.public_note" :rows="3" class="w-full" data-testid="heckler-dismiss-note" />
                        </UFormField>
                      </form>
                    </template>
                    <template #footer="{ close }">
                      <UButton color="neutral" variant="ghost" data-testid="heckler-dismiss-cancel" @click="close">{{ t('heckler.cancel') }}</UButton>
                      <UButton type="submit" form="heckler-dismiss" color="error" :loading="working" data-testid="heckler-dismiss-confirm">{{ t('heckler.report.dismiss') }}</UButton>
                    </template>
                  </UModal>
                </div>
              </UCard>
            </template>
          </template>
        </div>
      </AtriumIntegrationScreen>
    </template>
  </UDashboardPanel>
</template>
