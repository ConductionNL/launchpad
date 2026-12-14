<?php
/**
 * Launchpad DemoDatasetChoices.
 *
 * The demo seeds (`data/demo-seed/<id>.json`) and the shipped admin templates
 * (`data/templates/<id>.json`) as choices of the setup wizard's dataset step,
 * so an administrator can load them from the browser instead of only through
 * `occ launchpad:demo:load` and `occ launchpad:template:install`.
 *
 * A choice id is `seed:<seedId>` or `template:<templateId>`. Nothing is ever
 * preselected: the wizard loads a choice only when the administrator picks it.
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use OCP\Security\ISecureRandom;
use RuntimeException;

/**
 * Lists and loads the seed and template choices of the dataset step.
 *
 * @spec openspec/changes/example-set-wizard-step/specs/first-time-setup/spec.md
 */
class DemoDatasetChoices {
	/**
	 * Choice id prefix of a demo seed.
	 *
	 * @var string
	 */
	public const SEED_PREFIX = 'seed:';

	/**
	 * Choice id prefix of a shipped template.
	 *
	 * @var string
	 */
	public const TEMPLATE_PREFIX = 'template:';

	/**
	 * Lock path that serialises wizard loads: two concurrent loads of the same
	 * seed would both create the same accounts and dashboards.
	 *
	 * @var string
	 */
	private const LOCK_PATH = 'launchpad/setup-demo-dataset';

	/**
	 * Constructor.
	 *
	 * @param DemoSeedService        $seeds     Loads a demo seed.
	 * @param ShippedTemplateService $templates Installs a shipped template.
	 * @param ISecureRandom          $random    Generates the password of the accounts a seed creates.
	 * @param ILockingProvider       $locks     Serialises concurrent loads.
	 */
	public function __construct(
		private readonly DemoSeedService $seeds,
		private readonly ShippedTemplateService $templates,
		private readonly ISecureRandom $random,
		private readonly ILockingProvider $locks,
	) {
	}//end __construct()

	/**
	 * The seed and template choices, as dataset cards.
	 *
	 * A seed or template that cannot be read is left out rather than offered
	 * as a card whose load would fail.
	 *
	 * @return array<int, array{id: string, label: string, description: string, objectCount: integer, icon: string}> The choices.
	 *
	 * @spec openspec/changes/example-set-wizard-step/specs/first-time-setup/spec.md
	 */
	public function listChoices(): array {
		$choices = [];
		foreach (DemoSeedFolder::seedIds() as $seedId) {
			try {
				$this->seeds->definition(seedId: $seedId);
			} catch (\Throwable $e) {
				continue;
			}

			$choices[] = [
				'id'          => self::SEED_PREFIX . $seedId,
				'label'       => self::seedLabel(seedId: $seedId),
				'description' => (
					'A demo organisation: accounts, teams and their start pages. '
					. 'Creates user accounts with a generated password, shown once after loading.'
				),
				'objectCount' => 0,
				'icon'        => 'AccountGroupOutline',
			];
		}

		try {
			$templates = $this->templates->listTemplates();
		} catch (\Throwable $e) {
			$templates = [];
		}

		foreach ($templates as $template) {
			$choices[] = [
				'id'          => self::TEMPLATE_PREFIX . (string)$template['id'],
				'label'       => (string)$template['name'],
				'description' => 'A ready-made start page template that administrators can hand out to groups.',
				'objectCount' => 0,
				'icon'        => 'ViewDashboardOutline',
			];
		}

		return $choices;
	}//end listChoices()

	/**
	 * Whether a choice id names a seed or a template this class loads.
	 *
	 * @param string $dataset The choice id.
	 *
	 * @return boolean True for a `seed:` or `template:` id.
	 */
	public static function handles(string $dataset): bool {
		return str_starts_with($dataset, self::SEED_PREFIX) === true
			|| str_starts_with($dataset, self::TEMPLATE_PREFIX) === true;
	}//end handles()

	/**
	 * Load a seed or template choice.
	 *
	 * @param string $dataset The choice id.
	 *
	 * @return array{objects: integer, registers: integer, schemas: integer, message: string, passwords: array<string, string>}
	 *         What was loaded; `passwords` maps each account this load created to its password.
	 *
	 * @throws RuntimeException When the id is unknown, another load runs, or the load fails.
	 *
	 * @spec openspec/changes/example-set-wizard-step/specs/first-time-setup/spec.md
	 */
	public function install(string $dataset): array {
		$known = array_column($this->listChoices(), 'id');
		if (in_array($dataset, $known, true) === false) {
			throw new RuntimeException('No dataset is called "' . $dataset . '".');
		}

		try {
			$this->locks->acquireLock(self::LOCK_PATH, ILockingProvider::LOCK_EXCLUSIVE);
		} catch (LockedException $e) {
			throw new RuntimeException('Another example data load is running. Try again when it has finished.');
		}

		try {
			if (str_starts_with($dataset, self::SEED_PREFIX) === true) {
				return $this->installSeed(seedId: substr($dataset, strlen(self::SEED_PREFIX)));
			}

			return $this->installTemplate(templateId: substr($dataset, strlen(self::TEMPLATE_PREFIX)));
		} finally {
			$this->locks->releaseLock(self::LOCK_PATH, ILockingProvider::LOCK_EXCLUSIVE);
		}
	}//end install()

	/**
	 * Load a demo seed with a freshly generated password.
	 *
	 * The password is returned for the accounts this run created and stored
	 * nowhere: the response is the only place it is ever shown.
	 *
	 * @param string $seedId The seed id.
	 *
	 * @return array{objects: integer, registers: integer, schemas: integer, message: string, passwords: array<string, string>} What was loaded.
	 */
	private function installSeed(string $seedId): array {
		$password = $this->generatePassword();
		$report   = $this->seeds->load(seedId: $seedId, password: $password);

		$passwords = [];
		foreach ((array)($report['createdUsers'] ?? []) as $uid) {
			$passwords[(string)$uid] = $password;
		}

		$message = 'The demo organisation is loaded. No new accounts were needed.';
		if ($passwords !== []) {
			// The wizard shows `message`, so the password travels in it as well
			// as in `passwords`: an administrator must be able to read it once.
			$message = 'The demo organisation is loaded. New accounts: ' . implode(', ', array_keys($passwords))
				. '. Their password is ' . $password . ' and is shown only this once: write it down now.';
		}

		return [
			'objects'   => 0,
			'registers' => 0,
			'schemas'   => 0,
			'message'   => $message,
			'passwords' => $passwords,
		];
	}//end installSeed()

	/**
	 * Install a shipped template as an admin template.
	 *
	 * @param string $templateId The template id.
	 *
	 * @return array{objects: integer, registers: integer, schemas: integer, message: string, passwords: array<string, string>} What was loaded.
	 */
	private function installTemplate(string $templateId): array {
		$result = $this->templates->install(templateId: $templateId, options: ['userId' => 'setup-wizard']);

		$message = 'The start page template is installed.';
		if (($result['alreadyInstalled'] ?? false) === true) {
			$message = 'The start page template was already installed.';
		}

		return [
			'objects'   => 0,
			'registers' => 0,
			'schemas'   => 0,
			'message'   => $message,
			'passwords' => [],
		];
	}//end installTemplate()

	/**
	 * A password that passes a usual password policy: random letters and
	 * digits, plus one of each character class.
	 *
	 * @return string The password.
	 */
	private function generatePassword(): string {
		$chars = ISecureRandom::CHAR_UPPER . ISecureRandom::CHAR_LOWER . ISecureRandom::CHAR_DIGITS;
		return $this->random->generate(20, $chars) . '-Aa1';
	}//end generatePassword()

	/**
	 * A readable label for a seed id: `zuiddrecht-college-boards` becomes
	 * `Zuiddrecht college`.
	 *
	 * @param string $seedId The seed id.
	 *
	 * @return string The label.
	 */
	private static function seedLabel(string $seedId): string {
		$name = preg_replace('/-boards$/', '', $seedId);
		$name = str_replace('-', ' ', (string)$name);
		if (strtolower($name) === 'kvk') {
			return 'KvK';
		}

		return ucfirst($name);
	}//end seedLabel()
}//end class
