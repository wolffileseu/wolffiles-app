<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Console\Web\ConsoleContext;
use App\Console\Web\ConsoleRegistry;
use App\Console\Web\Contracts\ArchiveGateway;
use App\Console\Web\Gateways\TrackerGateway;
use App\Console\Web\ServerInfo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

final class ConsoleController extends Controller
{
    public function __construct(
        private ConsoleRegistry $registry,
        private ArchiveGateway $archive,
        private TrackerGateway $tracker,
    ) {}

    /** The terminal itself. */
    public function index(Request $request): View
    {
        $context = new ConsoleContext($request);

        return view('console.index', [
            'prompt' => $context->prompt(),
            'commands' => $this->registry->names($context),
            'version' => config('console.version'),
            'machine' => ServerInfo::boot(),
            'stats' => $this->stats(),
            'boot' => [
                'user' => $context->user()?->name,
                'admin' => $context->isAdmin(),
            ],
        ]);
    }

    /** One typed line in, one screen of HTML out. */
    public function exec(Request $request): JsonResponse
    {
        $data = $request->validate([
            'cmd' => ['required', 'string', 'max:300'],
        ]);

        $context = new ConsoleContext($request);
        $input = trim($data['cmd']);

        Log::channel(config('console.log_channel', 'stack'))->info('wolfdos', [
            'cmd' => mb_substr($input, 0, 120),
            'user' => $context->user()?->id,
            'ip' => $context->ip(),
        ]);

        $screen = $this->registry->run($input, $context);

        return response()->json([
            'out' => (string) $screen->render(),
            'meta' => $screen->getMeta(),
            'cwd' => $context->cwd(),
            'prompt' => $context->prompt(),
            'commands' => $this->registry->names($context),
        ]);
    }

    /**
     * Headline numbers for the splash screen. Cached and failure-tolerant,
     * because a slow tracker query must never delay the page itself.
     */
    private function stats(): array
    {
        return Cache::remember('wolfdos:splash-stats', 300, function (): array {
            try {
                $totals = $this->archive->totals();

                return [
                    'files' => (int) ($totals['files'] ?? 0),
                    'gb' => round(($totals['bytes'] ?? 0) / 1073741824, 1),
                    'servers' => count($this->tracker->servers()),
                ];
            } catch (Throwable $e) {
                report($e);

                return ['files' => 0, 'gb' => 0, 'servers' => 0];
            }
        });
    }
}
