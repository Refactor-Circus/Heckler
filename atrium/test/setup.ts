import { useTestModule } from '@refactor-circus/atrium/testing'
import Heckler from '../src/atrium'

// Heckler's registrations, strings and routes, in every test file's app.
useTestModule(Heckler)
