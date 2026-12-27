<?php
namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Services\MonitoringService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Backend "System Health" page (admin role only, see routes/backend.php).
 */
class MonitoringController extends Controller
{
    public function __construct(protected MonitoringService $monitoringService) {}

    public function index(Request $request): View
    {
        $report = $this->monitoringService->report((string) $request->query('range', '24h'));

        return view('backend.monitoring.index', [
            'report' => $report,
            'ranges' => MonitoringService::RANGES,
        ]);
    }
}
