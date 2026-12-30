<?php

/**
 * AdviceTaskAction (advice-onto-task D7): the portal form an advisory body answers with.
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
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\AdviceTaskAction;
use OCA\Dossiq\Service\Advice\AdvicePortalParty;
use OCA\Dossiq\Service\Advice\ExternalAdviceCompletion;
use PHPUnit\Framework\TestCase;

/**
 * The action definition must agree with the endpoint that receives it.
 */
class AdviceTaskActionTest extends TestCase {

	/**
	 * The action posts to the completion route and is named as the task's completeVia.
	 *
	 * @return void
	 */
	public function testPostsToTheAdviceCompletionRoute(): void {
		$action = AdviceTaskAction::DEFINITION;

		self::assertSame(AdvicePortalParty::ACTION, $action['id']);
		self::assertSame('/index.php/apps/dossiq/api/portal/advies/antwoord', $action['endpoint']);
		self::assertSame('POST', $action['method']);
		self::assertSame('taskId', $action['taskField']);

		// The route file needs OpenRegister at load, so its declaration is read as text.
		$routes = (string) file_get_contents(__DIR__.'/../../../appinfo/routes.php');
		$url    = substr($action['endpoint'], strlen('/index.php/apps/dossiq'));
		self::assertStringContainsString("'url' => '".$url."', 'verb' => 'POST'", $routes);
	}//end testPostsToTheAdviceCompletionRoute()

	/**
	 * Only the conclusion is required, and every required field is a field of the form.
	 *
	 * @return void
	 */
	public function testRequiresOnlyTheConclusion(): void {
		$action = AdviceTaskAction::DEFINITION;

		self::assertSame(['conclusion', 'comment'], $action['fields']);
		self::assertSame(['conclusion'], $action['requiredFields']);
		self::assertSame([], array_diff($action['requiredFields'], $action['fields']));
		self::assertSame(4000, $action['fieldConfigs']['comment']['maxLength']);
	}//end testRequiresOnlyTheConclusion()

	/**
	 * The form offers exactly the conclusions the completion endpoint accepts.
	 *
	 * @return void
	 */
	public function testConclusionOptionsMatchWhatTheEndpointAccepts(): void {
		$options = AdviceTaskAction::DEFINITION['fieldConfigs']['conclusion']['options'];

		self::assertSame(ExternalAdviceCompletion::CONCLUSIONS, array_keys($options));
		self::assertSame('Positief', $options['positive']);
		self::assertSame('Negatief', $options['negative']);
	}//end testConclusionOptionsMatchWhatTheEndpointAccepts()

	/**
	 * One advice document, under the field and size limit the party upload declares.
	 *
	 * @return void
	 */
	public function testTakesOneDocumentWithinThePartyLimit(): void {
		$files = AdviceTaskAction::DEFINITION['files'];

		self::assertSame(AdvicePortalParty::DOCUMENT_FIELD, $files['field']);
		self::assertSame(1, $files['max']);
		self::assertSame(AdvicePortalParty::DOCUMENT_MAX_BYTES, $files['maxBytes']);
		self::assertSame(10485760, $files['maxBytes']);
	}//end testTakesOneDocumentWithinThePartyLimit()
}//end class
