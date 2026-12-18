<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-002-resolve-provider-fetch-and-cache
 */

declare(strict_types=1);

namespace Unit\Controller;

use InvalidArgumentException;
use OCA\LaunchPad\Controller\WeatherSettingsController;
use OCA\LaunchPad\Service\WeatherProviderSettings;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * The admin endpoints of the weather provider (#3790).
 */
class WeatherSettingsControllerTest extends TestCase {

	public function testShowAnswersTheRedactedProvider(): void {
		$settings = $this->createMock(WeatherProviderSettings::class);
		$settings->method('get')->willReturn(['providerUrl' => 'https://w.example', 'apiKeyConfigured' => true]);

		$response = (new WeatherSettingsController($this->createMock(IRequest::class), $settings))->show();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['providerUrl' => 'https://w.example', 'apiKeyConfigured' => true], $response->getData());
	}

	public function testUpdatePassesOnlyWhatWasSent(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnMap([['providerUrl', null, 'https://w.example'], ['apiKey', null, null]]);
		$settings = $this->createMock(WeatherProviderSettings::class);
		$settings->expects($this->once())->method('update')->with('https://w.example', null);
		$settings->method('get')->willReturn(['providerUrl' => 'https://w.example', 'apiKeyConfigured' => false]);

		$this->assertSame(200, (new WeatherSettingsController($request, $settings))->update()->getStatus());
	}

	public function testABadUrlIsA400(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturn('ftp://w.example');
		$settings = $this->createMock(WeatherProviderSettings::class);
		$settings->method('update')->willThrowException(new InvalidArgumentException('The provider URL must start with https:// or http://.'));

		$response = (new WeatherSettingsController($request, $settings))->update();

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['message' => 'The provider URL must start with https:// or http://.'], $response->getData());
	}
}
