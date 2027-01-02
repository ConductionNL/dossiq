// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { translate as t } from '@nextcloud/l10n'

/**
 * The words a person reads for each dossiq notification rule in their
 * user settings, instead of the rule key.
 *
 * The keys are `<schema slug>.<rule key>` as OpenRegister lists them on
 * `/api/notification-preferences`: the rules declared under
 * `x-openregister-notifications` in `lib/Settings/dossiq_register.json` and
 * `lib/Settings/register.d/`. CnAppRoot hands the map to the library's
 * notification pane (`notificationLabels`, in @conduction/nextcloud-vue 2.73 and later).
 * A rule missing here still reads as words ("Case assigned"), never as its
 * key, so a new rule never shows "caseAssigned" again; it just reads plainer
 * until it gets a label here.
 *
 * Built on call rather than at import so the strings follow the language the
 * page was loaded in.
 *
 * @return {{[key: string]: string}} Labels keyed `<schema>.<key>` or `<key>`.
 * @spec openspec/specs/notification-labels/spec.md
 */
export function notificationLabels() {
	return {
		...notificationLabelsPart1(),
		...notificationLabelsPart2(),
		...notificationLabelsPart3(),
		...notificationLabelsPart4(),
		...notificationLabelsPart5(),
		...notificationLabelsPart6(),
		...mandateEscalationLabels(),
	}
}

/**
 * Part of what notificationLabels returns.
 *
 * @return {object} The part.
 */
function notificationLabelsPart1() {
	return {
		'case.caseAssigned': t('dossiq', 'A case is assigned to me'),
		'case.caseDeclaredMajor': t('dossiq', 'A case is declared major'),
		'case.caseHandoffIntake': t('dossiq', 'A case arrives through a handoff'),
		'case.caseMovedForItsFollowers': t(
			'dossiq',
			'A case I follow changes status',
		),
		'mandateEscalation.mandateEscalationApproved': t(
			'dossiq',
			'The decision I escalated is approved',
		),
		'mandateEscalation.mandateEscalationRejected': t(
			'dossiq',
			'The decision I escalated is rejected',
		),
		'consultation.onCreate': t('dossiq', 'A consultation is requested'),
		'consultation.onStatusChange': t('dossiq', 'A consultation changes status'),
	}
}

/**
 * Part of what notificationLabels returns.
 *
 * @return {object} The part.
 */
function notificationLabelsPart2() {
	return {
		'substitution.substitutionRegisteredForSubstitute': t(
			'dossiq',
			'I am registered as a substitute',
		),
		'substitution.substitutionRegisteredForAbsentee': t(
			'dossiq',
			'Someone else registers a substitute for me',
		),
		'workDigest.workDigestReady': t('dossiq', 'My work digest is ready'),
	}
}

/**
 * Part of what notificationLabels returns.
 *
 * @return {object} The part.
 */
function notificationLabelsPart3() {
	return {
		'supplierMessage.newSupplierMessage': t(
			'dossiq',
			'A supplier gets a new message',
		),
		'supplierContract.contractExpiring': t(
			'dossiq',
			'A supplier contract is about to end',
		),
	}
}

/**
 * Part of what notificationLabels returns.
 *
 * @return {object} The part.
 */
function notificationLabelsPart4() {
	return {
		'caseSupplierInvoice.invoiceDue': t(
			'dossiq',
			'A supplier invoice is almost due',
		),
		'supplierTender.tenderPublished': t('dossiq', 'A tender award is published'),
		'procurementSupplierQualification.qualificationExpiringOfficers': t(
			'dossiq',
			'A supplier qualification is about to expire',
		),
	}
}

/**
 * Part of what notificationLabels returns.
 *
 * @return {object} The part.
 */
function notificationLabelsPart5() {
	return {
		'procurementSupplierQualification.qualificationExpiringSupplier': t(
			'dossiq',
			'A supplier is reminded to renew a qualification',
		),
		'termijnGebeurtenis.termResumedAfterPause': t(
			'dossiq',
			'A paused term resumes by itself',
		),
		// Listed on instances that still carry a task schema with this rule.
		taskAssigned: t('dossiq', 'A task is assigned to me'),
	}
}

/**
 * Part of what notificationLabels returns.
 *
 * @return {object} The part.
 */
function notificationLabelsPart6() {
	return {}
}

/**
 * The labels of the mandate escalation notification rules.
 *
 * @return {object} The part.
 */
function mandateEscalationLabels() {
	return {
		'mandateEscalation.mandateEscalationApproved': t(
			'dossiq',
			'A decision I escalated is approved',
		),
		'mandateEscalation.mandateEscalationRejected': t(
			'dossiq',
			'A decision I escalated is rejected',
		),
	}
}
