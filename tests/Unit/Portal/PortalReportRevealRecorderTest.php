<?php

/**
 * Portal report reveal recorder test
 *
 * A custodian's reveal is written once on the report's case, for the case
 * type's custodian group alone, and holds who asked, why and which fields,
 * never a revealed value.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Kernel\Contracts\CaseTimelineInterface;
use OCA\Dossiq\Kernel\Contracts\TimelineKindsInterface;
use OCA\Dossiq\Listener\PortalReportRevealedListener;
use OCA\Dossiq\Portal\PortalReportReveal;
use OCA\Dossiq\Portal\PortalReportRevealRecorder;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\Dossiq\Portal\PortalReportRevealRecorder::class)]
#[CoversClass(\OCA\Dossiq\Portal\PortalReportReveal::class)]
#[CoversClass(\OCA\Dossiq\Listener\PortalReportRevealedListener::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class PortalReportRevealRecorderTest extends TestCase {
	private const REPORT = 'report-1';

	/**
	 * Every record() call the timeline received.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $recorded = [];

	/**
	 * How often the case search ran.
	 *
	 * @var int
	 */
	private int $searches = 0;

	/**
	 * The recorder over a register holding one case for the report, of a case
	 * type whose custodian group is `$custodianGroup`.
	 *
	 * @param string $custodianGroup The declared custodianGroup, '' for none.
	 *
	 * @return PortalReportRevealRecorder
	 */
	private function recorder(string $custodianGroup = 'vertrouwenspersonen'): PortalReportRevealRecorder {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('runAsSystem')->willReturnCallback(static fn (callable $operation) => $operation());
		$objects->method('searchObjectsBySlug')->willReturnCallback(function (...$args): array {
			$this->searches++;
			if (str_contains((string)json_encode($args), self::REPORT) === false) {
				return [];
			}

			return [['id' => 'case-1', 'caseType' => 'ct-1', 'portalReportRef' => self::REPORT]];
		});
		$objects->method('find')->willReturnCallback(function ($id) use ($custodianGroup) {
			if ($id !== 'ct-1') {
				return null;
			}

			$entity = $this->createMock(ObjectEntityInterface::class);
			$entity->method('jsonSerialize')->willReturn(['id' => 'ct-1', 'portalReportDeclaration' => ['custodianGroup' => $custodianGroup, 'handlerGroup' => 'integriteit']]);
			return $entity;
		});

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => [
			'register' => 'dossiq',
			'case_schema' => 'case',
			'case_type_schema' => 'caseType',
		][$key] ?? '');

		$timeline = $this->createMock(CaseTimelineInterface::class);
		$timeline->method('record')->willReturnCallback(function (string $caseId, string $kind, string $message, array $options = []): string {
			$fields = $options['fields'] ?? [];
			$visibility = $options['visibility'] ?? CaseTimelineInterface::INTERNAL;
			$relatedCaseIds = $options['relatedCaseIds'] ?? [];
			$audienceGroups = $options['audienceGroups'] ?? [];
			$this->recorded[] = compact('caseId', 'kind', 'message', 'fields', 'visibility', 'relatedCaseIds', 'audienceGroups');
			return 'entry-1';
		});

		return new PortalReportRevealRecorder($settings, $timeline);
	}//end recorder()

	private function reveal(string $reportId = self::REPORT): PortalReportReveal {
		return new PortalReportReveal(
			reportId: $reportId,
			requestedBy: 'rbos',
			custodian: 'vtrouw',
			motivation: 'Nodig voor het horen van de melder',
			revealedFields: ['name', 'email'],
			occurredAt: '2026-12-03T07:00:00+00:00'
		);
	}//end reveal()

	/**
	 * The reveal is written once, internal, on the report's case, for the custodian group alone.
	 *
	 * @return void
	 */
	public function testTheRevealIsWrittenOnceForTheCustodiansAlone(): void {
		$this->assertSame('entry-1', $this->recorder()->record($this->reveal()));

		$this->assertCount(1, $this->recorded);
		$call = $this->recorded[0];
		$this->assertSame('case-1', $call['caseId']);
		$this->assertSame(TimelineKindsInterface::REPORTER_REVEALED, $call['kind']);
		$this->assertSame(CaseTimelineInterface::INTERNAL, $call['visibility']);
		$this->assertSame(['vertrouwenspersonen'], $call['audienceGroups']);
		$this->assertSame(
			['requestedBy' => 'rbos', 'custodian' => 'vtrouw', 'motivation' => 'Nodig voor het horen van de melder', 'revealedFields' => ['name', 'email'], 'revealedAt' => '2026-12-03T07:00:00+00:00'],
			$call['fields']
		);
		$this->assertSame('Melder onthuld aan rbos (name, email), toegestaan door vtrouw', $call['message']);
	}//end testTheRevealIsWrittenOnceForTheCustodiansAlone()

	/**
	 * The entry holds no revealed value: the event carries none, and nothing the recorder writes names one.
	 *
	 * @return void
	 */
	public function testTheEntryHoldsNoRevealedValue(): void {
		$this->recorder()->record($this->reveal());

		$written = (string)json_encode($this->recorded[0]);
		foreach (['Jan Melder', 'jan@example.nl', '0612345678'] as $value) {
			$this->assertStringNotContainsString($value, $written);
		}
	}//end testTheEntryHoldsNoRevealedValue()

	/**
	 * A case type without a custodian group has nobody who may read the entry, so none is written.
	 *
	 * @return void
	 */
	public function testNoCustodianGroupWritesNothing(): void {
		$this->assertSame('', $this->recorder(custodianGroup: '')->record($this->reveal()));
		$this->assertSame([], $this->recorded);
	}//end testNoCustodianGroupWritesNothing()

	/**
	 * A report that opened no case writes nothing.
	 *
	 * @return void
	 */
	public function testAReportWithoutACaseWritesNothing(): void {
		$this->assertSame('', $this->recorder()->record($this->reveal(reportId: 'report-unknown')));
		$this->assertSame([], $this->recorded);
	}//end testAReportWithoutACaseWritesNothing()

	/**
	 * A reveal naming no report writes nothing and never searches for a case.
	 *
	 * @return void
	 */
	public function testARevealWithoutAReportIdWritesNothingAndSearchesNothing(): void {
		$this->assertSame('', $this->recorder()->record($this->reveal(reportId: '')));

		$this->assertSame([], $this->recorded);
		$this->assertSame(0, $this->searches);
	}//end testARevealWithoutAReportIdWritesNothingAndSearchesNothing()

	/**
	 * The listener reads portaliq's event by its getters and ignores anything else.
	 *
	 * @return void
	 */
	public function testTheListenerHandsTheEventOnAndIgnoresAForeignOne(): void {
		$listener = new PortalReportRevealedListener($this->recorder(), new NullLogger());

		$listener->handle(new Event());
		$this->assertSame([], $this->recorded);

		$listener->handle(new class extends Event {
			public function getReportId(): string {
				return 'report-1';
			}

			public function getRequestedBy(): string {
				return 'rbos';
			}

			public function getCustodian(): string {
				return 'vtrouw';
			}

			public function getMotivation(): string {
				return 'Horen';
			}

			public function getRevealedFields(): array {
				return ['name'];
			}

			public function getOccurredAt(): string {
				return '2026-12-03T07:00:00+00:00';
			}
		});
		$this->assertCount(1, $this->recorded);
		$this->assertSame(['vertrouwenspersonen'], $this->recorded[0]['audienceGroups']);
	}//end testTheListenerHandsTheEventOnAndIgnoresAForeignOne()

	/**
	 * A reveal of no fields says so in Dutch rather than leaving the parentheses empty.
	 *
	 * @return void
	 */
	public function testARevealOfNoFieldsSaysGeenVelden(): void {
		$reveal = new PortalReportReveal(
			reportId: self::REPORT,
			requestedBy: 'rbos',
			custodian: 'vtrouw',
			motivation: 'Nodig',
			revealedFields: [],
			occurredAt: '2026-12-03T07:00:00+00:00'
		);

		$this->assertSame(expected: 'Melder onthuld aan rbos (geen velden), toegestaan door vtrouw', actual: $reveal->message());
	}//end testARevealOfNoFieldsSaysGeenVelden()
}//end class
