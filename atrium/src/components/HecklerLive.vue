<script setup lang="ts">
/**
 * The polite live region every Heckler screen and the widget announce
 * through (WCAG 4.1.3): it is always in the page, so a screen reader hears
 * each new message without focus moving.
 */
defineProps<{ message: string }>()
</script>

<template>
  <div role="status" aria-live="polite" aria-atomic="true" class="sr-only" data-testid="heckler-live">
    {{ message }}
  </div>
</template>
