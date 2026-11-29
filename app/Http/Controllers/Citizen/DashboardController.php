<?php

namespace App\Http\Controllers\Citizen;

use App\Http\Controllers\Controller;
use App\Models\ServiceRequest;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        if (! $request->boolean('full')) {
            return view('citizen.dashboard.index', ['fullPage' => false]);
        }

        return view('citizen.dashboard.index', [
            'fullPage' => true,
            ...$this->recentRequestData($request),
        ]);
    }

    public function recentRequests(Request $request): View
    {
        return view('citizen.dashboard.partials.recent-requests', $this->recentRequestData($request));
    }

    /**
     * @return array{recentRequests: Collection<int, ServiceRequest>}
     */
    private function recentRequestData(Request $request): array
    {
        return [
            'recentRequests' => ServiceRequest::query()
                ->where('user_id', $request->user()->id)
                ->latest()
                ->limit(5)
                ->get(),
        ];
    }
}
