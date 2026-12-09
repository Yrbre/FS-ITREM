<?php

namespace App\Http\Controllers;

use App\Models\ReminderLog;
use App\Services\ReminderLogService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Log reminder: semua role boleh lihat; kirim ulang admin saja (middleware di routes/web.php). */
class ReminderLogController extends Controller
{
    private const FILTERS = ['status', 'type', 'date_from', 'date_to', 'sort'];

    public function __construct(private ReminderLogService $logs) {}

    public function index(Request $request): Response
    {
        $filters = $this->queryFilters($request, self::FILTERS);

        try {
            return Inertia::render('Reminders/Index', [
                'logs' => $this->logs->paginate($filters),
                'filters' => [...$filters, 'sort' => $filters['sort'] ?? ''],
            ]);
        } catch (Throwable $e) {
            $this->reportError($e);
            abort(500);
        }
    }

    public function retry(ReminderLog $log): RedirectResponse
    {
        try {
            $this->logs->retry($log);
        } catch (DomainException $e) {
            $this->reportError($e, 'warning');

            return back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->with('error', 'Terjadi kesalahan saat mengirim ulang reminder. Silakan coba lagi.');
        }

        return back()->with('success', 'Reminder dimasukkan ke antrean lagi.');
    }
}
