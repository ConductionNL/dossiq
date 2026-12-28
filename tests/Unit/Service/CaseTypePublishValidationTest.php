<?php

/**
 * Publishing refuses a handling switch that no reader reads.
 *
 * A switch declared on a case type and read by nothing is a promise the product
 * does not keep, and it is invisible until somebody relies on it. This pins the
 * refusal and, just as importantly, that a switch which IS read publishes fine.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseType\CaseTypeDeclarationChecks;
use DateTime;
use OCA\Dossiq\Service\Access\CaseFieldRoleProjector;
use OCA\Dossiq\Service\Access\FieldRoleRuleDeclaration;
use OCA\Dossiq\Service\DecisionDocument\RemedyClauseDeclaration;
use OCA\Dossiq\Service\CaseType\CaseTypeHandling;
use OCA\Dossiq\Service\CaseType\CaseTypeReachability;
use OCA\Dossiq\Service\CaseType\CaseTypeVersionWindow;
use OCA\Dossiq\Service\Intake\AdmissibilityJudgement;
use OCA\Dossiq\Service\CaseTypeAcknowledgement;
use OCA\Dossiq\Service\CaseType\PublicationChecks;
use OCA\Dossiq\Service\CaseTypePublishService;
use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\Settings\SchemaSlugResolver;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Status\CaseStateFieldRuleProjector;
use OCA\Dossiq\Service\Status\StatusFieldRuleDeclaration;
use OCA\Dossiq\Service\UnreadTriggerService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCA\Dossiq\Tests\Unit\Service\Transitions\SourceL10n;
use OCP\AppFramework\Utility\ITimeFactory;
use OCA\Dossiq\Service\Email\SenderIdentity;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Unit tests for the handling-switch half of CaseTypePublishService::validate().
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseTypePublishService::class)]
#[CoversClass(\OCA\Dossiq\Service\CaseType\PublicationChecks::class)]
#[CoversClass(\OCA\Dossiq\Service\CaseType\CaseTypeDeclarationChecks::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\CaseTypeHandling::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseTypeAcknowledgement::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseTypeResolver::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseTypeStore::class)]
#[UsesClass(\OCA\Dossiq\Service\UnreadTriggerService::class)]
#[UsesClass(\OCA\Dossiq\Service\Status\CaseStateFieldRuleProjector::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\CaseTypeVersionWindow::class)]
#[UsesClass(\OCA\Dossiq\Service\Access\FieldRoleRuleDeclaration::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\RemedyClauseDeclaration::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\CaseTypeReachability::class)]
#[UsesClass(\OCA\Dossiq\Service\Status\StatusFieldRuleDeclaration::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\RowOrigins::class)]
#[UsesClass(\OCA\Dossiq\Service\Cases\CaseMergeStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
class CaseTypePublishValidationTest extends TestCase {

	/**
	 * The day the clock in these tests is stopped on.
	 *
	 * @var string
	 */
	private const TODAY = '2026-09-16';

	/**
	 * A clock stopped on a day the assertions can name.
	 *
	 * The publish path writes `validFrom` on the new version and `validUntil`
	 * on the one it replaces, so "today" is part of what these tests check. A
	 * real clock would make the expected value the same expression as the code
	 * under test, which is a test that cannot fail.
	 *
	 * @return ITimeFactory The clock.
	 */
	private function clock(): ITimeFactory {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime(self::TODAY));

		return $time;
	}//end clock()


	/**
	 * The rows the resolver reads.
	 *
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $register;

	/**
	 * A publish service over a register holding one publishable draft.
	 *
	 * @param array<string, mixed> $handling The handling block to put on the draft.
	 *
	 * @return CaseTypePublishService The service.
	 */
	private function service(array $handling): CaseTypePublishService {
		$this->register = new InMemoryRegister();
		$this->register->seed(
			schema: 'caseType',
			uuid: 'ct',
			row: [
				'id' => 'ct',
				'title' => 'Bezwaar',
				'isDraft' => true,
				'initialStatus' => 's1',
				'handling' => $handling,
			],
		);
		$this->register->seed(
			schema: 'statusType',
			uuid: 's1',
			row: ['id' => 's1', 'name' => 'Ontvangen', 'caseType' => 'ct'],
		);
		$this->register->seed(
			schema: 'statusType',
			uuid: 's2',
			row: ['id' => 's2', 'name' => 'Afgehandeld', 'caseType' => 'ct', 'isFinal' => true],
		);

		$settings = $this->getMockBuilder(SettingsService::class)
			->disableOriginalConstructor()
			->onlyMethods(['getObjectService', 'getConfigValue'])
			->getMock();
		$settings->method('getObjectService')->willReturn($this->register);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => match ($key) {
				'register' => 'dossiq',
				'case_type_schema' => 'caseType',
				'status_type_schema' => 'statusType',
				'result_type_schema' => 'resultType',
				'role_type_schema' => 'roleType',
				'property_definition_schema' => 'propertyDefinition',
				'document_type_schema' => 'documentType',
				'decision_type_schema' => 'decisionType',
				default => $default,
			}
		);

		$store = new CaseTypeStore($settings);

		return new CaseTypePublishService(
			settingsService: $settings,
			store: $store,
			// A REAL checks object over the SAME store and resolver the
			// assertions read through. Only the wiring lines moved when the
			// findings and warnings were split out.
			checks: new PublicationChecks(
				caseTypeResolver: new CaseTypeResolver(store: $store),
				store: $store,
				declarations: new CaseTypeDeclarationChecks(
					acknowledgement: new CaseTypeAcknowledgement(l10n: new SourceL10n()),
					admissibility: $this->createMock(originalClassName: AdmissibilityJudgement::class),
					remedy: new RemedyClauseDeclaration(l10n: new SourceL10n()),
					handling: new CaseTypeHandling(),
				),
				unreadTriggers: new UnreadTriggerService(l10n: new SourceL10n()),
				reachability: new CaseTypeReachability(),
				senders: $this->createMock(originalClassName: SenderIdentity::class),
			),
			fieldRules: new CaseStateFieldRuleProjector(
				store: $store,
				declaration: new StatusFieldRuleDeclaration(),
				roles: new FieldRoleRuleDeclaration(),
				slugs: $this->createMock(SchemaSlugResolver::class),
				container: $this->createMock(ContainerInterface::class),
				logger: new NullLogger(),
			),
			fieldRoles: $this->createMock(CaseFieldRoleProjector::class),
			window: new CaseTypeVersionWindow(
				settingsService: $settings,
				store: $store,
				time: $this->clock(),
				logger: new NullLogger(),
			),
			logger: new NullLogger(),
		);
	}//end service()

	/**
	 * A switch nothing reads stops publication, and the refusal names it.
	 *
	 * @return void
	 */
	public function testASwitchNothingReadsCannotBePublished(): void {
		$findings = $this->service(['defaultGroup' => 'toezicht', 'escalateAfterDays' => 5])
			->validate(caseTypeId: 'ct');

		$named = array_filter(
			$findings,
			static fn (string $finding): bool => str_contains($finding, 'escalateAfterDays')
		);

		self::assertNotEmpty(actual: $named, message: 'the refusal did not name the switch');
	}//end testASwitchNothingReadsCannotBePublished()

	/**
	 * A block holding only switches that are read produces no finding of its own.
	 *
	 * The control: without it, a refusal that fired on every block would pass
	 * the test above and break every publish.
	 *
	 * @return void
	 */
	public function testABlockOfReadSwitchesProducesNoHandlingFinding(): void {
		$findings = $this->service(
			[
				'defaultGroup' => 'toezicht',
				'defaultHandler' => 'ahmed',
				'automaticMessages' => ['ontvangstbevestiging'],
				'intakeScreen' => 'vergunning-intake',
			]
		)->validate(caseTypeId: 'ct');

		$handlingFindings = array_filter(
			$findings,
			static fn (string $finding): bool => str_contains($finding, 'handling switch')
		);

		self::assertSame(expected: [], actual: $handlingFindings);
	}//end testABlockOfReadSwitchesProducesNoHandlingFinding()

	/**
	 * A case type carrying no block at all is not refused.
	 *
	 * Every case type on every existing instance is one of these, so a refusal
	 * here would make the whole fleet unpublishable on the day this shipped.
	 *
	 * @return void
	 */
	public function testACaseTypeWithNoBlockIsNotRefused(): void {
		$findings = $this->service([])->validate(caseTypeId: 'ct');

		$handlingFindings = array_filter(
			$findings,
			static fn (string $finding): bool => str_contains($finding, 'handling switch')
		);

		self::assertSame(expected: [], actual: $handlingFindings);
	}//end testACaseTypeWithNoBlockIsNotRefused()
}//end class
