// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Where the Integrations page's header actions that leave the app lead (Add
// integration, Manage API keys). The manifest declares both as links (`href`),
// so a reader can middle-click them, open them in a new tab or copy them
// (dossiq#5296); AdminRoot links Add integration from these paths too.
//
// @spec openspec/specs/admin-settings/spec.md

/**
 * Where Add integration lands: integriq's overview, preset and linking.
 *
 * A connection row is integriq's, and a source is linked to it on integriq's
 * Connections overview (hydra connection-registry D9). `link=1` opens the
 * link-a-source dialog there, pre-filtered to dossiq's connections.
 */
export const INTEGRIQ_CONNECTIONS_PATH =
	'/apps/integriq/connections?app=dossiq&link=1'

/**
 * Where Manage API keys lands: OpenRegister's Consumers screen, the one place
 * keys are issued (REQ-PAA, "Keys are issued on OpenRegister's screen").
 *
 * OpenRegister serves its pages in history mode (`createWebHistory`), so the
 * screen is a path, not a `#/` fragment.
 *
 * @spec openspec/changes/archive/2026-11-28-public-api-access-with-keys-and-certificates/specs/public-api-access/spec.md
 */
export const OPENREGISTER_CONSUMERS_PATH = '/apps/openregister/consumers'
