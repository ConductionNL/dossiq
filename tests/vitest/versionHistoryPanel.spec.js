// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * VersionHistoryPanel: self-sufficient version-history modal.
 *
 * TWO CALLERS NOW (document-acts-reach-a-surface REQ-ZAK-020). The
 * `case-files` leaf opens it as an `open-modal` row action and CnFilesBrowser
 * merges the clicked node's `fileId` and `fileName` onto the props; the older
 * `props.row` path (the zaakinformatieobject row with `informatieobject`
 * inlined, merged by CnObjectListWidget, nextcloud-vue#1117) is still read,
 * second. The Documents tab that used the second path was retired on
 * 2026-09-13 and the panel had NO caller at all between then and this change.
 *
 * Handed neither prop, it refuses by name rather than rendering the empty
 * version list, because "no versions" and "no file" are different sentences.
 *
 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T07
 * @spec openspec/specs/document-zaakdossier/spec.md
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

const mockRequest = vi.fn()
const mockGet = vi.fn()

vi.mock('@nextcloud/axios', () => ({
	default: {
		request: (...a) => mockRequest(...a),
		get: (...a) => mockGet(...a),
		post: vi.fn(),
	},
}))
vi.mock('@nextcloud/router', () => ({
	generateRemoteUrl: (u) => u,
	generateUrl: (u) => u,
}))
vi.mock('@nextcloud/dialogs', () => ({ showSuccess: vi.fn(), showError: vi.fn() }))
const mockEmit = vi.fn()
vi.mock('@nextcloud/event-bus', () => ({ emit: (...a) => mockEmit(...a) }))

function control(name) {
	return defineComponent({
		name,
		props: ['size', 'disabled', 'title', 'type', 'name', 'description'],
		emits: ['close'],
		render() {
			// `name` and `description` are RENDERED, because the refusal this
			// panel shows lives entirely in those two props: a stub that drops
			// them makes "it says which file it could not find" unassertable.
			return h('div', { class: name }, [
				this.name ? h('span', { class: 'stub-name' }, this.name) : null,
				this.description
					? h('span', { class: 'stub-description' }, this.description)
					: null,
				...(this.$slots.default?.() ?? this.$slots.icon?.() ?? []),
			])
		},
	})
}

vi.mock('@nextcloud/vue', () => ({
	NcButton: control('NcButton'),
	NcEmptyContent: control('NcEmptyContent'),
	NcLoadingIcon: control('NcLoadingIcon'),
	NcModal: control('NcModal'),
}))
vi.mock('vue-material-design-icons/History.vue', () => ({
	default: control('History'),
}))

const { default: VersionHistoryPanel } =
	await import('../../src/modals/VersionHistoryPanel.vue')

/** The case route's answer: two earlier versions, newest first. */
const VERSIONS = {
	versions: [
		{
			revision: '1788347200',
			timestamp: '2026-09-02T10:00:00+00:00',
			size: null,
			author: '',
		},
		{
			revision: '1788260800',
			timestamp: '2026-09-01T10:00:00+00:00',
			size: null,
			author: '',
		},
	],
}

/** The same with the author and the byte count a real backend sends. */
const FULL_VERSIONS = {
	versions: [
		{
			revision: '1788260800',
			timestamp: '2026-09-01T10:00:00+00:00',
			size: 2048,
			author: 'bkeeper',
		},
	],
}

/**
 * The GET answers: the dossier listing for its path, the versions for the rest.
 *
 * @param {object} versions The versions answer.
 * @return {void}
 */
function answering(versions) {
	mockGet.mockImplementation((url) =>
		Promise.resolve({
			data: url.endsWith('/dossier') ? { informatieobjecten: [] } : versions,
		}),
	)
}

/** The calls that read versions, not the dossier listing. */
function versionReads() {
	return mockGet.mock.calls.filter(([url]) => url.includes('/versions'))
}

beforeEach(() => {
	mockRequest.mockReset()
	mockGet.mockReset()
	mockEmit.mockReset()
	answering(VERSIONS)
})

describe('VersionHistoryPanel', () => {
	it('reads the document off row.informatieobject, through the case route', async () => {
		const row = {
			id: 'zio-1',
			informatieobject: { fileId: 42, status: 'draft' },
		}
		const wrapper = mount(VersionHistoryPanel, {
			props: { open: true, caseId: 'case-7', row },
		})
		await flushPromises()

		expect(versionReads()).toEqual([
			['/apps/dossiq/api/cases/case-7/files/42/versions'],
		])
		expect(wrapper.vm.versions).toHaveLength(2)
	})

	// Decision 29 Nov 2026 (a): the reader's versions DAV holds no version of
	// a dossier file, so the panel must never ask it again.
	it('sends no DAV request at all', async () => {
		mount(VersionHistoryPanel, {
			props: { open: true, caseId: 'case-7', fileId: 42 },
		})
		await flushPromises()

		expect(mockRequest).not.toHaveBeenCalled()
	})

	it('reads nothing without a case to read the file through', async () => {
		const wrapper = mount(VersionHistoryPanel, {
			props: { open: true, fileId: 42 },
		})
		await flushPromises()

		expect(versionReads()).toHaveLength(0)
		expect(wrapper.vm.versions).toEqual([])
		expect(wrapper.text()).toContain('No previous versions')
	})

	it('disables restore for a final document, not for a draft one', async () => {
		const draft = mount(VersionHistoryPanel, {
			props: {
				open: true,
				row: { informatieobject: { fileId: 1, status: 'draft' } },
			},
		})
		await flushPromises()
		expect(draft.vm.restoreDisabled).toBe(false)

		const final = mount(VersionHistoryPanel, {
			props: {
				open: true,
				row: { informatieobject: { fileId: 1, status: 'final' } },
			},
		})
		await flushPromises()
		expect(final.vm.restoreDisabled).toBe(true)
	})

	it('restores a version through the case route and refreshes the page and its own list', async () => {
		mockRequest.mockResolvedValue({ data: {} })
		const post = vi.fn().mockResolvedValue({ data: { restored: '1788260800' } })
		const axios = (await import('@nextcloud/axios')).default
		axios.post = post
		const row = { informatieobject: { fileId: 42, status: 'draft' } }
		const wrapper = mount(VersionHistoryPanel, {
			props: { open: true, caseId: 'case-7', row },
		})
		await flushPromises()
		mockGet.mockClear()

		await wrapper.vm.restoreVersion({ id: '1788260800' })

		expect(post).toHaveBeenCalledWith(
			'/apps/dossiq/api/cases/case-7/files/42/versions/1788260800/restore',
		)
		expect(mockEmit).toHaveBeenCalledWith('cn:page:refresh')
		expect(versionReads()).toHaveLength(1)
	})

	it('restores nothing on a final document, whatever calls it', async () => {
		const post = vi.fn()
		const axios = (await import('@nextcloud/axios')).default
		axios.post = post
		const row = { informatieobject: { fileId: 42, status: 'final' } }
		const wrapper = mount(VersionHistoryPanel, {
			props: { open: true, caseId: 'case-7', row },
		})
		await flushPromises()

		await wrapper.vm.restoreVersion({ id: '1788260800' })

		expect(post).not.toHaveBeenCalled()
	})

	it('renders no modal at all when open is false', () => {
		const wrapper = mount(VersionHistoryPanel, {
			props: {
				open: false,
				row: { informatieobject: { fileId: 1, status: 'draft' } },
			},
		})
		expect(wrapper.find('.NcModal').exists()).toBe(false)
	})
})

describe('VersionHistoryPanel handed a file id', () => {
	it('reads the versions of the fileId the files browser clicked', async () => {
		const wrapper = mount(VersionHistoryPanel, {
			props: {
				open: true,
				caseId: 'case-7',
				fileId: 77,
				fileName: 'besluit.pdf',
			},
		})
		await flushPromises()

		expect(versionReads()).toEqual([
			['/apps/dossiq/api/cases/case-7/files/77/versions'],
		])
		expect(wrapper.vm.versions).toHaveLength(2)
	})

	it('prefers the fileId prop over a row that names another file', async () => {
		// Both callers can be present on an instance mid-migration. The node
		// the reader clicked is the one they meant, so the prop wins.
		const wrapper = mount(VersionHistoryPanel, {
			props: {
				open: true,
				fileId: 77,
				row: { informatieobject: { fileId: 42, status: 'draft' } },
			},
		})
		await flushPromises()

		expect(wrapper.vm.resolvedFileId).toBe(77)
	})

	it('refuses by name when it is handed neither a file id nor a row', async () => {
		const wrapper = mount(VersionHistoryPanel, {
			props: { open: true, caseId: 'case-7', fileName: 'besluit.pdf' },
		})
		await flushPromises()

		// The REFUSAL, not the empty list: no read went out at all, the
		// panel says which file it could not find, and the "No previous
		// versions" sentence is NOT what the reader is shown.
		expect(wrapper.text()).toContain('No file to read versions of')
		expect(wrapper.text()).toContain('besluit.pdf')
		expect(wrapper.text()).not.toContain('No previous versions')
		expect(versionReads()).toHaveLength(0)
		expect(wrapper.vm.hasNoFile).toBe(true)
	})

	// REQ-ZAK-020 asks the history to list each version with its moment, its
	// AUTHOR and its SIZE.
	it('shows the author and the size the server sent', async () => {
		answering(FULL_VERSIONS)
		const wrapper = mount(VersionHistoryPanel, {
			props: { open: true, caseId: 'case-7', fileId: 42 },
		})
		await flushPromises()

		expect(wrapper.vm.versions[0].author).toBe('bkeeper')
		expect(wrapper.vm.versions[0].size).toBe(2048)
		expect(wrapper.text()).toContain('bkeeper')
		expect(wrapper.text()).toContain('2 KB')
		expect(wrapper.text()).not.toContain('Unknown')
	})

	it('says Unknown only when the server really sent no author', async () => {
		const wrapper = mount(VersionHistoryPanel, {
			props: { open: true, caseId: 'case-7', fileId: 42 },
		})
		await flushPromises()

		expect(wrapper.vm.versions[0].size).toBeNull()
		expect(wrapper.text()).toContain('Unknown')
		expect(wrapper.text()).not.toContain('0 B')
	})

	it('lists nothing when the route refuses', async () => {
		mockGet.mockImplementation((url) =>
			url.endsWith('/dossier')
				? Promise.resolve({ data: { informatieobjecten: [] } })
				: Promise.reject(new Error('403')),
		)
		const wrapper = mount(VersionHistoryPanel, {
			props: { open: true, caseId: 'case-7', fileId: 42 },
		})
		await flushPromises()

		expect(wrapper.vm.versions).toEqual([])
		expect(wrapper.vm.loading).toBe(false)
	})

	it('scales a byte count to the unit a reader can hold', () => {
		const wrapper = mount(VersionHistoryPanel, { props: { open: false } })
		expect(wrapper.vm.formatSize(512)).toBe('512 B')
		expect(wrapper.vm.formatSize(2048)).toBe('2 KB')
		expect(wrapper.vm.formatSize(1024 * 1024 * 3.5)).toBe('3.5 MB')
		// An unsent size is not a zero-byte file.
		expect(wrapper.vm.formatSize(null)).toBe('')
		expect(wrapper.vm.formatSize(-1)).toBe('')
	})

	it('maps each route row into the same shape, numbered newest first', () => {
		const wrapper = mount(VersionHistoryPanel, {
			props: { open: false, fileId: 42 },
		})
		const data = {
			versions: [
				{
					revision: 'a',
					timestamp: '2026-09-01T10:00:00+00:00',
					size: 0,
					author: 'anna',
				},
				{ timestamp: 'x' },
				{ revision: 'b' },
			],
		}

		expect(wrapper.vm.parseVersions(data)).toEqual([
			{
				id: 'a',
				number: 2,
				timestamp: '2026-09-01T10:00:00+00:00',
				author: 'anna',
				size: 0,
			},
			{ id: 'b', number: 1, timestamp: '', author: '', size: null },
		])
		expect(Object.keys(wrapper.vm.parseVersions(data)[0])).toEqual([
			'id',
			'number',
			'timestamp',
			'author',
			'size',
		])
		expect(wrapper.vm.parseVersions({})).toEqual([])
		expect(wrapper.vm.parseVersions(null)).toEqual([])
	})

	it('scales and rounds every unit and reads a non-number as no size', () => {
		const wrapper = mount(VersionHistoryPanel, { props: { open: false } })
		expect(wrapper.vm.formatSize(0)).toBe('0 B')
		expect(wrapper.vm.formatSize(1023)).toBe('1023 B')
		expect(wrapper.vm.formatSize(1024)).toBe('1 KB')
		expect(wrapper.vm.formatSize(1500)).toBe('1.5 KB')
		expect(wrapper.vm.formatSize(1024 ** 3 * 2)).toBe('2 GB')
		expect(wrapper.vm.formatSize(1024 ** 5)).toBe('1024 TB')
		expect(wrapper.vm.formatSize(Infinity)).toBe('')
		expect(wrapper.vm.formatSize(NaN)).toBe('')
		expect(wrapper.vm.formatSize('2048')).toBe('')
		expect(wrapper.vm.formatSize(undefined)).toBe('')
	})
})

describe('VersionHistoryPanel opened from the case files (fileId, no row)', () => {
	// REQ-ZAK-006b: the case-files leaf hands only `fileId`, so the panel reads
	// the document's status from the case's dossier listing by that file id.
	it('disables restore when the dossier lists the file as final', async () => {
		mockGet.mockImplementation(() =>
			Promise.resolve({
				data: {
					informatieobjecten: [
						{ fileId: 41, status: 'draft' },
						{ fileId: 42, status: 'final' },
					],
				},
			}),
		)
		const wrapper = mount(VersionHistoryPanel, {
			props: { open: true, fileId: 42, caseId: 'case-7' },
		})
		await flushPromises()

		expect(mockGet).toHaveBeenCalledWith('/apps/dossiq/api/cases/case-7/dossier')
		expect(wrapper.vm.restoreDisabled).toBe(true)
	})

	it('keeps restore active for a draft file in the dossier', async () => {
		mockGet.mockImplementation(() =>
			Promise.resolve({
				data: { informatieobjecten: [{ fileId: 42, status: 'draft' }] },
			}),
		)
		const wrapper = mount(VersionHistoryPanel, {
			props: { open: true, fileId: 42, caseId: 'case-7' },
		})
		await flushPromises()

		expect(wrapper.vm.restoreDisabled).toBe(false)
	})

	it('reads no listing when a row is handed in, and the row decides', async () => {
		const wrapper = mount(VersionHistoryPanel, {
			props: {
				open: true,
				caseId: 'case-7',
				row: { informatieobject: { fileId: 42, status: 'final' } },
			},
		})
		await flushPromises()

		expect(
			mockGet.mock.calls.filter(([url]) => url.endsWith('/dossier')),
		).toHaveLength(0)
		expect(wrapper.vm.restoreDisabled).toBe(true)
	})

	it('leaves restore active when the listing cannot be read', async () => {
		mockGet.mockImplementation(() => Promise.reject(new Error('503')))
		const wrapper = mount(VersionHistoryPanel, {
			props: { open: true, fileId: 42, caseId: 'case-7' },
		})
		await flushPromises()

		expect(wrapper.vm.record).toBeNull()
		expect(wrapper.vm.restoreDisabled).toBe(false)
	})
})
