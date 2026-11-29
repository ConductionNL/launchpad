<?php

/**
 * DashboardShowCommand
 *
 * `launchpad:dashboard:show <uuid>` — print the full configuration of a
 * single dashboard (metadata + widget tree) as JSON (REQ-CLI-003).
 *
 * @category  Command
 * @package   OCA\LaunchPad\Command
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Command;

use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Kernel\Contracts\CommandServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUserSession;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `launchpad:dashboard:show` console command.
 */
class DashboardShowCommand extends CommandBase {
	/**
	 * Pattern matching a UUID v4 (the format LaunchPad mints) — accepts
	 * the relaxed v* variant so older fixtures still validate.
	 *
	 * @var string
	 */
	private const UUID_REGEX = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

	/**
	 * Constructor.
	 *
	 * @param CommandServiceInterface $commandService Shared CLI helper.
	 * @param IUserSession $userSession Caller resolution.
	 * @param DashboardMapper $dashboardMapper Dashboard mapper.
	 * @param WidgetPlacementMapper $placementMapper Widget mapper.
	 */
	public function __construct(
		CommandServiceInterface $commandService,
		IUserSession $userSession,
		private readonly DashboardMapper $dashboardMapper,
		private readonly WidgetPlacementMapper $placementMapper,
	) {
		parent::__construct(commandService: $commandService, userSession: $userSession);
	}//end __construct()

	/**
	 * Wire command name, description, and per-command options.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/cli-commands/spec.md
	 */
	#[\Override]
	protected function configureCommand(): void {
		$this->setName(name: 'launchpad:dashboard:show')
			->setDescription(description: 'Display full dashboard configuration.')
			->setHelp(
				help: implode(
					separator: "\n",
					array: [
						'Display the full configuration of a single dashboard, including the widget tree.',
						'',
						'Examples:',
						'  php occ launchpad:dashboard:show a1b2c3d4-e5f6-4789-abcd-ef1234567890',
						'  php occ launchpad:dashboard:show a1b2c3d4-e5f6-4789-abcd-ef1234567890 --json',
					]
				)
			)
			->addArgument(
				name: 'uuid',
				mode: InputArgument::REQUIRED,
				description: 'The dashboard UUID.'
			);
	}//end configureCommand()

	/**
	 * Execute the show.
	 *
	 * @param InputInterface $input CLI input.
	 * @param OutputInterface $output CLI output.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/cli-commands/spec.md
	 */
	#[\Override]
	protected function handle(InputInterface $input, OutputInterface $output): int {
		$uuid = (string)$input->getArgument(name: 'uuid');

		if (preg_match(pattern: self::UUID_REGEX, subject: $uuid) !== 1) {
			return $this->emitError(input: $input, output: $output, error: self::invalidUuidError(uuid: $uuid));
		}

		try {
			$dashboard = $this->dashboardMapper->findByUuid(uuid: $uuid);
		} catch (DoesNotExistException) {
			return $this->emitDashboardNotFound(input: $input, output: $output, uuid: $uuid);
		}

		$payload = [
			'dashboard' => $dashboard->jsonSerialize(),
			'widgets' => $this->placementRows(dashboardId: (int)$dashboard->getId()),
		];

		return $this->emitPrettyPayload(
			streams: new CommandStreams(input: $input, output: $output),
			payload: $payload
		);
	}//end handle()

	/**
	 * The error of a UUID argument that is not a canonical UUID.
	 *
	 * @param string $uuid The provided value.
	 *
	 * @return array<string, mixed> The exit code, code, message and context.
	 */
	private static function invalidUuidError(string $uuid): array {
		return [
			'exitCode' => CommandServiceInterface::EXIT_INVALID_ARGS,
			'code'     => 'INVALID_ARGUMENT',
			'message'  => "Invalid UUID format: '" . $uuid . "'",
			'context'  => ['field' => 'uuid', 'providedValue' => $uuid],
		];
	}//end invalidUuidError()

	/**
	 * The serialised widget placements of a dashboard.
	 *
	 * @param int $dashboardId The dashboard ID.
	 *
	 * @return list<array<string, mixed>> One row per placement.
	 */
	private function placementRows(int $dashboardId): array {
		return array_map(
			callback: static function (WidgetPlacement $placement): array {
				return $placement->jsonSerialize();
			},
			array: $this->placementMapper->findByDashboardId(dashboardId: $dashboardId)
		);
	}//end placementRows()
}//end class
