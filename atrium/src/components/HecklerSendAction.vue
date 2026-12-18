<script setup lang="ts">
import HecklerSend from './HecklerSend.vue'

/**
 * The `heckler.send` shell action: the top-bar "Send feedback" button opens
 * this in Atrium's slide-over, on every page. It is the `heckler.send`
 * widget's form, so both send the same way; the outcome stays on screen
 * (its reference and link) until the reporter closes the panel, which emits
 * `close`.
 */
defineProps<{ action: { key: string, label: string } }>()

const emit = defineEmits<{ close: [] }>()

const { t } = useI18n()
</script>

<template>
  <div class="flex flex-col gap-4" data-testid="heckler-send-action">
    <HecklerSend />

    <div>
      <UButton color="neutral" variant="outline" icon="i-lucide-x" data-testid="heckler-send-action-close" @click="emit('close')">
        {{ t('heckler.send.close') }}
      </UButton>
    </div>
  </div>
</template>
