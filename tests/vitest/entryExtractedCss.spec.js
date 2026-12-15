/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The bundles' component styles are extracted to stylesheets that the pages
 * link, instead of style-loader inserting them as <style> tags on every load
 * (~66 tags, 206 KB per dossiq page). A page that loads an entry must link the
 * entry's sheet and the shared library chunk's sheet, or its components
 * render unstyled.
 *
 * @spec openspec/specs/dashboard-widgets-on-demand/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const webpackConfig = fs.readFileSync(path.join(ROOT, 'webpack.config.js'), 'utf8')

describe('component styles are linked sheets', () => {
	it('uses no style-loader', () => {
		expect(webpackConfig).not.toMatch(/['"]style-loader['"]/)
		expect(webpackConfig).toMatch(/MiniCssExtractPlugin\.loader, 'css-loader'\]/)
	})

	it("writes the initial chunks' sheets to css/ and checks the linked ones are emitted", () => {
		expect(webpackConfig).toContain("'../css/'")
		expect(webpackConfig).toMatch(
			/LINKED_STYLES = \['main', 'adminSettings', 'shared-nc-vue'\]/,
		)
	})

	it.each([
		['templates/index.php', 'main'],
		['templates/settings/admin.php', 'adminSettings'],
	])(
		'%s links the shared library chunk sheet and the %s sheet after nextcloud-vue',
		(template, entry) => {
			const source = fs.readFileSync(path.join(ROOT, template), 'utf8')
			const library = source.indexOf("addStyle($appId, 'nextcloud-vue')")
			const shared = source.indexOf(
				"addStyle($appId, $appId . '-shared-nc-vue')",
			)
			const own = source.indexOf(`addStyle($appId, $appId . '-${entry}')`)
			expect(library).toBeGreaterThan(-1)
			expect(shared).toBeGreaterThan(library)
			expect(own).toBeGreaterThan(shared)
		},
	)
})
