<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between w-full gap-3">
            <div>
                <h1 class="font-sans text-[19px] font-bold text-gray-900 m-0">
                    Transfer Manifest · {{ $stockTransfer->transfer_number }}
                </h1>
                <div class="text-[12.5px] text-[#5B6472] mt-[2px]">
                    {{ $stockTransfer->fromBranch?->name }} ({{ $stockTransfer->fromBranch?->code }})
                    →
                    {{ $stockTransfer->toBranch?->name }} ({{ $stockTransfer->toBranch?->code }})
                </div>
            </div>
            <div class="flex items-center gap-2.5 print:hidden">
                <button type="button" onclick="window.print()" class="rounded-lg px-[14px] py-[8px] text-[13px] font-semibold border border-[#E5E9EF] bg-white text-[#0B3B70] hover:bg-[#F4F6F9] cursor-pointer">
                    Print Manifest
                </button>
                <a href="{{ route('stock-transfers.index') }}" class="rounded-lg px-[15px] py-[8px] text-[13px] font-semibold border border-[#E5E9EF] bg-white text-[#1C2430] hover:bg-[#F4F6F9]">
                    Back to Transfers
                </a>
            </div>
        </div>
    </x-slot>

    @if (session('success'))
        <div class="mb-4 bg-[#E5F5EC] border border-[#1E8E5A] text-[#1E8E5A] px-4 py-3 rounded-lg text-[13px] font-semibold print:hidden">
            {{ session('success') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-4 bg-[#F7E9E8] border border-[#B5504B] text-[#B5504B] px-4 py-3 rounded-lg text-[13px] font-semibold print:hidden">
            <ul class="list-disc pl-4 space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="space-y-6 max-w-5xl">
        <!-- Transfer Summary Card -->
        <div class="bg-white border border-[#E5E9EF] rounded-[16px] p-6">
            <div class="flex flex-col md:flex-row md:items-center justify-between pb-4 mb-4 border-b border-[#E5E9EF] gap-3">
                <div class="flex items-center gap-3 flex-wrap">
                    <div class="px-3 py-1.5 rounded-lg bg-[#F8FAFC] border border-[#E5E9EF] text-[13px] font-bold text-[#1C2430]">
                        {{ $stockTransfer->fromBranch?->name }} ({{ $stockTransfer->fromBranch?->code }})
                    </div>
                    <span class="font-bold text-[#0B3B70] text-[16px]">→</span>
                    <div class="px-3 py-1.5 rounded-lg bg-[#E7EEF7] border border-[#C6DDF7] text-[13px] font-bold text-[#0B3B70]">
                        {{ $stockTransfer->toBranch?->name }} ({{ $stockTransfer->toBranch?->code }})
                    </div>
                </div>

                <div>
                    @if($stockTransfer->status === 'in_transit')
                        <span class="px-3 py-1 rounded-full text-[12px] font-bold bg-[#FEF3C7] text-[#B45309]">In Transit — Awaiting Destination Receipt</span>
                    @elseif($stockTransfer->status === 'completed')
                        <span class="px-3 py-1 rounded-full text-[12px] font-bold bg-[#E5F5EC] text-[#1E8E5A]">Completed — Verified in Full</span>
                    @elseif($stockTransfer->status === 'discrepancy')
                        <span class="px-3 py-1 rounded-full text-[12px] font-bold bg-[#F7E9E8] text-[#B5504B]">Received with Discrepancy</span>
                    @elseif($stockTransfer->status === 'cancelled')
                        <span class="px-3 py-1 rounded-full text-[12px] font-bold bg-[#F4F6F9] text-[#5B6472]">Cancelled &amp; Restocked at Source</span>
                    @endif
                </div>
            </div>

            <div class="grid grid-cols-2 md:grid-cols-4 gap-4 text-[13px]">
                <div>
                    <div class="text-[11px] uppercase font-bold text-[#5B6472]">Dispatched By</div>
                    <div class="font-semibold text-[#1C2430] mt-0.5">{{ $stockTransfer->initiator?->name ?? '—' }}</div>
                    <div class="text-[11.5px] text-[#5B6472]">{{ $stockTransfer->dispatched_at?->format('M d, Y h:i A') ?? '—' }}</div>
                </div>
                <div>
                    <div class="text-[11px] uppercase font-bold text-[#5B6472]">Received By</div>
                    <div class="font-semibold text-[#1C2430] mt-0.5">{{ $stockTransfer->receiver?->name ?? 'Pending Arrival' }}</div>
                    <div class="text-[11.5px] text-[#5B6472]">{{ $stockTransfer->received_at?->format('M d, Y h:i A') ?? '—' }}</div>
                </div>
                <div>
                    <div class="text-[11px] uppercase font-bold text-[#5B6472]">Driver &amp; Vehicle</div>
                    <div class="font-semibold text-[#1C2430] mt-0.5">{{ $stockTransfer->driver_name ?: 'Not specified' }}</div>
                    <div class="text-[11.5px] font-mono text-[#5B6472]">{{ $stockTransfer->vehicle_plate ?: '—' }}</div>
                </div>
                <div>
                    <div class="text-[11px] uppercase font-bold text-[#5B6472]">Remarks</div>
                    <div class="text-[#1C2430] mt-0.5">{{ $stockTransfer->notes ?: '—' }}</div>
                </div>
            </div>

            @if($stockTransfer->discrepancy_notes)
                <div class="mt-4 p-3.5 rounded-xl bg-[#FFFBEB] border border-[#FDE68A] text-[12.5px] text-[#92400E]">
                    <span class="font-bold">Verification / Resolution Notes:</span> {{ $stockTransfer->discrepancy_notes }}
                </div>
            @endif
        </div>

        <!-- Itemized Manifest / Interactive Receive Form -->
        @if($stockTransfer->canBeReceivedBy(Auth::user()))
            <form method="POST"
                  action="{{ route('stock-transfers.receive', $stockTransfer) }}"
                  data-submit-once
                  class="bg-white border-2 border-[#1E8E5A] rounded-[16px] overflow-hidden print:border-[#E5E9EF]">
                @csrf
                <div class="px-6 py-4 bg-[#EAF5EF] border-b border-[#C6E6D4] flex items-center justify-between">
                    <div>
                        <h3 class="font-sans text-[15px] font-bold text-[#15653F] m-0">Verify &amp; Receive Incoming Stock at {{ $stockTransfer->toBranch?->name }}</h3>
                        <p class="text-[12px] text-[#1E8E5A] mt-0.5 m-0">Count physical cylinders and items unloaded from the delivery vehicle before confirming receipt.</p>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full border-collapse">
                        <thead>
                            <tr class="bg-[#F8FAFC]">
                                <th class="text-left text-[11px] uppercase text-[#5B6472] font-bold py-3 px-4 border-b border-[#E5E9EF]">Product</th>
                                <th class="text-center text-[11px] uppercase text-[#5B6472] font-bold py-3 px-4 border-b border-[#E5E9EF]">Sent (Filled / Qty)</th>
                                <th class="text-center text-[11px] uppercase text-[#5B6472] font-bold py-3 px-4 border-b border-[#E5E9EF]">Sent (Empty Shells)</th>
                                <th class="text-center text-[11px] uppercase text-[#15653F] font-bold py-3 px-4 border-b border-[#E5E9EF]">Actual Received (Filled / Qty)</th>
                                <th class="text-center text-[11px] uppercase text-[#15653F] font-bold py-3 px-4 border-b border-[#E5E9EF]">Actual Received (Empty Shells)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($stockTransfer->items as $item)
                                <tr class="border-b border-[#E5E9EF]">
                                    <td class="py-3 px-4 text-[13px] font-semibold text-[#1C2430]">{{ $item->product?->name }}</td>
                                    <td class="py-3 px-4 text-[13px] text-center font-bold text-[#0B3B70]">{{ number_format($item->filled_quantity_sent) }}</td>
                                    <td class="py-3 px-4 text-[13px] text-center text-[#5B6472]">
                                        {{ $item->product?->isAccessory() ? '—' : number_format($item->empty_quantity_sent) }}
                                    </td>
                                    <td class="py-3 px-4 text-center">
                                        <input type="number"
                                               name="items[{{ $item->id }}][filled_quantity_received]"
                                               min="0"
                                               max="{{ $item->filled_quantity_sent }}"
                                               value="{{ old("items.{$item->id}.filled_quantity_received", $item->filled_quantity_sent) }}"
                                               required
                                               class="w-24 px-2.5 py-1.5 text-center border border-[#CBD5E1] rounded-lg text-[13px] font-bold focus:ring-[#1E8E5A] focus:border-[#1E8E5A]">
                                    </td>
                                    <td class="py-3 px-4 text-center">
                                        @if($item->product?->isAccessory())
                                            <input type="hidden" name="items[{{ $item->id }}][empty_quantity_received]" value="0">
                                            <span class="text-[12px] text-[#94A3B8]">—</span>
                                        @else
                                            <input type="number"
                                                   name="items[{{ $item->id }}][empty_quantity_received]"
                                                   min="0"
                                                   max="{{ $item->empty_quantity_sent }}"
                                                   value="{{ old("items.{$item->id}.empty_quantity_received", $item->empty_quantity_sent) }}"
                                                   required
                                                   class="w-24 px-2.5 py-1.5 text-center border border-[#CBD5E1] rounded-lg text-[13px] font-bold focus:ring-[#1E8E5A] focus:border-[#1E8E5A]">
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="p-5 bg-[#F8FAFC] flex flex-col md:flex-row md:items-end justify-between gap-4">
                    <div class="flex-1">
                        <label for="discrepancy_notes" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1">
                            Receiving / Discrepancy Notes <span class="text-[#5B6472] font-normal">(Required if any received count differs from sent)</span>
                        </label>
                        <input type="text"
                               name="discrepancy_notes"
                               id="discrepancy_notes"
                               value="{{ old('discrepancy_notes') }}"
                               placeholder="e.g. 1 tank had a damaged valve and was returned with the driver"
                               class="w-full px-3 py-2 border border-[#CBD5E1] rounded-lg text-[13px] bg-white focus:ring-[#1E8E5A] focus:border-[#1E8E5A]">
                    </div>
                    <button type="submit" class="rounded-lg px-5 py-2.5 text-[13.5px] font-bold bg-[#1E8E5A] hover:bg-[#176e46] text-white whitespace-nowrap cursor-pointer">
                        Confirm &amp; Add to {{ $stockTransfer->toBranch?->name }} Stock
                    </button>
                </div>
            </form>
        @else
            <div class="bg-white border border-[#E5E9EF] rounded-[16px] overflow-hidden">
                <div class="px-6 py-4 border-b border-[#E5E9EF]">
                    <h3 class="font-sans text-[14.5px] font-bold text-gray-900 m-0">Transferred Items Breakdown</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse">
                        <thead>
                            <tr class="bg-[#F8FAFC]">
                                <th class="text-left text-[11px] uppercase text-[#5B6472] font-bold py-3 px-4 border-b border-[#E5E9EF]">Product</th>
                                <th class="text-center text-[11px] uppercase text-[#5B6472] font-bold py-3 px-4 border-b border-[#E5E9EF]">Sent (Filled / Qty)</th>
                                <th class="text-center text-[11px] uppercase text-[#5B6472] font-bold py-3 px-4 border-b border-[#E5E9EF]">Sent (Empty Shells)</th>
                                <th class="text-center text-[11px] uppercase text-[#5B6472] font-bold py-3 px-4 border-b border-[#E5E9EF]">Received (Filled / Qty)</th>
                                <th class="text-center text-[11px] uppercase text-[#5B6472] font-bold py-3 px-4 border-b border-[#E5E9EF]">Received (Empty Shells)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($stockTransfer->items as $item)
                                <tr class="border-b border-[#E5E9EF] last:border-b-0">
                                    <td class="py-3 px-4 text-[13px] font-semibold text-[#1C2430]">{{ $item->product?->name }}</td>
                                    <td class="py-3 px-4 text-[13px] text-center font-bold text-[#0B3B70]">{{ number_format($item->filled_quantity_sent) }}</td>
                                    <td class="py-3 px-4 text-[13px] text-center text-[#5B6472]">
                                        {{ $item->product?->isAccessory() ? '—' : number_format($item->empty_quantity_sent) }}
                                    </td>
                                    <td class="py-3 px-4 text-[13px] text-center font-bold {{ $stockTransfer->isInTransit() ? 'text-[#94A3B8]' : 'text-[#1E8E5A]' }}">
                                        {{ $stockTransfer->isInTransit() ? 'In Transit' : number_format($item->filled_quantity_received) }}
                                    </td>
                                    <td class="py-3 px-4 text-[13px] text-center {{ $stockTransfer->isInTransit() ? 'text-[#94A3B8]' : 'text-[#1C2430]' }}">
                                        @if($item->product?->isAccessory())
                                            —
                                        @else
                                            {{ $stockTransfer->isInTransit() ? 'In Transit' : number_format($item->empty_quantity_received) }}
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <!-- Cancel In-Transit Transfer Option (Dispatcher Manager or Owner) -->
        @if($stockTransfer->canBeCancelledBy(Auth::user()))
            <div x-data="{ openCancel: false }" class="bg-white border border-[#E5E9EF] rounded-[16px] p-5 print:hidden">
                <div class="flex items-center justify-between gap-4 flex-wrap">
                    <div>
                        <h4 class="font-sans text-[13.5px] font-bold text-gray-900 m-0">Need to recall or abort this shipment?</h4>
                        <p class="text-[12px] text-[#5B6472] mt-0.5 m-0">Cancelling an in-transit transfer safely returns all dispatched cylinders and items back to {{ $stockTransfer->fromBranch?->name }}.</p>
                    </div>
                    <button type="button" @click="openCancel = !openCancel" class="px-3.5 py-2 rounded-lg text-[12.5px] font-semibold text-[#B5504B] bg-[#F7E9E8] hover:bg-[#F0D5D3] border border-[#B5504B]/20 cursor-pointer">
                        Cancel Transfer
                    </button>
                </div>

                <form x-show="openCancel" x-cloak method="POST" action="{{ route('stock-transfers.cancel', $stockTransfer) }}" data-submit-once class="mt-4 pt-4 border-t border-[#E5E9EF] flex flex-col sm:flex-row gap-3">
                    @csrf
                    <input type="text" name="cancel_reason" required minlength="5" placeholder="Enter reason for cancelling transfer (min. 5 characters)..." class="flex-1 px-3 py-2 border border-[#CBD5E1] rounded-lg text-[13px] focus:ring-[#B5504B] focus:border-[#B5504B]">
                    <button type="submit" class="px-4 py-2 rounded-lg text-[13px] font-bold bg-[#B5504B] hover:bg-[#9c423e] text-white whitespace-nowrap cursor-pointer">
                        Confirm Recall &amp; Restock
                    </button>
                </form>
            </div>
        @endif
    </div>
</x-app-layout>
