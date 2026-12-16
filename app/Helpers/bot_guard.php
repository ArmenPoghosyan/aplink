<?php

/**
 * Bot guard: bans scanners that probe for files no real visitor ever requests.
 *
 * Plain PHP on purpose. It runs at the very top of public/index.php, before the
 * autoloader and the framework are booted, so a banned bot costs almost nothing.
 *
 * A ban is one file in storage/framework/bans named after the IP. Bans are permanent,
 * remove them with `php artisan bot-guard unban <ip>`.
 */

const BOT_GUARD_CLOUDFLARE_RANGES = [
	'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
	'141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
	'197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
	'104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
	'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
	'2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
];

/**
 * Directory that holds the ban files.
 */
function bot_guard_directory(): string
{
	return dirname(__DIR__, 2) . '/storage/framework/bans';
}

/**
 * Check whether an IP is inside a CIDR range (IPv4 and IPv6).
 */
function bot_guard_ip_in_range(string $ip, string $range): bool
{
	[$subnet, $bits] = explode('/', $range) + [1 => null];

	$ip_packed = @inet_pton($ip);
	$subnet_packed = @inet_pton($subnet);

	if ($ip_packed === false || $subnet_packed === false || strlen($ip_packed) !== strlen($subnet_packed)) {
		return false;
	}

	$bits = (int) $bits;
	$full_bytes = intdiv($bits, 8);
	$rest_bits = $bits % 8;

	if ($full_bytes > 0 && substr($ip_packed, 0, $full_bytes) !== substr($subnet_packed, 0, $full_bytes)) {
		return false;
	}

	if ($rest_bits === 0) {
		return true;
	}

	$mask = (0xFF << (8 - $rest_bits)) & 0xFF;

	return (ord($ip_packed[$full_bytes]) & $mask) === (ord($subnet_packed[$full_bytes]) & $mask);
}

/**
 * Whether the IP belongs to the Cloudflare network.
 */
function bot_guard_is_cloudflare(string $ip): bool
{
	foreach (BOT_GUARD_CLOUDFLARE_RANGES as $range) {
		if (bot_guard_ip_in_range($ip, $range)) {
			return true;
		}
	}

	return false;
}

/**
 * Whether the IP is private, loopback or reserved (our own network, never banned).
 */
function bot_guard_is_internal(string $ip): bool
{
	return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
}

/**
 * Resolve the real visitor IP.
 *
 * The Cloudflare header is trusted only when the connection really comes from Cloudflare
 * (or from our own reverse proxy), otherwise anyone could forge it and get a victim banned.
 *
 * @param array<string, mixed> $server
 */
function bot_guard_client_ip(array $server): ?string
{
	$remote = (string) ($server['REMOTE_ADDR'] ?? '');

	if (filter_var($remote, FILTER_VALIDATE_IP) === false) {
		return null;
	}

	$forwarded = (string) ($server['HTTP_CF_CONNECTING_IP'] ?? '');

	if ($forwarded !== '' && filter_var($forwarded, FILTER_VALIDATE_IP) !== false
		&& (bot_guard_is_cloudflare($remote) || bot_guard_is_internal($remote))) {
		return $forwarded;
	}

	return $remote;
}

/**
 * Path of the ban file for an IP.
 */
function bot_guard_ban_file(string $ip): string
{
	return bot_guard_directory() . '/' . str_replace(':', '_', $ip) . '.ban';
}

/**
 * Whether the IP is on the whitelist (storage/framework/bans/whitelist.txt, one IP or CIDR per line).
 */
function bot_guard_is_whitelisted(string $ip): bool
{
	$file = bot_guard_directory() . '/whitelist.txt';

	if (bot_guard_is_internal($ip)) {
		return true;
	}

	if (!is_file($file)) {
		return false;
	}

	foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $entry) {
		$entry = trim($entry);

		if ($entry === '' || $entry[0] === '#') {
			continue;
		}

		if ($entry === $ip || (str_contains($entry, '/') && bot_guard_ip_in_range($ip, $entry))) {
			return true;
		}
	}

	return false;
}

/**
 * Whether the IP is banned.
 */
function bot_guard_is_banned(string $ip): bool
{
	return is_file(bot_guard_ban_file($ip));
}

/**
 * Ban an IP permanently.
 */
function bot_guard_ban(string $ip, string $reason, string $uri = '', string $user_agent = ''): void
{
	$directory = bot_guard_directory();

	if (!is_dir($directory)) {
		@mkdir($directory, 0775, true);
	}

	$record = [
		'ip' => $ip,
		'banned_at' => date('c'),
		'reason' => $reason,
		'uri' => mb_substr($uri, 0, 500),
		'user_agent' => mb_substr($user_agent, 0, 300),
		'host' => $_SERVER['HTTP_HOST'] ?? '',
	];

	$line = json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

	@file_put_contents(bot_guard_ban_file($ip), $line, LOCK_EX);
	@file_put_contents(dirname(__DIR__, 2) . '/storage/logs/bot_guard.log', $line . PHP_EOL, FILE_APPEND | LOCK_EX);
}

/**
 * Remove a ban. Returns false when the IP was not banned.
 */
function bot_guard_unban(string $ip): bool
{
	$file = bot_guard_ban_file($ip);

	return is_file($file) && @unlink($file);
}

/**
 * List the bans, newest first.
 *
 * @return array<int, array<string, string>>
 */
function bot_guard_bans(): array
{
	$bans = [];

	foreach (glob(bot_guard_directory() . '/*.ban') ?: [] as $file) {
		$record = json_decode((string) @file_get_contents($file), true);

		if (is_array($record)) {
			$bans[] = $record;
		}
	}

	usort($bans, fn (array $a, array $b) => strcmp($b['banned_at'] ?? '', $a['banned_at'] ?? ''));

	return $bans;
}

/**
 * Decide whether a request URI is a trap, i.e. something only a scanner asks for.
 * Returns the reason, or null for a normal request.
 */
function bot_guard_trap_reason(string $uri): ?string
{
	$uri = 'http://host/' . ltrim($uri, '/');
	$path = rawurldecode((string) parse_url($uri, PHP_URL_PATH));
	$path = strtolower(preg_replace('#/+#', '/', $path));
	$query = strtolower(rawurldecode((string) parse_url($uri, PHP_URL_QUERY)));

	if (str_starts_with($path, '/.well-known/')) {
		return null;
	}

	if (str_contains($path, '../') || str_contains($path, '..\\') || str_contains($path, "\0")) {
		return 'path traversal';
	}

	if (str_contains($query, 'php://') || str_contains($query, '${jndi:') || str_contains($query, '<?php')) {
		return 'exploit payload';
	}

	// Any dotfile or dot-folder: .git, .env, .aws, .ssh, .DS_Store, .htaccess, ...
	if (preg_match('#/\.[^/]#', $path)) {
		return 'dotfile';
	}

	// The app is served only through index.php, nothing else is executable
	if (preg_match('#\.(php\d?|phtml|phar|asp|aspx|jsp|jspx|cgi|pl|py|sh|exe)(/|$)#', $path) && $path !== '/index.php') {
		return 'script file';
	}

	if (preg_match('#(^|/)(wp-[^/]*|wp_[^/]*|wp\d*|wordpress|xmlrpc[^/]*|wlwmanifest\.xml)(/|$)#', $path)) {
		return 'wordpress probe';
	}

	if (preg_match('#(^|/)(phpmyadmin|pma|myadmin|adminer|cgi-bin|boaform|actuator|solr|jenkins|hudson|server-status|owa|ecp|vendor/phpunit|laravel/\.env|storage/logs)(/|$)#', $path)) {
		return 'admin tool probe';
	}

	if (preg_match('#\.(sql|sqlite|db|bak|old|orig|save|swp|zip|rar|7z|tar|tgz|gz|log|ini|conf|cfg|yml|yaml|toml|pem|key|crt|pfx|p12|htpasswd|env)$#', $path)) {
		return 'sensitive file';
	}

	if (preg_match('#(^|/)(composer\.(json|lock)|package(-lock)?\.json|docker-compose\.ya?ml|dockerfile|web\.config|id_rsa|credentials|secrets?|config)(\.[a-z0-9]+)?$#', $path)) {
		return 'project file';
	}

	return null;
}

/**
 * Send the minimal rejection and stop.
 */
function bot_guard_reject(): never
{
	http_response_code(403);
	header('Connection: close');
	header('Content-Type: text/plain');
	echo 'Forbidden';
	exit;
}

/**
 * Run the guard for the current request.
 */
function bot_guard_run(): void
{
	$ip = bot_guard_client_ip($_SERVER);

	if ($ip === null) {
		return;
	}

	if (bot_guard_is_banned($ip)) {
		bot_guard_reject();
	}

	$uri = $_SERVER['REQUEST_URI'] ?? '';
	$reason = bot_guard_trap_reason($uri);

	if ($reason === null) {
		return;
	}

	if (!bot_guard_is_whitelisted($ip)) {
		bot_guard_ban($ip, $reason, $uri, $_SERVER['HTTP_USER_AGENT'] ?? '');
	}

	bot_guard_reject();
}
