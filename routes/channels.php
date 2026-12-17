<?php

use App\Models\{Automation, Home, User};
use Illuminate\Support\Facades\Broadcast;

//* Who hears what over Reverb: the web pages follow these private channels, so nothing
//* is asked for while they're idle. Both are named by uuid.

//* A home's rooms, boards and devices, for everyone in it
Broadcast::channel('homes.{home}', fn(User $user, Home $home) => $user->belongs_to_home($home));

//* An automation's board at work, for everyone in its home: only its open board listens
Broadcast::channel('automations.{automation}', fn(User $user, Automation $automation) => $user->belongs_to_home($automation->home));

//* The user's homes, and the user's boards that are in no home
Broadcast::channel('users.{uuid}', fn(User $user, string $uuid) => $user->uuid === $uuid);
