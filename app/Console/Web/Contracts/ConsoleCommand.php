<?php

declare(strict_types=1);

namespace App\Console\Web\Contracts;

use App\Console\Web\ConsoleContext;
use App\Console\Web\Screen;

interface ConsoleCommand
{
    /** Primary name, lowercase, no spaces. */
    public static function name(): string;

    /** @return list<string> */
    public static function aliases(): array;

    /** Heading in the help listing. Empty string hides the command. */
    public static function group(): string;

    /** One line, shown in help. */
    public static function help(): string;

    /** Shown by "help <command>". */
    public static function usage(): ?string;

    /**
     * Role required to run this. Null means everyone, including guests.
     * "auth" means any signed-in user.
     */
    public static function role(): ?string;

    /** @param  list<string>  $args */
    public function handle(array $args, ConsoleContext $context, Screen $out): void;
}
