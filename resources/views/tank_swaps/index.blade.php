<x-app-layout>
    <x-slot name="header">
        <div>
            <h1 class="font-sans text-[19px] font-bold text-gray-900 m-0">Tank Swapping</h1>
            <div class="text-[12.5px] text-[#5B6472] mt-[2px]">Exchange customer LPG cylinders (adds incoming tank and deducts outgoing tank atomically).</div>
        </div>
    </x-slot>

    @if(session('success'))
        <div class="mb-4 bg-[#EAF5EF] border border-[#1E8E5A] text-[#1E8E5A] px-4 py-3 rounded-lg text-[13px] font-semibold">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="mb-4 bg-[#F7E9E8] border border-[#B5504B] text-[#B5504B] px-4 py-3 rounded-lg text-[13px] font-semibold">
            {{ session('error') }}
        </div>
    @endif

    @if($errors->any())
        <div class="mb-4 bg-[#F7E9E8] border border-[#B5504B] text-[#B5504B] px-4 py-3 rounded-lg text-[13px] font-semibold">
            <ul class="list-disc pl-4 space-y-0.5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- KPI Summary Row -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <div class="bg-white border border-[#E5E9EF] rounded-[16px] p-5">
            <div class="text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold">Swaps Today</div>
            <div class="font-sans text-[24px] font-bold text-[#1C2430] mt-1.5">{{ number_format($swapsTodayCount) }}</div>
        </div>
        <div class="bg-white border border-[#E5E9EF] rounded-[16px] p-5">
            <div class="text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold">Units Swapped Today</div>
            <div class="font-sans text-[24px] font-bold text-[#0B3B70] mt-1.5">{{ number_format($unitsSwappedToday) }}</div>
        </div>
        <div class="bg-white border border-[#E5E9EF] rounded-[16px] p-5">
            <div class="text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold">Total Completed Swaps</div>
            <div class="font-sans text-[24px] font-bold text-[#1E8E5A] mt-1.5">{{ number_format($totalActiveSwaps) }}</div>
        </div>
        <div class="bg-white border border-[#E5E9EF] rounded-[16px] p-5">
            <div class="text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold">Total Units Swapped</div>
            <div class="font-sans text-[24px] font-bold text-[#1C2430] mt-1.5">{{ number_format($totalUnitsSwapped) }}</div>
        </div>
    </div>

    <!-- Record New Tank Swap Card -->
    @php
        $swapProductsJson = $products->map(fn ($p) => [
            'id'             => $p->id,
            'name'           => $p->name,
            'stock_quantity' => (int) $p->stock_quantity,
            'empty_quantity' => (int) $p->empty_quantity,
        ])->values();
    @endphp

    <div x-data="tankSwapForm(@js($swapProductsJson))" class="bg-white border border-[#E5E9EF] rounded-[16px] p-6 mb-6 shadow-xs">
        <div class="flex flex-wrap items-center justify-between gap-2 pb-4 mb-5 border-b border-[#E5E9EF]">
            <div>
                <h2 class="font-sans text-[16px] font-bold text-[#1C2430] m-0">Record New Tank Swap</h2>
                <div class="text-[12px] text-[#5B6472] mt-0.5">Select the tank received from the customer and the tank released from inventory.</div>
            </div>
            <span class="px-3 py-1 rounded-full text-[11px] font-bold bg-[#E7EEF7] text-[#0B3B70]">Atomic Dual-Bucket Update</span>
        </div>

        <form method="POST" action="{{ route('tank-swaps.store') }}" data-submit-once class="space-y-5">
            @csrf

            <!-- Two-Column Flow: Incoming (+) -> Outgoing (-) -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                <!-- Left Panel: Tank Received from Customer (+Qty) -->
                <div class="p-4 rounded-xl border border-[#1E8E5A]/30 bg-[#EAF5EF]/40 space-y-3.5">
                    <div class="flex items-center justify-between">
                        <span class="text-[12.5px] font-bold uppercase tracking-wider text-[#1E8E5A]">Tank Received from Customer</span>
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-[#1E8E5A] text-white">+ Incoming</span>
                    </div>

                    <div>
                        <label for="incoming_product_id" class="block text-[11.5px] font-semibold text-[#1C2430] mb-1.5">Incoming LPG Cylinder <span class="text-[#B5504B]">*</span></label>
                        <select name="incoming_product_id" id="incoming_product_id" x-model="incomingProductId" required
                                class="w-full px-3 py-2.5 border border-[#E5E9EF] rounded-lg text-[13.5px] bg-white focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                            <option value="">-- Select Incoming Tank --</option>
                            @foreach($products as $product)
                                <option value="{{ $product->id }}">
                                    {{ $product->name }} (Filled: {{ (int) $product->stock_quantity }} | Empty: {{ (int) $product->empty_quantity }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <span class="block text-[11.5px] font-semibold text-[#1C2430] mb-1.5">Incoming Condition <span class="text-[#B5504B]">*</span></span>
                        <div class="grid grid-cols-2 gap-2.5">
                            <label class="flex items-center gap-2.5 p-3 rounded-xl border cursor-pointer transition-colors"
                                   :class="incomingCondition === 'empty_shell' ? 'border-[#1E8E5A] bg-white shadow-2xs' : 'border-[#E5E9EF] bg-white/60 hover:bg-white'">
                                <input type="radio" name="incoming_condition" value="empty_shell" x-model="incomingCondition" class="text-[#1E8E5A] focus:ring-[#1E8E5A]">
                                <div>
                                    <div class="text-[13px] font-bold text-[#1C2430]">Empty Shell</div>
                                    <div class="text-[11px] text-[#5B6472]">+ Empty stock</div>
                                </div>
                            </label>
                            <label class="flex items-center gap-2.5 p-3 rounded-xl border cursor-pointer transition-colors"
                                   :class="incomingCondition === 'filled' ? 'border-[#1E8E5A] bg-white shadow-2xs' : 'border-[#E5E9EF] bg-white/60 hover:bg-white'">
                                <input type="radio" name="incoming_condition" value="filled" x-model="incomingCondition" class="text-[#1E8E5A] focus:ring-[#1E8E5A]">
                                <div>
                                    <div class="text-[13px] font-bold text-[#1C2430]">Filled Tank</div>
                                    <div class="text-[11px] text-[#5B6472]">+ Filled stock</div>
                                </div>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Right Panel: Tank Released to Customer (-Qty) -->
                <div class="p-4 rounded-xl border border-[#B5504B]/30 bg-[#F7E9E8]/40 space-y-3.5">
                    <div class="flex items-center justify-between">
                        <span class="text-[12.5px] font-bold uppercase tracking-wider text-[#B5504B]">Tank Released to Customer</span>
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-[#B5504B] text-white">- Outgoing</span>
                    </div>

                    <div>
                        <label for="outgoing_product_id" class="block text-[11.5px] font-semibold text-[#1C2430] mb-1.5">Outgoing LPG Cylinder <span class="text-[#B5504B]">*</span></label>
                        <select name="outgoing_product_id" id="outgoing_product_id" x-model="outgoingProductId" required
                                class="w-full px-3 py-2.5 border border-[#E5E9EF] rounded-lg text-[13.5px] bg-white focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                            <option value="">-- Select Outgoing Tank --</option>
                            @foreach($products as $product)
                                <option value="{{ $product->id }}">
                                    {{ $product->name }} (Filled: {{ (int) $product->stock_quantity }} | Empty: {{ (int) $product->empty_quantity }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <span class="block text-[11.5px] font-semibold text-[#1C2430] mb-1.5">Outgoing Condition <span class="text-[#B5504B]">*</span></span>
                        <div class="grid grid-cols-2 gap-2.5">
                            <label class="flex items-center gap-2.5 p-3 rounded-xl border cursor-pointer transition-colors"
                                   :class="outgoingCondition === 'filled' ? 'border-[#B5504B] bg-white shadow-2xs' : 'border-[#E5E9EF] bg-white/60 hover:bg-white'">
                                <input type="radio" name="outgoing_condition" value="filled" x-model="outgoingCondition" class="text-[#B5504B] focus:ring-[#B5504B]">
                                <div>
                                    <div class="text-[13px] font-bold text-[#1C2430]">Filled Tank</div>
                                    <div class="text-[11px] text-[#5B6472]">- Filled stock</div>
                                </div>
                            </label>
                            <label class="flex items-center gap-2.5 p-3 rounded-xl border cursor-pointer transition-colors"
                                   :class="outgoingCondition === 'empty_shell' ? 'border-[#B5504B] bg-white shadow-2xs' : 'border-[#E5E9EF] bg-white/60 hover:bg-white'">
                                <input type="radio" name="outgoing_condition" value="empty_shell" x-model="outgoingCondition" class="text-[#B5504B] focus:ring-[#B5504B]">
                                <div>
                                    <div class="text-[13px] font-bold text-[#1C2430]">Empty Shell</div>
                                    <div class="text-[11px] text-[#5B6472]">- Empty stock</div>
                                </div>
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Bottom Input Row -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                <div>
                    <label for="quantity" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">Quantity <span class="text-[#B5504B]">*</span></label>
                    <input type="number" id="quantity" name="quantity" x-model.number="quantity" min="1" max="500" required
                           class="w-full px-3 py-2.5 border border-[#E5E9EF] rounded-lg text-[14px] font-bold text-[#1C2430] focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                </div>

                <div>
                    <label for="swap_date" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">Swap Date <span class="text-[#B5504B]">*</span></label>
                    <input type="date" id="swap_date" name="swap_date" value="{{ old('swap_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required
                           class="w-full px-3 py-2.5 border border-[#E5E9EF] rounded-lg text-[14px] font-semibold text-[#1C2430] focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                </div>

                <div>
                    <label for="customer_id" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">Registered Customer (Optional)</label>
                    <select id="customer_id" name="customer_id" x-model="customerId"
                            class="w-full px-3 py-2.5 border border-[#E5E9EF] rounded-lg text-[13.5px] bg-white focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                        <option value="">-- Walk-In / Unregistered --</option>
                        @foreach($customers as $customer)
                            <option value="{{ $customer->id }}">
                                {{ $customer->name }}{{ $customer->business_name ? ' (' . $customer->business_name . ')' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="customer_name" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">Walk-In Customer Name (Optional)</label>
                    <input type="text" id="customer_name" name="customer_name" value="{{ old('customer_name') }}" maxlength="150" placeholder="e.g., Juan Dela Cruz"
                           class="w-full px-3 py-2.5 border border-[#E5E9EF] rounded-lg text-[13.5px] focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                </div>
            </div>

            <div>
                <label for="notes" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">Notes / Remarks</label>
                <input type="text" id="notes" name="notes" value="{{ old('notes') }}" maxlength="500"
                       placeholder="e.g., Customer swapped Twist/Snap-On tank for Transcene/POL tank"
                       class="w-full px-3 py-2.5 border border-[#E5E9EF] rounded-lg text-[13.5px] focus:ring-[#0B3B70] focus:border-[#0B3B70]">
            </div>

            <!-- Live Validation Warnings -->
            <template x-if="isSameProductAndCondition">
                <div class="p-3 rounded-xl bg-[#F7E9E8] border border-[#B5504B] text-[#B5504B] text-[12.5px] font-semibold">
                    Cannot swap a tank into the exact same tank and stock condition. Choose a different tank or a different condition (e.g., Empty Shell IN → Filled OUT).
                </div>
            </template>

            <template x-if="exceedsOutgoingStock">
                <div class="p-3 rounded-xl bg-[#F7E9E8] border border-[#B5504B] text-[#B5504B] text-[12.5px] font-semibold"
                     x-text="'Insufficient ' + (outgoingCondition === 'filled' ? 'filled' : 'empty shell') + ' stock for ' + outgoingProduct.name + '. Available: ' + outgoingAvailable + ', Requested: ' + safeQty + '.'">
                </div>
            </template>

            <!-- Live Inventory Impact Preview Bar -->
            <template x-if="incomingProduct && outgoingProduct && !isSameProductAndCondition">
                <div class="p-4 rounded-xl bg-[#F4F6F9] border border-[#E5E9EF] flex flex-col md:flex-row md:items-center justify-between gap-3">
                    <div class="space-y-1 text-[12.5px]">
                        <div class="font-bold text-[#1C2430] uppercase text-[11px] tracking-wider">Live Inventory Impact Preview</div>
                        <div class="flex flex-wrap items-center gap-4">
                            <span class="font-semibold text-[#1E8E5A]">
                                Incoming: <strong x-text="incomingProduct.name"></strong>
                                (<span x-text="incomingCondition === 'filled' ? 'Filled' : 'Empty'"></span>:
                                <span x-text="incomingBefore"></span> → <span x-text="incomingBefore + safeQty"></span>)
                            </span>
                            <span class="font-semibold text-[#B5504B]">
                                Outgoing: <strong x-text="outgoingProduct.name"></strong>
                                (<span x-text="outgoingCondition === 'filled' ? 'Filled' : 'Empty'"></span>:
                                <span x-text="outgoingBefore"></span> → <span x-text="outgoingAfterPreview"></span>)
                            </span>
                        </div>
                    </div>
                </div>
            </template>

            <div class="flex justify-end pt-2 border-t border-[#E5E9EF]">
                <button type="submit"
                        :disabled="!canSubmit"
                        :class="!canSubmit ? 'opacity-50 cursor-not-allowed' : 'hover:bg-[#082A52] cursor-pointer'"
                        class="rounded-xl px-6 py-2.5 text-[13.5px] font-bold border border-[#0B3B70] bg-[#0B3B70] text-white transition-colors">
                    Record Tank Swap
                </button>
            </div>
        </form>
    </div>

    <!-- Swapping History Card & Table -->
    <div x-data="{ voidModalOpen: false, voidTargetRef: '', voidActionUrl: '', voidReason: '' }" class="bg-white border border-[#E5E9EF] rounded-[16px] overflow-hidden shadow-xs">
        <div class="p-5 border-b border-[#E5E9EF] flex flex-col lg:flex-row lg:items-center justify-between gap-4 bg-[#F4F6F9]/60">
            <div>
                <h2 class="font-sans text-[16px] font-bold text-[#1C2430] m-0">Swapping History</h2>
                <div class="text-[12px] text-[#5B6472] mt-0.5">Complete log of tank-to-tank exchanges and stock reversals</div>
            </div>

            <form method="GET" action="{{ route('tank-swaps.index') }}" class="flex flex-wrap items-center gap-2">
                <input type="text" name="search" value="{{ $search }}" placeholder="Search ref, tank, customer..."
                       class="px-3 py-1.5 border border-[#E5E9EF] rounded-lg text-[12.5px] bg-white min-w-[200px] focus:ring-[#0B3B70] focus:border-[#0B3B70]">

                <select name="status" class="px-3 py-1.5 border border-[#E5E9EF] rounded-lg text-[12.5px] bg-white font-semibold text-[#1C2430] focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                    <option value="all" {{ $status === 'all' ? 'selected' : '' }}>All Status</option>
                    <option value="active" {{ $status === 'active' ? 'selected' : '' }}>Completed</option>
                    <option value="voided" {{ $status === 'voided' ? 'selected' : '' }}>Voided</option>
                </select>

                <input type="date" name="from_date" value="{{ $fromDate }}" aria-label="From Date"
                       class="px-2.5 py-1.5 border border-[#E5E9EF] rounded-lg text-[12.5px] bg-white focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                <input type="date" name="to_date" value="{{ $toDate }}" aria-label="To Date"
                       class="px-2.5 py-1.5 border border-[#E5E9EF] rounded-lg text-[12.5px] bg-white focus:ring-[#0B3B70] focus:border-[#0B3B70]">

                <button type="submit" class="px-3.5 py-1.5 rounded-lg text-[12.5px] font-bold bg-[#0B3B70] text-white hover:bg-[#082A52] cursor-pointer">
                    Filter
                </button>
                @if($search !== '' || $status !== 'all' || $fromDate || $toDate)
                    <a href="{{ route('tank-swaps.index') }}" class="px-3 py-1.5 rounded-lg text-[12.5px] font-semibold border border-[#E5E9EF] bg-white text-[#5B6472] hover:text-[#1C2430]">
                        Reset
                    </a>
                @endif
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[900px]">
                <thead>
                    <tr class="bg-[#F4F6F9] border-b border-[#E5E9EF]">
                        <th class="py-3 px-4 text-[11.5px] uppercase tracking-[0.02em] font-bold text-[#1C2430] whitespace-nowrap">Ref # &amp; Date</th>
                        <th class="py-3 px-4 text-[11.5px] uppercase tracking-[0.02em] font-bold text-[#1C2430] whitespace-nowrap">Incoming Tank (+)</th>
                        <th class="py-3 px-4 text-[11.5px] uppercase tracking-[0.02em] font-bold text-[#1C2430] whitespace-nowrap">Outgoing Tank (-)</th>
                        <th class="py-3 px-4 text-[11.5px] uppercase tracking-[0.02em] font-bold text-[#1C2430]">Customer &amp; Notes</th>
                        <th class="py-3 px-4 text-[11.5px] uppercase tracking-[0.02em] font-bold text-[#1C2430] whitespace-nowrap">Recorded By</th>
                        <th class="py-3 px-4 text-[11.5px] uppercase tracking-[0.02em] font-bold text-[#1C2430] whitespace-nowrap">Status</th>
                        @if(Auth::user()?->isOwner())
                            <th class="py-3 px-4 text-[11.5px] uppercase tracking-[0.02em] font-bold text-[#1C2430] text-right whitespace-nowrap">Action</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($swaps as $swap)
                        <tr class="hover:bg-[#F4F6F9] transition-colors {{ $swap->is_voided ? 'bg-[#FFF9F9]' : '' }}">
                            <td class="py-3 px-4 border-b border-[#E5E9EF] whitespace-nowrap align-top">
                                <div class="text-[13px] font-bold text-[#0B3B70]">{{ $swap->reference_no ?? ('SWP-' . $swap->id) }}</div>
                                <div class="text-[12.5px] font-bold text-[#1C2430] mt-0.5">{{ ($swap->swap_date ?? $swap->created_at)->format('M d, Y') }}</div>
                                <div class="text-[11px] text-[#5B6472]">Recorded: {{ $swap->created_at->format('M d, Y - h:i A') }}</div>
                            </td>

                            <td class="py-3 px-4 border-b border-[#E5E9EF] align-top">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="text-[13px] font-bold {{ $swap->is_voided ? 'line-through text-[#5B6472]' : 'text-[#1C2430]' }}">
                                        {{ $swap->incomingProduct?->name ?? 'Unknown Tank' }}
                                    </span>
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-[#EAF5EF] text-[#1E8E5A]">+{{ $swap->quantity }}</span>
                                    <span class="px-2 py-0.5 rounded text-[10.5px] font-semibold bg-[#F4F6F9] text-[#5B6472] border border-[#E5E9EF]">{{ $swap->incoming_condition_label }}</span>
                                </div>
                                @if(!is_null($swap->incoming_filled_before))
                                    <div class="text-[11px] text-[#5B6472] mt-1">
                                        @if($swap->incoming_condition === 'filled')
                                            Filled: {{ $swap->incoming_filled_before }} → {{ $swap->incoming_filled_after }}
                                        @else
                                            Empty: {{ $swap->incoming_empty_before }} → {{ $swap->incoming_empty_after }}
                                        @endif
                                    </div>
                                @endif
                            </td>

                            <td class="py-3 px-4 border-b border-[#E5E9EF] align-top">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="text-[13px] font-bold {{ $swap->is_voided ? 'line-through text-[#5B6472]' : 'text-[#1C2430]' }}">
                                        {{ $swap->outgoingProduct?->name ?? 'Unknown Tank' }}
                                    </span>
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-[#F7E9E8] text-[#B5504B]">-{{ $swap->quantity }}</span>
                                    <span class="px-2 py-0.5 rounded text-[10.5px] font-semibold bg-[#F4F6F9] text-[#5B6472] border border-[#E5E9EF]">{{ $swap->outgoing_condition_label }}</span>
                                </div>
                                @if(!is_null($swap->outgoing_filled_before))
                                    <div class="text-[11px] text-[#5B6472] mt-1">
                                        @if($swap->outgoing_condition === 'filled')
                                            Filled: {{ $swap->outgoing_filled_before }} → {{ $swap->outgoing_filled_after }}
                                        @else
                                            Empty: {{ $swap->outgoing_empty_before }} → {{ $swap->outgoing_empty_after }}
                                        @endif
                                    </div>
                                @endif
                            </td>

                            <td class="py-3 px-4 border-b border-[#E5E9EF] align-top max-w-[230px]">
                                <div class="text-[13px] font-semibold text-[#1C2430]">
                                    @if($swap->customer)
                                        {{ $swap->customer->name }}
                                        @if($swap->customer->business_name)
                                            <span class="text-[11.5px] font-normal text-[#5B6472]">({{ $swap->customer->business_name }})</span>
                                        @endif
                                    @elseif($swap->customer_name)
                                        {{ $swap->customer_name }}
                                    @else
                                        <span class="text-[#5B6472] italic">Walk-in</span>
                                    @endif
                                </div>
                                @if($swap->notes)
                                    <div class="text-[11.5px] text-[#5B6472] mt-0.5">{{ $swap->notes }}</div>
                                @endif
                            </td>

                            <td class="py-3 px-4 border-b border-[#E5E9EF] text-[12.5px] font-medium text-[#1C2430] whitespace-nowrap align-top">
                                {{ $swap->user?->name ?? 'System' }}
                            </td>

                            <td class="py-3 px-4 border-b border-[#E5E9EF] align-top">
                                @if($swap->is_voided)
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-[#F7E9E8] text-[#B5504B]">Voided</span>
                                    <div class="text-[11px] text-[#B5504B] mt-1">
                                        By {{ $swap->voidedByUser?->name ?? 'Admin Owner' }}
                                    </div>
                                    @if($swap->void_reason)
                                        <div class="text-[11px] text-[#5B6472] italic mt-0.5" title="{{ $swap->void_reason }}">"{{ $swap->void_reason }}"</div>
                                    @endif
                                @else
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-[#EAF5EF] text-[#1E8E5A]">Completed</span>
                                @endif
                            </td>

                            @if(Auth::user()?->isOwner())
                                <td class="py-3 px-4 border-b border-[#E5E9EF] text-right whitespace-nowrap align-top">
                                    @if(!$swap->is_voided)
                                        <button type="button"
                                                @click="voidModalOpen = true; voidTargetRef = @js($swap->reference_no ?? ('SWP-' . $swap->id)); voidActionUrl = @js(route('tank-swaps.void', $swap)); voidReason = '';"
                                                class="px-3 py-1 rounded-lg text-[12px] font-bold bg-[#F7E9E8] text-[#B5504B] hover:bg-[#B5504B] hover:text-white transition-colors cursor-pointer">
                                            Void Swap
                                        </button>
                                    @else
                                        <span class="text-[11.5px] text-[#5B6472] font-semibold">Voided</span>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ Auth::user()?->isOwner() ? 7 : 6 }}" class="py-10 text-center text-[13px] text-[#5B6472]">
                                No tank swaps recorded yet matching your filters.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($swaps->hasPages())
            <div class="px-5 py-4 border-t border-[#E5E9EF]">
                {{ $swaps->links() }}
            </div>
        @endif

        @if(Auth::user()?->isOwner())
            <!-- Owner Void Confirmation Modal -->
            <div x-show="voidModalOpen" x-cloak style="display: none;"
                 class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
                 @keydown.escape.window="voidModalOpen = false">
                <div @click.away="voidModalOpen = false" class="bg-white rounded-2xl border border-[#E5E9EF] shadow-xl max-w-md w-full p-6">
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="text-[16px] font-bold text-[#B5504B]">Void Tank Swap</h3>
                        <button type="button" @click="voidModalOpen = false" class="text-[#5B6472] hover:text-[#1C2430] font-bold">✕</button>
                    </div>
                    <p class="text-[13px] text-[#5B6472] mb-4">
                        You are about to void <strong class="text-[#1C2430]" x-text="voidTargetRef"></strong>. This will reverse the incoming and outgoing tank quantities in inventory.
                    </p>
                    <form method="POST" :action="voidActionUrl" data-submit-once class="space-y-4">
                        @csrf
                        <div>
                            <label for="void_reason" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">Void Reason (min 5 characters) <span class="text-[#B5504B]">*</span></label>
                            <textarea id="void_reason" name="void_reason" x-model="voidReason" rows="3" required minlength="5" maxlength="500"
                                      placeholder="Explain why this tank swap is being voided..."
                                      class="w-full px-3 py-2 border border-[#E5E9EF] rounded-lg text-[13px] focus:ring-[#B5504B] focus:border-[#B5504B]"></textarea>
                        </div>
                        <div class="flex justify-end gap-2.5 pt-2 border-t border-[#E5E9EF]">
                            <button type="button" @click="voidModalOpen = false" class="px-4 py-2 rounded-lg text-[13px] font-semibold border border-[#E5E9EF] bg-white text-[#1C2430] hover:bg-[#F4F6F9] cursor-pointer">Cancel</button>
                            <button type="submit" :disabled="voidReason.trim().length < 5"
                                    :class="voidReason.trim().length < 5 ? 'opacity-50 cursor-not-allowed' : 'hover:bg-[#993f3b] cursor-pointer'"
                                    class="px-4 py-2 rounded-lg text-[13px] font-bold bg-[#B5504B] text-white transition-colors">
                                Confirm Void
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    </div>

    <script>
        function tankSwapForm(products) {
            return {
                products: products || [],
                incomingProductId: @js((string) old('incoming_product_id', '')),
                incomingCondition: @js((string) old('incoming_condition', 'empty_shell')),
                outgoingProductId: @js((string) old('outgoing_product_id', '')),
                outgoingCondition: @js((string) old('outgoing_condition', 'filled')),
                quantity: @js((int) old('quantity', 1)),
                customerId: @js((string) old('customer_id', '')),

                get incomingProduct() {
                    return this.products.find(p => String(p.id) === String(this.incomingProductId)) || null;
                },

                get outgoingProduct() {
                    return this.products.find(p => String(p.id) === String(this.outgoingProductId)) || null;
                },

                get safeQty() {
                    return Math.max(0, parseInt(this.quantity, 10) || 0);
                },

                get isSameProductAndCondition() {
                    return Boolean(
                        this.incomingProductId
                        && this.outgoingProductId
                        && String(this.incomingProductId) === String(this.outgoingProductId)
                        && this.incomingCondition === this.outgoingCondition
                    );
                },

                get outgoingAvailable() {
                    if (!this.outgoingProduct) return 0;
                    return this.outgoingCondition === 'filled'
                        ? (parseInt(this.outgoingProduct.stock_quantity, 10) || 0)
                        : (parseInt(this.outgoingProduct.empty_quantity, 10) || 0);
                },

                get exceedsOutgoingStock() {
                    return Boolean(this.outgoingProduct && this.safeQty > this.outgoingAvailable);
                },

                get incomingBefore() {
                    if (!this.incomingProduct) return 0;
                    return this.incomingCondition === 'filled'
                        ? (parseInt(this.incomingProduct.stock_quantity, 10) || 0)
                        : (parseInt(this.incomingProduct.empty_quantity, 10) || 0);
                },

                get outgoingBefore() {
                    return this.outgoingAvailable;
                },

                get outgoingAfterPreview() {
                    return Math.max(0, this.outgoingBefore - this.safeQty);
                },

                get canSubmit() {
                    return Boolean(
                        this.incomingProduct
                        && this.outgoingProduct
                        && this.safeQty >= 1
                        && !this.isSameProductAndCondition
                        && !this.exceedsOutgoingStock
                    );
                }
            };
        }
    </script>
</x-app-layout>
