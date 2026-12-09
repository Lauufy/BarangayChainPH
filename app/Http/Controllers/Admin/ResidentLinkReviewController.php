<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ResidentLinkRequest;
use App\Services\ResidentLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ResidentLinkReviewController extends Controller
{
    public function index(): View
    {
        return view('admin.residents.links.index', [
            'links' => ResidentLinkRequest::query()->with(['user.latestIdentityVerification'])
                ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [ResidentLinkRequest::PENDING])
                ->latest('id')->paginate(15),
        ]);
    }

    public function show(ResidentLinkRequest $residentLink, ResidentLinkService $links): View
    {
        $residentLink->load(['user.citizenProfile', 'user.latestIdentityVerification', 'resident']);
        $account = $residentLink->user;

        return view('admin.residents.links.show', [
            'link' => $residentLink,
            'comparison' => $links->comparison($residentLink, $account, $account?->citizenProfile, $residentLink->resident, $account?->latestIdentityVerification),
            'reasons' => ResidentLinkRequest::REASONS,
        ]);
    }

    public function approve(Request $request, ResidentLinkRequest $residentLink, ResidentLinkService $links): RedirectResponse
    {
        $data = $request->validate([
            'comparison' => ['required', 'string', 'size:64'],
            'confirmed_match' => ['accepted'],
        ], ['confirmed_match.accepted' => 'Confirm that you compared the verified identity with the resident record.']);

        $links->approve($residentLink, $request->user(), $data['comparison']);

        return redirect()->route('admin.residents.links.show', $residentLink)->with('success', 'Resident account link approved.');
    }

    public function reject(Request $request, ResidentLinkRequest $residentLink, ResidentLinkService $links): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', Rule::in(array_keys(ResidentLinkRequest::REASONS))]]);
        $links->reject($residentLink, $request->user(), $data['reason']);

        return redirect()->route('admin.residents.links.show', $residentLink)->with('success', 'Resident account link rejected.');
    }
}
