<?php

/**
 * Renames this app's Dutch SCHEMA SLUGS in place, before the register import.
 *
 * OpenRegister's ImportHandler matches an incoming schema to an existing one by
 * SLUG (`SchemaMapper::findBySlugInIds()`). So changing a slug in the register
 * JSON does not rename anything: the import finds no match, CREATES a second
 * schema, and every object already stored keeps pointing at the old one. The
 * data is not lost — it is stranded behind a schema nothing reads any more, and
 * the app looks like it simply has no records.
 *
 * This step renames the slug on the existing row first, so the import that
 * follows recognises the schema and updates it instead of forking it. The shard
 * table is named for the register and schema IDs, which this step never
 * touches, so the rows move with the schema untouched.
 *
 * ORDERING: this MUST run before `InitializeSettings`, which triggers the
 * dossiq register import. Registered first in info.xml's post-migration block.
 *
 * CONFIG KEYS ARE A SEPARATE NAME. Seven schemas also had their config key
 * renamed (`beroep_schema` to `appeal_schema` and the others in
 * RenameDutchConfigKeyReferences::RENAMED_KEYS). That step points the settings a
 * package stored before the rename at the new keys, then drops the old ones.
 * These stored references stay Dutch on purpose, because their config key was
 * not renamed with the slug: `bezwaar_schema` (slug `objectionProceeding`),
 * `catalogus_schema` (`zgwCatalogus`) and `kanaal_schema`
 * (`notificationChannel`). The bezwaar-beroep package's `link_marker_rules`
 * still target `bezwaar_schema`, which is its current key. Data values named
 * after a procedure, such as the `beroep` case-type identifier, remedy kind and
 * deadline category, are not schema references and stay as they are.
 *
 * `bezwaar` is now IN, as `objectionProceeding`. It was held back because
 * dossiq declares BOTH `bezwaar` and `objection` and an earlier attempt renamed
 * the first onto the second — a DUPLICATE JSON KEY, which is legal, parses, and
 * silently kept only the last block, dropping one schema's lifecycle and
 * calculations. They are two entities, not a duplicate: `objection` is the
 * SUBMISSION (contestedDecision, grounds, requestedRelief, receivedDate,
 * isTimely) and `bezwaar` is the Awb PROCEEDING around it (case, a ref to that
 * objection, status, awbReference, receiptDate, adjournedOn, suspensionStart).
 * Zero shared properties. `objectionProceeding` names the second without
 * colliding with the first.
 *
 * @category  Repair
 * @package   OCA\Dossiq\Repair
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

use OCP\DB\Exception;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Override;

/**
 * Renames Dutch schema slugs on the rows the import will match against.
 *
 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary
 *  migration. Pointing this at an existing spec would report conformance to a
 *  requirement that says nothing about it.
 */
class RenameDutchSchemaSlugs implements IRepairStep {

	/**
	 * Old slug => new slug, for schemas this app owns.
	 *
	 * Targets are read off each schema's own English title where it had one:
	 * `catalogus` was already titled "Catalog", `voorstel` "Proposal", `kanaal`
	 * "Notification Channel".
	 *
	 * The `ori` register's schemas are deliberately ABSENT. decidesk already
	 * owns the canonical Popolo-shaped schemas — Person, Membership, Post,
	 * Meeting, Vote, VotingRound, AgendaItem, GovernanceBody — extended with
	 * schema.org, plus an OriController/OriSerializer that maps them onto ORI.
	 * dossiq's `ori` register duplicates that and should be REMOVED rather than
	 * renamed: renaming would cement a structure that is going away, and mint
	 * names that collide conceptually with decidesk's canonical ones.
	 *
	 * @var array<string, string>
	 */
	public const SLUG_MAP = [
		'avgClassificatie' => 'gdprClassification',
		'bezwaar' => 'objectionProceeding',
		'bezwaaradviescommissie' => 'objectionAdvisoryCommittee',
		'bezwaarDecision' => 'objectionDecision',
		'beroep' => 'appeal',
		'adviesAanvraag' => 'adviceRequestRecord',
		'inspectieChecklist' => 'inspectionChecklistForm',
		'inspectieRapport' => 'inspectionReport',
		// NOT 'catalog'. opencatalogi owns that slug and slugs are global on a
		// shared OpenRegister, so this rename would have minted a name another
		// app answers to. 'zgwCatalogus' is the slug dossiq's own ZGW catalogue
		// schema ships under, so an instance that still carries 'catalogus'
		// lands on that one rather than acquiring a second catalogue.
		'catalogus' => 'zgwCatalogus',
		'casetransfer' => 'caseTransfer',
		'dwangsomBerekening' => 'penaltyPaymentCalculation',
		'handhavingsactie' => 'enforcementAction',
		'ingebrekestelling' => 'noticeOfDefault',
		'kanaal' => 'notificationChannel',
		'termijnDefinitie' => 'deadlineDefinition',
		'termijnInstance' => 'deadlineInstance',
		'tussenrapportage' => 'interimReport',
		'voorstel' => 'proposal',
	];

	/**
	 * Registers whose schemas are in scope.
	 *
	 * @var array<int, string>
	 */
	// The OpenRegister register SLUG. It MOVES with the app id: the
	// `MigrateRegisterSlug` step renames `procest` -> `dossiq` (and
	// `dossiq-default` -> `dossiq-default`) on the existing register rows and
	// is registered ahead of this step in both info.xml blocks. Renaming a
	// register strands nothing, because objects are bound to it by NUMERIC id:
	// every shard table's `_register` column holds that id, and the tables are
	// named `oc_openregister_table_<registerId>_<schemaId>`. What the ordering
	// buys is that this step still resolves a register at all — run before
	// MigrateRegisterSlug it would match none and migrate nothing, silently.
	private const REGISTER_SLUGS = ['dossiq'];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db Database connection.
	 * @param LoggerInterface $logger Logger.
	 * @param RenameDutchSchemaSlugDecisions $decisions The pure predicates.
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary
	 *  migration. Pointing this at an existing spec would report conformance to a
	 *  requirement that says nothing about it.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
		private readonly RenameDutchSchemaSlugDecisions $decisions = new RenameDutchSchemaSlugDecisions(),
	) {
	}//end __construct()

	/**
	 * Step name shown by `occ maintenance:repair`.
	 *
	 * @return string
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary
	 *  migration. Pointing this at an existing spec would report conformance to a
	 *  requirement that says nothing about it.
	 */
	#[Override]
	public function getName(): string {
		return 'Rename Dutch Dossiq schema slugs';
	}//end getName()

	/**
	 * Rename the slugs on this app's existing schema rows.
	 *
	 * @param IOutput $output Repair output.
	 *
	 * @return void
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary
	 *  migration. Pointing this at an existing spec would report conformance to a
	 *  requirement that says nothing about it.
	 */
	#[Override]
	public function run(IOutput $output): void {
		$schemaIds = $this->inScopeSchemaIds();
		if ($schemaIds === []) {
			$output->info('RenameDutchSchemaSlugs: no Dossiq registers on this install; nothing to do.');
			return;
		}

		$existing = $this->slugsOf(schemaIds: $schemaIds);
		$plan = $this->decisions->plan(map: self::SLUG_MAP, existing: $existing);

		$this->logRefusals(refused: $plan['refused']);

		$renamed = $this->renameAll(renames: $plan['renames'], schemaIds: $schemaIds);

		$output->info(sprintf('RenameDutchSchemaSlugs: %d slug(s) renamed, %d refused.', $renamed, count($plan['refused'])));
	}//end run()

	/**
	 * Log each rename the plan refused.
	 *
	 * @param array<string, string> $refused Why, by old slug.
	 *
	 * @return void
	 */
	private function logRefusals(array $refused): void {
		foreach ($refused as $old => $why) {
			$this->logger->warning(
				'RenameDutchSchemaSlugs: ' . $why . '; renaming neither.',
				['old' => $old]
			);
		}
	}//end logRefusals()

	/**
	 * Rename each planned slug and count the renames that took.
	 *
	 * @param array<string, string> $renames   New slug by old slug.
	 * @param array<int, int>       $schemaIds The in-scope schema ids.
	 *
	 * @return int How many slugs were renamed.
	 */
	private function renameAll(array $renames, array $schemaIds): int {
		$renamed = 0;
		foreach ($renames as $old => $new) {
			if ($this->renameSlug(rename: ['old' => $old, 'new' => $new], schemaIds: $schemaIds) === true) {
				$renamed++;
			}
		}

		return $renamed;
	}//end renameAll()

	/**
	 * Resolve the schema ids belonging to this app's registers.
	 *
	 * @return array<int, int>
	 */
	private function inScopeSchemaIds(): array {
		$placeholders = $this->decisions->placeholders(count: count(self::REGISTER_SLUGS));

		try {
			$rows = $this->db->executeQuery(
				'SELECT schemas FROM `*PREFIX*openregister_registers` WHERE slug IN (' . $placeholders . ')',
				self::REGISTER_SLUGS
			)->fetchAll();
		} catch (Exception $e) {
			$this->logger->warning(
				'RenameDutchSchemaSlugs: could not resolve the registers; skipping.',
				['exception' => $e->getMessage()]
			);
			return [];
		}

		return $this->decisions->schemaIdsFrom(rows: $rows);
	}//end inScopeSchemaIds()

	/**
	 * Read the slugs currently held by the given schemas.
	 *
	 * @param array<int, int> $schemaIds Schema ids to read.
	 *
	 * @return array<int, string>
	 */
	private function slugsOf(array $schemaIds): array {
		$placeholders = $this->decisions->placeholders(count: count($schemaIds));

		try {
			$rows = $this->db->executeQuery(
				'SELECT slug FROM `*PREFIX*openregister_schemas` WHERE id IN (' . $placeholders . ')',
				array_map(static fn (int $id): string => (string)$id, $schemaIds)
			)->fetchAll();
		} catch (Exception $e) {
			$this->logger->warning(
				'RenameDutchSchemaSlugs: could not read schema slugs; skipping.',
				['exception' => $e->getMessage()]
			);
			return [];
		}

		return $this->decisions->slugsFrom(rows: $rows);
	}//end slugsOf()

	/**
	 * Rename one slug, scoped to this app's schemas.
	 *
	 * @param array{old: string, new: string} $rename    The current slug and its replacement.
	 * @param array<int, int>                 $schemaIds Schema ids in scope.
	 *
	 * @return bool True when the row was updated.
	 */
	private function renameSlug(array $rename, array $schemaIds): bool {
		$old = $rename['old'];
		$new = $rename['new'];
		$placeholders = $this->decisions->placeholders(count: count($schemaIds));

		try {
			$this->db->executeStatement(
				'UPDATE `*PREFIX*openregister_schemas` SET slug = ? WHERE slug = ? AND id IN (' . $placeholders . ')',
				array_merge([$new, $old], array_map(static fn (int $id): string => (string)$id, $schemaIds))
			);
		} catch (Exception $e) {
			$this->logger->warning(
				'RenameDutchSchemaSlugs: slug rename failed.',
				['old' => $old, 'new' => $new, 'exception' => $e->getMessage()]
			);
			return false;
		}

		return true;
	}//end renameSlug()
}//end class
