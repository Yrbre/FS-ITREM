<?php

namespace App\Http\Controllers;

use App\Services\CalendarService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class CalendarController extends Controller
{
    public function __invoke(Request $request, CalendarService $calendar): Response
    {
        $month = $request->query('month');

        try {
            // toResponse di dalam try: closure prop baru dievaluasi saat render, bukan saat Inertia::render().
            return Inertia::render('Calendar', [
                'calendar' => fn () => $calendar->calendar($month),
                'items_by_date' => fn () => $calendar->itemsByDate($month),
            ])->toResponse($request);
        } catch (Throwable $e) {
            $this->reportError($e);
            abort(500);
        }
    }
}
