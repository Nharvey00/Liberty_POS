<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between w-full gap-4">
            <div>
                <h1 class="font-sans text-[19px] font-bold text-gray-900 m-0">Dispatch Inter-Branch Stock Transfer</h1>
                <div class="text-[12.5px] text-[#5B6472] mt-[2px]">
                    Send filled LPG cylinders, empty metal shells, or retail items to another store branch
                </div>
            </div>
            <a href="{{ route('stock-transfers.index') }}" class="rounded-lg px-[15px] py-[8px] text-[13px] font-semibold border border-[#E5E9EF] bg-white text-[#1C2430] hover:bg-[#F4F6F9]">
                Back to Transfers
            </a>
        </div>
    </x-slot>

    @if ($errors->any())
        <div class="mb-4 bg-[#F7E9E8] border border-[#B5504B] text-[#B5504B] px-4 py-3 rounded-lg text-[13px] font-semibold max-w-5xl">
            <ul class="list-disc pl-4 space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST"
          action="{{ route('stock-transfers.store') }}"
          data-submit-once
          x-data="transferDispatchForm()"
          class="bg-white border border-[#E5E9EF] rounded-[16px] p-6 max-w-5xl space-y-6">
        @csrf

        <!-- Step 1: Source & Destination Branch Route -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pb-5 border-b border-[#E5E9EF]">
            <div>
                <label class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">
                    Dispatching From (Source Branch) <span class="text-[#B5504B]">*</span>
                </label>
                @if(Auth::user()->isOwner())
                    <select name="from_branch_id"
                            x-model.number="fromBranchId"
                            @change="onSourceBranchChange()"
                            required
                            class="w-full pl-3 pr-10 py-2.5 border border-[#E5E9EF] rounded-lg text-[14px] font-semibold bg-white focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                        @foreach($branches as $b)
                            <option value="{{ $b->id }}">{{ $b->name }} ({{ $b->code }})</option>
                        @endforeach
                    </select>
                @else
                    <input type="hidden" name="from_branch_id" :value="fromBranchId">
                    <div class="w-full px-3.5 py-2.5 border border-[#C6DDF7] bg-[#E7EEF7] text-[#0B3B70] rounded-lg text-[14px] font-bold flex items-center justify-between">
                        <span>{{ $sourceBranch->name }}</span>
                        <span class="px-2 py-0.5 rounded text-[11px] bg-[#0B3B70] text-white">{{ $sourceBranch->code }}</span>
                    </div>
                @endif
                <div class="text-[11px] text-[#5B6472] mt-1">Stock is immediately deducted from this branch and marked In Transit.</div>
            </div>

            <div>
                <label for="to_branch_id" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">
                    Sending To (Destination Branch) <span class="text-[#B5504B]">*</span>
                </label>
                <select name="to_branch_id"
                        id="to_branch_id"
                        x-model="toBranchId"
                        required
                        class="w-full pl-3 pr-10 py-2.5 border border-[#E5E9EF] rounded-lg text-[14px] font-semibold bg-white focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                    <option value="">-- Select Destination Branch --</option>
                    <template x-for="b in availableDestinations()" :key="b.id">
                        <option :value="b.id" x-text="b.name + ' (' + b.code + ')'"></option>
                    </template>
                </select>
                <div class="text-[11px] text-[#5B6472] mt-1">The destination branch manager will verify and receive the delivery upon arrival.</div>
            </div>
        </div>

        <!-- Step 2: Logistics & Driver Details -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 pb-5 border-b border-[#E5E9EF]">
            <div>
                <label for="driver_name" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">Delivery Driver Name</label>
                <input type="text" name="driver_name" id="driver_name" value="{{ old('driver_name') }}" placeholder="e.g. Junjun Dela Cruz" class="w-full px-3 py-2 border border-[#E5E9EF] rounded-lg text-[13.5px] focus:ring-[#0B3B70] focus:border-[#0B3B70]">
            </div>
            <div>
                <label for="vehicle_plate" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">Truck / Multicab Plate #</label>
                <input type="text" name="vehicle_plate" id="vehicle_plate" value="{{ old('vehicle_plate') }}" placeholder="e.g. LAH-4512" class="w-full px-3 py-2 border border-[#E5E9EF] rounded-lg text-[13.5px] uppercase focus:ring-[#0B3B70] focus:border-[#0B3B70]">
            </div>
            <div>
                <label for="notes" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">Dispatch Remarks / Purpose</label>
                <input type="text" name="notes" id="notes" value="{{ old('notes') }}" placeholder="e.g. Restock for weekend demand" class="w-full px-3 py-2 border border-[#E5E9EF] rounded-lg text-[13.5px] focus:ring-[#0B3B70] focus:border-[#0B3B70]">
            </div>
        </div>

        <!-- Step 3: Items to Transfer -->
        <div>
            <div class="flex items-center justify-between mb-3">
                <div>
                    <h3 class="font-sans text-[14px] font-bold text-gray-900 m-0">Items &amp; Cylinder Quantities to Transfer</h3>
                    <p class="text-[12px] text-[#5B6472] mt-0.5 m-0">Select one or more tanks or accessories and specify quantities to dispatch</p>
                </div>
                <button type="button"
                        @click="addRow()"
                        class="px-3 py-1.5 rounded-lg text-[12.5px] font-bold bg-[#E7EEF7] text-[#0B3B70] hover:bg-[#D4E2F4] transition-colors cursor-pointer">
                    + Add Another Item
                </button>
            </div>

            <div class="overflow-x-auto border border-[#E5E9EF] rounded-xl">
                <table class="w-full border-collapse">
                    <thead class="bg-[#F8FAFC]">
                        <tr>
                            <th class="text-left text-[11px] uppercase text-[#5B6472] font-bold py-2.5 px-3 border-b border-[#E5E9EF]">Product</th>
                            <th class="text-center text-[11px] uppercase text-[#5B6472] font-bold py-2.5 px-3 border-b border-[#E5E9EF]">Available at Source</th>
                            <th class="text-center text-[11px] uppercase text-[#5B6472] font-bold py-2.5 px-3 border-b border-[#E5E9EF]">Filled / Retail Qty</th>
                            <th class="text-center text-[11px] uppercase text-[#5B6472] font-bold py-2.5 px-3 border-b border-[#E5E9EF]">Empty Shells Qty</th>
                            <th class="w-12 border-b border-[#E5E9EF]"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(row, idx) in rows" :key="idx">
                            <tr class="border-b border-[#E5E9EF] last:border-b-0">
                                <td class="p-3 min-w-[240px]">
                                    <select :name="`items[${idx}][product_id]`"
                                            x-model="row.product_id"
                                            @change="onProductChange(row)"
                                            required
                                            class="w-full pl-3 pr-8 py-2 border border-[#CBD5E1] rounded-lg text-[13px] font-semibold bg-white focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                                        <option value="">-- Choose Product --</option>
                                        <template x-for="p in products" :key="p.id">
                                            <option :value="p.id" x-text="p.name + (p.is_accessory ? ' (Item)' : ' (LPG Tank)')"></option>
                                        </template>
                                    </select>
                                </td>
                                <td class="p-3 text-center whitespace-nowrap text-[12px]">
                                    <template x-if="row.product_id">
                                        <div>
                                            <span class="font-bold text-[#0B3B70]" x-text="availableFilled(row.product_id) + (isAccessory(row.product_id) ? ' in stock' : ' Filled')"></span>
                                            <template x-if="!isAccessory(row.product_id)">
                                                <span class="text-[#5B6472] ml-1.5" x-text="'· ' + availableEmpty(row.product_id) + ' Empty'"></span>
                                            </template>
                                        </div>
                                    </template>
                                    <template x-if="!row.product_id">
                                        <span class="text-[#94A3B8]">—</span>
                                    </template>
                                </td>
                                <td class="p-3 text-center w-40">
                                    <input type="number"
                                           min="0"
                                           :max="row.product_id ? availableFilled(row.product_id) : 9999"
                                           :name="`items[${idx}][filled_quantity_sent]`"
                                           x-model.number="row.filled_quantity_sent"
                                           class="w-28 px-2.5 py-1.5 text-center border border-[#CBD5E1] rounded-lg text-[13px] font-bold focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                                </td>
                                <td class="p-3 text-center w-40">
                                    <template x-if="!row.product_id || !isAccessory(row.product_id)">
                                        <input type="number"
                                               min="0"
                                               :max="row.product_id ? availableEmpty(row.product_id) : 9999"
                                               :name="`items[${idx}][empty_quantity_sent]`"
                                               x-model.number="row.empty_quantity_sent"
                                               class="w-28 px-2.5 py-1.5 text-center border border-[#CBD5E1] rounded-lg text-[13px] font-bold focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                                    </template>
                                    <template x-if="row.product_id && isAccessory(row.product_id)">
                                        <div>
                                            <input type="hidden" :name="`items[${idx}][empty_quantity_sent]`" value="0">
                                            <span class="text-[11.5px] text-[#94A3B8] font-medium">N/A (Retail Item)</span>
                                        </div>
                                    </template>
                                </td>
                                <td class="p-3 text-center">
                                    <button type="button"
                                            x-show="rows.length > 1"
                                            @click="removeRow(idx)"
                                            class="text-[#B5504B] hover:bg-[#F7E9E8] p-1.5 rounded-lg transition-colors cursor-pointer"
                                            title="Remove Row">
                                        ✕
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3 pt-4 border-t border-[#E5E9EF]">
            <a href="{{ route('stock-transfers.index') }}" class="rounded-lg px-[15px] py-[10px] text-[13px] font-semibold border border-[#E5E9EF] bg-white text-[#1C2430] hover:bg-[#F4F6F9]">
                Cancel
            </a>
            <button type="submit" class="rounded-lg px-[18px] py-[10px] text-[13px] font-bold border border-[#0B3B70] bg-[#0B3B70] text-white hover:bg-[#082A52] cursor-pointer">
                Dispatch Transfer Now
            </button>
        </div>
    </form>

    <script>
        function transferDispatchForm() {
            return {
                branches: @json($branches->map(fn ($b) => ['id' => $b->id, 'name' => $b->name, 'code' => $b->code])->values()),
                products: @json($products->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'is_accessory' => $p->isAccessory()])->values()),
                stockMatrix: @json($branchStockMatrix),
                fromBranchId: {{ (int) old('from_branch_id', $sourceBranch->id) }},
                toBranchId: '{{ old('to_branch_id', '') }}',
                rows: [
                    { product_id: '', filled_quantity_sent: 0, empty_quantity_sent: 0 }
                ],

                availableDestinations() {
                    return this.branches.filter(b => Number(b.id) !== Number(this.fromBranchId));
                },

                onSourceBranchChange() {
                    if (String(this.toBranchId) === String(this.fromBranchId)) {
                        this.toBranchId = '';
                    }
                },

                isAccessory(productId) {
                    const p = this.products.find(item => Number(item.id) === Number(productId));
                    return p ? !!p.is_accessory : false;
                },

                availableFilled(productId) {
                    const branchMap = this.stockMatrix[this.fromBranchId] || {};
                    return branchMap[productId] ? branchMap[productId].filled : 0;
                },

                availableEmpty(productId) {
                    const branchMap = this.stockMatrix[this.fromBranchId] || {};
                    return branchMap[productId] ? branchMap[productId].empty : 0;
                },

                onProductChange(row) {
                    if (this.isAccessory(row.product_id)) {
                        row.empty_quantity_sent = 0;
                    }
                },

                addRow() {
                    this.rows.push({ product_id: '', filled_quantity_sent: 0, empty_quantity_sent: 0 });
                },

                removeRow(idx) {
                    if (this.rows.length > 1) {
                        this.rows.splice(idx, 1);
                    }
                }
            };
        }
    </script>
</x-app-layout>
