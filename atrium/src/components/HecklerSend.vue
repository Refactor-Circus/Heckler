<script setup lang="ts">
import { integrationData, useAtriumIntegration, useAtriumScreen } from '@refactor-circus/atrium'
import HecklerLive from './HecklerLive.vue'
import { fieldErrors, hecklerOptions, messageOf, reportPath, statusOf, type Report } from './api'

/**
 * The `heckler.send` widget (`heckler.reports.store`): the type, the
 * message, the consent to hear about the status (unticked, with its purpose
 * said) and, while `heckler.attachments.enabled` is on, a screenshot
 * picker. Atrium offers it and the host places it, in the same place on
 * every dashboard (WCAG 3.2.6). Its options come from the `heckler.reports`
 * screen (integration.json). There is no time limit on composing.
 *
 * Every field has a visible label; an error is said in text beside its
 * field; the outcome is announced through a polite live region.
 */
defineProps<{ data?: Record<string, unknown>, settings?: Record<string, unknown> }>()

const { t } = useI18n()
const route = useRoute()
const { client } = useAtriumIntegration('heckler')
const { data: screen } = useAtriumScreen('heckler.reports')

const options = computed(() => hecklerOptions(screen.value?.data?.options))
const typeItems = computed(() => Object.entries(options.value.types).map(([value, label]) => ({ value, label })))

const type = ref<string | null>(null)
const message = ref('')
const consent = ref(false)
const files = shallowRef<File[]>([])
const errors = ref<Record<string, string>>({})
const sending = ref(false)
const sent = shallowRef<Report | null>(null)
const failure = ref<string | null>(null)
const announcement = ref('')

const chosenType = computed<string>({
  get: () => type.value !== null && type.value in options.value.types ? type.value : options.value.default_type,
  set: (value) => { type.value = value }
})

function picked(event: Event): void {
  files.value = [...((event.target as HTMLInputElement | null)?.files ?? [])]
}

/** The errors this form can tell before asking the server. */
function check(): Record<string, string> {
  const found: Record<string, string> = {}
  const length = message.value.trim().length

  if (length < options.value.message_min_length) {
    found.message = t('heckler.send.message_short', { min: options.value.message_min_length })
  } else if (message.value.length > options.value.message_max_length) {
    found.message = t('heckler.send.message_long', { max: options.value.message_max_length })
  }

  if (options.value.attachments && files.value.length > options.value.max_files) {
    found.attachments = t('heckler.send.too_many_files', { max: options.value.max_files })
  }

  return found
}

/** The body to send: JSON, or multipart when it carries screenshots. */
function body(): Record<string, unknown> | FormData {
  const fields = { type: chosenType.value, message: message.value, contact_consent: consent.value, page: route.path }

  if (!options.value.attachments || files.value.length === 0) {
    return fields
  }

  const form = new FormData()

  form.append('type', fields.type)
  form.append('message', fields.message)
  form.append('contact_consent', fields.contact_consent ? '1' : '0')
  form.append('page', fields.page)

  for (const file of files.value) {
    form.append('attachments[]', file)
  }

  return form
}

async function send(): Promise<void> {
  sent.value = null
  failure.value = null
  errors.value = check()

  if (Object.keys(errors.value).length > 0) {
    announcement.value = t('heckler.send.failed')

    return
  }

  if (!client) {
    failure.value = t('heckler.send.unavailable')
    announcement.value = failure.value

    return
  }

  sending.value = true
  announcement.value = t('heckler.send.sending')

  try {
    const payload = body()
    const report = integrationData(await client.POST('/reports', {
      body: payload as never,
      bodySerializer: payload instanceof FormData ? (form: unknown) => form as FormData : undefined
    })).data

    sent.value = report
    message.value = ''
    consent.value = false
    type.value = null
    files.value = []
    announcement.value = t('heckler.send.sent', { reference: report.reference })
  } catch (e) {
    const status = statusOf(e)
    const byField = Object.fromEntries(Object.entries(fieldErrors(e)).map(([field, messages]) => [field.replace(/\.\d+$/, ''), messages[0] ?? '']))

    errors.value = byField
    failure.value = status === 422
      ? t('heckler.send.failed')
      : status === 429
        ? t('heckler.send.throttled')
        : status === 403
          ? (messageOf(e) ?? t('heckler.send.forbidden'))
          : t('heckler.send.unavailable')
    announcement.value = failure.value
  } finally {
    sending.value = false
  }
}

defineExpose({ send })
</script>

<template>
  <section class="flex flex-col gap-3" :aria-label="t('heckler.send.title')" data-testid="heckler-send">
    <div>
      <p class="text-sm font-medium">{{ t('heckler.send.title') }}</p>
      <p class="text-sm text-muted">{{ t('heckler.send.description') }}</p>
    </div>

    <form class="flex flex-col gap-4" novalidate data-testid="heckler-send-form" @submit.prevent="send">
      <!-- No `name`: Reka would add a hidden, unlabelled input for it (axe: label). -->
      <UFormField :error="errors.type">
        <URadioGroup
          v-model="chosenType"
          :legend="t('heckler.send.type')"
          :items="typeItems"
          orientation="horizontal"
          :ui="{ fieldset: 'flex-wrap gap-x-4 gap-y-2', item: 'min-h-6 items-center', container: 'h-6', base: 'size-6' }"
          data-testid="heckler-send-type"
        />
      </UFormField>

      <UFormField
        name="message"
        :label="t('heckler.send.message')"
        :help="errors.message ? undefined : t('heckler.send.message_help', { min: options.message_min_length, max: options.message_max_length })"
        :error="errors.message"
        required
      >
        <UTextarea v-model="message" :rows="4" autoresize class="w-full" data-testid="heckler-send-message" />
      </UFormField>

      <UCheckbox
        v-model="consent"
        :label="t('heckler.send.consent')"
        :description="t('heckler.send.consent_help')"
        :ui="{ container: 'h-6', base: 'size-6' }"
        data-testid="heckler-send-consent"
      />

      <UFormField
        v-if="options.attachments"
        name="attachments"
        :label="t('heckler.send.screenshots')"
        :help="errors.attachments ? undefined : t('heckler.send.screenshots_help', { max: options.max_files })"
        :error="errors.attachments"
      >
        <UInput type="file" accept="image/png,image/jpeg,image/webp" multiple class="w-full" data-testid="heckler-send-screenshots" @change="picked" />
      </UFormField>

      <UAlert v-if="failure" color="error" variant="subtle" icon="i-lucide-circle-alert" :title="failure" data-testid="heckler-send-failed" />
      <UAlert v-if="sent" color="success" variant="subtle" icon="i-lucide-circle-check" :title="t('heckler.send.sent', { reference: sent.reference })" data-testid="heckler-send-sent">
        <template #description>
          <ULink :to="reportPath(sent.reference)" class="underline underline-offset-2" data-testid="heckler-send-view">{{ t('heckler.send.view', { reference: sent.reference }) }}</ULink>
        </template>
      </UAlert>

      <div>
        <UButton type="submit" icon="i-lucide-send" :loading="sending" data-testid="heckler-send-submit">
          {{ t('heckler.send.submit') }}
        </UButton>
      </div>
    </form>

    <HecklerLive :message="announcement" />
  </section>
</template>
