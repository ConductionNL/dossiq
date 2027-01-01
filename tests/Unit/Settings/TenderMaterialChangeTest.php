<?php

/**
 * A published notice watches the tender's material fields: declaration checks
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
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
 * @spec openspec/specs/dossiq-procurement-publication-platform/spec.md#requirement-req-ppp-004
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The register fragment, the package seed and the case page agree on what is watched.
 */
#[CoversNothing]
class TenderMaterialChangeTest extends TestCase {

	/**
	 * The repository root.
	 */
	private const ROOT = __DIR__ . '/../../..';

	/**
	 * Read a JSON file of the repository.
	 *
	 * @param string $path Relative path.
	 *
	 * @return array<string, mixed>
	 */
	private static function json(string $path): array {
		return json_decode((string)file_get_contents(self::ROOT . '/' . $path), true, 512, JSON_THROW_ON_ERROR);
	}//end json()

	/**
	 * The publicationNotice extension of the fragment.
	 *
	 * @return array<string, mixed>
	 */
	private static function notice(): array {
		return self::json(path: 'lib/Settings/register.d/99-publication-notice-material-change.json')['components']['schemas']['publicationNotice'];
	}//end notice()

	/**
	 * The fields the calculations compare, read from their `pick` nodes.
	 *
	 * @param mixed $node An expression node.
	 *
	 * @return list<string>
	 */
	private static function pickedFields(mixed $node): array {
		if (is_array($node) === false) {
			return [];
		}

		$found = [];
		if (isset($node['pick']['equals']) === true) {
			$found[] = (string)$node['pick']['equals'];
		}

		foreach ($node as $child) {
			$found = array_merge($found, self::pickedFields(node: $child));
		}

		return array_values(array_unique($found));
	}//end pickedFields()

	/**
	 * Both calculations are materialised into declared properties and read the tender through a declared reference.
	 *
	 * @return void
	 */
	public function testTheCalculationsAreMaterialisedOverTheTenderReference(): void {
		$notice = self::notice();
		$this->assertSame(['mode' => 'relatedObject', 'schema' => 'case', 'field' => 'tender'], $notice['configuration']['x-openregister-references']['tender']);
		foreach (['isMaterialChange', 'materialChangeSummary'] as $name) {
			$calculation = $notice['configuration']['x-openregister-calculations'][$name];
			$this->assertTrue($calculation['materialise']);
			$this->assertArrayHasKey($name, $notice['properties']);
			$this->assertTrue($notice['properties'][$name]['readOnly']);
		}

		$this->assertSame('1.1.0', $notice['version']);
	}//end testTheCalculationsAreMaterialisedOverTheTenderReference()

	/**
	 * Every rule the package seeds is compared by both calculations, and the case type answers each field.
	 *
	 * @return void
	 */
	public function testEverySeededRuleIsCompared(): void {
		$seed   = self::json(path: 'lib/Settings/packages/aanbesteding/seed/30-material-change-rules.json');
		$fields = array_column($seed['rows'], 'field');
		$this->assertSame('material_change_rule_schema', $seed['schema']);
		$this->assertSame(['cpvCodes', 'procedureSoort', 'drempel', 'gunningscriterium'], $fields);

		$calculations = self::notice()['configuration']['x-openregister-calculations'];
		foreach (['isMaterialChange', 'materialChangeSummary'] as $name) {
			$this->assertSame($fields, self::pickedFields(node: $calculations[$name]['expression']), $name);
		}

		$this->assertContains('cpvCodes', array_column(self::json(path: 'lib/Settings/packages/aanbesteding/case-type.json')['propertyDefinitions'], 'name'));
	}//end testEverySeededRuleIsCompared()

	/**
	 * The board tender added a CPV code after its notices published one, so its Overview shows the notice.
	 *
	 * @return void
	 */
	public function testTheBoardTenderChangedItsCpvCodesAfterPublication(): void {
		$case     = self::json(path: 'lib/Settings/packages/aanbesteding/examples/21-board-case.json')['rows'][0];
		$answered = array_column($case['properties'], 'value', 'name');
		$this->assertSame('72200000, 72300000', $answered['cpvCodes']);

		$published = 0;
		foreach (self::json(path: 'lib/Settings/packages/aanbesteding/examples/70-publication-notices.json')['rows'] as $notice) {
			if ($notice['tender'] === $case['id'] && $notice['state'] === 'confirmed') {
				$this->assertSame('72200000', $notice['publishedValues']['cpvCodes']['value']);
				$this->assertSame($answered['procedureSoort'], $notice['publishedValues']['procedureSoort']['value']);
				$published++;
			}
		}

		$this->assertSame(2, $published);
	}//end testTheBoardTenderChangedItsCpvCodesAfterPublication()

	/**
	 * The Overview's notice reads this tender's confirmed notices that changed, and creates a draft corrigendum.
	 *
	 * @return void
	 */
	public function testTheOverviewNoticeRecommendsACorrigendum(): void {
		$widgets = [];
		foreach (self::json(path: 'src/menu-layout.simple.json')['pages'] as $page) {
			if (($page['id'] ?? null) === 'CaseDetail') {
				$widgets = array_column($page['configAppend']['widgets'], null, 'id');
			}
		}

		$banner = $widgets['case-tender-material-change'];
		$this->assertSame('banner', $banner['type']);
		$this->assertSame(
			['tender' => '@objectId', 'state' => 'confirmed', 'isMaterialChange' => true],
			$banner['content']['visibleWhen']['source']['filter']
		);
		// The newest flagging notice decides: shown while its change is not the one waived.
		$this->assertSame(['field' => 'materialChangeOpen', 'op' => 'eq', 'value' => true], array_intersect_key($banner['content']['visibleWhen'], ['field' => 1, 'op' => 1, 'value' => 1]));

		$create = $banner['content']['actions'][0];
		$this->assertSame('open-modal', $create['type']);
		$this->assertSame('CreateRecordDialog', $create['target']);
		$this->assertSame('publicationNotice', $create['props']['schema']);
		$this->assertSame(
			['tender' => '@subject.tender', 'noticeType' => 'rectificatie', 'targetPlatform' => '@subject.targetPlatform', 'state' => 'draft'],
			$create['props']['values']
		);
		$this->assertStringContainsString("CreateRecordDialog: {", (string)file_get_contents(self::ROOT . '/src/registry.js'));

		// Board 'Toch zonder rectificatie (motivering verplicht)': the reason is
		// required and is stored on the notice with the change it was given for.
		$waive  = $banner['content']['actions'][1];
		$config = $waive['props']['config'];
		$this->assertSame('CnActionDialog', $waive['target']);
		$this->assertSame('@subject.id', $waive['props']['objectId']);
		$this->assertTrue($config['reason']['required']);
		$this->assertSame('materialChangeWaiverReason', $config['reason']['field']);
		$this->assertSame('PATCH', $config['confirm']['request']['method']);
		$this->assertSame(['materialChangeWaivedSummary' => '{materialChangeSummary}'], $config['confirm']['request']['body']);
	}//end testTheOverviewNoticeRecommendsACorrigendum()

	/**
	 * A waived change stays quiet; a different change raises the notice again
	 * (materialChangeOpen compares the waived summary with the current one).
	 *
	 * @return void
	 */
	public function testAWaivedChangeStaysQuietUntilTheChangeDiffers(): void {
		$schema = self::json(path: 'lib/Settings/register.d/99-publication-notice-waiver-of-material-change.json')['components']['schemas']['publicationNotice'];
		$open   = $schema['configuration']['x-openregister-calculations']['materialChangeOpen']['expression'];

		$this->assertSame([['prop' => 'isMaterialChange'], false], $open['and'][0]['eq'][0]['coalesce']);
		$waived  = ['coalesce' => [['prop' => 'materialChangeWaivedSummary'], '']];
		$summary = ['coalesce' => [['prop' => 'materialChangeSummary'], '']];
		$this->assertSame([$waived, $summary], $open['and'][1]['ne']);
		// OpenRegister trims the stored text; the summary ends in '. '.
		$this->assertSame([['concat' => [$waived, ' ']], $summary], $open['and'][2]['ne']);
		$this->assertTrue($schema['properties']['materialChangeOpen']['readOnly']);
	}//end testAWaivedChangeStaysQuietUntilTheChangeDiffers()
}//end class
