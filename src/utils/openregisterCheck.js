/**
 * OpenRegister availability check utility.
 *
 * Provides functions to verify that OpenRegister is available
 * and that the Dossiq register is properly configured.
 */

/**
 * Check whether OpenRegister is available by querying the settings endpoint.
 *
 * @return {Promise<{ available: boolean, configured: boolean, error: string|null }>}
 */
/** @spec openspec/specs/openregister-integration/spec.md */
export async function checkOpenRegisterStatus() {
	try {
		const response = await fetch('/apps/dossiq/api/settings', {
			method: 'GET',
			headers: settingsHeaders(),
		})
		if (!response.ok) {
			return unavailable(`HTTP ${response.status}`)
		}
		return statusOf(await response.json())
	} catch (err) {
		return unavailable(err.message)
	}
}

/**
 * The headers of the settings read, with the current request token.
 *
 * @return {object} The headers.
 * @spec openspec/specs/openregister-integration/spec.md
 */
function settingsHeaders() {
	return {
		'Content-Type': 'application/json',
		requesttoken: OC.requestToken,
		'OCS-APIREQUEST': 'true',
	}
}

/**
 * The status when the settings could not be read.
 *
 * @param {string} error What went wrong.
 * @return {{ available: boolean, configured: boolean, error: string }} The status.
 * @spec openspec/specs/openregister-integration/spec.md
 */
function unavailable(error) {
	return { available: false, configured: false, error }
}

/**
 * The status the settings answer gives: OpenRegister present, and the
 * register and case schema configured.
 *
 * @param {object} data The settings answer.
 * @return {{ available: boolean, configured: boolean, error: null }} The status.
 * @spec openspec/specs/openregister-integration/spec.md
 */
function statusOf(data) {
	const config = data.config || {}
	return {
		available: data.openRegisters === true,
		configured: !!(config.register && config.case_schema),
		error: null,
	}
}

/**
 * Get a human-readable status message for OpenRegister availability.
 *
 * @param {{ available: boolean, configured: boolean, error: string|null }} status
 * @return {string}
 */
/**
 * @param {string} status The status.
 * @spec openspec/specs/openregister-integration/spec.md
 */
export function getStatusMessage(status) {
	if (status.error) {
		return t('dossiq', 'Could not check OpenRegister status: {error}', {
			error: status.error,
		})
	}
	if (!status.available) {
		return notInstalledMessage()
	}
	return status.configured ? '' : notConfiguredMessage()
}

/**
 * What to say when OpenRegister is missing.
 *
 * @return {string} The message.
 * @spec openspec/specs/openregister-integration/spec.md
 */
function notInstalledMessage() {
	return t(
		'dossiq',
		'OpenRegister is not installed or enabled. Please install OpenRegister from the App Store.',
	)
}

/**
 * What to say when OpenRegister is there but dossiq's register is not set up.
 *
 * @return {string} The message.
 * @spec openspec/specs/openregister-integration/spec.md
 */
function notConfiguredMessage() {
	return t(
		'dossiq',
		'OpenRegister is available but the Dossiq register is not configured. Go to Administration Settings > Dossiq to import the configuration.',
	)
}
