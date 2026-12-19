<?php

declare(strict_types=1);

namespace App\Console\Web;

use App\Console\Web\Contracts\ConsoleCommand;
use Illuminate\Contracts\Container\Container;
use Throwable;

/**
 * Resolves a typed line to a command class and runs it.
 *
 * Commands are listed explicitly in config/console.php so the whole registry
 * stays cacheable and nothing is discovered by scanning the filesystem.
 */
final class ConsoleRegistry
{
    /** @var array<string, class-string<ConsoleCommand>> name => class */
    private array $map = [];

    /** @var list<class-string<ConsoleCommand>> */
    private array $classes = [];

    public function __construct(private Container $container)
    {
        foreach (config('console.commands', []) as $class) {
            if (! is_subclass_of($class, ConsoleCommand::class)) {
                continue;
            }

            $this->classes[] = $class;
            $this->map[$class::name()] = $class;

            foreach ($class::aliases() as $alias) {
                $this->map[$alias] = $class;
            }
        }
    }

    /** @return list<class-string<ConsoleCommand>> */
    public function all(): array
    {
        return $this->classes;
    }

    /** @return array<string, list<class-string<ConsoleCommand>>> group => classes */
    public function grouped(ConsoleContext $context): array
    {
        $groups = [];

        foreach ($this->classes as $class) {
            $group = $class::group();

            if ($group === '' || ! $this->permitted($class, $context)) {
                continue;
            }

            $groups[$group][] = $class;
        }

        return $groups;
    }

    /** @return class-string<ConsoleCommand>|null */
    public function find(string $name): ?string
    {
        return $this->map[mb_strtolower($name)] ?? null;
    }

    public function permitted(string $class, ConsoleContext $context): bool
    {
        $role = $class::role();

        if ($role === null) {
            return true;
        }

        if ($role === 'auth') {
            return $context->isAuthenticated();
        }

        return $context->hasRole($role) || $context->hasRole('super_admin');
    }

    /** @return list<string> command names the user may run, for tab completion */
    public function names(ConsoleContext $context): array
    {
        $names = [];

        foreach ($this->classes as $class) {
            if ($class::group() !== '' && $this->permitted($class, $context)) {
                $names[] = $class::name();
            }
        }

        sort($names);

        return $names;
    }

    public function run(string $input, ConsoleContext $context): Screen
    {
        $out = Screen::make();
        $input = trim($input);

        if ($input === '') {
            return $out;
        }

        $parts = preg_split('/\s+/', $input) ?: [];
        $name = mb_strtolower(array_shift($parts) ?? '');
        $class = $this->find($name);

        if ($class === null) {
            // "queue" on its own is almost always someone who read the
            // sudo listing and dropped the prefix.
            $parent = config('console.subcommands')[$name] ?? null;

            if ($parent !== null && $this->find($parent) !== null) {
                return $out->error('Bad command or file name')
                    ->hint('Did you mean: '.$parent.' '.$name);
            }

            return $this->fallback($input, $context, $out);
        }

        if (! $this->permitted($class, $context)) {
            return $out->error(
                $class::role() === 'auth'
                    ? 'Sign in first to use that command.'
                    : 'Access denied. You do not have permission for that command.'
            );
        }

        try {
            /** @var ConsoleCommand $command */
            $command = $this->container->make($class);
            $command->handle(array_values($parts), $context, $out);
        } catch (Throwable $e) {
            report($e);

            $out->error('Internal error while running that command.');

            if (config('app.debug')) {
                $out->hint($e->getMessage());
            }
        }

        return $out;
    }

    /**
     * Unknown input goes to the assistant instead of "Bad command or file name".
     */
    private function fallback(string $input, ConsoleContext $context, Screen $out): Screen
    {
        $handler = config('console.fallback');

        if ($handler === null) {
            return $out->error('Bad command or file name');
        }

        try {
            /** @var callable $callable */
            $callable = is_string($handler) ? [$this->container->make($handler), 'handle'] : $handler;
            $answer = (string) $callable($input, $context);
        } catch (Throwable $e) {
            report($e);

            return $out->error('The assistant is not reachable right now.');
        }

        if (trim($answer) === '') {
            return $out->error('Bad command or file name');
        }

        return $out
            ->raw(Screen::c('C', 'Assistant:').' '.e($answer));
    }
}
