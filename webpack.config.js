/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */
const { withLeanBundles } = require('@conduction/nextcloud-vue/webpack')
const webpackConfig = require('@nextcloud/webpack-vue-config')
const fs = require('fs')
const MiniCssExtractPlugin = require('mini-css-extract-plugin')
const path = require('path')
const { VueLoaderPlugin } = require('vue-loader')
const webpack = require('webpack')
const { appVersionDefinition } = require('./scripts/appVersion.js')

const buildMode = process.env.NODE_ENV
const isDev = buildMode === 'development'
// Production builds must not ship a full 'source-map' devtool: it emits a
// separate .js.map exposing original, unminified source alongside the
// publicly-served bundle. Use the non-source-exposing variant instead.
// @spec openspec/changes/performance-hardening-audit-log-and-boot/specs/performance-hardening/spec.md
webpackConfig.devtool = isDev ? 'cheap-source-map' : 'nosources-source-map'

webpackConfig.stats = {
	colors: true,
	modules: false,
}

const appId = 'dossiq'
webpackConfig.entry = {
	main: {
		import: path.join(__dirname, 'src', 'main.js'),
		filename: appId + '-main.js',
	},
	adminSettings: {
		import: path.join(__dirname, 'src', 'settings.js'),
		filename: appId + '-settings.js',
	},
	dashboardWidgets: {
		import: path.join(__dirname, 'src', 'dashboardWidgets.js'),
		// "l10n" in the name: Nextcloud then adds no catalogue with it (the
		// registrar loads it with the widgets, src/dashboardWidgets.js).
		filename: appId + '-dashboardWidgets-l10nOnDemand.js',
	},
	// On Mail's page: offers dossiq's New case dialog to OpenRegister's Mail
	// panel. Tiny on purpose; the dialog itself is an on-demand chunk.
	mailCreateDialog: {
		import: path.join(__dirname, 'src', 'mail-create-dialog.js'),
		// "l10n" in the name: Nextcloud adds no dossiq catalogue to Mail's page
		// with it; the dialog loads it when it opens.
		filename: appId + '-mail-create-dialog-l10nOnDemand.js',
	},
}

// @conduction/nextcloud-vue resolves normally from node_modules. To build
// against a local checkout instead, `npm i ../nextcloud-vue/` (npm symlinks
// it in) and run its own build there.
//
// This deliberately departs from company ADR-090 decisions 3–4 (an opt-in
// `USE_LOCAL_LIB` with a version guard here). Which library you build against
// is decided by the dependency itself, the pinned version or the local install,
// which is visible in package.json and the lockfile. A shell variable is not,
// does not work the same in every shell, and needed a version check only
// because webpack was picking the source instead of npm. That check was itself
// the bigger problem: a local checkout ahead of the release often still carries
// the released version number, so the check refused it and had to be patched
// out for every session of local library work.
webpackConfig.resolve = {
	extensions: ['.vue', '.js'],
	// Resolve the symlinked local checkout from its place INSIDE this app's
	// node_modules, not its real path. Needed because the library's dist
	// VENDORS @nextcloud/dialogs and imports it by relative path, which the
	// `@nextcloud/dialogs$` alias below cannot intercept — so that copy's bare
	// `@nextcloud/files` request resolves in the lib's own tree, and the
	// `buffer` polyfill it ends up needing is then searched for by walking up
	// from `../nextcloud-vue/`, escaping to `/` past the copy this app has
	// installed. Keeping the symlinked path gives npm-link semantics: the lib's
	// deps win, ours are the fallback. No effect when nothing is symlinked.
	symlinks: false,
	// @nextcloud/dialogs v6's FilePicker chunk imports node's 'path' module
	// (webpack 5 no longer auto-polyfills node core modules). The FilePicker
	// UI is not used by this app; stub it out rather than shipping a real
	// polyfill so the browser bundle stays free of node internals.
	fallback: {
		path: false,
	},
	alias: {
		'@': path.resolve(__dirname, 'src'),
		// Deduplicate shared packages so a symlinked local nextcloud-vue
		// checkout uses the same instances as the app (prevents dual-Pinia /
		// dual-Vue bugs).
		// VUE 3 STAGING (ADR-066): route the runtime `vue` import to @vue/compat
		// (MODE 2) so the un-migrated Vue-2 template syntax stays correct during
		// the straddle. vue-loader still finds the real compiler via vue/compiler-sfc.
		// PURE VUE 3 (ADR-066 task 6.1 — @vue/compat removed): point at the real
		// Vue 3 runtime, one ABSOLUTE file so dossiq + a symlinked lib share one
		// copy (dual-copy = two currentRenderingInstance states → CnAppRoot null
		// crash).
		vue$: path.resolve(
			__dirname,
			'node_modules/vue/dist/vue.runtime.esm-bundler.js',
		),
		// pinia 4 is ESM-only: exports maps '.' -> ./dist/pinia.js with no
		// main/module, so a directory alias no longer resolves. Point at the file.
		pinia$: path.resolve(__dirname, 'node_modules/pinia/dist/pinia.js'),
		// Dedupe vue-router to ONE copy (absolute file): a symlinked lib checkout
		// ships its own vue-router (a different MAJOR), so a per-importer resolve
		// gives @nextcloud/vue's RouterLink a different router instance than
		// app.use(router) provided → NcAppNavigationItem's <router-link> scoped
		// slot gets undefined props (href destructure crash). One copy = one router.
		'vue-router$': path.resolve(
			__dirname,
			'node_modules/vue-router/dist/vue-router.mjs',
		),
		// v9 is ESM-only: exports maps '.' -> ./dist/index.mjs with no main/module,
		// so a directory alias can't resolve it. Point at the explicit entry file
		// (also dedupes a symlinked lib checkout's own v9 copy onto this one).
		'@nextcloud/vue$': path.resolve(
			__dirname,
			'node_modules/@nextcloud/vue/dist/index.mjs',
		),
		// @nextcloud/dialogs v6 ships its stylesheet at dist/style.css and exposes it
		// via the package "exports" map. When nextcloud-vue imports
		// '@nextcloud/dialogs/style.css', this webpack build resolves the raw subpath
		// (not the exports condition), so point it at the real file explicitly.
		'@nextcloud/dialogs/style.css$': path.resolve(
			__dirname,
			'node_modules/@nextcloud/dialogs/dist/style.css',
		),
	},
}

webpackConfig.module = {
	rules: [
		{
			test: /\.vue$/,
			loader: 'vue-loader',
		},
		{
			test: /\.css$/,
			use: [MiniCssExtractPlugin.loader, 'css-loader'],
		},
		{
			// SCSS used by @conduction/nextcloud-vue components (e.g. CnCard, CnDataTable)
			test: /\.scss$/,
			use: [MiniCssExtractPlugin.loader, 'css-loader', 'sass-loader'],
		},
		{
			// Leaflet marker icons and other image assets
			test: /\.(png|jpe?g|gif|svg)$/,
			type: 'asset/resource',
			generator: {
				filename: 'img/[name][ext]',
			},
		},
	],
}

webpackConfig.plugins = [
	new VueLoaderPlugin(),
	new webpack.DefinePlugin({ appName: JSON.stringify(appId) }),
	// The version Nextcloud installed, read in the browser from the page's
	// `version` initial state, with appinfo/info.xml as the fallback.
	// @nextcloud/vue prints this global in the settings dialog footer. A build
	// time literal read "dossiq 0.1.0" (package.json) and later
	// "dossiq 0.4.47-unstable" on 0.4.48-beta (info.xml before the release bump).
	new webpack.DefinePlugin({
		appVersion: appVersionDefinition(appId),
	}),
]

// Force @nextcloud/dialogs to resolve from this app's node_modules,
// preventing the nextcloud-vue submodule's nested deps from leaking in.
//
// v7 IS ESM-ONLY: its exports map declares only '.' -> ./dist/index.mjs with no
// `main`/`module` fallback, so a DIRECTORY alias no longer resolves (webpack
// applies an exports map to a PACKAGE REQUEST, never to an absolutised path —
// the aliased directory has nothing to resolve against). Use an exact-match `$`
// alias onto the explicit entry FILE, exactly as `@nextcloud/vue$` does.
webpackConfig.resolve.alias['@nextcloud/dialogs$'] = path.resolve(
	__dirname,
	'node_modules/@nextcloud/dialogs/dist/index.mjs',
)

// @nextcloud/axios is pinned to ~2.5.2 (via package.json overrides) which still
// declares both `import` and `require` exports conditions, so the package can
// be required from @nextcloud/vue's CJS bundle without webpack 5 tripping on
// the exports field. No alias needed; the pin alone is sufficient. Mirrors
// decidesk's working webpack config.

// The manifest JSON goes into the bundle without its rationale keys
// (build/strip-notes-loader.js): about half of its bytes are `_note` prose.
webpackConfig.module.rules.push({
	test: /[\\/]src[\\/](manifest|menu-layout(\.simple)?|manifest\.d[\\/][^\\/]+)\.json$/,
	type: 'json',
	use: [path.join(__dirname, 'build', 'strip-notes-loader.js')],
})

// @nextcloud/vue declares no `sideEffects`, so webpack keeps every module its
// barrel re-exports (the emoji picker and its data, the rich-text and
// date-picker stacks) even where nothing imports them. Its modules have no
// import-time side effects other than their stylesheets, which stay included
// through the CSS rule's own default.
webpackConfig.module.rules.push({
	test: /[\\/]node_modules[\\/]@nextcloud[\\/]vue[\\/]dist[\\/].*\.m?js$/,
	sideEffects: false,
})

// A dynamic `import('@mdi/js')` (the library's icon browser) uses every export,
// and webpack keeps one copy of a module, so that copy landed in the entry
// bundle with all 7,000 icons, beside the few that @nextcloud/dialogs imports
// by name. Dynamic imports get a module of their own instead, so the static
// imports stay tree-shaken and the full set loads only with the icon browser.
webpackConfig.plugins.push(
	new webpack.NormalModuleReplacementPlugin(/^@mdi\/js$/, (resource) => {
		if (
			(resource.dependencies || []).some(
				(dependency) => dependency.type === 'import()',
			)
		) {
			resource.request = '@mdi/js/mdi.js?on-demand'
		}
	}),
)

// Share Vue + @nextcloud/vue + pinia + icons + @conduction/nextcloud-vue
// across every entry-point so each widget bundle no longer inlines its own
// ~5 MB framework copy. Stable filenames (no contenthash in the JS name)
// mean each widget's `Util::addScript` PHP call can reference the chunk
// directly without a manifest. The vendor chunk is loaded once and cached
// across every widget/page in the app.
// The Mail-page entry stays out of both shared chunks: Mail's page loads only
// that entry, so a shared chunk it waits on never arrives and it never runs.
// (@nextcloud/l10n resolves to the library's lean module, which the nc-vue
// group would otherwise take.)
const notMailEntry = (chunk) => chunk.name !== 'mailCreateDialog'

webpackConfig.optimization = {
	...(webpackConfig.optimization || {}),
	splitChunks: {
		...(webpackConfig.optimization?.splitChunks || {}),
		chunks: 'all',
		cacheGroups: {
			default: false,
			defaultVendors: false,
			ncVue: {
				name: appId + '-shared-nc-vue',
				// Initial chunks only (withLeanBundles narrows the function to
				// them): the library's own on-demand pieces (its widget
				// renderers, dialogs, charts, editors) stay async chunks
				// instead of being pulled into the one chunk every page loads.
				chunks: notMailEntry,
				// A symlinked local nextcloud-vue checkout resolves outside
				// node_modules (webpack follows the symlink to its real path),
				// so match on the `nextcloud-vue` path segment, not node_modules.
				test: /[\\/]node_modules[\\/]@nextcloud[\\/]vue[\\/]|[\\/]nextcloud-vue[\\/]/,
				// Only what both pages use (the app and the admin settings). A
				// module one entry alone needs stays in that entry's bundle, so
				// an app page no longer downloads the settings-only components
				// and the settings page not the app's: 413 KB less on every app
				// page, 1.4 MB less on the settings page.
				minChunks: 2,
				priority: 30,
				reuseExistingChunk: true,
				enforce: true,
				filename: appId + '-shared-nc-vue.js',
			},
			vendor: {
				name: appId + '-shared-vendor',
				chunks: notMailEntry,
				test: /[\\/]node_modules[\\/](vue|pinia|vue-material-design-icons|@vueuse|core-js)[\\/]/,
				priority: 20,
				reuseExistingChunk: true,
				enforce: true,
				filename: appId + '-shared-vendor.js',
			},
		},
	},
}

// css-loader writes no source maps into the JS (they put 483 KB of CSS
// mappings in dossiq-shared-nc-vue.js), and any cache group taking all chunks
// is narrowed to initial ones. See nextcloud-vue docs/tooling/lean-bundles.md.
// nextcloud-vue's stylesheet goes to css/nextcloud-vue.css, which every page
// loading the -shared-nc-vue chunk links (templates/index.php,
// templates/settings/admin.php, DashboardPageWidget::load()) instead of the
// bundles inserting ~1.1 MB of CSS text: a linked sheet stays parsed between
// page loads. The file is what '@conduction/nextcloud-vue/css/index.css' @imports.
class LibraryStylesheetCopy {
	apply(compiler) {
		compiler.hooks.afterEmit.tap('LibraryStylesheetCopy', () => {
			const entry = require.resolve('@conduction/nextcloud-vue/css/index.css')
			const imported = /@import\s+['"]([^'"]+)['"]/.exec(
				fs.readFileSync(entry, 'utf8'),
			)
			const source = imported
				? path.resolve(path.dirname(entry), imported[1])
				: entry
			fs.mkdirSync(path.join(__dirname, 'css'), { recursive: true })
			fs.copyFileSync(source, path.join(__dirname, 'css', 'nextcloud-vue.css'))
		})
	}
}
webpackConfig.plugins.push(new LibraryStylesheetCopy())

// Component styles go to stylesheets instead of ~66 <style> tags that
// dossiq-main and the shared chunk inserted on every page load: a linked sheet
// stays parsed between loads. The initial chunks' sheets land in css/ as
// dossiq-main.css, dossiq-adminSettings.css and dossiq-shared-nc-vue.css, which
// templates/index.php and templates/settings/admin.php link; an on-demand
// chunk's sheet (the Dashboard widgets, the Mail dialog) loads with the chunk.
// The order warnings are between independent, scoped component sheets that
// two on-demand chunks share.
webpackConfig.plugins.push(
	new MiniCssExtractPlugin({
		filename: ({ chunk }) =>
			'../css/'
			+ (chunk.name.startsWith(appId + '-')
				? chunk.name
				: appId + '-' + chunk.name)
			+ '.css',
		chunkFilename: appId + '-[name].css?v=[contenthash]',
		ignoreOrder: true,
	}),
)

// templates/index.php and templates/settings/admin.php load both shared
// chunks by name. With minChunks: 2 the library chunk exists only while both
// entries use the library, so a build that would leave a page loading a
// missing file fails here instead.
const SHARED_CHUNKS = [appId + '-shared-vendor.js', appId + '-shared-nc-vue.js']
// The extracted stylesheets those templates link.
const LINKED_STYLES = ['main', 'adminSettings', 'shared-nc-vue'].map(
	(name) => '../css/' + appId + '-' + name + '.css',
)
class SharedChunksEmitted {
	apply(compiler) {
		compiler.hooks.afterEmit.tap('SharedChunksEmitted', (compilation) => {
			for (const file of SHARED_CHUNKS) {
				if (!compilation.getAsset(file)) {
					compilation.errors.push(
						new Error(
							file
								+ ' was not emitted, but the page templates load it.',
						),
					)
				}
			}
			for (const file of LINKED_STYLES) {
				if (!compilation.getAsset(file)) {
					compilation.errors.push(
						new Error(
							file
								+ ' was not emitted, but the page templates link it.',
						),
					)
				}
			}
		})
	}
}
webpackConfig.plugins.push(new SharedChunksEmitted())

module.exports = withLeanBundles(webpackConfig)
