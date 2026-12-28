<?php

/**
 * CommandBase
 *
 * Abstract base class for every `launchpad:*` console command
 * (REQ-CLI-002, REQ-CLI-008). Provides:
 *   - registration of the three global flags `--quiet|-q`, `--json`,
 *     `--no-interaction|-n`,
 *   - a `runCommand()` template method that wraps a child's
 *     `handle()` with timing, JSON envelope writing, and the
 *     audit-log line required by REQ-CLI-010,
 *   - small helpers (`emitJson`, `errorJson`, `confirm`) so children
 *     stay focused on business logic.
 *
 * Children only override {@see configureCommand()} and
 * {@see handle()} — they MUST NOT redefine `--quiet`, `--json`, or
 * `--no-interaction` (Symfony will error on duplicate registration).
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

use OCA\LaunchPad\Kernel\Contracts\CommandServiceInterface;
use OCP\IUserSession;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;
use Throwable;

/**
 * Abstract base for LaunchPad CLI commands (REQ-CLI-002).
 */
abstract class CommandBase extends Command {
	/**
	 * Constructor.
	 *
	 * @param CommandServiceInterface $commandService Shared exit-code, JSON and
	 *                                       audit-log helper.
	 * @param IUserSession $userSession Caller resolution for the
	 *                                  audit log (REQ-CLI-010).
	 */
	public function __construct(
		protected readonly CommandServiceInterface $commandService,
		private readonly IUserSession $userSession,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Wire the three global flags shared by every `launchpad:*` command
	 * (REQ-CLI-002), then defer to the child for per-command options.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/cli-commands/spec.md
	 */
	#[\Override]
	final protected function configure(): void {
		$this->addOption(
			name: 'json',
			shortcut: null,
			mode: InputOption::VALUE_NONE,
			description: 'Emit a single JSON envelope on stdout (REQ-CLI-007).'
		);
		$this->addOption(
			name: 'quiet',
			shortcut: 'q',
			mode: InputOption::VALUE_NONE,
			description: 'Suppress non-essential output. Errors still go to stderr.'
		);
		$this->addOption(
			name: 'no-interaction',
			shortcut: 'n',
			mode: InputOption::VALUE_NONE,
			description: 'Skip confirmation prompts (assume yes) — for CI/automation.'
		);

		$this->configureCommand();
	}//end configure()

	/**
	 * Hook for subclasses to declare name, description, arguments and
	 * extra options. The three global flags are registered by
	 * {@see configure()}; subclasses MUST NOT re-declare them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/cli-commands/spec.md
	 */
	abstract protected function configureCommand(): void;

	/**
	 * Execute the command's business logic.
	 *
	 * Returning an exit code MUST use one of the
	 * {@see CommandService}::EXIT_* constants.
	 *
	 * @param InputInterface $input CLI input.
	 * @param OutputInterface $output CLI output (use the helpers on
	 *                                this class to honour `--quiet`
	 *                                and `--json`).
	 *
	 * @return int
	 *
	 * @spec openspec/specs/cli-commands/spec.md
	 */
	abstract protected function handle(
		InputInterface $input,
		OutputInterface $output,
	): int;

	/**
	 * Symfony entry point — wraps {@see handle()} with timing, JSON
	 * envelope on uncaught exception, and the audit log line
	 * (REQ-CLI-010).
	 *
	 * @param InputInterface $input CLI input.
	 * @param OutputInterface $output CLI output.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/cli-commands/spec.md
	 */
	#[\Override]
	final protected function execute(InputInterface $input, OutputInterface $output): int {
		$started = (int)round(num: (microtime(as_float: true) * 1000.0));
		$exitCode = CommandServiceInterface::EXIT_ERROR;
		try {
			$exitCode = $this->handle(input: $input, output: $output);
		} catch (Throwable $e) {
			$exitCode = CommandServiceInterface::EXIT_ERROR;
			$envelope = $this->commandService->envelopeError(
				exitCode: $exitCode,
				code: 'INTERNAL_ERROR',
				message: $e->getMessage(),
				context: ['exceptionClass' => $e::class]
			);
			if ($this->isJson(input: $input) === true) {
				$output->writeln(messages: $this->commandService->encodeEnvelope(envelope: $envelope), options: OutputInterface::VERBOSITY_QUIET);
			}

			if ($this->isJson(input: $input) === false) {
				$this->writeError(output: $output, message: '<error>' . $e->getMessage() . '</error>');
			}
		} finally {
			$finished = (int)round(num: (microtime(as_float: true) * 1000.0));
			$this->commandService->audit(
				run: [
					'command'    => $this->stripPrefix(name: (string)$this->getName()),
					'args'       => $this->collectArgsForAudit(input: $input),
					'exitCode'   => $exitCode,
					'durationMs' => ($finished - $started),
					'byUser'     => $this->resolveByUser(),
				]
			);
		}//end try

		return $exitCode;
	}//end execute()

	/**
	 * Whether the caller asked for JSON output.
	 *
	 * @param InputInterface $input The CLI input.
	 *
	 * @return boolean
	 */
	final protected function isJson(InputInterface $input): bool {
		return (bool)$input->getOption(name: 'json');
	}//end isJson()

	/**
	 * Whether the caller asked for quiet output.
	 *
	 * @param InputInterface $input The CLI input.
	 *
	 * @return boolean
	 */
	final protected function isQuiet(InputInterface $input): bool {
		return (bool)$input->getOption(name: 'quiet');
	}//end isQuiet()

	/**
	 * Whether prompts should be suppressed (CI mode).
	 *
	 * @param InputInterface $input The CLI input.
	 *
	 * @return boolean
	 */
	final protected function isNoInteraction(InputInterface $input): bool {
		return (bool)$input->getOption(name: 'no-interaction');
	}//end isNoInteraction()

	/**
	 * Ask a yes/no question on the console; anything but yes is no.
	 *
	 * @param array{input: InputInterface, output: OutputInterface} $console  The CLI input and output the question is asked on.
	 * @param string                                                $question The question, ending in its `[y/N]` hint.
	 *
	 * @return boolean True when the operator answered yes.
	 */
	final protected function confirm(array $console, string $question): bool {
		$helper = new QuestionHelper();

		return (bool)$helper->ask(
			input: $console['input'],
			output: $console['output'],
			question: new ConfirmationQuestion(question: $question, default: false)
		);
	}//end confirm()

	/**
	 * Emit a successful payload as either JSON envelope (when `--json`)
	 * or as the supplied human-readable text (skipped when `--quiet`).
	 *
	 * @param InputInterface $input CLI input.
	 * @param OutputInterface $output CLI output.
	 * @param array<string,mixed>|list<mixed>|null $data Payload.
	 * @param string $human Optional human-readable line.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/cli-commands/spec.md
	 */
	final protected function emitSuccess(
		InputInterface $input,
		OutputInterface $output,
		?array $data,
		string $human = '',
	): void {
		if ($this->isJson(input: $input) === true) {
			// The envelope is the answer, so it prints under `--quiet` too.
			$output->writeln(
				messages: $this->commandService->encodeEnvelope(
					envelope: $this->commandService->envelopeSuccess(data: $data)
				),
				options: OutputInterface::VERBOSITY_QUIET
			);
			return;
		}

		if ($human !== '' && $this->isQuiet(input: $input) === false) {
			$output->writeln(messages: $human);
		}
	}//end emitSuccess()

	/**
	 * Emit a payload as the JSON envelope (when `--json`) or as
	 * pretty-printed JSON (skipped when `--quiet`), and answer success.
	 *
	 * @param CommandStreams      $streams The input and output of the run.
	 * @param array<string,mixed> $payload The payload.
	 *
	 * @return int The success exit code.
	 *
	 * @spec openspec/specs/cli-commands/spec.md
	 */
	final protected function emitPrettyPayload(CommandStreams $streams, array $payload): int {
		if ($this->isJson(input: $streams->input) === true) {
			$this->emitSuccess(input: $streams->input, output: $streams->output, data: $payload);
			return CommandServiceInterface::EXIT_SUCCESS;
		}

		if ($this->isQuiet(input: $streams->input) === false) {
			$streams->output->writeln(
				messages: (string)json_encode(
					value: $payload,
					flags: (JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
				)
			);
		}

		return CommandServiceInterface::EXIT_SUCCESS;
	}//end emitPrettyPayload()

	/**
	 * Emit an error envelope to stdout (when `--json`) or a `<error>`
	 * line on stderr (always; `--quiet` does NOT mute errors per
	 * REQ-CLI-002).
	 *
	 * @param InputInterface       $input  CLI input.
	 * @param OutputInterface      $output CLI output.
	 * @param array<string, mixed> $error  `exitCode` (exit code constant), `code` (stable error
	 *                                     identifier), `message` (human-readable text) and optional
	 *                                     `context` (metadata).
	 *
	 * @return int Echoes back the exit code for caller convenience.
	 *
	 * @spec openspec/specs/cli-commands/spec.md
	 */
	final protected function emitError(InputInterface $input, OutputInterface $output, array $error): int {
		$exitCode = (int)$error['exitCode'];
		$code     = (string)$error['code'];
		$message  = (string)$error['message'];
		$context  = $error['context'] ?? null;
		if ($this->isJson(input: $input) === true) {
			$output->writeln(
				messages: $this->commandService->encodeEnvelope(
					envelope: $this->commandService->envelopeError(
						exitCode: $exitCode,
						code: $code,
						message: $message,
						context: $context
					)
				),
				options: OutputInterface::VERBOSITY_QUIET
			);

			return $exitCode;
		}

		$this->writeError(output: $output, message: '<error>' . $message . '</error>');

		return $exitCode;
	}//end emitError()

	/**
	 * Emit the not-found error for a dashboard UUID.
	 *
	 * @param InputInterface  $input  CLI input.
	 * @param OutputInterface $output CLI output.
	 * @param string          $uuid   The UUID that matched no dashboard.
	 *
	 * @return int The not-found exit code.
	 *
	 * @spec openspec/specs/cli-commands/spec.md
	 */
	final protected function emitDashboardNotFound(InputInterface $input, OutputInterface $output, string $uuid): int {
		$error = [
			'exitCode' => CommandServiceInterface::EXIT_NOT_FOUND,
			'code' => 'NOT_FOUND',
			'message' => 'Dashboard not found',
			'context' => ['uuid' => $uuid],
		];
		return $this->emitError(input: $input, output: $output, error: $error);
	}//end emitDashboardNotFound()

	/**
	 * Write a line to the dedicated stderr stream when the runtime
	 * `OutputInterface` actually exposes one (the production
	 * `ConsoleOutput` does); fall back to the regular stream otherwise
	 * (in-memory test buffers don't split stderr out).
	 *
	 * The line is written at VERBOSITY_QUIET, so it prints at every
	 * verbosity: under occ, `-q|--quiet` puts both streams of the
	 * ConsoleOutput on quiet, and a plain writeln would drop the error
	 * (REQ-CLI-002: errors still reach stderr).
	 *
	 * @param OutputInterface $output Live output handle.
	 * @param string $message The fully decorated message.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/cli-commands/spec.md
	 */
	private function writeError(OutputInterface $output, string $message): void {
		if ($output instanceof ConsoleOutputInterface) {
			$output->getErrorOutput()->writeln(messages: $message, options: OutputInterface::VERBOSITY_QUIET);
			return;
		}

		$output->writeln(messages: $message, options: OutputInterface::VERBOSITY_QUIET);
	}//end writeError()

	/**
	 * Strip the canonical `launchpad:` prefix from the command name for
	 * audit-log clarity (REQ-CLI-010).
	 *
	 * @param string $name The full command name.
	 *
	 * @return string
	 */
	private function stripPrefix(string $name): string {
		if (str_starts_with(haystack: $name, needle: 'launchpad:') === true) {
			return substr(string: $name, offset: strlen(string: 'launchpad:'));
		}

		return $name;
	}//end stripPrefix()

	/**
	 * Build a single space-joined argv-tail string for the audit line.
	 * We use the raw `$argv` so option ordering matches what the
	 * operator typed (REQ-CLI-010). The Symfony `InputInterface` does
	 * not expose the original argv slice, so reading `$_SERVER['argv']`
	 * is intentional here.
	 *
	 * @param InputInterface $input CLI input (kept for future API use).
	 *
	 * @return string
	 *
	 * @SuppressWarnings(PHPMD.Superglobals)
	 *      The audit line must record options in the order the operator
	 *      typed them (REQ-CLI-010). Symfony's `InputInterface` exposes only
	 *      the parsed, normalised token set — it has no accessor for the
	 *      original argv slice — so `$_SERVER['argv']` is the only source.
	 */
	private function collectArgsForAudit(InputInterface $input): string {
		unset($input);

		$argv = array_map(callback: 'strval', array: array_values((array)($_SERVER['argv'] ?? [])));
		// Drop the binary path, any global option typed before the command
		// (`php occ --no-ansi launchpad:foo ...`) and the command name: the
		// first token after the binary that is not an option names it.
		$tail = [];
		foreach (array_slice(array: $argv, offset: 1) as $index => $token) {
			if (str_starts_with(haystack: $token, needle: '-') === false) {
				$tail = array_slice(array: $argv, offset: ($index + 2));
				break;
			}
		}

		return implode(separator: ' ', array: $tail);
	}//end collectArgsForAudit()

	/**
	 * Resolve the caller user id for the audit log. Returns `null` to
	 * indicate the special `cli` sentinel when no Nextcloud session is
	 * active (typical for cron / shell invocations) — REQ-CLI-010.
	 *
	 * @return string|null
	 */
	private function resolveByUser(): ?string {
		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return null;
			}

			$uid = $user->getUID();
			if ($uid === '') {
				return null;
			}

			return $uid;
		} catch (Throwable) {
			return null;
		}
	}//end resolveByUser()
}//end class
