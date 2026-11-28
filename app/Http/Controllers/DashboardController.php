<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class DashboardController extends Controller
{
    public function __construct(protected DashboardService $dashboard) {}

    public function __invoke(Request $request): InertiaResponse
    {
        $user = $request->user();
        abort_unless($user !== null, Response::HTTP_UNAUTHORIZED);
        $validated = $request->validate([
            'range' => ['nullable','in:7,30,90,year'],
        ]);
        $range = $validated['range'] ?? '30';
        $to = now()->toDateString();
        $from = $range === 'year' ? now()->startOfYear()->toDateString() : now()->subDays(((int)$range)-1)->toDateString();

        return Inertia::render('Dashboard', $this->dashboard->data($user, $from, $to, $range));
    }
}
