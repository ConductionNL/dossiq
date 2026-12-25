import { registerTranslations, seedSettingsReads } from '@conduction/nextcloud-vue'
import { createApp } from 'vue'
import AdminRoot from './views/settings/AdminRoot.vue'
import pinia from './pinia.js'
import { adminBootReads } from './services/adminBootReads.js'
import {
	moveTabQueryToFragment,
	scrollToWhenDrawn,
} from './utils/adminTabFragment.js'
// Sets __webpack_public_path__ before any dynamic import() runs, or the
// library's lazy chunks (the setup wizard's status fetch) resolve against
// /settings/admin and the wizard's cards come up empty.
import { whenLibraryTranslated } from './utils/whenLibraryTranslated.js'

import './publicPath.js'
// Library CSS: templates/settings/admin.php links css/nextcloud-vue.css (copied
// there by the build). Without it the admin page drew every library component
// unstyled (no table scroll box, no card look).

const libraryTranslationsReady = registerTranslations({ appId: 'dossiq' })

// The shell reads the open tab from the fragment (tabInFragment); an older
// ?tab=<id>#section-<x> address becomes #<id> first, then the section scrolls
// into view once its tab has drawn (openspec/changes/archive/2026-12-04-admin-settings-tabs).
const section = moveTabQueryToFragment()

// The form answered the page's settings reads in its own request; the
// sections take those answers instead of sending a burst of GETs at load
// (openspec/changes/archive/2026-12-04-admin-settings-tabs 2.3).
seedSettingsReads(adminBootReads())

const app = createApp(AdminRoot)
app.use(pinia)
app.config.globalProperties.t = t
app.config.globalProperties.n = n
whenLibraryTranslated(libraryTranslationsReady, () => {
	app.mount('#dossiq-settings')
	scrollToWhenDrawn(section)
})
