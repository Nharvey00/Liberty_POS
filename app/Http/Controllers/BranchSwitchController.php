<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Services\BranchContextService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class BranchSwitchController extends Controller
{
    public function switchBranch(Request $request)
    {
        if (!Auth::user()?->isOwner()) {
            abort(403, 'Only Owner accounts can switch active branches.');
        }

        $selected = $request->input('branch_id', 'all');

        if ($selected === 'all' || $selected === '' || $selected === null) {
            $request->session()->put(BranchContextService::SESSION_KEY, 'all');
            return redirect()->back()->with('success', 'Switched view to All Branches (Consolidated).');
        }

        $branch = Branch::findOrFail((int) $selected);
        $request->session()->put(BranchContextService::SESSION_KEY, (int) $branch->id);

        return redirect()->back()->with('success', "Switched active branch to {$branch->name} ({$branch->code}).");
    }
}
