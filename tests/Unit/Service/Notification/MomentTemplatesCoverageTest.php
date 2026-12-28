<?php

/**
 * MomentTemplates filtering and fallback delegation tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Notification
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
 *
 * @spec openspec/specs/burger-notifications/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Notification;

use OCA\Dossiq\Kernel\Contracts\EmailTemplateServiceInterface;
use OCA\Dossiq\Service\Notification\InstanceNoticeFallback;
use OCA\Dossiq\Service\Notification\MomentTemplates;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for MomentTemplates.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Notification\MomentTemplates::class)]
class MomentTemplatesCoverageTest extends TestCase
{

    /**
     * Only templates on the moment with an id (own or @self) are returned, id normalised.
     *
     * @return void
     */
    public function testOnMomentFiltersByMomentAndId(): void
    {
        $templates = $this->createMock(originalClassName: EmailTemplateServiceInterface::class);
        $templates->expects($this->once())
            ->method('listTemplates')
            ->with('ct-1')
            ->willReturn(
                [
                    ['id' => 't1', 'moment' => 'case.created'],
                    ['@self' => ['id' => 't2'], 'moment' => 'case.created'],
                    ['id' => 't3', 'moment' => 'case.closed'],
                    ['moment' => 'case.created'],
                    ['id' => 't5'],
                ]
            );

        $subject = new MomentTemplates(templates: $templates, fallback: $this->createMock(originalClassName: InstanceNoticeFallback::class));
        $result  = $subject->onMoment(caseTypeId: 'ct-1', moment: 'case.created');

        $this->assertSame(expected: ['t1', 't2'], actual: array_column($result, 'id'));
        $this->assertSame(expected: 'case.created', actual: $result[1]['moment']);

    }//end testOnMomentFiltersByMomentAndId()


    /**
     * No templates means an empty list.
     *
     * @return void
     */
    public function testOnMomentEmpty(): void
    {
        $templates = $this->createMock(originalClassName: EmailTemplateServiceInterface::class);
        $templates->method('listTemplates')->willReturn([]);

        $subject = new MomentTemplates(templates: $templates, fallback: $this->createMock(originalClassName: InstanceNoticeFallback::class));

        $this->assertSame(expected: [], actual: $subject->onMoment(caseTypeId: 'ct-1', moment: 'x'));

    }//end testOnMomentEmpty()


    /**
     * The instance text is delegated to the fallback and its verdict returned.
     *
     * @return void
     */
    public function testSendInstanceTextDelegates(): void
    {
        $fallback = $this->createMock(originalClassName: InstanceNoticeFallback::class);
        $fallback->expects($this->once())
            ->method('send')
            ->with(['id' => 'c1'], 'case.created', 'occ-1')
            ->willReturn(true);

        $subject = new MomentTemplates(templates: $this->createMock(originalClassName: EmailTemplateServiceInterface::class), fallback: $fallback);

        $this->assertTrue(condition: $subject->sendInstanceText(case: ['id' => 'c1'], moment: 'case.created', occurrence: 'occ-1'));

    }//end testSendInstanceTextDelegates()
}//end class
