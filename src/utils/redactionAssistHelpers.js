/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Pure presentation helpers for RedactionAssistDialog.vue
 * (woo-llm-anonymisation) — span preview text, initial checkbox selection
 * state, and selected-span filtering. Extracted from the component so the
 * rules-floor-aware selection behaviour (rule spans always selected) is
 * independently testable without mounting Vue, mirroring
 * src/utils/assistantHelpers.js's convention.
 *
 * @spec openspec/changes/archive/2026-07-16-woo-llm-anonymisation/tasks.md#task-4-1
 */

/**
 * Characters of context a span preview shows on each side.
 */
const SPAN_CONTEXT = 10

/**
 * Build a short preview snippet around a span's offsets. Purely a display
 * aid — never used for the actual redaction, and deliberately tolerant of
 * offsets that may drift a few characters for multi-byte text (design.md
 * Decision 6): offsets are clamped into range rather than throwing.
 *
 * @param {string} text The full document text.
 * @param {{start: number, end: number}} span The span.
 * @return {string} The preview snippet, ellipsis-bounded.
 *
 * @spec openspec/changes/archive/2026-07-16-woo-llm-anonymisation/tasks.md#task-4-1
 */
export function buildSpanPreview(text, span) {
	const safeText = typeof text === 'string' ? text : ''
	const start = clampOffset((span?.start ?? 0) - SPAN_CONTEXT, safeText.length)
	const end = clampOffset((span?.end ?? 0) + SPAN_CONTEXT, safeText.length)
	return '…' + safeText.slice(start, end) + '…'
}

/**
 * An offset clamped into 0..length.
 *
 * @param {number} offset The offset.
 * @param {number} length The text's length.
 * @return {number} The clamped offset.
 */
function clampOffset(offset, length) {
	return Math.max(0, Math.min(length, offset))
}

/**
 * Build the initial per-span selection map for a freshly-fetched proposal:
 * every span starts selected (rule spans are ALSO always selected — the UI
 * merely disables their checkbox rather than defaulting them off, mirroring
 * the backend's rules-floor invariant that a rule span is never optional).
 *
 * @param {Array<{source: string}>} spans The proposal's spans, in order.
 * @return {Record<number, boolean>} Map of span index → selected.
 */
export function buildInitialSelections(spans) {
	const selections = {}
	;(spans || []).forEach((span, index) => {
		selections[index] = true
	})
	return selections
}

/**
 * Filter a proposal's spans down to the currently-selected ones, in the
 * shape the review endpoint expects.
 *
 * @param {Array<object>} spans The proposal's spans, in order.
 * @param {Record<number, boolean>} selections Map of span index → selected.
 * @return {Array<object>} The selected spans only.
 */
export function filterSelectedSpans(spans, selections) {
	return (spans || []).filter((_, index) => selections[index] === true)
}

/**
 * Whether a span's checkbox may be toggled — rule-floor spans are always
 * applied and their checkbox is disabled (mirrors the backend invariant
 * that a rule span can never be excluded from a merged proposal).
 *
 * @param {{source: string}} span The span.
 * @return {boolean}
 */
export function isSpanToggleable(span) {
	return span?.source !== 'rule'
}
