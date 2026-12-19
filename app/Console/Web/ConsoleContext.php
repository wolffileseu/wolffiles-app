<?php

declare(strict_types=1);

namespace App\Console\Web;

use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Per-session state for the web console: working directory, signed-in user,
 * and a small scratch bag commands can use between calls.
 */
final class ConsoleContext
{
    private const SESSION_KEY = 'wolfdos';

    private Session $session;

    /** @var list<string> */
    private array $cwd;

    public function __construct(private Request $request)
    {
        $this->session = $request->session();
        $this->cwd = $this->session->get(self::SESSION_KEY.'.cwd', ['WOLFFILES']);
    }

    /** @return list<string> */
    public function cwd(): array
    {
        return $this->cwd;
    }

    /** Path below the archive root, e.g. ['ET', 'MAPS']. */
    public function relativePath(): array
    {
        return array_slice($this->cwd, 1);
    }

    public function cwdString(): string
    {
        return 'C:\\'.implode('\\', $this->cwd);
    }

    public function prompt(): string
    {
        return $this->cwdString().'>';
    }

    public function into(string $segment): void
    {
        $this->cwd[] = $segment;
        $this->persist();
    }

    public function up(): void
    {
        if (count($this->cwd) > 1) {
            array_pop($this->cwd);
            $this->persist();
        }
    }

    public function toRoot(): void
    {
        $this->cwd = ['WOLFFILES'];
        $this->persist();
    }

    public function user(): ?User
    {
        return Auth::user();
    }

    public function isAuthenticated(): bool
    {
        return Auth::check();
    }

    /**
     * Role check. Uses Spatie/Filament Shield roles when present, so it lines
     * up with the permissions already configured in the admin panel.
     */
    public function hasRole(string $role): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        if (method_exists($user, 'hasRole')) {
            return (bool) $user->hasRole($role);
        }

        return false;
    }

    public function isAdmin(): bool
    {
        return $this->hasRole('super_admin') || $this->hasRole('admin');
    }

    public function ip(): string
    {
        return (string) $this->request->ip();
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->session->get(self::SESSION_KEY.'.bag.'.$key, $default);
    }

    public function put(string $key, mixed $value): void
    {
        $this->session->put(self::SESSION_KEY.'.bag.'.$key, $value);
    }

    public function forget(string $key): void
    {
        $this->session->forget(self::SESSION_KEY.'.bag.'.$key);
    }

    private function persist(): void
    {
        $this->session->put(self::SESSION_KEY.'.cwd', $this->cwd);
    }
}
