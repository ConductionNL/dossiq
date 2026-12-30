<?php

/**
 * An extended term moves the days-left figure on the next read, and nothing is stored.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Dossiq\Service\CaseTermsService;
use OCA\Dossiq\Service\Term\CaseTermSources;
use OCA\Dossiq\Service\Term\TermMoveHistory;
use OCA\Dossiq\Service\TermDeclarationReader;
use OCA\Dossiq\Service\TermKind;
use OCA\Dossiq\Service\TermService;
use OCA\Dossiq\Service\TermTimerService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Progress and days left are read from the bound terms each time, never stored.
 *
 * @spec openspec/specs/termijn-reporting/spec.md
 */
#[CoversClass(CaseTermsService::class)]
#[UsesClass(CaseTermSources::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\DayCount::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermsByKind::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermCaseCondition::class)]
#[UsesClass(TermKind::class)]
class ExtensionMovesTheFigureTest extends TestCase
{


    /**
     * Scenario "an extension moves the figure without a write": a case showing 4 days left
     * shows 18 after its term is extended by 14 days, and the reads store nothing.
     *
     * @return void
     *
     * @spec openspec/specs/termijn-reporting/spec.md
     */
    public function testAnExtensionMovesTheDaysLeftOnTheNextReadAndWritesNothing(): void
    {
        $term = [
            'id'                => 'stat-1',
            'kind'              => TermKind::STATUTORY,
            'startDate'         => '2026-01-01',
            'endDateCalculated' => '2026-01-10',
            'endDateCurrent'    => '2026-01-10',
            'status'            => 'lopend',
        ];

        // Only the read of the case's terms is allowed: any other call on the
        // term store or the timers would be a write of a figure.
        $termService = $this->createMock(TermService::class);
        $termService->method('instancesForCase')->willReturnCallback(
            static function (string $caseId) use (&$term): array {
                return $caseId === 'case-1' ? [$term] : [];
            }
        );
        $termService->expects(self::never())->method(self::logicalNot(self::equalTo('instancesForCase')));

        $timers = $this->createMock(TermTimerService::class);
        $timers->expects(self::never())->method(self::anything());

        $declarations = $this->createMock(TermDeclarationReader::class);
        $declarations->method('phasesOf')->willReturn([['id' => 'st-1'], ['id' => 'st-2'], ['id' => 'st-3'], ['id' => 'st-4']]);

        $service = new CaseTermsService(
            sources: new CaseTermSources(termService: $termService, declarations: $declarations, timers: $timers),
            logger: $this->createMock(LoggerInterface::class),
            moves: $this->createMock(TermMoveHistory::class),
        );

        $today  = new DateTimeImmutable('2026-01-06 09:00');
        $before = $service->progressFor(caseId: 'case-1', caseTypeId: 'ct-1', statusTypeId: 'st-2', now: $today);
        self::assertSame(4, $before['daysLeft']);

        // The engine extends the term by 14 days; dossiq is not told.
        $term['endDateCurrent'] = '2026-01-24';

        $after = $service->progressFor(caseId: 'case-1', caseTypeId: 'ct-1', statusTypeId: 'st-2', now: $today);
        self::assertSame(18, $after['daysLeft']);
        self::assertLessThan($before['termConsumed'], $after['termConsumed'], 'the longer term is less consumed');
        self::assertLessThan($before['progress'], $after['progress'], 'the figure moves with the term');
    }//end testAnExtensionMovesTheDaysLeftOnTheNextReadAndWritesNothing()
}//end class
