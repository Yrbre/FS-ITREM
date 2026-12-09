<?php

namespace App\Http\Controllers;

use App\Services\CalendarService;
use App\Services\DashboardService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class DashboardController extends Controller
{
    // Semua prop closure: partial reload (mis. only calendar,items_by_date saat ganti bulan) hanya menghitung yang diminta.
    public function __invoke(Request $request, DashboardService $dashboard, CalendarService $calendar): Response
    {
        $month = $request->query('month');

        try {
            // toResponse di dalam try: closure prop baru dievaluasi saat render, bukan saat Inertia::render().
            return Inertia::render('Dashboard', [
                'kpi' => fn () => $dashboard->kpi(),
                'upcoming' => fn () => $dashboard->upcoming(),
                'board' => fn () => $dashboard->board(),
                'calendar' => fn () => $calendar->calendar($month),
                'items_by_date' => fn () => $calendar->itemsByDate($month),
                'focus' => fn () => $dashboard->focus(),
            ])->toResponse($request);
        } catch (Throwable $e) {
            $this->reportError($e);
            abort(500);
        }
    }
}
