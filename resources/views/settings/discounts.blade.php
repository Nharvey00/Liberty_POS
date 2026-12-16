<x-app-layout>
    <x-slot name="header">
        <h1 class="font-sans text-[19px] font-bold text-gray-900 m-0">Promo &amp; Walk-In Discount Settings</h1>
        <div class="text-[12.5px] text-[#5B6472] mt-[2px]">Configure the storewide Walk-In Promo preset (Owner / Admin Only)</div>
    </x-slot>

    @if(session('success'))
        <div class="mb-4 bg-[#EAF5EF] border border-[#1E8E5A] text-[#1E8E5A] px-4 py-3 rounded-lg text-[13px] font-semibold max-w-3xl">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="mb-4 bg-[#F7E9E8] border border-[#B5504B] text-[#B5504B] px-4 py-3 rounded-lg text-[13px] font-semibold max-w-3xl">
            <ul class="list-disc pl-4">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="max-w-3xl space-y-5">
        <form method="POST"
              action="{{ route('settings.discounts.update') }}"
              data-submit-once
              x-data="{
                  enabled: @json((bool) old('walkin_promo_enabled', $promoConfig['enabled'])),
                  mode: @js(old('walkin_promo_mode', $promoConfig['mode'])),
                  value: @js((string) old('walkin_promo_value', number_format((float) $promoConfig['value'], 2, '.', '')))
              }"
              class="bg-white border border-[#E5E9EF] rounded-[16px] p-6 space-y-5">
            @csrf
            @method('PUT')

            <div class="flex items-start justify-between gap-4 pb-4 border-b border-[#E5E9EF]">
                <div>
                    <h2 class="font-sans text-[16px] font-bold text-[#1C2430]">Walk-In Customer Promo Preset</h2>
                    <p class="text-[12.5px] text-[#5B6472] mt-1">
                        Cashiers cannot type custom discount amounts at the POS. When Walk-In Promo is active, Cashiers can only apply this exact preset to <strong>Gasul LPG cylinders</strong>.
                    </p>
                </div>
                <span class="px-3 py-1 rounded-full text-[11.5px] font-bold shrink-0"
                      :class="enabled ? 'bg-[#EAF5EF] text-[#1E8E5A] border border-[#1E8E5A]/30' : 'bg-[#F4F6F9] text-[#5B6472] border border-[#E5E9EF]'"
                      x-text="enabled ? 'Active on POS' : 'Disabled'"></span>
            </div>

            <!-- Active Toggle -->
            <div class="flex items-center justify-between p-4 rounded-xl bg-[#F4F6F9] border border-[#E5E9EF]">
                <div>
                    <label for="walkin_promo_enabled" class="text-[13.5px] font-bold text-[#1C2430] block">Enable Walk-In Promo on POS</label>
                    <span class="text-[12px] text-[#5B6472]">When disabled, the Promo option is locked out for walk-in customers.</span>
                </div>
                <label class="inline-flex items-center gap-2.5 cursor-pointer">
                    <input type="hidden" name="walkin_promo_enabled" value="0">
                    <input type="checkbox"
                           id="walkin_promo_enabled"
                           name="walkin_promo_enabled"
                           value="1"
                           x-model="enabled"
                           class="w-5 h-5 rounded border-[#CBD5E1] text-[#0B3B70] focus:ring-[#0B3B70]">
                    <span class="text-[13px] font-bold text-[#1C2430]" x-text="enabled ? 'Enabled' : 'Inactive'"></span>
                </label>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="walkin_promo_mode" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">Discount Mode <span class="text-[#B5504B]">*</span></label>
                    <select name="walkin_promo_mode" id="walkin_promo_mode" x-model="mode" class="w-full px-3 py-2.5 border border-[#E5E9EF] rounded-lg text-[14px] bg-white focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                        <option value="fixed">Fixed Peso per Gasul Unit (₱)</option>
                        <option value="percentage">Percentage on Gasul Items (%)</option>
                    </select>
                </div>

                <div>
                    <label for="walkin_promo_value" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">
                        <span x-text="mode === 'percentage' ? 'Promo Percentage (%)' : 'Promo Amount per Gasul Tank (₱)'">Promo Value</span>
                        <span class="text-[#B5504B]">*</span>
                    </label>
                    <div class="relative">
                        <span x-show="mode !== 'percentage'" class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-[#5B6472] font-bold text-[14px]">₱</span>
                        <input type="number"
                               step="0.01"
                               min="0"
                               :max="mode === 'percentage' ? 100 : null"
                               id="walkin_promo_value"
                               name="walkin_promo_value"
                               x-model="value"
                               required
                               :class="mode !== 'percentage' ? 'pl-8 pr-3' : 'pl-3 pr-8'"
                               class="w-full py-2.5 border border-[#E5E9EF] rounded-lg text-[14px] font-semibold focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                        <span x-show="mode === 'percentage'" x-cloak style="display: none;" class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none text-[#5B6472] font-bold text-[14px]">%</span>
                    </div>
                </div>
            </div>

            <!-- Live POS Preview -->
            <div class="p-4 rounded-xl bg-[#E7EEF7]/50 border border-[#C7D7EC] flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div class="text-[11px] font-bold uppercase tracking-wider text-[#0B3B70]">POS Cashier Display Preview</div>
                    <div class="text-[13px] font-semibold text-[#1C2430] mt-0.5">
                        <span x-show="!enabled || parseFloat(value || 0) <= 0" class="text-[#5B6472]">Promo option disabled for walk-in customers.</span>
                        <span x-show="enabled && parseFloat(value || 0) > 0" x-text="mode === 'percentage' ? ('Walk-In Promo: ' + parseFloat(value || 0).toFixed(2) + '% off Gasul cylinders') : ('Walk-In Promo: ₱' + parseFloat(value || 0).toFixed(2) + ' off per Gasul cylinder')"></span>
                    </div>
                </div>
                <span class="text-[11.5px] font-bold text-[#0B3B70]">Gasul Cylinders Only</span>
            </div>

            @if($lastUpdated)
                <div class="text-[11.5px] text-[#5B6472]">
                    Last updated {{ $lastUpdated->updated_at?->format('M d, Y h:i A') }}
                    @if($lastUpdated->updater)
                        by <strong class="text-[#1C2430]">{{ $lastUpdated->updater->name }}</strong>
                    @endif
                </div>
            @endif

            <div class="flex items-center justify-end gap-3 pt-4 border-t border-[#E5E9EF]">
                <a href="{{ route('dashboard') }}" class="rounded-lg px-[15px] py-[10px] text-[13px] font-semibold border border-[#E5E9EF] bg-white text-[#1C2430] hover:bg-[#F4F6F9]">Back</a>
                <button type="submit" class="rounded-lg px-[18px] py-[10px] text-[13px] font-bold border border-[#0B3B70] bg-[#0B3B70] text-white hover:bg-[#082A52] cursor-pointer">
                    Save Promo Settings
                </button>
            </div>
        </form>
    </div>
</x-app-layout>
