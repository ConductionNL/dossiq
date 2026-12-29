// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
/**
 * The field lists of the admin page's declarative settings sections
 * (CnSettingsFieldsSection), kept apart from AdminRoot so they can be read and
 * tested without mounting the page.
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

import { loadState } from '@nextcloud/initial-state'
import { QUEUE_URGENCY_FIELDS } from '../../utils/queueUrgencySettings.js'

/**
 * The condition that the chosen model is a cloud one.
 *
 * @type {object}
 */
const AI_MODEL_IS_CLOUD = { key: 'ai_model_type', equals: 'cloud' }

/**
 * Huisstijl: the organisation's name and logo are Nextcloud theming's, the
 * theme is thematiq's brand for dossiq, and only the name staff know the app by
 * is dossiq's own setting. Both theming writes are admin only on the server.
 *
 * The theme and the other logo are READ from thematiq, so they are offered only
 * where thematiq is installed: on an instance without it both fields asked
 * thematiq's routes on every open of the page, which answered 404 and drew
 * fields with nothing behind them. `OC.appswebroots` is keyed by installed app
 * id (as isFilinqInstalled reads it); where it is not known at all, as in a
 * unit test, the fields are kept.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @param {object|undefined} [roots] The app web roots; defaults to `OC.appswebroots`.
 * @return {Array<object>} The fields.
 * @spec openspec/specs/admin-settings/spec.md
 */
export function houseStyleFields(t, roots = globalThis.OC?.appswebroots) {
	const thematiq = thematiqInstalled(roots)
	return [
		organisationNameField(t),
		{
			// The lists of contacts and organisations open on this city
			// (`@config.municipalityCity`); empty leaves that lens out.
			key: 'municipality_city',
			label: t('dossiq', 'Municipality city'),
		},
		staffAppNameField(t),
		...(thematiq ? [themeField(t), logoField(t)] : []),
	]
}

/**
 * The name staff know the app by.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function staffAppNameField(t) {
	return {
		key: 'staff_app_name',
		label: t('dossiq', 'Name of the app for employees'),
		placeholder: 'Dossiq',
	}
}

/**
 * Whether thematiq is installed; true where the web roots are not known at all.
 *
 * @param {object|undefined|null} roots The app web roots.
 * @return {boolean} Whether to offer thematiq's fields.
 */
function thematiqInstalled(roots) {
	if (roots === undefined || roots === null) return true
	return Object.hasOwn(roots, 'thematiq')
}

/**
 * The organisation's name: Nextcloud theming's own, read from the
 * capabilities and written through theming's admin-only updateStylesheet.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function organisationNameField(t) {
	return {
		key: 'organisationName',
		label: t('dossiq', 'Name of the organisation'),
		url: '/ocs/v2.php/cloud/capabilities?format=json',
		valuePath: 'ocs.data.capabilities.theming.name',
		saveUrl: '/apps/theming/ajax/updateStylesheet',
		saveKey: 'value',
		saveParams: { setting: 'name' },
	}
}

/**
 * The theme: thematiq's brand for dossiq, chosen from thematiq's token sets.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function themeField(t) {
	return {
		key: 'theme',
		label: t('dossiq', 'Theme'),
		type: 'select',
		url: '/apps/thematiq/settings/app-brands',
		valuePath: 'brands.dossiq.tokenSet',
		saveUrl: '/apps/thematiq/settings/app-brands/dossiq',
		saveKey: 'tokenSet',
		optionsUrl: '/apps/thematiq/settings/app-brands',
		optionsPath: 'tokenSets',
		optionLabel: 'name',
		optionValue: 'id',
	}
}

/**
 * The other logo, uploaded through theming and read from thematiq.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function logoField(t) {
	return {
		key: 'logo',
		label: t('dossiq', 'Other logo'),
		hideLabel: true,
		uploadLabel: t('dossiq', 'Other logo'),
		type: 'image',
		url: '/apps/thematiq/settings/theming',
		valuePath: 'logo_url',
		initialsFrom: 'organisationName',
		uploadUrl: '/apps/theming/ajax/uploadImage',
		uploadParams: { key: 'logo' },
		uploadValuePath: 'data.url',
	}
}

/**
 * Teksten en toegang: the sender of dossiq's messages and the text above Mijn
 * zaken in the portal; which websites may call the portal is configured where
 * the portal runs, so it is a pointer here.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-shall-set-the-message-and-portal-texts-in-the-admin-settings
 */
export function textsAndAccessFields(t) {
	return [
		...messageTextFields(t),
		...dateAndTimeFields(t),
		...betaFeatureFields(t),
	]
}

/**
 * The notification kinds about a case, its handling and the case quota.
 *
 * @param {(app: string, text: string) => string} t The app's translate.
 * @return {Array<Array<string>>} The [subject, label] pairs.
 */
function caseNotificationKinds(t) {
	return [
		['note_mention', t('dossiq', 'You were mentioned in a note')],
		['case_status_changed', t('dossiq', 'A case you handle changed status')],
		[
			'case_role_notified',
			t('dossiq', 'A case you handle needs your attention'),
		],
		['milestone_bottleneck', t('dossiq', 'A case is stuck on a milestone')],
		['tenant_quota_soft_limit', t('dossiq', 'Quota nearly reached')],
	]
}

/**
 * The notification kinds about advice and transferred cases.
 *
 * @param {(app: string, text: string) => string} t The app's translate.
 * @return {Array<Array<string>>} The [subject, label] pairs.
 */
function adviceNotificationKinds(t) {
	return [
		[
			'advice_bottleneck',
			t('dossiq', 'Advice is piling up at an advisory body'),
		],
		['cases_reassigned', t('dossiq', 'Cases were transferred to you')],
		['advice_requested', t('dossiq', 'Advice requested')],
		['advies_ontvangen', t('dossiq', 'Advice received')],
		['advies_herinnering', t('dossiq', 'Advice reminder')],
	]
}

/**
 * The notification kinds about terms, deadlines and applicants.
 *
 * @param {(app: string, text: string) => string} t The app's translate.
 * @return {Array<Array<string>>} The [subject, label] pairs.
 */
function termNotificationKinds(t) {
	return [
		['woo_deadline_warning', t('dossiq', 'Woo deadline nearing')],
		['woo_deadline_overdue', t('dossiq', 'Woo deadline passed')],
		['dso_deadline_warning', t('dossiq', 'Permit deadline nearing')],
		['dso_deadline_critical', t('dossiq', 'Permit deadline critical')],
		['dso_deadline_overdue', t('dossiq', 'Permit deadline passed')],
		['dso_triage', t('dossiq', 'A DSO request needs a case type')],
		['term_nearing', t('dossiq', 'Term nearing')],
		['term_exceeded', t('dossiq', 'Term exceeded')],
		['applicant_responded', t('dossiq', 'The applicant responded')],
		['applicant_withdrew', t('dossiq', 'The applicant withdrew')],
	]
}

/**
 * The notification kinds about connections, the instance and complaints.
 *
 * @param {(app: string, text: string) => string} t The app's translate.
 * @return {Array<Array<string>>} The [subject, label] pairs.
 */
function systemNotificationKinds(t) {
	return [
		['stuf_circuit_open', t('dossiq', 'StUF connection paused')],
		['stuf_timeout', t('dossiq', 'StUF request timed out')],
		['stuf_permanent_error', t('dossiq', 'StUF request refused')],
		[
			'background_service_account_missing',
			t('dossiq', 'Background account missing'),
		],
		[
			'employee_complaint_threshold',
			t('dossiq', 'Employee reached the complaint threshold'),
		],
	]
}

/**
 * The notification kinds about files in a case dossier.
 *
 * @param {(app: string, text: string) => string} t The app's translate.
 * @return {Array<Array<string>>} The [subject, label] pairs.
 */
function documentNotificationKinds(t) {
	return [
		[
			'executable_refused',
			t('dossiq', 'An executable was removed from a case folder'),
		],
	]
}

/**
 * The administrator's own text for each notification dossiq sends
 * (REQ-CRS-13). One field per kind, keyed `notification_text_<subject>` as
 * `ConfigKeys::NOTIFICATION_TEXT_KEYS` lists them; the Notifier reads the key
 * on every notification, so a saved text reaches the next one of that kind.
 * An empty field keeps the shipped, translated wording.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-notification-req-crs-13
 */
export function notificationTextFields(t) {
	const kinds = [
		...caseNotificationKinds(t),
		...adviceNotificationKinds(t),
		...termNotificationKinds(t),
		...systemNotificationKinds(t),
		...documentNotificationKinds(t),
	]
	return [
		notificationTextsNote(t),
		...kinds.map(([subject, label]) => ({
			key: `notification_text_${subject}`,
			label,
			type: 'textarea',
		})),
	]
}

/**
 * The note under the card title that explains the texts.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function notificationTextsNote(t) {
	return {
		key: 'notificationTextsNote',
		// No label: the card is already called Notification texts (#6599).
		type: 'note',
		text: t(
			'dossiq',
			"The text under the title of each notification. Empty keeps the standard text. {name} is filled with the notification's own value of that name.",
		),
	}
}

/**
 * The sender of dossiq's messages, the text above Mijn zaken, and where the
 * allowed websites are set instead.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-shall-set-the-message-and-portal-texts-in-the-admin-settings
 */
function messageTextFields(t) {
	return [
		{
			key: 'email_from_name',
			label: t('dossiq', 'Sender of messages'),
		},
		{
			key: 'portal_intro_text',
			label: t('dossiq', 'Text above My cases in the portal'),
		},
		allowedWebsitesNote(t),
	]
}

/**
 * The note that points to where the allowed websites are set.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function allowedWebsitesNote(t) {
	return {
		key: 'allowedWebsites',
		label: t('dossiq', 'Allowed websites (CORS)'),
		type: 'note',
		text: t(
			'dossiq',
			'Set in the portal app (portaliq) and in Nextcloud, not here.',
		),
	}
}

/**
 * The time zones offered when the page got none from the server.
 *
 * @type {ReadonlyArray<string>}
 */
const FALLBACK_TIMEZONES = [
	'Europe/Amsterdam',
	'Europe/Brussels',
	'Europe/Berlin',
	'Europe/Paris',
	'UTC',
]

/**
 * The time zones the save accepts, as the server hands them to the page
 * (TenantConfigurationService::ALLOWED_TIMEZONES). The fallback is the same
 * list, for a page rendered without that state.
 *
 * @return {Array<string>} The zones.
 */
export function allowedTimezones() {
	let zones = null
	try {
		zones = loadState('dossiq', 'allowedTimezones', null)
	} catch {
		// No page to read state from (a field list built outside the browser).
	}
	return Array.isArray(zones) && zones.length > 0 ? zones : FALLBACK_TIMEZONES
}

/**
 * The time zone and the date format.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function dateAndTimeFields(t) {
	return [timezoneField(t), dateFormatField(t)]
}

/**
 * The time zone select.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function timezoneField(t) {
	return {
		key: 'timezone',
		label: t('dossiq', 'Time zone'),
		type: 'select',
		options: allowedTimezones().map((value) => ({ value, label: value })),
		default: 'Europe/Amsterdam',
		required: true,
	}
}

/**
 * The date format select.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function dateFormatField(t) {
	return {
		key: 'date_format',
		label: t('dossiq', 'Date format'),
		type: 'select',
		options: ['DD-MM-YYYY', 'YYYY-MM-DD', 'D MMMM YYYY'].map((value) => ({
			value,
			label: value,
		})),
		default: 'DD-MM-YYYY',
		required: true,
	}
}

/**
 * The beta features heading and its switches.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function betaFeatureFields(t) {
	return [
		{
			key: 'betaFeatures',
			label: t('dossiq', 'Beta features'),
			type: 'heading',
		},
		newCasePageSwitch(t),
	]
}

/**
 * The switch for the new case page.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function newCasePageSwitch(t) {
	return {
		key: 'feature_new_case_page',
		label: t('dossiq', 'New case page'),
		hint: t(
			'dossiq',
			'visible to everyone at once, without waiting for the cache',
		),
		type: 'switch',
		trueValue: 'true',
		falseValue: 'false',
	}
}

/**
 * The queue order on the Integrations tab: three thresholds that colour a
 * case red, orange and grey, and two weights. Saving sends only what changed.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 * @spec openspec/specs/werkvoorraad-intelligent-queue/spec.md
 */
export function queueOrderFields(t) {
	return [...queueDayFields(t), ...queueWeightFields(t)]
}

/**
 * A number field of the queue order, from its spec.
 *
 * @param {{key: string, label: string, hint: string, value: number, max: number, integer: boolean}} spec The field.
 * @return {object} The field.
 */
function queueNumberField(spec) {
	return {
		key: spec.key,
		label: spec.label,
		hint: spec.hint,
		type: 'number',
		integer: spec.integer,
		min: 0,
		max: spec.max,
		default: spec.value,
	}
}

/**
 * The three day thresholds of the queue order.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function queueDayFields(t) {
	return [
		...queueDayFieldsPart1(t),
		...queueDayFieldsPart2(t),
		...queueDayFieldsPart3(t),
	]
}

/**
 * Part of the fields of queueDayFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function queueDayFieldsPart1(t) {
	return [
		queueNumberField({
			key: 'queue_critical_days',
			label: t('dossiq', 'Late within (days)'),
			hint: t('dossiq', 'red'),
			value: 3,
			max: 60,
			integer: true,
		}),
	]
}

/**
 * Part of the fields of queueDayFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function queueDayFieldsPart2(t) {
	return [
		queueNumberField({
			key: 'queue_warning_days',
			label: t('dossiq', 'Soon within (days)'),
			hint: t('dossiq', 'orange'),
			value: 7,
			max: 120,
			integer: true,
		}),
	]
}

/**
 * Part of the fields of queueDayFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function queueDayFieldsPart3(t) {
	return [
		queueNumberField({
			key: 'queue_in_sight_days',
			label: t('dossiq', 'In sight within (days)'),
			hint: t('dossiq', 'grey'),
			value: 10,
			max: 180,
			integer: true,
		}),
	]
}

/**
 * The two weights of the queue order.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function queueWeightFields(t) {
	return [...queueWeightFieldsPart1(t), ...queueWeightFieldsPart2(t)]
}

/**
 * Part of the fields of queueWeightFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function queueWeightFieldsPart1(t) {
	return [
		queueNumberField({
			key: 'queue_idle_weight',
			label: t('dossiq', 'Weight per day waiting'),
			hint: t('dossiq', 'per day without action'),
			value: 0.5,
			max: 1.5,
			integer: false,
		}),
	]
}

/**
 * Part of the fields of queueWeightFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function queueWeightFieldsPart2(t) {
	return [
		queueNumberField({
			key: 'queue_resident_wait_weight',
			label: t('dossiq', 'Weight of waiting on the resident'),
			hint: t('dossiq', 'from 0 to 50'),
			value: 5,
			max: 50,
			integer: false,
		}),
	]
}

/**
 * The Kadaster (BRK) and WOZ bindings IntegrationMode reads: the source, the
 * service address and the key, which is written and never read back.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 * @spec openspec/specs/admin-settings/spec.md
 */
export function kadasterFields(t) {
	const modes = [
		{ value: 'log', label: t('dossiq', 'None: no requests go outside') },
		{ value: 'test', label: t('dossiq', 'Test register') },
		{ value: 'live', label: t('dossiq', 'Live') },
	]
	const keyHint = t('dossiq', 'Replace only; once saved it is never shown again.')
	return ['brk', 'woz'].flatMap((integration) => {
		const name =
			integration === 'brk'
				? t('dossiq', 'Kadaster (BRK)')
				: t('dossiq', 'WOZ')
		return kadasterIntegrationFields({ integration, name, modes, keyHint }, t)
	})
}

/**
 * The source, address and key of one Kadaster or WOZ binding.
 *
 * @param {{integration: string, name: string, modes: Array<object>, keyHint: string}} spec The binding.
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function kadasterIntegrationFields(spec, t) {
	const { integration, name } = spec
	return [
		{
			key: `integration.${integration}.mode`,
			label: t('dossiq', '{name}: source', { name }),
			type: 'select',
			options: spec.modes,
			default: 'log',
			// Off is one of the sources, so the choice is never empty: no clear button.
			required: true,
		},
		kadasterAddressAndKeyFields(spec, t),
	].flat()
}

/**
 * The service address and the key of one Kadaster or WOZ binding.
 *
 * @param {{integration: string, name: string, keyHint: string}} spec The binding.
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function kadasterAddressAndKeyFields(spec, t) {
	const key = (part) => `integration.${spec.integration}.${part}`
	return [
		kadasterAddressField({ key: key('baseUrl'), name: spec.name }, t),
		kadasterKeyField({ key: key('apiKey'), spec }, t),
	]
}

/**
 * The service address of one Kadaster or WOZ binding.
 *
 * @param {{key: string, name: string}} field The setting key and the name of the binding.
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function kadasterAddressField({ key, name }, t) {
	return {
		key,
		label: t('dossiq', '{name}: service address', { name }),
		placeholder: 'https://',
	}
}

/**
 * The API key of one Kadaster or WOZ binding, written and never read back.
 *
 * @param {{key: string, spec: {name: string, keyHint: string}}} field The setting key and the binding.
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function kadasterKeyField({ key, spec }, t) {
	return {
		key,
		label: t('dossiq', '{name}: API key', { name: spec.name }),
		type: 'secret',
		hint: spec.keyHint,
	}
}

/**
 * The tone of each connection status on the integrations table: a working
 * connection is green, a failing one red, a simulated one purple, an
 * unavailable one amber, the rest neutral.
 *
 * @type {Readonly<Record<string, string>>}
 * @spec openspec/specs/admin-settings/spec.md
 */
export const CONNECTION_STATUS_TONES = Object.freeze({
	configured: 'success',
	error: 'error',
	simulated: 'purple',
	unavailable: 'warning',
})

/**
 * The menu structure: the simple menu (the default) or the full one. The boot
 * code reads it at page load, so the saved note says when people see it.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 * @spec openspec/specs/nav-dedup-and-grouping/spec.md#REQ-PNDG-007
 */
export function menuStructureFields(t) {
	return [
		{
			key: 'menu_structure',
			label: t('dossiq', 'Menu'),
			type: 'radio',
			default: 'simple',
			options: menuStructureOptions(t),
		},
	]
}

/**
 * The simple and the full menu, with what each shows.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The options.
 */
function menuStructureOptions(t) {
	return [...menuStructureOptionsPart1(t), ...menuStructureOptionsPart2(t)]
}

/**
 * Part of the fields of menuStructureOptions.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function menuStructureOptionsPart1(t) {
	return [
		{
			value: 'simple',
			label: t('dossiq', 'Simple'),
			description: t('dossiq', 'Dashboard, My work, cases and relations'),
		},
	]
}

/**
 * Part of the fields of menuStructureOptions.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function menuStructureOptionsPart2(t) {
	return [
		{
			value: 'full',
			label: t('dossiq', 'Full'),
			description: t(
				'dossiq',
				'Also reports, administration and every module',
			),
		},
	]
}

/**
 * The queue urgency: when a case counts as critical or almost due, and what
 * priority and lying still weigh. The bounds are the server's
 * (UrgencyProfile.php), which clamps whatever still gets through.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 * @spec openspec/specs/admin-settings/spec.md
 */
export function queueUrgencyFields(t) {
	const text = queueUrgencyTexts(t)
	return QUEUE_URGENCY_FIELDS.map((spec) => ({
		key: spec.key,
		label: text[spec.field][0],
		hint: text[spec.field][1],
		type: 'number',
		integer: spec.whole,
		min: 0,
		max: spec.max,
		default: spec.default,
	}))
}

/**
 * The label and hint of each queue urgency field, by its field name.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Record<string, string[]>} The label and the hint.
 */
function queueUrgencyTexts(t) {
	return { ...queueUrgencyDayTexts(t), ...queueUrgencyWeightTexts(t) }
}

/**
 * The label and hint of the two day thresholds.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Record<string, string[]>} The label and the hint.
 */
function queueUrgencyDayTexts(t) {
	return {
		criticalDays: [
			t('dossiq', 'Critical from, working days left'),
			t('dossiq', 'From 0 to 60. Default 3.'),
		],
		warningDays: [
			t('dossiq', 'Almost due from, working days left'),
			t('dossiq', 'From 0 to 120. Default 7.'),
		],
	}
}

/**
 * The label and hint of the two weights.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Record<string, string[]>} The label and the hint.
 */
function queueUrgencyWeightTexts(t) {
	return {
		priorityWeight: [
			t('dossiq', 'Weight of the priority'),
			t('dossiq', 'Points per step from low to urgent, 0 to 50. Default 10.'),
		],
		idleWeight: [
			t('dossiq', 'Weight of the time lying still'),
			t('dossiq', 'Points per day without activity, 0 to 1.5. Default 0.5.'),
		],
	}
}

/**
 * The consultation behaviour: the default term, the warning offset, the base
 * of the external response links and the bottleneck threshold.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 * @spec openspec/specs/admin-settings/spec.md
 */
export function consultationFields(t) {
	return [
		...consultationTermFields(t),
		{
			key: 'consultation_external_response_url',
			label: t('dossiq', 'Address for external responses'),
			placeholder: 'https://dossiq.example.org/consultation/respond/',
			pattern: '^https://',
			patternMessage: t('dossiq', 'Starts with https://'),
		},
		consultationBottleneckField(t),
	]
}

/**
 * The default consultation term and how many days ahead to warn, in whole days.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function consultationTermFields(t) {
	return [...consultationTermFieldsPart1(t), ...consultationTermFieldsPart2(t)]
}

/**
 * Part of the fields of consultationTermFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function consultationTermFieldsPart1(t) {
	return [
		{
			key: 'consultation_default_deadline_days',
			label: t('dossiq', 'Standard term in days'),
			type: 'number',
			integer: true,
			min: 0,
			default: 28,
		},
	]
}

/**
 * Part of the fields of consultationTermFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function consultationTermFieldsPart2(t) {
	return [
		{
			key: 'consultation_warning_offset_days',
			label: t('dossiq', 'Warn, days ahead'),
			type: 'number',
			integer: true,
			min: 0,
			default: 5,
		},
	]
}

/**
 * The overdue rate from which an advisory body counts as a bottleneck.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function consultationBottleneckField(t) {
	return {
		key: 'consultation_bottleneck_threshold',
		advanced: true,
		label: t('dossiq', 'Bottleneck overdue-rate threshold (0-1)'),
		type: 'number',
		min: 0,
		max: 1,
		default: 0.2,
		hint: t(
			'dossiq',
			'When an advisory body exceeds this overdue-rate over the trailing 30 days, the bottleneck workflow notifies coordinators.',
		),
	}
}

/**
 * The review reports: who may read the throughput per reviewer, and the two
 * switches. The server refuses the throughput switch without an existing
 * reader group, and the section shows that sentence.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 * @spec openspec/specs/woo-review-reports/spec.md#requirement-both-reports-are-opt-in-per-organisation-off-by-default-req-wrr-001
 */
export function reviewReportFields(t) {
	return [
		...reviewReportFieldsPart1(t),
		...reviewReportFieldsPart2(t),
		...reviewReportFieldsPart3(t),
	]
}

/**
 * Part of the fields of reviewReportFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function reviewReportFieldsPart1(t) {
	return [
		{
			key: 'reviewerThroughputReaders',
			label: t('dossiq', 'Reader group for the throughput report'),
			hint: t(
				'dossiq',
				'The id of an existing Nextcloud group. Administrators outside it cannot read the report either.',
			),
		},
	]
}

/**
 * Part of the fields of reviewReportFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function reviewReportFieldsPart2(t) {
	return [
		{
			key: 'reviewerThroughputReport',
			label: t('dossiq', 'Report throughput per reviewer per day'),
			type: 'switch',
			trueValue: 'true',
			falseValue: 'false',
		},
	]
}

/**
 * Part of the fields of reviewReportFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function reviewReportFieldsPart3(t) {
	return [
		{
			key: 'collectionPartiesReport',
			label: t(
				'dossiq',
				'Report collected mail by sender, recipient and domain',
			),
			type: 'switch',
			trueValue: 'true',
			falseValue: 'false',
		},
	]
}

/**
 * The payment callback: the shared secret the public callback checks the
 * signature with. It is shown back to an administrator, who hands it to the
 * integrator, and can be generated here.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 * @spec openspec/specs/admin-settings/spec.md
 */
export function paymentCallbackFields(t) {
	return [
		...paymentCallbackFieldsPart1(t),
		...paymentCallbackFieldsPart2(t),
		...paymentCallbackFieldsPart3(t),
	]
}

/**
 * Part of the fields of paymentCallbackFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function paymentCallbackFieldsPart1(t) {
	return [
		{
			key: 'callback-secret-missing',
			type: 'status',
			tone: 'warning',
			text: t(
				'dossiq',
				'No callback secret is configured. Every payout confirmation callback is currently being rejected with HTTP 401.',
			),
			visibleWhen: { key: 'payout_callback_secret', empty: true },
		},
	]
}

/**
 * Part of the fields of paymentCallbackFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function paymentCallbackFieldsPart2(t) {
	return [
		{
			key: 'payout_callback_secret',
			label: t('dossiq', 'Payout callback secret'),
			type: 'password',
			hint: t(
				'dossiq',
				'Shared HMAC-SHA256 signing secret. Provide this value to the ERP or Integriq integrator so it can sign X-Procest-Signature headers.',
			),
		},
	]
}

/**
 * Part of the fields of paymentCallbackFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function paymentCallbackFieldsPart3(t) {
	return [
		{
			key: 'generate-callback-secret',
			label: t('dossiq', 'Generate random secret'),
			type: 'action',
			fill: { key: 'payout_callback_secret', bytes: 32 },
			// Beside Save, as the board draws it (nc-vue `placement: 'save'`).
			placement: 'save',
		},
	]
}

/**
 * The store registry: the OpenRegister instance the Store page browses, its
 * register and the write-only token.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 * @spec openspec/specs/admin-settings/spec.md
 */
export function storeRegistryFields(t) {
	return [...storeRegistryFieldsPart1(t), ...storeRegistryFieldsPart2(t)]
}

/**
 * Part of the fields of storeRegistryFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function storeRegistryFieldsPart1(t) {
	return [
		{
			key: 'store-offline',
			type: 'status',
			text: t(
				'dossiq',
				'A marketplace registry is another OpenRegister instance that publishes case configuration. Leave the address empty to keep dossiq offline: nothing is requested from the network until one is set.',
			),
		},
	]
}

/**
 * Part of the fields of storeRegistryFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function storeRegistryFieldsPart2(t) {
	return [
		{
			key: 'registryUrl',
			label: t('dossiq', 'Registry address'),
			placeholder: 'https://registry.example.org',
		},
		{
			key: 'registryRegister',
			label: t('dossiq', 'Register on that instance'),
			default: 'dossiq',
		},
		registryTokenField(t),
	]
}

/**
 * The write-only registry token, never shown again after saving.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function registryTokenField(t) {
	return {
		key: 'registryToken',
		label: t('dossiq', 'Registry token'),
		type: 'secret',
		setKey: 'registryTokenSet',
		hint: t(
			'dossiq',
			'The token is never shown again after saving. Leave it empty to keep the one already stored.',
		),
	}
}

/**
 * An ISO 8601 duration: P, then years to days, then T and hours to seconds,
 * with at least one part.
 *
 * @type {string}
 */
export const ISO_DURATION_PATTERN =
	'^P(?!$)(\\d+Y)?(\\d+M)?(\\d+W)?(\\d+D)?(T(?=\\d)(\\d+H)?(\\d+M)?(\\d+S)?)?$'

/**
 * Archiving: how often a reviewer is reminded of the archival decisions they
 * hold. The setting is OpenRegister's, read and written on its own endpoint;
 * dossiq keeps no copy.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 * @spec openspec/specs/archief-edepot-handover/spec.md
 */
export function archivalFields(t) {
	const hint = reviewReminderHint(t)
	return [
		{
			key: 'reviewReminderFrequency',
			label: t('dossiq', 'Review reminder frequency'),
			hint,
			required: true,
			default: 'P7D',
			pattern: ISO_DURATION_PATTERN,
			patternMessage: hint,
		},
	]
}

/**
 * The hint under the review reminder frequency.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {string} The hint.
 */
function reviewReminderHint(t) {
	return t('dossiq', 'An ISO 8601 duration, for example P7D for every seven days.')
}

/**
 * The KCC bridge behaviour: how a caller is identified, what the case summary
 * holds, how often sentiment and availability are read, when a call plan
 * overflows, and the words that flag negative sentiment. The defaults are the
 * server's (SettingsService::KCC_DEFAULTS).
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 * @spec openspec/specs/admin-settings/spec.md
 */
export function contactCentreFields(t) {
	return [...contactCentreFieldsPart1(t), ...contactCentreFieldsPart2(t)]
}

/**
 * Part of the fields of contactCentreFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function contactCentreFieldsPart1(t) {
	return [
		{
			key: 'kcc-scope',
			type: 'status',
			text: t(
				'dossiq',
				'Configure how the KCC-werkplek bridge identifies burgers, opens the case-voorblad, scores sentiment, and routes calls. DigiD authentication and the telephony screen-pop are delivered by Integriq and pipelinq respectively; only the Dossiq-side behaviour is configured here.',
			),
		},
		identificationMethodField(t),
		identificationThresholdField(t),
		...contactCentreNumberFields(t),
	]
}

/**
 * Part of the fields of contactCentreFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function contactCentreFieldsPart2(t) {
	return [sentimentTriggerWordsField(t)]
}

/**
 * A number setting of the KCC bridge, its default doubling as the placeholder.
 *
 * @param {{key: string, label: string, hint?: string}} setting The setting, its label and an optional hint.
 * @param {number} fallback The server's default.
 * @return {object} The field.
 */
function contactCentreNumber(setting, fallback) {
	return {
		key: setting.key,
		label: setting.label,
		type: 'number',
		min: 0,
		default: fallback,
		placeholder: String(fallback),
		...(setting.hint ? { hint: setting.hint } : {}),
	}
}

/**
 * How a caller is identified: DigiD, identification questions, or both.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function identificationMethodField(t) {
	return {
		key: 'identification_method',
		label: t('dossiq', 'Identification method'),
		type: 'select',
		required: true,
		default: 'both',
		options: identificationMethodOptions(t),
		hint: identificationMethodFieldHint(t),
	}
}

/**
 * The ways a caller can be identified.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The options.
 */
function identificationMethodOptions(t) {
	return [
		{ value: 'digid', label: 'DigiD' },
		{
			value: 'bsn_questions',
			label: t('dossiq', 'Identification questions'),
		},
		{ value: 'both', label: t('dossiq', 'Both') },
	]
}

/**
 * The hint text of identificationMethodField.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {string} The text.
 */
function identificationMethodFieldHint(t) {
	return t(
		'dossiq',
		'Whether burgers are identified via DigiD (portaal/chat), identificatievragen (telefoon), or both.',
	)
}

/**
 * The match score from which a caller is linked and sees the full case information.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function identificationThresholdField(t) {
	return {
		...contactCentreNumber(
			{
				key: 'identification_score_threshold',
				label: t('dossiq', 'Identification score threshold (0.6 - 1.0)'),
				hint: identificationThresholdFieldHint(t),
			},
			0.8,
		),
		max: 1,
	}
}

/**
 * The hint text of identificationThresholdField.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {string} The text.
 */
function identificationThresholdFieldHint(t) {
	return t(
		'dossiq',
		'Minimum identificatievragen match score to link a burger and reveal full zaaksinfo. Below the threshold, only openbare zaaksinformatie is shown.',
	)
}

/**
 * How often sentiment and availability are read, how much the voorblad and
 * history show, and when a call plan overflows.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function contactCentreNumberFields(t) {
	return [
		...contactCentreNumberFieldsPart1(t),
		...contactCentreNumberFieldsPart2(t),
		...contactCentreNumberFieldsPart3(t),
		...contactCentreNumberFieldsPart4(t),
		...contactCentreNumberFieldsPart5(t),
		...contactCentreNumberFieldsPart6(t),
	]
}

/**
 * Part of the fields of contactCentreNumberFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function contactCentreNumberFieldsPart1(t) {
	return [
		contactCentreNumber(
			{
				key: 'sentiment_polling_interval',
				label: t('dossiq', 'Sentiment polling interval (seconds)'),
			},
			5,
		),
	]
}

/**
 * Part of the fields of contactCentreNumberFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function contactCentreNumberFieldsPart2(t) {
	return [
		contactCentreNumber(
			{
				key: 'specialist_availability_polling_interval',
				label: t(
					'dossiq',
					'Specialist availability polling interval (seconds)',
				),
			},
			30,
		),
	]
}

/**
 * Part of the fields of contactCentreNumberFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function contactCentreNumberFieldsPart3(t) {
	return [
		contactCentreNumber(
			{
				key: 'max_zaken_voorblad',
				label: t('dossiq', 'Max open zaken in voorblad'),
			},
			10,
		),
	]
}

/**
 * Part of the fields of contactCentreNumberFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function contactCentreNumberFieldsPart4(t) {
	return [
		contactCentreNumber(
			{
				key: 'max_contactmomenten_history',
				label: t('dossiq', 'Max contactmomenten in history'),
			},
			5,
		),
	]
}

/**
 * Part of the fields of contactCentreNumberFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function contactCentreNumberFieldsPart5(t) {
	return [
		contactCentreNumber(
			{
				key: 'belplan_overflow_threshold_wachttijd',
				label: t(
					'dossiq',
					'Belplan overflow threshold: wachttijd (seconds)',
				),
			},
			180,
		),
	]
}

/**
 * Part of the fields of contactCentreNumberFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function contactCentreNumberFieldsPart6(t) {
	return [
		contactCentreNumber(
			{
				key: 'belplan_overflow_threshold_wachtrij_lengte',
				label: t('dossiq', 'Belplan overflow threshold: wachtrij lengte'),
			},
			5,
		),
	]
}

/**
 * The words that flag negative sentiment, one per line.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function sentimentTriggerWordsField(t) {
	return {
		key: 'sentiment_trigger_words',
		label: t('dossiq', 'Sentiment trigger words (one per line)'),
		type: 'lines',
		saveAs: 'json',
		rows: 5,
		wide: true,
		placeholder: 'klacht\nadvocaat\nwethouder\nmedia',
		hint: t(
			'dossiq',
			'Dutch words that flag negative sentiment and trigger an escalation recommendation. One word or phrase per line.',
		),
	}
}

/**
 * The group the background service account joins.
 *
 * @type {string}
 */
export const BACKGROUND_SERVICE_GROUP = 'dossiq-background-service'

/**
 * The account background jobs save as: its user name, and a warning naming
 * what is wrong with it while it cannot be used.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 * @spec openspec/specs/admin-settings/spec.md
 */
export function backgroundAccountFields(t) {
	return [backgroundAccountReasonField(t), backgroundAccountUserField(t)]
}

/**
 * The warning that says why the chosen background account cannot be used.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function backgroundAccountReasonField(t) {
	const until = backgroundAccountUntil(t)
	return {
		key: 'reason',
		type: 'status',
		tone: 'warning',
		visibleWhen: { key: 'usable', equals: false },
		textMap: {
			unknown: `${t('dossiq', 'The chosen account does not exist.')} ${until}`,
			disabled: `${t('dossiq', 'The chosen account is disabled.')} ${until}`,
			'not-in-group': `${t('dossiq', 'The chosen account is not in the group {group}.', { group: BACKGROUND_SERVICE_GROUP })} ${until}`,
			'*': `${t('dossiq', 'No account is chosen.')} ${until}`,
		},
	}
}

/**
 * The sentence that says what happens until an account is chosen.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {string} The sentence.
 */
function backgroundAccountUntil(t) {
	return t(
		'dossiq',
		'Until you choose one, reminders on suspended terms are not sent and nothing is saved.',
	)
}

/**
 * The Nextcloud user name of the background account.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function backgroundAccountUserField(t) {
	return {
		key: 'userId',
		label: t('dossiq', 'Nextcloud user name'),
		required: true,
		hint: t(
			'dossiq',
			'The account joins the group {group}. Pick an account nobody signs in with.',
			{ group: BACKGROUND_SERVICE_GROUP },
		),
	}
}

/**
 * AI-assisted processing: the global switch, the model, the features, the
 * privacy acknowledgements and a connection test. Everything after the
 * global switch shows only while it is on.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 * @spec openspec/specs/ai-assistance/spec.md
 */
export function aiFields(t) {
	const on = { key: 'ai_enabled', equals: true }
	const fields = [
		{
			key: 'ai_enabled',
			label: t('dossiq', 'Switch on AI-assisted processing'),
			type: 'switch',
		},
		...aiModelFields(t, on),
		...aiFeatureFields(t, on),
		...aiPrivacyFields(t, on),
		...aiConnectionTestFields(t, on),
	]
	// The card lays its fields out in two columns, model address beside model
	// name as board DqAdminSettings draws them; a switch or a choice
	// keeps a row of its own.
	return fields.map(widenOwnRowField)
}

/**
 * A switch or a choice keeps a row of its own; any other field is left as it is.
 *
 * @param {object} field The field.
 * @return {object} The field, wide when it is a switch or a choice.
 */
function widenOwnRowField(field) {
	return field.type === 'switch' || field.type === 'radio'
		? { ...field, wide: true }
		: field
}

/**
 * The model the AI steps run on: local or cloud, its address and name, and
 * for a cloud model the warning and the API key.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @param {object} on The condition under which AI is switched on.
 * @return {Array<object>} The fields.
 */
function aiModelFields(t, on) {
	return [
		aiModelKindField(t, on),
		aiCloudWarningField(t, [on, AI_MODEL_IS_CLOUD]),
		aiModelUrlField(t, on),
		aiModelNameField(t, on),
		aiApiKeyField(t, on),
	]
}

/**
 * The address of the model.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @param {object} on The condition under which AI is switched on.
 * @return {object} The field.
 */
function aiModelUrlField(t, on) {
	return {
		key: 'ai_model_url',
		label: t('dossiq', 'Address of the model'),
		visibleWhen: on,
	}
}

/**
 * The name of the model.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @param {object} on The condition under which AI is switched on.
 * @return {object} The field.
 */
function aiModelNameField(t, on) {
	return {
		key: 'ai_model_name',
		label: t('dossiq', 'Model name'),
		placeholder: 'llama3.1',
		visibleWhen: on,
	}
}

/**
 * The API key of a cloud model, written and never read back.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @param {object} on The condition under which AI is switched on.
 * @return {object} The field.
 */
function aiApiKeyField(t, on) {
	return {
		key: 'ai_api_key',
		label: t('dossiq', 'API Key'),
		type: 'secret',
		setKey: 'ai_api_key_set',
		visibleWhen: [on, AI_MODEL_IS_CLOUD],
	}
}

/**
 * The choice between a local and a cloud model.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @param {object} on The condition under which AI is switched on.
 * @return {object} The field.
 */
function aiModelKindField(t, on) {
	return {
		key: 'ai_model_type',
		label: t('dossiq', 'Kind of model'),
		type: 'radio',
		default: 'local',
		options: aiModelKindOptions(t),
		visibleWhen: on,
	}
}

/**
 * The local and the cloud model, with where the data goes.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The options.
 */
function aiModelKindOptions(t) {
	return [
		{
			value: 'local',
			label: t('dossiq', 'Local (Ollama)'),
			description: t('dossiq', 'Data stays on your own servers'),
		},
		{
			value: 'cloud',
			label: t('dossiq', 'Cloud'),
			description: t('dossiq', 'A provider outside your organisation'),
		},
	]
}

/**
 * The warning that a cloud model sends case data outside the organisation.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @param {Array<object>} visibleWhen While AI is on and the model is a cloud one.
 * @return {object} The field.
 */
function aiCloudWarningField(t, visibleWhen) {
	return {
		key: 'cloud-warning',
		type: 'status',
		tone: 'warning',
		text: t(
			'dossiq',
			'Warning: Case data will be sent to an external service. Ensure this complies with your data processing agreements.',
		),
		visibleWhen,
	}
}

/**
 * The heading and one switch per AI feature.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @param {object} on The condition under which AI is switched on.
 * @return {Array<object>} The fields.
 */
function aiFeatureFields(t, on) {
	const features = aiFeatureList(t)
	return [
		{
			key: 'heading-features',
			label: t('dossiq', 'Features'),
			type: 'heading',
			advanced: true,
			visibleWhen: on,
		},
		...features.map(([key, label]) => advancedSwitch({ key, label }, on)),
	]
}

/**
 * The AI features, each as its setting key and label.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<[string, string]>} The features.
 */
function aiFeatureList(t) {
	return [
		['ai_feature_classification', t('dossiq', 'Document classification')],
		['ai_feature_extraction', t('dossiq', 'Data extraction')],
		['ai_feature_qa', t('dossiq', 'Knowledge base Q&A')],
		['ai_feature_summary', t('dossiq', 'Auto-summarization')],
		['ai_feature_routing', t('dossiq', 'Routing suggestions')],
		['ai_feature_decision_support', t('dossiq', 'Decision support')],
	]
}

/**
 * A switch among the advanced AI settings, shown while AI is on.
 *
 * @param {{key: string, label: string}} setting The setting and its label.
 * @param {object} on The condition under which AI is switched on.
 * @return {object} The field.
 */
function advancedSwitch(setting, on) {
	return {
		key: setting.key,
		label: setting.label,
		type: 'switch',
		advanced: true,
		visibleWhen: on,
	}
}

/**
 * Privacy and compliance: stripping personal data, the DPIA acknowledgement
 * and the warning while it is missing.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @param {object} on The condition under which AI is switched on.
 * @return {Array<object>} The fields.
 */
function aiPrivacyFields(t, on) {
	return [
		...aiPrivacyFieldsPart1(t, on),
		...aiPrivacyFieldsPart2(t, on),
		...aiPrivacyFieldsPart3(t, on),
	]
}

/**
 * Part of the fields of aiPrivacyFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @param {object} on The condition under which AI is switched on.
 * @return {Array<object>} The fields.
 */
function aiPrivacyFieldsPart1(t, on) {
	return [
		{
			key: 'heading-privacy',
			label: t('dossiq', 'Privacy and compliance'),
			type: 'heading',
			advanced: true,
			visibleWhen: on,
		},
	]
}

/**
 * Part of the fields of aiPrivacyFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @param {object} on The condition under which AI is switched on.
 * @return {Array<object>} The fields.
 */
function aiPrivacyFieldsPart2(t, on) {
	return [
		advancedSwitch(
			{
				key: 'ai_pii_stripping',
				label: t(
					'dossiq',
					'Strip PII (BSN, financial data) from AI prompts',
				),
			},
			on,
		),
	]
}

/**
 * Part of the fields of aiPrivacyFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @param {object} on The condition under which AI is switched on.
 * @return {Array<object>} The fields.
 */
function aiPrivacyFieldsPart3(t, on) {
	return [
		advancedSwitch(
			{
				key: 'ai_dpia_acknowledged',
				label: t(
					'dossiq',
					'DPIA (Data Protection Impact Assessment) has been completed',
				),
			},
			on,
		),
		aiDpiaWarningField(t, [on, { key: 'ai_dpia_acknowledged', equals: false }]),
	]
}

/**
 * The warning that a DPIA is required before AI meets personal data.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @param {Array<object>} visibleWhen While AI is on and the DPIA is not acknowledged.
 * @return {object} The field.
 */
function aiDpiaWarningField(t, visibleWhen) {
	return {
		key: 'dpia-warning',
		type: 'status',
		tone: 'warning',
		text: t(
			'dossiq',
			'A DPIA is required before you use AI features with personal data. Until you acknowledge it here, every AI feature stays off.',
		),
		visibleWhen,
	}
}

/**
 * The heading and the button that tests the connection to the model.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @param {object} on The condition under which AI is switched on.
 * @return {Array<object>} The fields.
 */
function aiConnectionTestFields(t, on) {
	return [
		...aiConnectionTestFieldsPart1(t, on),
		...aiConnectionTestFieldsPart2(t, on),
	]
}

/**
 * Part of the fields of aiConnectionTestFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @param {object} on The condition under which AI is switched on.
 * @return {Array<object>} The fields.
 */
function aiConnectionTestFieldsPart1(t, on) {
	return [
		{
			key: 'heading-test',
			label: t('dossiq', 'Connection test'),
			type: 'heading',
			visibleWhen: on,
		},
	]
}

/**
 * Part of the fields of aiConnectionTestFields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @param {object} on The condition under which AI is switched on.
 * @return {Array<object>} The fields.
 */
function aiConnectionTestFieldsPart2(t, on) {
	return [
		{
			key: 'test-connection',
			label: t('dossiq', 'Test connection'),
			type: 'action',
			url: '/apps/dossiq/api/ai/health',
			okPath: 'healthy',
			visibleWhen: on,
		},
	]
}

/**
 * The daily digest a person gets: on or off, and the hour (DqPersoonlijkeInstellingen "Dagoverzicht", #5348).
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 * @spec openspec/specs/my-work/spec.md
 */
export function workDigestFields(t) {
	return [
		{
			key: 'enabled',
			label: t('dossiq', 'Send me a daily digest of my open work'),
			type: 'switch',
			default: true,
		},
		digestHourField(t),
	]
}

/**
 * The hour of the day the digest goes out, shown while it is on.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function digestHourField(t) {
	return {
		key: 'hour',
		label: t('dossiq', 'Hour of the day'),
		type: 'select',
		options: Array.from({ length: 24 }, (_, hour) => ({
			value: hour,
			label: t('dossiq', '{hour}:00', { hour: String(hour).padStart(2, '0') }),
		})),
		default: 8,
		visibleWhen: { key: 'enabled', equals: true },
	}
}

/**
 * The case number pattern used while none is set, shown as the placeholder so
 * an empty field says what it means. Mirrors CaseNumberRecognizer::DEFAULT_PATTERN.
 *
 * @type {string}
 */
export const DEFAULT_CASE_PATTERN =
	'/(?<![\\w-])(?:\\[)?(?:[A-Z]{2,10}-)?((?:19|20)\\d{2}-\\d{4,6})(?:\\])?(?![\\w-])/u'

/**
 * Where an instance's email-to-case matching is read and saved; it checks the
 * pattern before anything is stored.
 *
 * @type {string}
 */
const CASE_MATCHING_URL = '/apps/dossiq/api/settings/email-case-matching/instance'

/**
 * Where dossiq's own settings are read and saved.
 *
 * @type {string}
 */
const DOSSIQ_SETTINGS_URL = '/apps/dossiq/api/settings'

/**
 * Where a field kept in dossiq's own settings is read and saved.
 *
 * @param {string} key The settings key.
 * @return {object} The url, value path and save method.
 */
function dossiqSetting(key) {
	return {
		url: DOSSIQ_SETTINGS_URL,
		valuePath: `config.${key}`,
		saveMethod: 'PUT',
	}
}

/**
 * The explanation above the shared mailbox fields.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function mailboxExplanationField(t) {
	return {
		key: 'mailbox-explanation',
		type: 'status',
		advanced: true,
		foldable: true,
		text: t(
			'dossiq',
			'Configure the shared functional mailbox (e.g. zaken@gemeente.nl) that the inbound poller ingests and auto-links to cases by [ZAAK-YYYY-NNNNNN] subject tag. Per-user mail accounts stay in Nextcloud Mail. The outbound fields below cover only the mail dossiq sends itself. That is workflow actions and the case email screen.',
		),
	}
}

/**
 * The Mail account intake reads.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function intakeAccountField(t) {
	return {
		key: 'email_mail_account_id',
		label: t('dossiq', 'Intake mail account'),
		type: 'select',
		optionsUrl: '/apps/dossiq/api/settings/email/mail-accounts',
		optionsPath: 'accounts',
		optionLabel: 'name',
		optionValue: 'id',
		optionDetail: 'email',
		placeholder: t('dossiq', 'Pick the mailbox intake reads'),
		hint: intakeAccountFieldHint(t),
	}
}

/**
 * The hint text of intakeAccountField.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {string} The text.
 */
function intakeAccountFieldHint(t) {
	return t(
		'dossiq',
		'Nextcloud Mail keeps the account and the password. Pick the mailbox dossiq reads. Dossiq stores no password of its own.',
	)
}

/**
 * The warning shown while the Mail app is missing.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function mailAppMissingField(t) {
	return {
		key: 'mail-app-missing',
		type: 'status',
		tone: 'warning',
		url: '/apps/dossiq/api/settings/email/mail-accounts',
		valuePath: 'available',
		textMap: {
			false: mailAppMissingFieldFalse(t),
			'*': '',
		},
	}
}

/**
 * The false text of mailAppMissingField.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {string} The text.
 */
function mailAppMissingFieldFalse(t) {
	return t(
		'dossiq',
		'The Mail app is not installed, so intake reads nothing. Your messages stay in the mailbox and none are lost. Install Mail to start reading them.',
	)
}

/**
 * The folder intake reads.
 *
 * @return {object} The field.
 */
function intakeFolderField() {
	return {
		key: 'email_imap_folder',
		// The section translates a label itself. Translated here too, the
		// Dutch "Map" would be read as the key "Map" and show "Kaart".
		label: 'Folder',
		placeholder: 'INBOX',
		default: 'INBOX',
	}
}

/**
 * The case-correspondence source account.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function transportField(t) {
	return {
		key: 'email_transport',
		advanced: true,
		label: t('dossiq', 'Transport / source mailbox account'),
		placeholder: t('dossiq', 'Nextcloud Mail account or functional mailbox id'),
		hint: t(
			'dossiq',
			'Which Nextcloud Mail account or functional mailbox is the case-correspondence source. No per-user SMTP send credentials are configured here.',
		),
	}
}

/**
 * How often intake fetches.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function pollIntervalField(t) {
	return {
		key: 'email_poll_interval',
		label: t('dossiq', 'Fetch every (seconds)'),
		type: 'number',
		integer: true,
		min: 0,
		default: 300,
	}
}

/**
 * How many messages one fetch takes.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function pollBatchSizeField(t) {
	return {
		key: 'email_poll_batch_size',
		label: t('dossiq', 'Messages per fetch'),
		type: 'number',
		integer: true,
		min: 0,
		default: 50,
	}
}

/**
 * The case type for mail nobody claims.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function fallbackCaseTypeField(t) {
	return {
		key: 'email_fallback_case_type',
		label: t('dossiq', 'Case type for mail nobody claims'),
		type: 'select',
		optionsUrl:
			'/apps/openregister/api/objects/dossiq/caseType?_limit=100&isDraft=false',
		optionsPath: 'results',
		optionLabel: 'title',
		optionValue: 'id',
		placeholder: t('dossiq', 'Leave it in the mailbox'),
		hint: fallbackCaseTypeFieldHint(t),
	}
}

/**
 * The hint text of fallbackCaseTypeField.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {string} The text.
 */
function fallbackCaseTypeFieldHint(t) {
	return t(
		'dossiq',
		'A mail whose subject carries no case number, or one that no longer exists, becomes a case of this type. Leave it empty and the mail stays unread in the mailbox, which is what happens today.',
	)
}

/**
 * Whether mail is linked to cases by case number.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function caseMatchingField(t) {
	return {
		key: 'email_case_matching_enabled',
		label: t('dossiq', 'Link mail to cases by case number'),
		type: 'switch',
		trueValue: 'yes',
		falseValue: 'no',
		url: CASE_MATCHING_URL,
		saveMethod: 'PUT',
		wide: true,
		hint: caseMatchingFieldHint(t),
	}
}

/**
 * The hint text of caseMatchingField.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {string} The text.
 */
function caseMatchingFieldHint(t) {
	return t(
		'dossiq',
		'Each user still switches it on for their own mailbox. Until then, nothing is linked.',
	)
}

/**
 * The case number pattern.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function caseMatchingPatternField(t) {
	return {
		key: 'email_case_matching_pattern',
		advanced: true,
		label: t('dossiq', 'Case number pattern'),
		url: CASE_MATCHING_URL,
		saveMethod: 'PUT',
		placeholder: DEFAULT_CASE_PATTERN,
		hint: caseMatchingPatternHint(t),
	}
}

/**
 * The hint under the case number pattern.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {string} The hint.
 */
function caseMatchingPatternHint(t) {
	return [
		t(
			'dossiq',
			'Leave it empty to match numbers like 2026-0042 and [ZAAK-2026-0042]. The first group in the pattern must capture the case number.',
		),
		t(
			'dossiq',
			'Only the subject and the start of each message are read. A case number further down is missed.',
		),
	].join(' ')
}

/**
 * The address dossiq sends its own mail from.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function senderAddressField(t) {
	return {
		key: 'email_from_address',
		advanced: true,
		label: t('dossiq', 'Sender address'),
		placeholder: 'zaken@gemeente.nl',
		...dossiqSetting('email_from_address'),
		hint: t(
			'dossiq',
			'The address term notices and service mail are sent from. Leave it empty and dossiq does not send them. Mail a handler writes about a case leaves from the Nextcloud Mail account.',
		),
	}
}

/**
 * The name dossiq sends its own mail under.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function senderNameField(t) {
	return {
		key: 'email_from_name',
		advanced: true,
		label: t('dossiq', 'Sender name'),
		placeholder: 'Gemeente Voorbeeld',
		...dossiqSetting('email_from_name'),
	}
}

/**
 * Who dossiq may send case mail to.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function recipientAllowlistField(t) {
	return {
		key: 'email_recipient_allowlist',
		advanced: true,
		label: t('dossiq', 'Allowed recipients'),
		placeholder: '@gemeente.nl, team@gemeente.nl',
		...dossiqSetting('email_recipient_allowlist'),
		hint: t(
			'dossiq',
			'List the addresses and domains dossiq may send case mail to. Leave it empty and only your own domain is allowed, taken from the sender address. Write * to allow every recipient.',
		),
	}
}

/**
 * The group that runs intake.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function intakeRoleField(t) {
	return {
		key: 'email_intake_role',
		advanced: true,
		label: t('dossiq', 'Group that runs intake'),
		placeholder: 'zaakbehandelaars',
		hint: t(
			'dossiq',
			'Only this group and administrators read the intake log. Only they release a held message. The log keeps the original of every message the mailbox received. Leave it empty and only administrators can read it.',
		),
	}
}

/**
 * The senders that may not open a case.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function intakeBlocklistField(t) {
	return {
		key: 'email_intake_blocklist',
		advanced: true,
		label: t('dossiq', 'Senders that may not open a case'),
		placeholder: 'spam@voorbeeld.nl, @voorbeeld.nl',
		hint: t(
			'dossiq',
			'List addresses, or whole domains written as @voorbeeld.nl. A blocked sender opens no case by mail. They can still mail a colleague. The allow half of this list is Nextcloud Mail’s trusted senders.',
		),
	}
}

/**
 * The junk rules.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {object} The field.
 */
function junkRulesField(t) {
	return {
		key: 'email_intake_junk_rules',
		advanced: true,
		label: t('dossiq', 'Junk rules'),
		type: 'textarea',
		rows: 3,
		wide: true,
		placeholder: 'X-Spam-Status: Yes',
		hint: t(
			'dossiq',
			'Write one rule per line: a header name, a colon, the text to find. Plain text on its own is matched against the subject. A message a rule calls junk is held, never deleted. The intake log names the rule that held it.',
		),
	}
}

/**
 * The shared mailbox field builders, in the order the card shows them.
 *
 * @type {Array<(t: (app: string, text: string, vars?: object) => string) => object>}
 */
const SHARED_MAILBOX_FIELDS = [
	mailboxExplanationField,
	intakeAccountField,
	mailAppMissingField,
	intakeFolderField,
	transportField,
	pollIntervalField,
	pollBatchSizeField,
	fallbackCaseTypeField,
	caseMatchingField,
	caseMatchingPatternField,
	senderAddressField,
	senderNameField,
	recipientAllowlistField,
	intakeRoleField,
	intakeBlocklistField,
	junkRulesField,
]

/**
 * The shared mailbox: the Mail account and folder intake reads, how often and
 * how much, what unclaimed mail becomes, matching mail to cases by number,
 * the sender of dossiq's own mail and who may receive it, and who runs and
 * may not feed intake. Intake keys live on the mailbox endpoint, matching on
 * its own endpoint, the sender on dossiq's settings. The six fields
 * DqAdminSettings draws come first; the rest are `advanced`, behind one
 * disclosure.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 * @spec openspec/specs/case-email-integration/spec.md
 */
export function sharedMailboxFields(t) {
	return SHARED_MAILBOX_FIELDS.map((build) => build(t))
}

/**
 * The register dossiq keeps its records in, and the schema per kind of
 * record. The keys are the app config keys that hold the OpenRegister ids:
 * `register`, and `<slug>_schema` per kind.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The groups.
 * @spec openspec/specs/admin-settings/spec.md
 */
export function registerMappingGroups(t) {
	return [
		{
			name: t('dossiq', 'Configuration'),
			registerConfigKey: 'register',
			types: registerMappingTypes(t),
		},
	]
}

/**
 * The schemas of the configuration register.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<{slug: string, label: string}>} The schemas.
 */
function registerMappingTypes(t) {
	return [
		{ slug: 'case', label: t('dossiq', 'Case schema') },
		{ slug: 'case_type', label: t('dossiq', 'Case type schema') },
		// A case's status entries live in statusRecord; the register has no
		// schema `status`, so `status_schema` could only stay empty (#6609).
		{ slug: 'status_record', label: t('dossiq', 'Status schema') },
		{ slug: 'role', label: t('dossiq', 'Role schema') },
		{ slug: 'result', label: t('dossiq', 'Result schema') },
		{ slug: 'decision', label: t('dossiq', 'Decision schema') },
		{ slug: 'status_type', label: t('dossiq', 'Status type schema') },
	]
}

/**
 * Where the groups per contributed dashboard widget are read and stored (admin only).
 *
 * @type {string}
 */
export const WIDGET_AUDIENCE_URL = '/apps/dossiq/api/settings/widget-audience'

/**
 * The dashboard widgets dossiq contributes, by the id the server keys their
 * audience on, with their titles. The ids keep their frozen prefix (see
 * `CasesOverviewWidget::getId()`).
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<{id: string, title: string}>} The widgets.
 * @spec openspec/specs/dashboard-widget-visibility/spec.md#requirement-req-dwv-004-an-administrator-sets-the-audience-per-widget
 */
export function contributedWidgets(t) {
	return [...contributedWidgetsPart1(t), ...contributedWidgetsPart2(t)]
}

/**
 * Part of the fields of contributedWidgets.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function contributedWidgetsPart1(t) {
	return [
		{
			id: 'procest_cases_overview_widget',
			title: t('dossiq', 'Cases overview'),
		},
		{ id: 'dossiq_my_open_work_widget', title: t('dossiq', 'My work') },
		{
			id: 'procest_deadline_alerts_widget',
			title: t('dossiq', 'Deadline signals'),
		},
	]
}

/**
 * Part of the fields of contributedWidgets.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 */
function contributedWidgetsPart2(t) {
	return [
		{
			id: 'procest_task_reminders_widget',
			title: t('dossiq', 'Task reminders'),
		},
		{ id: 'procest_stalled_cases_widget', title: t('dossiq', 'Stalled cases') },
		{ id: 'procest_start_case_widget', title: t('dossiq', 'Start case') },
	]
}

/**
 * Who sees each dashboard widget: one field per contributed widget, under its
 * title, holding its group ids separated by commas. Empty means everybody; the
 * server refuses the save for anyone who is not an administrator.
 *
 * @param {(app: string, text: string, vars?: object) => string} t The app's translate.
 * @return {Array<object>} The fields.
 * @spec openspec/specs/dashboard-widget-visibility/spec.md#requirement-req-dwv-004-an-administrator-sets-the-audience-per-widget
 */
export function widgetAudienceFields(t) {
	const hint = t(
		'dossiq',
		'Group names, separated by commas. Empty: everybody sees the widget.',
	)
	return contributedWidgets(t).map((widget) => ({
		key: widget.id,
		label: widget.title,
		hint,
	}))
}
