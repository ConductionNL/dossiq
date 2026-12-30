/**
 * Case validation utilities for create and update operations.
 */

/**
 * The id a reference holds, whether it is a string or an expanded object.
 *
 * @param {string|object|null} value The stored reference.
 * @return {string} The id, or an empty string when there is none.
 * @spec openspec/specs/zaaktype-versioning/spec.md
 */
function referenceId(value) {
	if (typeof value === 'string') return value.trim()
	return value && typeof value === 'object' ? idOfRow(value) : ''
}

/**
 * The id an expanded reference row carries, its `id` else its `uuid`.
 *
 * @param {object} row The expanded reference.
 * @return {string} The id, or an empty string.
 */
function idOfRow(row) {
	return String(row.id || row.uuid || '').trim()
}

/**
 * Whether this is the version of its case type that new cases get.
 *
 * A case type version that has been replaced keeps running its own cases: they
 * hold its id, and their statuses are its statuses. It is closed to NEW cases,
 * which is exactly what `supersededBy` says. Anything that offers a case type
 * to start a case with asks this, so the answer lives in one place: two
 * versions of one case type carry the same name, and a picker showing both
 * gives the person choosing no way to tell them apart.
 *
 * @param {object} caseType Case type object
 * @return {boolean} True while nothing has replaced it.
 * @spec openspec/specs/zaaktype-versioning/spec.md
 */
export function isCurrentCaseTypeVersion(caseType) {
	if (!caseType) return false
	return referenceId(caseType.supersededBy) === ''
}

/**
 * Check whether a case type is usable for creating cases.
 * Must be the current version, published (not draft), validFrom <= today, and
 * validUntil >= today or null.
 *
 * @param {object} caseType Case type object
 * @return {boolean}
 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
 */
export function isCaseTypeUsable(caseType) {
	if (!caseType) return false
	if (isDraftCaseType(caseType)) return false
	if (!isCurrentCaseTypeVersion(caseType)) return false

	return validityWindow(caseType) === ''
}

/**
 * Whether a case type is still a draft.
 *
 * @param {object} caseType Case type object
 * @return {boolean} True for a draft
 */
function isDraftCaseType(caseType) {
	return caseType.isDraft === true || caseType.isDraft === 'true'
}

/**
 * Get a specific unusable reason for a case type.
 *
 * @param {object} caseType Case type object
 * @return {string|null} Reason why the case type cannot be used, or null if usable
 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
 */
export function getCaseTypeUnusableReason(caseType) {
	if (!caseType) return t('dossiq', 'Case type not found')

	if (isDraftCaseType(caseType)) {
		return t(
			'dossiq',
			'Cannot create a case with a draft case type. The case type must be published first.',
		)
	}

	if (!isCurrentCaseTypeVersion(caseType)) {
		return t(
			'dossiq',
			'This version of the case type has been replaced. Cases already running on it continue. New cases go on the current version.',
		)
	}

	return validityReason(caseType)
}

/**
 * A date at the start of its day, in place.
 *
 * @param {Date} date The date.
 * @return {Date} The same date, at midnight.
 */
function startOfDay(date) {
	date.setHours(0, 0, 0, 0)
	return date
}

/**
 * Where today lies against a case type's validity window.
 *
 * @param {object} caseType Case type object
 * @return {string} `not-yet-valid`, `expired`, or '' when it is valid today
 */
function validityWindow(caseType) {
	const today = startOfDay(new Date())

	if (caseType.validFrom && startOfDay(new Date(caseType.validFrom)) > today) {
		return 'not-yet-valid'
	}

	if (caseType.validUntil && startOfDay(new Date(caseType.validUntil)) < today) {
		return 'expired'
	}

	return ''
}

/**
 * Why a published, current case type cannot be used today: not yet valid,
 * or expired.
 *
 * @param {object} caseType Case type object
 * @return {string|null} The reason, or null when it is valid today
 */
function validityReason(caseType) {
	const window = validityWindow(caseType)

	if (window === 'not-yet-valid') {
		return t(
			'dossiq',
			'Cannot create a case with a case type that is not yet valid. The case type is valid from {date}.',
			{ date: caseType.validFrom.split('T')[0] },
		)
	}

	if (window === 'expired') {
		return t(
			'dossiq',
			'Cannot create a case with an expired case type. The case type was valid until {date}.',
			{ date: caseType.validUntil.split('T')[0] },
		)
	}

	return null
}

/**
 * Validate a case creation form.
 *
 * @param {object} form The form data with title, caseType, etc.
 * @param {object[]} caseTypes Available case types for validation context
 * @return {{ valid: boolean, errors: object }} Validation result
 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
 */
export function validateCaseCreate(form, caseTypes = []) {
	const errors = {}

	if (!form.title || !form.title.trim()) {
		errors.title = t('dossiq', 'Title is required')
	}

	if (!form.caseType) {
		errors.caseType = t('dossiq', 'Case type is required')
	} else {
		const caseType = caseTypes.find(
			(ct) => ct.id === form.caseType || ct.id === form.caseType?.id,
		)
		if (caseType) {
			const reason = getCaseTypeUnusableReason(caseType)
			if (reason) {
				errors.caseType = reason
			}
		}
	}

	return {
		valid: Object.keys(errors).length === 0,
		errors,
	}
}

/**
 * Validate a case update form.
 *
 * @param {object} form The form data with title
 * @return {{ valid: boolean, errors: object }} Validation result
 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
 */
export function validateCaseUpdate(form) {
	const errors = {}

	if (!form.title || !form.title.trim()) {
		errors.title = t('dossiq', 'Title is required')
	}

	return {
		valid: Object.keys(errors).length === 0,
		errors,
	}
}

/**
 * Validate a status change operation.
 *
 * @param {object} targetStatus The status type to transition to
 * @param {object} caseObj The case object
 * @param {object[]} statusTypes Available status types for the case type
 * @return {{ valid: boolean, error: string|null }} Validation result
 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
 */
export function validateStatusChange(targetStatus, caseObj, statusTypes) {
	if (!targetStatus) {
		return { valid: false, error: t('dossiq', 'Target status is required') }
	}

	// Verify the target status belongs to this case type
	const validStatus = statusTypes.find((st) => st.id === targetStatus.id)
	if (!validStatus) {
		return {
			valid: false,
			error: t(
				'dossiq',
				"Status '{status}' is not defined for this case type",
				{ status: targetStatus.name },
			),
		}
	}

	return { valid: true, error: null }
}
