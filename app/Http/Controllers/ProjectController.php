<?php

namespace App\Http\Controllers;

use App\Services\LearningHistoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Legacy compatibility controller.
 * "My Projects" and "My Progress" are now unified under Learning History in ProgressController.
 */
class ProjectController extends Controller
{
    public function __construct(
        private readonly LearningHistoryService $historyService
    ) {
    }

    public function index(Request $request)
    {
        return redirect()->route('dashboard.my-progress', array_filter([
            'tab' => 'history',
            'filter' => $request->get('filter'),
            'type' => $request->get('type'),
            'search' => $request->get('search'),
        ]));
    }

    public function getAnalytics(Request $request)
    {
        $history = $this->historyService->getUnifiedHistory(Auth::id());

        return response()->json([
            'success' => true,
            'analytics' => [
                'stats' => $history['stats'],
                'period' => $request->get('period', '30d'),
            ],
        ]);
    }
}
