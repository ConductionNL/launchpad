<?php

/**
 * SetupStatusDocumentTest
 *
 * The setup status document reports the demo-data step from the stored
 * decision or pick, and lists the datasets the choice step offers.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Kernel\Contracts\DemoDataServiceInterface;
use OCA\LaunchPad\Service\SetupStatusDocument;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/wizard-dataset-card-load/specs/first-time-setup/spec.md
 */
#[CoversClass(SetupStatusDocument::class)]
class SetupStatusDocumentTest extends TestCase {
	/**
	 * Builds the document with the given stored decision and pick.
	 *
	 * @param string $decided The stored demo_data_decided value.
	 * @param string $picked  The stored demo_dataset value.
	 * @param array  $choices The datasets the demo-data service lists.
	 *
	 * @return array<string, mixed> The document.
	 */
	private function build(string $decided, string $picked, array $choices=[]): array {
		$config = $this->createStub(type: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => match ($key) {
				SetupStatusDocument::DEMO_DECIDED_KEY => $decided,
				SetupStatusDocument::DATASET_KEY => $picked,
				default => $default,
			}
		);
		$demo = $this->createStub(type: DemoDataServiceInterface::class);
		$demo->method('listChoices')->willReturn($choices);

		return (new SetupStatusDocument($config, $demo))->build();
	}//end build()

	/**
	 * Every case of the demo-data step.
	 *
	 * @return array<string, array{string, string, bool}>
	 */
	public static function demoDataStepProvider(): array {
		return [
			'nothing answered' => ['', '', false],
			'decided only'     => ['1', '', true],
			'picked only'      => ['', 'showcase', true],
			'both'             => ['1', 'showcase', true],
		];
	}//end demoDataStepProvider()

	/**
	 * The demo-data step is done once it was decided or a dataset was picked.
	 *
	 * @param string $decided  The stored decision.
	 * @param string $picked   The stored pick.
	 * @param bool   $expected Whether the step is done.
	 *
	 * @return void
	 */
	#[DataProvider('demoDataStepProvider')]
	public function testDemoDataStepIsDoneOnceAnsweredOrPicked(string $decided, string $picked, bool $expected): void {
		$document = $this->build(decided: $decided, picked: $picked);

		$this->assertSame(expected: $expected, actual: $document['steps']['demo-data']['done']);
	}//end testDemoDataStepIsDoneOnceAnsweredOrPicked()

	/**
	 * Setup never gates the app, and the datasets come from the service.
	 *
	 * @return void
	 */
	public function testDocumentIsCompleteAndCarriesTheDatasetChoices(): void {
		$choices  = [['id' => 'showcase', 'label' => 'Showcase']];
		$document = $this->build(decided: '', picked: '', choices: $choices);

		$this->assertSame(expected: SetupStatusDocument::SETUP_VERSION, actual: $document['version']);
		$this->assertTrue(condition: $document['completed']);
		$this->assertSame(expected: $choices, actual: $document['datasets']);
		$this->assertSame(expected: ['done' => true], actual: $document['steps']['welcome']);
		$this->assertSame(expected: ['done' => true], actual: $document['steps']['done']);
	}//end testDocumentIsCompleteAndCarriesTheDatasetChoices()
}//end class
