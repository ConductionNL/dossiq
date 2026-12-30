/*!
 * Doorlooptijd (throughput-time) API service for Dossiq.
 *
 * Wraps the single backend endpoint:
 *   GET /apps/dossiq/api/doorlooptijd/metrics
 *
 * The dashboard consumes the full payload; this service exposes one
 * function so the Vue layer never duplicates query-param wiring.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/archive/2026-06-13-doorlooptijd-dashboard/tasks.md#T04
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

const METRICS_URL = generateUrl('/apps/dossiq/api/doorlooptijd/metrics')

/**
 * Fetch throughput-time metrics.
 *
 * @param {object} options Optional filters.
 * @param {string|null} [options.caseType] CaseType UUID or slug to scope on.
 * @param {string} [options.period] Period spec (e.g. `12m`, `6m`).
 * @param {number} [options.atRiskDays] At-risk threshold (days).
 * @return {Promise<object>} Metrics body { kpi, compliance, caseTypeBreakdown, cases }.
 *
 * @spec openspec/changes/archive/2026-06-13-doorlooptijd-dashboard/tasks.md#T04
 */
export async function fetchMetrics(options = {}) {
	const response = await axios.get(METRICS_URL, { params: metricsParams(options) })
	return response.data
}

/**
 * The query of a metrics read: the period and at-risk window (12 months and
 * 5 days unless given), and the case type when one is chosen.
 *
 * @param {{caseType?: string|null, period?: string, atRiskDays?: number}} options The filters.
 * @return {object} The query parameters.
 */
function metricsParams(options) {
	const params = {
		period: options.period === undefined ? '12m' : options.period,
		atRiskDays: options.atRiskDays === undefined ? 5 : options.atRiskDays,
	}
	if (options.caseType) {
		params.caseType = options.caseType
	}
	return params
}
