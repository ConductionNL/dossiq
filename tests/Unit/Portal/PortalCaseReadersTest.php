<?php

/**
 * Tests for PortalCaseReaders.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\PortalCaseReaders;
use OCA\Dossiq\Portal\PortalContributionProvider;
use PHPUnit\Framework\TestCase;

/**
 * A portal read without its reader answers what a read that found nothing answers.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
class PortalCaseReadersTest extends TestCase {

	/**
	 * Every read of an empty reader set is empty.
	 *
	 * @return void
	 */
	public function testEveryReadWithoutItsReaderIsEmpty(): void {
		$readers = new PortalCaseReaders();

		$this->assertSame([], $readers->caseDocuments('case-1'));
		$this->assertSame([], $readers->caseSteps('case-1'));
		$this->assertSame([], $readers->caseAppointments('case-1'));
		$this->assertSame([], $readers->caseMessages('case-1'));
		$this->assertSame([], $readers->reportThreadFacts('report-1'));
		$this->assertNull($readers->messageBoxRecipient('message-1'));
	}//end testEveryReadWithoutItsReaderIsEmpty()

	/**
	 * The provider built with an empty reader set answers the same.
	 *
	 * @return void
	 */
	public function testTheProviderWithEmptyReadersAnswersEmpty(): void {
		$provider = new PortalContributionProvider(readers: new PortalCaseReaders());

		$this->assertSame([], $provider->caseSteps('case-1'));
		$this->assertSame([], $provider->caseAppointments('case-1'));
		$this->assertSame([], $provider->caseDocuments('case-1'));
		$this->assertNull($provider->messageBoxRecipient('message-1'));
	}//end testTheProviderWithEmptyReadersAnswersEmpty()
}//end class
