import type { RouteRecordRaw } from 'vue-router'

/**
 * Heckler's pages, added to Atrium's router before its first navigation.
 * Names follow Nuxt's file-based ones, which the screen declarations name.
 */
export const routes: RouteRecordRaw[] = [
  { path: '/heckler/reports/:report', name: 'heckler-reports-report', component: () => import('./pages/reports/[report].vue') },
  { path: '/heckler/reports', name: 'heckler-reports', component: () => import('./pages/reports/index.vue') }
]
