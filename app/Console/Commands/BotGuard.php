<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

require_once base_path('app/Helpers/bot_guard.php');

class BotGuard extends Command
{
	/**
	 * The name and signature of the console command.
	 *
	 * @var string
	 */
	protected $signature = 'bot-guard {action : list, ban, unban or whitelist} {ip? : IP address for ban, unban and whitelist}
		{--search= : list: only bans whose IP, date, reason, URI, host or browser contains this text}
		{--limit= : list: only the newest that many bans}';

	/**
	 * The console command description.
	 *
	 * @var string
	 */
	protected $description = 'Manage the IPs banned by the bot guard';

	/**
	 * Execute the console command.
	 */
	public function handle(): int
	{
		$action = $this->argument('action');
		$ip = $this->argument('ip');

		if ($action === 'list') {
			$bans	= bot_guard_bans();
			$total	= count($bans);
			$search	= mb_strtolower(trim((string) $this->option('search')));
			$limit	= (int) $this->option('limit');

			if ($search !== '') {
				$bans = array_values(array_filter($bans, fn (array $ban) => str_contains(mb_strtolower(implode(' ', $ban)), $search)));
			}

			if ($limit > 0) {
				$bans = array_slice($bans, 0, $limit);
			}

			$this->table(
				['IP', 'Banned at', 'Reason', 'URI', 'Host', 'Browser'],
				array_map(fn (array $ban) => [
					$ban['ip'],
					$ban['banned_at'],
					$ban['reason'],
					$ban['uri'],
					$ban['host'],
					mb_strimwidth($ban['user_agent'] ?? '', 0, 60, '…'),
				], $bans)
			);
			$this->info(count($bans) . " of {$total} banned IP(s)");

			return self::SUCCESS;
		}

		if (!in_array($action, ['ban', 'unban', 'whitelist'], true)) {
			$this->error('Unknown action. Use list, ban, unban or whitelist.');

			return self::FAILURE;
		}

		if (!is_string($ip) || filter_var($ip, FILTER_VALIDATE_IP) === false) {
			$this->error('A valid IP address is required.');

			return self::FAILURE;
		}

		if ($action === 'ban') {
			bot_guard_ban($ip, 'manual');
			$this->info("Banned {$ip}");

			return self::SUCCESS;
		}

		// * The web server writes the ban files: another user may see them but not delete them
		$ban_file	= bot_guard_ban_file($ip);
		$is_banned	= is_file($ban_file);

		if ($is_banned && !bot_guard_unban($ip)) {
			$this->error("{$ip} is banned, but {$ban_file} could not be deleted. Run this as the web server user or delete the file.");

			return self::FAILURE;
		}

		if ($action === 'unban') {
			$this->info($is_banned ? "Unbanned {$ip}" : "{$ip} was not banned (an IPv6 address may be banned instead: see bot-guard list --search=<date or URI>)");

			return self::SUCCESS;
		}

		if (@file_put_contents(bot_guard_directory() . '/whitelist.txt', $ip . PHP_EOL, FILE_APPEND | LOCK_EX) === false) {
			$this->error('Could not write ' . bot_guard_directory() . '/whitelist.txt. Run this as the web server user.');

			return self::FAILURE;
		}

		$this->info($is_banned ? "Whitelisted {$ip} and removed its ban" : "Whitelisted {$ip} (it was not banned)");

		return self::SUCCESS;
	}
}
