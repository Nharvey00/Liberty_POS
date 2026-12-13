<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Services\AuditTrailService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class DiscountSettingController extends Controller
{
    public function edit()
    {
        if (!Auth::user()?->isOwner()) {
            abort(403, 'Unauthorized action.');
        }

        $promoConfig = AppSetting::walkinPromoConfig();
        $lastUpdated = AppSetting::with('updater')
            ->whereIn('key', ['walkin_promo_enabled', 'walkin_promo_mode', 'walkin_promo_value'])
            ->latest('updated_at')
            ->first();

        return view('settings.discounts', compact('promoConfig', 'lastUpdated'));
    }

    public function update(Request $request)
    {
        if (!Auth::user()?->isOwner()) {
            abort(403, 'Unauthorized action.');
        }

        $validated = $request->validate([
            'walkin_promo_enabled' => ['nullable', 'boolean'],
            'walkin_promo_mode'    => ['required', 'string', 'in:fixed,percentage'],
            'walkin_promo_value'   => ['required', 'numeric', 'min:0'],
        ]);

        $mode = $validated['walkin_promo_mode'];
        $value = round((float) $validated['walkin_promo_value'], 2);

        if ($mode === 'percentage' && $value > 100) {
            return back()
                ->withInput()
                ->withErrors(['walkin_promo_value' => 'Percentage promo discount cannot exceed 100%.']);
        }

        $enabled = $request->boolean('walkin_promo_enabled');
        $beforeValues = AppSetting::walkinPromoConfig();
        $userId = Auth::id();

        DB::transaction(function () use ($enabled, $mode, $value, $userId) {
            AppSetting::setValue('walkin_promo_enabled', $enabled ? '1' : '0', $userId);
            AppSetting::setValue('walkin_promo_mode', $mode, $userId);
            AppSetting::setValue('walkin_promo_value', number_format($value, 2, '.', ''), $userId);
        });

        $afterValues = AppSetting::walkinPromoConfig();

        AuditTrailService::record([
            'module'                => 'admin',
            'action'                => 'settings.promo_updated',
            'entity_type'           => 'AppSetting',
            'entity_id'             => 'walkin_promo',
            'transaction_reference' => 'WALKIN-PROMO',
            'status'                => 'completed',
            'before_values'         => $beforeValues,
            'after_values'          => $afterValues,
            'reason'                => 'Admin updated walk-in promo discount settings',
        ]);

        return redirect()
            ->route('settings.discounts.edit')
            ->with('success', 'Walk-in promo discount settings updated successfully.');
    }
}
