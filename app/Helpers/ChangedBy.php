<?php

namespace App\Helpers;

use App\Models\{Automation, User};

/**
 * Who changed a device's state, and through what: kept with each change in the device's history
 */
final class ChangedBy
{
	public const VIA_APP		= 'app';
	public const VIA_GOOGLE		= 'google';
	public const VIA_ASSISTANT	= 'assistant';
	public const VIA_AUTOMATION	= 'automation';
	public const VIA_DEVICE		= 'device';

	private function __construct(
		public readonly string $via,
		public readonly ?int $user_id = null,
		public readonly ?int $automation_id = null,
	) {}

	/**
	 * A person, in the web interface
	 *
	 * @param User $user
	 * @return self
	 */
	public static function app(User $user): self
	{
		return new self(self::VIA_APP, user_id: $user->id);
	}

	/**
	 * A person, through Google Home
	 *
	 * @param User $user
	 * @return self
	 */
	public static function google(User $user): self
	{
		return new self(self::VIA_GOOGLE, user_id: $user->id);
	}

	/**
	 * A person, through an assistant connected over MCP
	 *
	 * @param User $user
	 * @return self
	 */
	public static function assistant(User $user): self
	{
		return new self(self::VIA_ASSISTANT, user_id: $user->id);
	}

	/**
	 * One of the home's automations
	 *
	 * @param Automation $automation
	 * @return self
	 */
	public static function automation(Automation $automation): self
	{
		return new self(self::VIA_AUTOMATION, automation_id: $automation->id);
	}

	/**
	 * The device itself: a reading, or a change made at the device
	 *
	 * @return self
	 */
	public static function device(): self
	{
		return new self(self::VIA_DEVICE);
	}
}
