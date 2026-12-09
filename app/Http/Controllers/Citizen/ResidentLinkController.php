<?php

namespace App\Http\Controllers\Citizen;

use App\Http\Controllers\Controller;
use App\Services\ResidentLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ResidentLinkController extends Controller
{
    public function store(Request $request, ResidentLinkService $links): RedirectResponse
    {
        $data = $request->validate([
            'resident_number' => ['required', 'string', 'max:40', 'regex:/\A[A-Za-z0-9]+(?:-[A-Za-z0-9]+)+\z/'],
        ], ['resident_number.regex' => 'Enter the complete Resident ID as shown on your barangay record.']);

        $links->request($request->user(), strtoupper($data['resident_number']));

        return redirect()->route('citizen.profile')->with('success', 'Check the status of your link request below.');
    }
}
