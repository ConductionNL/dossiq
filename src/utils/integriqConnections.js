// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The Integrations page's header actions that leave the app (Add integration,
// Manage API keys), registered in registry.js as `kind: 'handler'` entries.
//
// @spec openspec/specs/admin-settings/spec.md

import { generateUrl } from '@nextcloud/router'

/**
 * Where Add integration lands: integriq's overview, preset and linking.
 */
export const INTEGRIQ_CONNECTIONS_PATH =
	'/apps/integriq/connections?app=dossiq&link=1'

/**
 * The Integrations page's Add integration header action.
 *
 * A connection row is integriq's, and a source is linked to it on integriq's
 * Connections overview (hydra connection-registry D9). `link=1` opens the
 * link-a-source dialog there, pre-filtered to dossiq's connections.
 *
 * A FUNCTION handler because a header action's `navigate` keyword only pushes
 * a route name inside this app's router, which cannot leave the app.
 *
 * The route is the one hydra connection-registry D9 names.
 *
 * @return {void}
 *
 * @spec openspec/specs/admin-settings/spec.md
 */
export function openIntegriqConnections() {
	window.location.assign(generateUrl(INTEGRIQ_CONNECTIONS_PATH))
}

/**
 * Where Manage API keys lands: OpenRegister's Consumers screen.
 *
 * OpenRegister serves its pages in history mode (`createWebHistory`), so the
 * screen is a path, not a `#/` fragment.
 */
export const OPENREGISTER_CONSUMERS_PATH = '/apps/openregister/consumers'

/**
 * The Integrations page's Manage API keys header action.
 *
 * A consumer, its shared secret, API key or certificate fingerprint is issued
 * on OpenRegister's key screen and nowhere else: dossiq links there and offers
 * no second place to issue keys (REQ-PAA, "Keys are issued on OpenRegister's
 * screen").
 *
 * A FUNCTION handler for the same reason as Add integration: a header
 * action's `navigate` keyword only pushes a route name inside this app.
 *
 * @return {void}
 *
 * @spec openspec/changes/archive/2026-11-28-public-api-access-with-keys-and-certificates/specs/public-api-access/spec.md
 */
export function openOpenRegisterConsumers() {
	window.location.assign(generateUrl(OPENREGISTER_CONSUMERS_PATH))
}
