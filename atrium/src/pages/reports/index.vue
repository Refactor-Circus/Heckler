<script setup lang="ts">
import { integrationData, useAtriumIntegration, useAtriumScreen } from '@refactor-circus/atrium'
import type { TableColumn } from '@refactor-circus/atrium/ui'
import HecklerLive from '../../components/HecklerLive.vue'
import { APPROVABLE, DISMISSABLE, PRIORITIES, STATUSES, firstError, hecklerOptions, messageOf, reportPath, statusColor, statusOf, type Report } from '../../components/api'

/**
 * The `heckler.reports` screen, Feedback in the nav. A `view-any` holder
 * gets the inbox (`heckler.reports.index` with `all`): filters by status,
 * type, priority and overdue, an age column, an overdue badge in words, and
 * bulk approve and dismiss (`heckler.reports.approve|dismiss`, which need
 * `manage`; a refusal is said in text). Anyone else, refused `all`, gets
 * "My reports": their own reports with their public status.
 */
const { t, locale } = useI18n()
const { client } = useAtriumIntegration('heckler')
const { data: screen } = useAtriumScreen('heckler.reports')

const options = computed(() => hecklerOptions(screen.value?.data?.options))

const mode = ref<'inbox' | 'mine' | null>(null)
const reports = shallowRef<Report[]>([])
const next = shallowRef<string | null>(null)
const error = shallowRef<unknown>(null)
const pending = ref(true)
const announcement = ref('')

const filters = reactive({ status: '', type: '', priority: '', overdue: false })
const selected = ref<string[]>([])
const working = ref(false)
const outcome = ref<{ color: 'success' | 'error', text: string } | null>(null)
const dismissOpen = ref(false)
const dismissReason = ref('')
const dismissNote = ref('')
const dismissErrors = ref<Record<string, string>>({})

const title = computed(() => mode.value === 'mine' ? t('heckler.mine.title') : t('heckler.inbox.title'))

const statusItems = computed(() => STATUSES.map(value => ({ value, label: t(`heckler.status.${value}`) })))
const typeItems = computed(() => Object.entries(options.value.types).map(([value, label]) => ({ value, label })))
const priorityItems = computed(() => PRIORITIES.map(value => ({ value, label: t(`heckler.priority.${value}`) })))

const columns = computed<TableColumn<Report>[]>(() => [
  { id: 'select', header: t('heckler.inbox.select_all') },
  { accessorKey: 'reference', header: t('heckler.inbox.reference') },
  { accessorKey: 'type', header: t('heckler.inbox.type') },
  { accessorKey: 'status', header: t('heckler.inbox.status') },
  { accessorKey: 'priority', header: t('heckler.inbox.priority') },
  { accessorKey: 'summary', header: t('heckler.inbox.summary') },
  { accessorKey: 'age_hours', header: t('heckler.inbox.age') }
])

const allSelected = computed<boolean | 'indeterminate'>({
  get: () => selected.value.length === 0 ? false : (selected.value.length === reports.value.length ? true : 'indeterminate'),
  set: (value) => { selected.value = value === true ? reports.value.map(report => report.reference) : [] }
})

function query(cursor: string | null): Record<string, unknown> {
  if (mode.value === 'mine') {
    return cursor === null ? {} : { cursor }
  }

  return {
    all: 1,
    ...(filters.status !== '' ? { status: filters.status } : {}),
    ...(filters.type !== '' ? { type: filters.type } : {}),
    ...(filters.priority !== '' ? { priority: filters.priority } : {}),
    ...(filters.overdue ? { overdue: 1 } : {}),
    ...(cursor === null ? {} : { cursor })
  }
}

async function fetchPage(cursor: string | null): Promise<{ data: Report[], meta?: { next_cursor?: string | null } }> {
  return integrationData(await client!.GET('/reports', { params: { query: query(cursor) as never } }))
}

async function load(cursor: string | null = null): Promise<void> {
  if (!client) {
    return
  }

  pending.value = true
  error.value = null

  try {
    if (mode.value === null) {
      mode.value = 'inbox'

      try {
        const page = await fetchPage(cursor)

        reports.value = page.data
        next.value = page.meta?.next_cursor ?? null

        return
      } catch (e) {
        if (statusOf(e) !== 403) {
          throw e
        }

        mode.value = 'mine'
      }
    }

    const page = await fetchPage(cursor)

    reports.value = cursor === null ? page.data : [...reports.value, ...page.data]
    next.value = page.meta?.next_cursor ?? null

    if (cursor === null) {
      selected.value = []
    }
  } catch (e) {
    error.value = e
  } finally {
    pending.value = false
  }
}

/** Approve or dismiss each selected report, saying what was done and what was refused. */
async function bulk(action: 'approve' | 'dismiss', body: Record<string, unknown> = {}): Promise<boolean> {
  if (!client) {
    return false
  }

  working.value = true
  outcome.value = null

  const failed: string[] = []
  let done = 0
  let validation: unknown = null

  for (const reference of [...selected.value]) {
    try {
      const params = { path: { report: reference } }

      integrationData(action === 'approve'
        ? await client.POST('/reports/{report}/approve', { params, body: body as never })
        : await client.POST('/reports/{report}/dismiss', { params, body: body as never }))
      done++
    } catch (e) {
      if (action === 'dismiss' && statusOf(e) === 422 && (firstError(e, 'reason') ?? firstError(e, 'public_note')) !== null) {
        validation = e
        break
      }

      const reason = statusOf(e) === 403 ? t('heckler.report.forbidden') : (firstError(e) ?? messageOf(e) ?? String(statusOf(e) ?? ''))

      failed.push(`${reference} (${reason})`)
    }
  }

  working.value = false

  if (validation !== null) {
    dismissErrors.value = { reason: firstError(validation, 'reason') ?? '', public_note: firstError(validation, 'public_note') ?? '' }

    return false
  }

  const summary = action === 'approve' ? t('heckler.inbox.approved', { count: done }, done) : t('heckler.inbox.dismissed', { count: done }, done)
  const text = failed.length === 0 ? summary : t('heckler.inbox.partly', { done: summary, failed: failed.join(', ') })

  outcome.value = { color: failed.length === 0 ? 'success' : 'error', text }
  announcement.value = text

  await load()

  return true
}

async function approveSelected(): Promise<void> {
  await bulk('approve')
}

async function dismissSelected(): Promise<void> {
  dismissErrors.value = {}

  const body = {
    ...(dismissReason.value.trim() !== '' ? { reason: dismissReason.value.trim() } : {}),
    ...(dismissNote.value.trim() !== '' ? { public_note: dismissNote.value.trim() } : {})
  }

  if (await bulk('dismiss', body)) {
    dismissOpen.value = false
    dismissReason.value = ''
    dismissNote.value = ''
  }
}

function toggle(reference: string, on: boolean | 'indeterminate'): void {
  selected.value = on === true ? [...new Set([...selected.value, reference])] : selected.value.filter(item => item !== reference)
}

function age(hours: number | undefined): string {
  if (hours === undefined) {
    return ''
  }

  return hours < 48 ? t('heckler.age.hours', { count: hours }) : t('heckler.age.days', { count: Math.floor(hours / 24) })
}

const typeLabel = (type: string): string => options.value.types[type] ?? type
const when = (iso: string | null): string => iso === null ? '' : new Date(iso).toLocaleString(locale.value)
const canApproveSome = computed(() => reports.value.some(report => selected.value.includes(report.reference) && APPROVABLE.includes(report.status!)))
const canDismissSome = computed(() => reports.value.some(report => selected.value.includes(report.reference) && DISMISSABLE.includes(report.status!)))

watch(() => ({ ...filters }), () => {
  if (mode.value === 'inbox') {
    void load()
  }
})

useHead({ title: () => t('heckler.title') })

onMounted(() => void load())

defineExpose({ load })
</script>

<template>
  <UDashboardPanel>
    <template #header>
      <UDashboardNavbar :title="t('heckler.title')" />
    </template>
    <template #body>
      <AtriumIntegrationScreen screen-key="heckler.reports">
        <div class="space-y-4" data-testid="heckler-reports-page">
          <AtriumPageHeader
            :title="title"
            :description="mode === 'mine' ? t('heckler.mine.description') : t('heckler.inbox.description')"
            :data-testid="mode === 'mine' ? 'heckler-mine-header' : 'heckler-inbox-header'"
          />

          <HecklerLive :message="announcement" />

          <AtriumNoAccess v-if="statusOf(error) === 403" />
          <UAlert v-else-if="error" color="error" icon="i-lucide-circle-alert" :title="t('heckler.inbox.load_failed')" data-testid="heckler-reports-failed" />
          <USkeleton v-else-if="mode === null || (pending && reports.length === 0 && mode === 'mine')" class="h-24" />

          <template v-else-if="mode === 'inbox'">
            <form class="flex flex-wrap items-start gap-3" :aria-label="t('heckler.inbox.filters')" data-testid="heckler-inbox-filters" @submit.prevent>
              <UFormField :label="t('heckler.inbox.status')" name="status">
                <AtriumSelect v-model="filters.status" :items="statusItems" :blank="t('heckler.inbox.any')" class="w-48" data-testid="heckler-filter-status" />
              </UFormField>
              <UFormField :label="t('heckler.inbox.type')" name="type">
                <AtriumSelect v-model="filters.type" :items="typeItems" :blank="t('heckler.inbox.any')" class="w-40" data-testid="heckler-filter-type" />
              </UFormField>
              <UFormField :label="t('heckler.inbox.priority')" name="priority">
                <AtriumSelect v-model="filters.priority" :items="priorityItems" :blank="t('heckler.inbox.any')" class="w-40" data-testid="heckler-filter-priority" />
              </UFormField>
              <div class="mt-field-label flex h-field items-center">
                <UCheckbox v-model="filters.overdue" :label="t('heckler.inbox.overdue_only')" :ui="{ container: 'h-6', base: 'size-6' }" data-testid="heckler-filter-overdue" />
              </div>
            </form>

            <div class="flex flex-wrap items-center gap-3" data-testid="heckler-bulk">
              <span class="text-sm text-muted" data-testid="heckler-selected">{{ t('heckler.inbox.selected', { count: selected.length }) }}</span>
              <UButton icon="i-lucide-check" :disabled="!canApproveSome || working" :loading="working" data-testid="heckler-approve-selected" @click="approveSelected">
                {{ t('heckler.inbox.approve_selected') }}
              </UButton>
              <UModal v-model:open="dismissOpen" :title="t('heckler.inbox.dismiss_selected')" :description="t('heckler.report.dismiss_description')">
                <UButton color="neutral" variant="outline" icon="i-lucide-x" :disabled="!canDismissSome || working" data-testid="heckler-dismiss-selected">
                  {{ t('heckler.inbox.dismiss_selected') }}
                </UButton>
                <template #body>
                  <form id="heckler-bulk-dismiss" class="flex flex-col gap-4" data-testid="heckler-bulk-dismiss-form" @submit.prevent="dismissSelected">
                    <UFormField :label="t('heckler.report.reason')" name="reason" :error="dismissErrors.reason || undefined">
                      <UInput v-model="dismissReason" class="w-full" data-testid="heckler-bulk-dismiss-reason" />
                    </UFormField>
                    <UFormField :label="t('heckler.report.public_note')" :help="dismissErrors.public_note ? undefined : t('heckler.report.public_note_help')" name="public_note" :error="dismissErrors.public_note || undefined">
                      <UTextarea v-model="dismissNote" :rows="3" class="w-full" data-testid="heckler-bulk-dismiss-note" />
                    </UFormField>
                  </form>
                </template>
                <template #footer="{ close }">
                  <UButton color="neutral" variant="ghost" data-testid="heckler-bulk-dismiss-cancel" @click="close">{{ t('heckler.cancel') }}</UButton>
                  <UButton type="submit" form="heckler-bulk-dismiss" color="error" :loading="working" data-testid="heckler-bulk-dismiss-confirm">{{ t('heckler.inbox.dismiss_selected') }}</UButton>
                </template>
              </UModal>
            </div>

            <UAlert v-if="outcome" :color="outcome.color" variant="subtle" :title="outcome.text" data-testid="heckler-bulk-outcome" />

            <UEmpty v-if="!pending && reports.length === 0" icon="i-lucide-inbox" :title="t('heckler.inbox.empty')" :description="t('heckler.inbox.empty_description')" data-testid="heckler-inbox-empty" />
            <UTable v-else :data="reports" :columns="columns" :loading="pending" data-testid="heckler-inbox">
              <template #select-header>
                <UCheckbox v-model="allSelected" :aria-label="t('heckler.inbox.select_all')" :ui="{ container: 'h-6', base: 'size-6' }" data-testid="heckler-select-all" />
              </template>
              <template #select-cell="{ row }">
                <UCheckbox
                  :model-value="selected.includes(row.original.reference)"
                  :aria-label="t('heckler.inbox.select', { reference: row.original.reference })"
                  :ui="{ container: 'h-6', base: 'size-6' }"
                  :data-testid="`heckler-select-${row.original.reference}`"
                  @update:model-value="toggle(row.original.reference, $event)"
                />
              </template>
              <template #reference-cell="{ row }">
                <ULink :to="reportPath(row.original.reference)" class="inline-flex min-h-6 items-center font-mono underline underline-offset-2" :data-testid="`heckler-report-row-${row.original.reference}`">
                  {{ row.original.reference }}
                </ULink>
              </template>
              <template #type-cell="{ row }">
                {{ typeLabel(row.original.type) }}
              </template>
              <template #status-cell="{ row }">
                <span class="flex flex-wrap items-center gap-1">
                  <UBadge :color="statusColor(row.original.status)" variant="subtle" :label="t(`heckler.status.${row.original.status}`)" />
                  <UBadge v-if="row.original.flag" color="error" variant="outline" :label="row.original.flag" />
                </span>
              </template>
              <template #priority-cell="{ row }">
                {{ row.original.priority ? t(`heckler.priority.${row.original.priority}`) : t('heckler.none') }}
              </template>
              <template #summary-cell="{ row }">
                <span class="line-clamp-2 max-w-md">{{ row.original.summary ?? row.original.message }}</span>
              </template>
              <template #age_hours-cell="{ row }">
                <span class="flex flex-wrap items-center gap-1 tabular-nums">
                  {{ age(row.original.age_hours) }}
                  <UBadge v-if="row.original.overdue" color="warning" variant="solid" icon="i-lucide-clock-alert" :label="t('heckler.overdue')" :data-testid="`heckler-overdue-${row.original.reference}`" />
                </span>
              </template>
            </UTable>
            <UButton v-if="next" color="neutral" variant="ghost" :loading="pending" data-testid="heckler-reports-more" @click="load(next)">
              {{ t('heckler.more') }}
            </UButton>
          </template>

          <template v-else>
            <UEmpty v-if="reports.length === 0" icon="i-lucide-message-square" :title="t('heckler.mine.empty')" :description="t('heckler.mine.empty_description')" data-testid="heckler-mine-empty" />
            <ul v-else class="space-y-2" data-testid="heckler-mine">
              <li v-for="report in reports" :key="report.reference">
                <UCard :data-testid="`heckler-mine-${report.reference}`">
                  <div class="flex min-w-0 flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0">
                      <p class="flex flex-wrap items-center gap-2">
                        <span class="font-mono text-sm">{{ report.reference }}</span>
                        <UBadge color="neutral" variant="outline" :label="typeLabel(report.type)" />
                        <UBadge :color="statusColor(report.public_status)" variant="subtle" :label="t(`heckler.public_status.${report.public_status}`)" :data-testid="`heckler-mine-status-${report.reference}`" />
                      </p>
                      <p class="mt-1 line-clamp-2 text-sm">{{ report.message }}</p>
                      <p class="text-sm text-muted">{{ t('heckler.mine.sent', { when: when(report.submitted_at) }) }}</p>
                    </div>
                    <UButton :to="reportPath(report.reference)" color="neutral" variant="subtle" trailing-icon="i-lucide-arrow-right" :aria-label="`${t('heckler.open')} ${report.reference}`" data-testid="heckler-mine-open">
                      {{ t('heckler.open') }}
                    </UButton>
                  </div>
                </UCard>
              </li>
            </ul>
            <UButton v-if="next" color="neutral" variant="ghost" :loading="pending" data-testid="heckler-reports-more" @click="load(next)">
              {{ t('heckler.more') }}
            </UButton>
          </template>
        </div>
      </AtriumIntegrationScreen>
    </template>
  </UDashboardPanel>
</template>
