<?php

/**
 * A saved case type re-projects the handling team rules, and nothing else does.
 *
 * Wired from the caller: the registrar is asked which listeners it binds, and
 * the bound listener is handed the event OpenRegister dispatches after a save.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-access-control/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\Registrar\CaseTypeListenerRegistrar;
use OCA\Dossiq\Listener\CaseTeamAccessListener;
use OCA\Dossiq\Service\Access\CaseTeamAccessProjector;
use OCA\Dossiq\Service\CaseType\CaseTypeHandling;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 *
 * @spec openspec/specs/case-access-control/spec.md
 */
#[CoversClass(\OCA\Dossiq\Listener\CaseTeamAccessListener::class)]
#[CoversClass(\OCA\Dossiq\Listener\Registrar\CaseTypeListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseFactsListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseTermListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseTypePortalGuardRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseTypeCarryRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\CaseTypeHandling::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PreSaveBlock::class)]
class CaseTeamAccessListenerTest extends TestCase {

	/**
	 * The case type schema id the settings name.
	 */
	private const CASE_TYPE_SCHEMA = '28';

	/**
	 * A listener whose projector expects the given number of runs.
	 *
	 * @param int  $runs  How often the projector must run.
	 * @param bool $scale Whether the case schema carries the team-only scale.
	 *
	 * @return CaseTeamAccessListener The listener.
	 */
	private function listener(int $runs, bool $scale=false): CaseTeamAccessListener {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ($key === 'case_type_schema') ? self::CASE_TYPE_SCHEMA : ''
		);

		$projector = $this->createMock(CaseTeamAccessProjector::class);
		$projector->expects($this->exactly($runs))->method('reapply')->willReturn(true);
		$projector->method('hasTeamOnlyScale')->willReturn($scale);

		return new CaseTeamAccessListener(settingsService: $settings, projector: $projector, handling: new CaseTypeHandling());
	}//end listener()

	/**
	 * An object of the given schema.
	 *
	 * @param string               $schema The schema id.
	 * @param array<string, mixed> $object The object data; a case type with one handling team by default.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function entity(string $schema, array $object=['handling' => ['teams' => ['vergunningen']]]): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('row-1');
		$entity->setSchema($schema);
		$entity->setObject($object);

		return $entity;
	}//end entity()

	/**
	 * A case type with the given object data.
	 *
	 * @param array<string, mixed> $object The object data.
	 *
	 * @return ObjectEntity The case type.
	 */
	private function caseType(array $object): ObjectEntity {
		return $this->entity(schema: self::CASE_TYPE_SCHEMA, object: $object);
	}//end caseType()

	/**
	 * The registrar binds the listener to both after-save events.
	 *
	 * A listener nothing registers is a projection that only ever runs on an
	 * import.
	 *
	 * @return void
	 */
	public function testTheRegistrarBindsItAfterCreateAndUpdate(): void {
		$bound = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$bound): void {
				$bound[] = [$event, $listener];
			}
		);

		(new CaseTypeListenerRegistrar())->register($context);

		$this->assertContains([ObjectCreatedEvent::class, CaseTeamAccessListener::class], $bound);
		$this->assertContains([ObjectUpdatedEvent::class, CaseTeamAccessListener::class], $bound);
	}//end testTheRegistrarBindsItAfterCreateAndUpdate()

	/**
	 * Saving a case type re-projects the rules.
	 *
	 * @return void
	 */
	public function testACaseTypeSaveReprojects(): void {
		$this->listener(runs: 1)->handle(new ObjectUpdatedEvent($this->entity(schema: self::CASE_TYPE_SCHEMA)));
		$this->listener(runs: 1)->handle(new ObjectCreatedEvent($this->entity(schema: self::CASE_TYPE_SCHEMA)));
	}//end testACaseTypeSaveReprojects()

	/**
	 * Saving anything else does not.
	 *
	 * Every object save in the instance passes through this listener; reading
	 * every case type on each of them would be a cost with no reason.
	 *
	 * @return void
	 */
	public function testAnotherObjectSaveDoesNot(): void {
		$this->listener(runs: 0)->handle(new ObjectUpdatedEvent($this->entity(schema: '35')));
	}//end testAnotherObjectSaveDoesNot()

	/**
	 * A new case type without teams or the team-only switch adds nothing to the rules.
	 *
	 * The projection reads every case type; running it here made each create
	 * cost more the more case types there were.
	 *
	 * @return void
	 */
	public function testANewCaseTypeWithoutTeamsDoesNotProject(): void {
		$this->listener(runs: 0)->handle(new ObjectCreatedEvent($this->caseType(object: ['title' => 'Melding'])));
	}//end testANewCaseTypeWithoutTeamsDoesNotProject()

	/**
	 * While the team-only scale is on, a new case type changes it, teams or not.
	 *
	 * The scale lists every case type id, and an id it does not list ranks
	 * above the top, so the new type's cases would be unreadable until the
	 * next projection.
	 *
	 * @return void
	 */
	public function testANewCaseTypeProjectsWhileTheScaleIsOn(): void {
		$this->listener(runs: 1, scale: true)->handle(new ObjectCreatedEvent($this->caseType(object: ['title' => 'Melding'])));
	}//end testANewCaseTypeProjectsWhileTheScaleIsOn()

	/**
	 * A new team-only case type projects even without a team.
	 *
	 * @return void
	 */
	public function testANewTeamOnlyCaseTypeProjects(): void {
		$this->listener(runs: 1)->handle(new ObjectCreatedEvent($this->caseType(object: ['handlingTeamOnly' => true])));
	}//end testANewTeamOnlyCaseTypeProjects()

	/**
	 * A new case type whose default group is a team projects.
	 *
	 * @return void
	 */
	public function testANewCaseTypeWithADefaultGroupProjects(): void {
		$this->listener(runs: 1)->handle(new ObjectCreatedEvent($this->caseType(object: ['handling' => ['defaultGroup' => 'wabo']])));
	}//end testANewCaseTypeWithADefaultGroupProjects()

	/**
	 * An update that leaves the teams, the switch and the deletion as they were does not project.
	 *
	 * @return void
	 */
	public function testAnUpdateThatKeepsTheTeamsDoesNotProject(): void {
		$before = $this->caseType(object: ['title' => 'Oud', 'handling' => ['teams' => ['vergunningen']]]);
		$after  = $this->caseType(object: ['title' => 'Nieuw', 'handling' => ['teams' => ['vergunningen']]]);

		$this->listener(runs: 0)->handle(new ObjectUpdatedEvent($after, $before));
	}//end testAnUpdateThatKeepsTheTeamsDoesNotProject()

	/**
	 * Each access fact that changes on an update projects.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}>
	 */
	public static function changedFacts(): array {
		return [
			'a team added' => [['handling' => ['teams' => ['a']]], ['handling' => ['teams' => ['a', 'b']]]],
			'a team removed' => [['handling' => ['teams' => ['a']]], ['title' => 'x']],
			'the default group changed' => [['handling' => ['defaultGroup' => 'a']], ['handling' => ['defaultGroup' => 'b']]],
			'the legacy intake group changed' => [['intakeDestinations' => [['department' => 'a']]], ['intakeDestinations' => [['department' => 'b']]]],
			'team-only switched on' => [['title' => 'x'], ['handlingTeamOnly' => true]],
			'team-only switched off' => [['handlingTeamOnly' => true], ['handlingTeamOnly' => false]],
		];
	}//end changedFacts()

	/**
	 * An update that changes what the case type adds to the rules projects.
	 *
	 * @param array<string, mixed> $before The case type before the save.
	 * @param array<string, mixed> $after  The case type after the save.
	 *
	 * @return void
	 */
	#[DataProvider('changedFacts')]
	public function testAnUpdateThatChangesTheFactsProjects(array $before, array $after): void {
		$this->listener(runs: 1)->handle(new ObjectUpdatedEvent($this->caseType(object: $after), $this->caseType(object: $before)));
	}//end testAnUpdateThatChangesTheFactsProjects()

	/**
	 * A soft delete projects, so a deleted case type's team rule goes.
	 *
	 * @return void
	 */
	public function testASoftDeleteProjects(): void {
		$before = $this->caseType(object: ['handling' => ['teams' => ['a']]]);
		$after  = $this->caseType(object: ['handling' => ['teams' => ['a']]]);
		$after->setDeleted(['deletedBy' => 'admin']);

		$this->listener(runs: 1)->handle(new ObjectUpdatedEvent($after, $before));
	}//end testASoftDeleteProjects()

	/**
	 * An update that hands the saved object in as its own state before projects: nothing can be compared.
	 *
	 * @return void
	 */
	public function testAnUpdateWithoutADistinctBeforeStateProjects(): void {
		$saved = $this->caseType(object: ['title' => 'x']);

		$this->listener(runs: 1)->handle(new ObjectUpdatedEvent($saved, $saved));
	}//end testAnUpdateWithoutADistinctBeforeStateProjects()

	/**
	 * Without a configured case type schema nothing is a case type.
	 *
	 * An unconfigured schema reads as ''; an object without a schema must not
	 * then count as a case type and reproject every team rule.
	 *
	 * @return void
	 */
	public function testNothingIsACaseTypeWhileTheSchemaIsUnconfigured(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturn('');

		$projector = $this->createMock(CaseTeamAccessProjector::class);
		$projector->expects($this->never())->method('reapply');
		$projector->method('hasTeamOnlyScale')->willReturn(true);

		$listener = new CaseTeamAccessListener(settingsService: $settings, projector: $projector, handling: new CaseTypeHandling());
		$listener->handle(new ObjectCreatedEvent($this->entity(schema: '')));
		$listener->handle(new ObjectUpdatedEvent($this->entity(schema: '')));
	}//end testNothingIsACaseTypeWhileTheSchemaIsUnconfigured()
}//end class
