<x-app-layout>
    <x-slot name="header">
        <h1 class="font-sans text-[19px] font-bold text-gray-900 m-0">Edit Customer Record</h1>
        <div class="text-[12.5px] text-[#5B6472] mt-[2px]">{{ $customer->name }}</div>
    </x-slot>

    @php
        // Legacy profiles saved as "custom" are not accepted at checkout; present them as "promo" so saving repairs them
        $initialDiscountType = old('default_discount_type', $customer->default_discount_type) ?? '';
        if ($initialDiscountType === 'custom') {
            $initialDiscountType = 'promo';
        }
        $initialDiscountPct = (string) (old('default_discount_percentage', $customer->default_discount_percentage) ?? '');
        $existingProductDiscounts = $customer->productDiscounts->map(function ($pd) {
            return [
                'product_id'     => (string) $pd->product_id,
                'discount_mode'  => (string) ($pd->discount_mode ?? 'fixed'),
                'discount_value' => (string) ($pd->discount_value ?? '0.00'),
                'discount_type'  => (string) ($pd->discount_type ?? ''),
            ];
        })->values()->all();
        $initialProductDiscounts = old('product_discounts', $existingProductDiscounts);
        if (!is_array($initialProductDiscounts)) {
            $initialProductDiscounts = [];
        }
        $initialProductDiscounts = array_values(array_map(function ($row) {
            return [
                'product_id'     => (string) ($row['product_id'] ?? ''),
                'discount_mode'  => (string) ($row['discount_mode'] ?? 'fixed'),
                'discount_value' => (string) ($row['discount_value'] ?? ''),
                'discount_type'  => (string) ($row['discount_type'] ?? ''),
            ];
        }, $initialProductDiscounts));
    @endphp

    <form method="POST" action="{{ route('customers.update', $customer) }}" data-submit-once
          x-data="{
              discountType: @js($initialDiscountType),
              discountPct: @js($initialDiscountPct),
              productDiscounts: @js($initialProductDiscounts),
              addProductDiscountRow() {
                  this.productDiscounts.push({
                      product_id: '',
                      discount_mode: 'fixed',
                      discount_value: '',
                      discount_type: this.discountType || 'regular'
                  });
              },
              removeProductDiscountRow(index) {
                  this.productDiscounts.splice(index, 1);
              },
              onDiscountTypeChange() {
                  // Senior/PWD discounts are a statutory 20%; pre-fill it so the POS never locks a 0% discount
                  if (['senior', 'pwd'].includes(this.discountType) && (this.discountPct === '' || parseFloat(this.discountPct) === 0)) {
                      this.discountPct = '20';
                  } else if (this.discountType === '') {
                      this.discountPct = '';
                  }
              }
          }"
          class="bg-white border border-[#E5E9EF] rounded-[16px] p-6 max-w-4xl">
        @csrf
        @method('PUT')
        <input type="hidden" name="sync_product_discounts" value="1">

        <div class="grid grid-cols-2 gap-4 mb-5">
            <div class="col-span-2 grid grid-cols-1 md:grid-cols-[1fr_1fr_1fr_100px] gap-3">
                <div>
                    <label for="first_name" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">First Name <span class="text-[#B5504B]">*</span></label>
                    <input type="text" name="first_name" id="first_name" value="{{ old('first_name', $customer->first_name) }}" required class="w-full px-3 py-2.5 border border-[#E5E9EF] rounded-lg text-[14px] focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                    @error('first_name') <span class="text-[#B5504B] text-[11px] mt-1 block">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label for="middle_name" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">Middle Name</label>
                    <input type="text" name="middle_name" id="middle_name" value="{{ old('middle_name', $customer->middle_name) }}" class="w-full px-3 py-2.5 border border-[#E5E9EF] rounded-lg text-[14px] focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                    @error('middle_name') <span class="text-[#B5504B] text-[11px] mt-1 block">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label for="last_name" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">Last Name <span class="text-[#B5504B]">*</span></label>
                    <input type="text" name="last_name" id="last_name" value="{{ old('last_name', $customer->last_name) }}" required class="w-full px-3 py-2.5 border border-[#E5E9EF] rounded-lg text-[14px] focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                    @error('last_name') <span class="text-[#B5504B] text-[11px] mt-1 block">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label for="suffix" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">Suffix</label>
                    <input type="text" name="suffix" id="suffix" placeholder="Jr., III" value="{{ old('suffix', $customer->suffix) }}" class="w-full px-3 py-2.5 border border-[#E5E9EF] rounded-lg text-[14px] focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                    @error('suffix') <span class="text-[#B5504B] text-[11px] mt-1 block">{{ $message }}</span> @enderror
                </div>
            </div>

            <div class="col-span-2 md:col-span-1">
                <label for="customer_type" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">Account Classification <span class="text-[#B5504B]">*</span></label>
                <select name="customer_type" id="customer_type" required class="w-full pl-3 pr-10 py-2.5 border border-[#E5E9EF] rounded-lg text-[14px] bg-white focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                    <option value="Tertiary" {{ old('customer_type', $customer->customer_type) == 'Tertiary' ? 'selected' : '' }}>Tertiary</option>
                    <option value="Household" {{ old('customer_type', $customer->customer_type) == 'Household' ? 'selected' : '' }}>Household</option>
                    <option value="Industrial" {{ old('customer_type', $customer->customer_type) == 'Industrial' ? 'selected' : '' }}>Industrial</option>
                    <option value="MRO" {{ old('customer_type', $customer->customer_type) == 'MRO' ? 'selected' : '' }}>MRO</option>
                    <option value="Service Station" {{ old('customer_type', $customer->customer_type) == 'Service Station' ? 'selected' : '' }}>Service Station</option>
                    <option value="Commercial" {{ old('customer_type', $customer->customer_type) == 'Commercial' ? 'selected' : '' }}>Commercial</option>
                    <option value="Main Store" {{ old('customer_type', $customer->customer_type) == 'Main Store' ? 'selected' : '' }}>Main Store</option>
                    <option value="Coke (Residual)" {{ in_array(old('customer_type', $customer->customer_type), ['Coke (Residual)', 'Company']) ? 'selected' : '' }}>Coke (Residual)</option>
                </select>
                @error('customer_type') <span class="text-[#B5504B] text-[11px] mt-1 block">{{ $message }}</span> @enderror
            </div>

            <div class="col-span-2 md:col-span-1">
                <label for="phone" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">Phone Number</label>
                <input type="text" name="phone" id="phone" value="{{ old('phone', $customer->phone) }}" class="w-full px-3 py-2.5 border border-[#E5E9EF] rounded-lg text-[14px] focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                @error('phone') <span class="text-[#B5504B] text-[11px] mt-1 block">{{ $message }}</span> @enderror
            </div>

            <div class="col-span-2 md:col-span-1">
                <label for="business_name" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">Business Name (For Coke / Corporate Accounts)</label>
                <input type="text" name="business_name" id="business_name" value="{{ old('business_name', $customer->business_name) }}" class="w-full px-3 py-2.5 border border-[#E5E9EF] rounded-lg text-[14px] focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                @error('business_name') <span class="text-[#B5504B] text-[11px] mt-1 block">{{ $message }}</span> @enderror
            </div>

            <div class="col-span-2 md:col-span-1">
                <label for="tin_number" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">TIN Number</label>
                <input type="text" name="tin_number" id="tin_number" value="{{ old('tin_number', $customer->tin_number) }}" class="w-full px-3 py-2.5 border border-[#E5E9EF] rounded-lg text-[14px] focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                @error('tin_number') <span class="text-[#B5504B] text-[11px] mt-1 block">{{ $message }}</span> @enderror
            </div>

            <div class="col-span-2">
                <label for="address" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">Delivery Address / Location</label>
                <input type="text" name="address" id="address" value="{{ old('address', $customer->address) }}" class="w-full px-3 py-2.5 border border-[#E5E9EF] rounded-lg text-[14px] focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                @error('address') <span class="text-[#B5504B] text-[11px] mt-1 block">{{ $message }}</span> @enderror
            </div>

            <div class="col-span-2 text-[14px] font-bold text-[#1C2430] border-b border-[#E5E9EF] pb-2 mt-2">Discount Settings</div>

            <div class="col-span-2 md:col-span-1">
                <label for="default_discount_type" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">Default Discount Type</label>
                <select name="default_discount_type" id="default_discount_type" x-model="discountType" @change="onDiscountTypeChange()" class="w-full pl-3 pr-10 py-2.5 border border-[#E5E9EF] rounded-lg text-[14px] bg-white focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                    <option value="">None</option>
                    <option value="regular">Regular (Fixed ₱)</option>
                    <option value="tertiary">Tertiary (Fixed ₱)</option>
                    <option value="industrial">Industrial (Fixed ₱)</option>
                    <option value="promo">Promo (Fixed ₱)</option>
                    <option value="senior">Senior Citizen (%)</option>
                    <option value="pwd">PWD (%)</option>
                </select>
                @error('default_discount_type') <span class="text-[#B5504B] text-[11px] mt-1 block">{{ $message }}</span> @enderror
            </div>

            <div class="col-span-2 md:col-span-1" x-show="discountType !== ''" x-cloak>
                <label for="default_discount_percentage" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">
                    <span x-text="['senior', 'pwd'].includes(discountType) ? 'Default Discount Percentage (%)' : 'Default Discount Amount (₱)'">Default Discount Value</span>
                </label>
                <div class="relative">
                    <span x-show="!['senior', 'pwd'].includes(discountType)" x-cloak class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-[#5B6472] font-bold text-[14px]">₱</span>
                    <input type="number" step="0.01" min="0"
                           :max="['senior', 'pwd'].includes(discountType) ? 100 : null"
                           :placeholder="['senior', 'pwd'].includes(discountType) ? 'e.g. 20' : 'e.g. 50.00'"
                           :class="!['senior', 'pwd'].includes(discountType) ? 'pl-8 pr-3' : 'px-3'"
                           name="default_discount_percentage" id="default_discount_percentage"
                           x-model="discountPct"
                           class="w-full py-2.5 border border-[#E5E9EF] rounded-lg text-[14px] focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                    <span x-show="['senior', 'pwd'].includes(discountType)" x-cloak style="display: none;" class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none text-[#5B6472] font-bold text-[14px]">%</span>
                </div>
                <span class="text-[11px] text-[#5B6472] mt-1 block" x-text="['senior', 'pwd'].includes(discountType) ? 'Statutory percentage rate deducted on Gasul cylinders (0–100%).' : 'Fixed Peso amount deducted per Gasul unit bought (capped at line subtotal).'"></span>
                @error('default_discount_percentage') <span class="text-[#B5504B] text-[11px] mt-1 block">{{ $message }}</span> @enderror
            </div>

            <div class="col-span-2 md:col-span-1" x-show="['senior', 'pwd'].includes(discountType)" x-cloak style="display: none;">
                <label for="default_discount_ref_name" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">Reference Name (e.g. Senior/PWD Name)</label>
                <input type="text" name="default_discount_ref_name" id="default_discount_ref_name" value="{{ old('default_discount_ref_name', $customer->default_discount_ref_name) }}" class="w-full px-3 py-2.5 border border-[#E5E9EF] rounded-lg text-[14px] focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                @error('default_discount_ref_name') <span class="text-[#B5504B] text-[11px] mt-1 block">{{ $message }}</span> @enderror
            </div>

            <div class="col-span-2 md:col-span-1" x-show="['senior', 'pwd'].includes(discountType)" x-cloak style="display: none;">
                <label for="default_discount_ref_id" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">Reference ID Number</label>
                <input type="text" name="default_discount_ref_id" id="default_discount_ref_id" value="{{ old('default_discount_ref_id', $customer->default_discount_ref_id) }}" class="w-full px-3 py-2.5 border border-[#E5E9EF] rounded-lg text-[14px] focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                @error('default_discount_ref_id') <span class="text-[#B5504B] text-[11px] mt-1 block">{{ $message }}</span> @enderror
            </div>

            <!-- Per-Product Discounts (Gasul Products Only) -->
            <div class="col-span-2 mt-3 pt-4 border-t border-[#E5E9EF]">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                    <div>
                        <div class="text-[14px] font-bold text-[#1C2430]">Per-Product Discounts (Gasul Products Only)</div>
                        <div class="text-[11.5px] text-[#5B6472]">Assign specific per-unit or percentage rates per Gasul tank. Applies strictly to Gasul LPG cylinders only (non-Gasul brands and accessories always receive ₱0.00).</div>
                    </div>
                    <button type="button" @click="addProductDiscountRow()" class="rounded-lg px-3 py-1.5 text-[12px] font-bold border border-[#0B3B70] bg-[#E7EEF7] text-[#0B3B70] hover:bg-[#D4E0F0] cursor-pointer">
                        + Add Gasul Product Discount
                    </button>
                </div>

                @if($errors->has('product_discounts') || $errors->has('product_discounts.*'))
                    <div class="mb-3 bg-[#F7E9E8] border border-[#B5504B] text-[#B5504B] px-3 py-2 rounded-lg text-[12px] font-semibold">
                        @foreach($errors->get('product_discounts*') as $errGroup)
                            @foreach((array) $errGroup as $err)
                                <div>{{ $err }}</div>
                            @endforeach
                        @endforeach
                    </div>
                @endif

                <div x-show="productDiscounts.length === 0" class="p-4 text-center rounded-xl border border-dashed border-[#E5E9EF] bg-[#F4F6F9] text-[12px] text-[#5B6472]">
                    No product-specific Gasul discounts configured. Any Gasul cylinder bought will use the fallback Default Discount above (if set).
                </div>

                <div class="space-y-2.5" x-show="productDiscounts.length > 0" x-cloak>
                    <template x-for="(row, index) in productDiscounts" :key="index">
                        <div class="grid grid-cols-1 md:grid-cols-[2fr_1.2fr_1fr_1.1fr_auto] gap-2.5 items-end p-3 rounded-xl border border-[#E5E9EF] bg-[#F4F6F9]">
                            <div>
                                <label class="block text-[11px] font-semibold text-[#5B6472] mb-1">Gasul Cylinder Product</label>
                                <select :name="`product_discounts[${index}][product_id]`" x-model="row.product_id" required class="w-full px-2.5 py-2 border border-[#E5E9EF] rounded-lg text-[13px] bg-white focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                                    <option value="">-- Select Gasul Product --</option>
                                    @foreach($gasulProducts as $gp)
                                        <option value="{{ $gp->id }}">{{ $gp->name }} (₱{{ number_format($gp->price, 2) }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-[#5B6472] mb-1">Mode</label>
                                <select :name="`product_discounts[${index}][discount_mode]`" x-model="row.discount_mode" required class="w-full px-2.5 py-2 border border-[#E5E9EF] rounded-lg text-[13px] bg-white focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                                    <option value="fixed">Fixed (₱ per unit)</option>
                                    <option value="percentage">Percentage (%)</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-[#5B6472] mb-1" x-text="row.discount_mode === 'percentage' ? 'Rate (%)' : 'Amount (₱/unit)'"></label>
                                <input type="number" step="0.01" min="0" :max="row.discount_mode === 'percentage' ? 100 : null" :name="`product_discounts[${index}][discount_value]`" x-model="row.discount_value" required placeholder="0.00" class="w-full px-2.5 py-2 border border-[#E5E9EF] rounded-lg text-[13px] bg-white focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-[#5B6472] mb-1">Category Tag</label>
                                <select :name="`product_discounts[${index}][discount_type]`" x-model="row.discount_type" class="w-full px-2.5 py-2 border border-[#E5E9EF] rounded-lg text-[13px] bg-white focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                                    <option value="">Inherit Default</option>
                                    <option value="regular">Regular</option>
                                    <option value="tertiary">Tertiary</option>
                                    <option value="industrial">Industrial</option>
                                    <option value="promo">Promo</option>
                                    <option value="senior">Senior</option>
                                    <option value="pwd">PWD</option>
                                </select>
                            </div>
                            <div>
                                <button type="button" @click="removeProductDiscountRow(index)" class="px-3 py-2 rounded-lg text-[12px] font-bold border border-[#B5504B] text-[#B5504B] bg-white hover:bg-[#F7E9E8] cursor-pointer">
                                    Remove
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3 pt-5 border-t border-[#E5E9EF]">
            <a href="{{ route('customers.index') }}" class="rounded-lg px-[15px] py-[10px] text-[13px] font-semibold border border-[#E5E9EF] bg-white text-[#1C2430] hover:bg-[#F4F6F9]">Cancel</a>
            <button type="submit" class="rounded-lg px-[15px] py-[10px] text-[13px] font-semibold border border-[#0B3B70] bg-[#0B3B70] text-white hover:bg-[#082A52]">Update Record</button>
        </div>
    </form>
</x-app-layout>
