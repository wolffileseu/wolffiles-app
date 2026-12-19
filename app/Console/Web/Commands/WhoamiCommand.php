<?php

declare(strict_types=1);

namespace App\Console\Web\Commands;

use App\Console\Web\BaseCommand;
use App\Console\Web\ConsoleContext;
use App\Console\Web\Screen;

final class WhoamiCommand extends BaseCommand
{
    public static function name(): string
    {
        return 'whoami';
    }

    public static function help(): string
    {
        return 'Show the signed-in user';
    }

    public function handle(array $args, ConsoleContext $context, Screen $out): void
    {
        $user = $context->user();

        if ($user === null) {
            $out->hint('Not signed in.')
                ->link(rtrim((string) config('console.site_url'), '/').'/login', 'Sign in on the website');

            return;
        }

        $roles = method_exists($user, 'getRoleNames')
            ? $user->getRoleNames()->implode(', ')
            : 'member';

        $out->raw(Screen::c('W', (string) $user->name).' '.Screen::c('d', '· roles: '.$roles));
    }
}
