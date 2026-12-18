/// <reference types="vite/client" />
import type { paths } from '../../client/src/schema'

// Types `useAtriumIntegration('heckler')` and `mockPackageApi('heckler', …)`
// by Heckler's API, from @refactor-circus/heckler-client's generated schema.
declare module '@refactor-circus/atrium' {
  interface AtriumIntegrationPaths {
    heckler: paths
  }
}
