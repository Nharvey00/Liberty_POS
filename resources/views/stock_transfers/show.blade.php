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
            <div class="flex items-center gap-2.5 flex-wrap print:hidden">
                <a href="{{ route('stock-transfers.index') }}" class="rounded-lg px-[15px] py-[8px] text-[13px] font-semibold border border-[#E5E9EF] bg-white text-[#1C2430] hover:bg-[#F4F6F9]">
                    Back to Transfers
                </a>
                <button type="button" onclick="window.print()" class="rounded-lg px-[14px] py-[8px] text-[13px] font-semibold border border-[#E5E9EF] bg-white text-[#0B3B70] hover:bg-[#F4F6F9] cursor-pointer">
                    Print Manifest
                </button>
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

    <div x-data="{ abortModalOpen: false, abortReason: '', voidModalOpen: false, voidReason: '' }" class="space-y-6 max-w-5xl">
        <!-- Transfer Summary & Primary Action Group Card -->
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

                <!-- Plain Colored Text Status + Action Group (View / Verify / Abort Transport / Void) -->
                <div class="flex items-center gap-3 flex-wrap">
                    <div class="text-[13.5px]">
                        <span class="text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold mr-1">Status:</span>
                        <span class="font-semibold {{ $stockTransfer->status_color_class }}">
                            {{ $stockTransfer->status_label }}
                        </span>
                    </div>

                    <div class="flex items-center gap-2 flex-wrap print:hidden">
                        @if($stockTransfer->canBeReceivedBy(Auth::user()))
                            <a href="#verify-transfer-section"
                               class="px-3 py-1.5 rounded-lg text-[12.5px] font-bold bg-[#1E8E5A] text-white hover:bg-[#176e46] transition-colors">
                                Verify
                            </a>
                        @endif

                        @if($stockTransfer->canBeCancelledBy(Auth::user()))
                            <button type="button"
                                    @click="abortReason = ''; abortModalOpen = true"
                                    class="px-3 py-1.5 rounded-lg text-[12.5px] font-bold bg-[#FFFBEB] text-[#B45309] border border-[#FDE68A] hover:bg-[#FEF3C7] transition-colors cursor-pointer">
                                Abort Transport
                            </button>
                        @endif

                        @if($stockTransfer->canBeVoidedBy(Auth::user()))
                            <button type="button"
                                    @click="voidReason = ''; voidModalOpen = true"
                                    class="px-3 py-1.5 rounded-lg text-[12.5px] font-bold bg-[#F7E9E8] text-[#B5504B] border border-[#B5504B]/20 hover:bg-[#B5504B] hover:text-white transition-colors cursor-pointer">
                                Void
                            </button>
                        @endif
                    </div>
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
                    <div class="font-semibold text-[#1C2430] mt-0.5">
                        @if($stockTransfer->receiver)
                            {{ $stockTransfer->receiver->name }}
                        @elseif($stockTransfer->isInTransit())
                            Pending Arrival
                        @else
                            Not Received
                        @endif
                    </div>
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

            @if($stockTransfer->isVoided())
                <div class="mt-4 pt-4 border-t border-[#E5E9EF] grid grid-cols-1 md:grid-cols-3 gap-4 text-[13px]">
                    <div>
                        <div class="text-[11px] uppercase font-bold text-[#5B6472]">Void Status</div>
                        <div class="font-semibold {{ $stockTransfer->status_color_class }} mt-0.5">{{ $stockTransfer->status_label }}</div>
                    </div>
                    <div>
                        <div class="text-[11px] uppercase font-bold text-[#5B6472]">Voided By &amp; Date</div>
                        <div class="font-semibold text-[#1C2430] mt-0.5">{{ $stockTransfer->voider?->name ?? 'Admin Owner' }}</div>
                        <div class="text-[11.5px] text-[#5B6472]">{{ $stockTransfer->voided_at?->format('M d, Y h:i A') ?? '—' }}</div>
                    </div>
                    <div>
                        <div class="text-[11px] uppercase font-bold text-[#5B6472]">Void Reason</div>
                        <div class="text-[#1C2430] mt-0.5">{{ $stockTransfer->void_reason ?: '—' }}</div>
                    </div>
                </div>
            @elseif($stockTransfer->isCancelled())
                <div class="mt-4 pt-4 border-t border-[#E5E9EF] grid grid-cols-1 md:grid-cols-3 gap-4 text-[13px]">
                    <div>
                        <div class="text-[11px] uppercase font-bold text-[#5B6472]">Transport Status</div>
                        <div class="font-semibold {{ $stockTransfer->status_color_class }} mt-0.5">{{ $stockTransfer->status_label }}</div>
                    </div>
                    <div>
                        <div class="text-[11px] uppercase font-bold text-[#5B6472]">Aborted By &amp; Date</div>
                        <div class="font-semibold text-[#1C2430] mt-0.5">{{ $stockTransfer->canceller?->name ?? 'Manager' }}</div>
                        <div class="text-[11.5px] text-[#5B6472]">{{ $stockTransfer->cancelled_at?->format('M d, Y h:i A') ?? '—' }}</div>
                    </div>
                    <div>
                        <div class="text-[11px] uppercase font-bold text-[#5B6472]">Abort Reason</div>
                        <div class="text-[#1C2430] mt-0.5">{{ $stockTransfer->discrepancy_notes ?: '—' }}</div>
                    </div>
                </div>
            @elseif($stockTransfer->discrepancy_notes)
                <div class="mt-4 p-3.5 rounded-xl bg-[#FFFBEB] border border-[#FDE68A] text-[12.5px] text-[#92400E]">
                    <span class="font-bold">Verification / Discrepancy Notes:</span> {{ $stockTransfer->discrepancy_notes }}
                </div>
            @endif
        </div>

        <!-- Itemized Manifest / Interactive Receive Form -->
        @if($stockTransfer->canBeReceivedBy(Auth::user()))
            <form id="verify-transfer-section"
                  method="POST"
                  action="{{ route('stock-transfers.receive', $stockTransfer) }}"
                  data-submit-once
                  class="bg-white border-2 border-[#1E8E5A] rounded-[16px] overflow-hidden print:border-[#E5E9EF]">
                @csrf
                <div class="px-6 py-4 bg-[#EAF5EF] border-b border-[#C6E6D4] flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <h3 class="font-sans text-[15px] font-bold text-[#15653F] m-0">Verify &amp; Receive Incoming Stock at {{ $stockTransfer->toBranch?->name }}</h3>
                        <p class="text-[12px] text-[#1E8E5A] mt-0.5 m-0">Count physical cylinders and items unloaded from the delivery vehicle before confirming receipt.</p>
                    </div>
                    <div class="text-[12.5px]">
                        <span class="text-[#5B6472] font-semibold">Current Status:</span>
                        <span class="font-semibold {{ $stockTransfer->status_color_class }}">{{ $stockTransfer->status_label }}</span>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full border-collapse">
                        <thead>
                            <tr class="bg-[#F8FAFC]">
                                <th class="text-left text-[11px] uppercase text-[#1C2430] font-bold py-3 px-4 border-b border-[#E5E9EF]">Product</th>
                                <th class="text-center text-[11px] uppercase text-[#1C2430] font-bold py-3 px-4 border-b border-[#E5E9EF]">Sent (Filled / Qty)</th>
                                <th class="text-center text-[11px] uppercase text-[#1C2430] font-bold py-3 px-4 border-b border-[#E5E9EF]">Sent (Empty Shells)</th>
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
                <div class="px-6 py-4 border-b border-[#E5E9EF] flex items-center justify-between gap-3 flex-wrap">
                    <h3 class="font-sans text-[14.5px] font-bold text-gray-900 m-0">Transferred Items Breakdown</h3>
                    <span class="text-[12.5px] font-semibold {{ $stockTransfer->status_color_class }}">
                        {{ $stockTransfer->status_label }}
                    </span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse">
                        <thead>
                            <tr class="bg-[#F8FAFC]">
                                <th class="text-left text-[11px] uppercase text-[#1C2430] font-bold py-3 px-4 border-b border-[#E5E9EF]">Product</th>
                                <th class="text-center text-[11px] uppercase text-[#1C2430] font-bold py-3 px-4 border-b border-[#E5E9EF]">Sent (Filled / Qty)</th>
                                <th class="text-center text-[11px] uppercase text-[#1C2430] font-bold py-3 px-4 border-b border-[#E5E9EF]">Sent (Empty Shells)</th>
                                <th class="text-center text-[11px] uppercase text-[#1C2430] font-bold py-3 px-4 border-b border-[#E5E9EF]">Received (Filled / Qty)</th>
                                <th class="text-center text-[11px] uppercase text-[#1C2430] font-bold py-3 px-4 border-b border-[#E5E9EF]">Received (Empty Shells)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($stockTransfer->items as $item)
                                <tr class="border-b border-[#E5E9EF] last:border-b-0">
                                    <td class="py-3 px-4 text-[13px] font-semibold text-[#1C2430]">{{ $item->product?->name }}</td>
                                    <td class="py-3 px-4 text-[13px] text-center font-bold {{ ($stockTransfer->isVoided() || $stockTransfer->isCancelled()) ? 'line-through text-[#5B6472]' : 'text-[#0B3B70]' }}">
                                        {{ number_format($item->filled_quantity_sent) }}
                                    </td>
                                    <td class="py-3 px-4 text-[13px] text-center {{ ($stockTransfer->isVoided() || $stockTransfer->isCancelled()) && !$item->product?->isAccessory() ? 'line-through text-[#5B6472]' : 'text-[#5B6472]' }}">
                                        {{ $item->product?->isAccessory() ? '—' : number_format($item->empty_quantity_sent) }}
                                    </td>
                                    <td class="py-3 px-4 text-[13px] text-center font-semibold">
                                        @if($stockTransfer->isInTransit())
                                            <span class="{{ $stockTransfer->status_color_class }}">In Transit</span>
                                        @elseif($stockTransfer->isVoided())
                                            @if($stockTransfer->received_at)
                                                <span class="line-through text-[#5B6472]">{{ number_format($item->filled_quantity_received) }}</span>
                                            @else
                                                <span class="text-[#5B6472]">—</span>
                                            @endif
                                        @elseif($stockTransfer->isCancelled())
                                            <span class="text-[#5B6472]">—</span>
                                        @else
                                            <span class="font-bold text-[#1E8E5A]">{{ number_format($item->filled_quantity_received) }}</span>
                                        @endif
                                    </td>
                                    <td class="py-3 px-4 text-[13px] text-center">
                                        @if($item->product?->isAccessory())
                                            —
                                        @elseif($stockTransfer->isInTransit())
                                            <span class="font-semibold {{ $stockTransfer->status_color_class }}">In Transit</span>
                                        @elseif($stockTransfer->isVoided())
                                            @if($stockTransfer->received_at)
                                                <span class="line-through text-[#5B6472]">{{ number_format($item->empty_quantity_received) }}</span>
                                            @else
                                                <span class="text-[#5B6472]">—</span>
                                            @endif
                                        @elseif($stockTransfer->isCancelled())
                                            <span class="text-[#5B6472]">—</span>
                                        @else
                                            <span class="text-[#1C2430]">{{ number_format($item->empty_quantity_received) }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <!-- Transfer History Timeline -->
        <div class="bg-white border border-[#E5E9EF] rounded-[16px] p-6">
            <h3 class="font-sans text-[14.5px] font-bold text-gray-900 m-0 mb-3">Transfer History</h3>
            <div class="divide-y divide-[#E5E9EF] text-[13px]">
                <div class="py-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-1">
                    <div>
                        <span class="font-semibold text-[#1C2430]">Dispatched from {{ $stockTransfer->fromBranch?->name }}</span>
                        <span class="text-[#5B6472]">by {{ $stockTransfer->initiator?->name ?? 'Staff' }}</span>
                    </div>
                    <span class="text-[12px] text-[#5B6472]">{{ $stockTransfer->dispatched_at?->format('M d, Y h:i A') ?? $stockTransfer->created_at?->format('M d, Y h:i A') }}</span>
                </div>

                @if($stockTransfer->received_at)
                    <div class="py-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-1">
                        <div>
                            <span class="font-semibold text-[#1C2430]">Verified &amp; Received at {{ $stockTransfer->toBranch?->name }}</span>
                            <span class="text-[#5B6472]">by {{ $stockTransfer->receiver?->name ?? 'Manager' }}</span>
                        </div>
                        <span class="text-[12px] text-[#5B6472]">{{ $stockTransfer->received_at->format('M d, Y h:i A') }}</span>
                    </div>
                @endif

                @if($stockTransfer->isCancelled())
                    <div class="py-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-1">
                        <div>
                            <span class="font-semibold {{ $stockTransfer->status_color_class }}">{{ $stockTransfer->status_label }}</span>
                            <span class="text-[#5B6472]">by {{ $stockTransfer->canceller?->name ?? 'Manager' }}</span>
                            @if($stockTransfer->discrepancy_notes)
                                <div class="text-[12px] text-[#5B6472] mt-0.5">{{ $stockTransfer->discrepancy_notes }}</div>
                            @endif
                        </div>
                        <span class="text-[12px] text-[#5B6472]">{{ $stockTransfer->cancelled_at?->format('M d, Y h:i A') ?? '—' }}</span>
                    </div>
                @endif

                @if($stockTransfer->isVoided())
                    <div class="py-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-1">
                        <div>
                            <span class="font-semibold {{ $stockTransfer->status_color_class }}">{{ $stockTransfer->status_label }}</span>
                            <span class="text-[#5B6472]">by {{ $stockTransfer->voider?->name ?? 'Admin Owner' }}</span>
                            @if($stockTransfer->void_reason)
                                <div class="text-[12px] text-[#5B6472] mt-0.5">Reason: "{{ $stockTransfer->void_reason }}"</div>
                            @endif
                        </div>
                        <span class="text-[12px] text-[#5B6472]">{{ $stockTransfer->voided_at?->format('M d, Y h:i A') ?? '—' }}</span>
                    </div>
                @endif
            </div>
        </div>

        @if($stockTransfer->canBeCancelledBy(Auth::user()))
            <!-- Abort Transport Confirmation Modal -->
            <div x-show="abortModalOpen" x-cloak style="display: none;"
                 class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 print:hidden"
                 @keydown.escape.window="abortModalOpen = false">
                <div @click.away="abortModalOpen = false" class="bg-white rounded-2xl border border-[#E5E9EF] shadow-xl max-w-md w-full p-6">
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="text-[16px] font-bold text-[#B45309] m-0">Confirm Abort Transport</h3>
                        <button type="button" @click="abortModalOpen = false" class="text-[#5B6472] hover:text-[#1C2430] font-bold cursor-pointer">✕</button>
                    </div>
                    <p class="text-[13px] text-[#5B6472] mb-4 leading-relaxed">
                        Are you sure you want to abort transport <strong class="text-[#1C2430]">{{ $stockTransfer->transfer_number }}</strong>? All dispatched cylinders and items will be returned immediately to <strong class="text-[#1C2430]">{{ $stockTransfer->fromBranch?->name }}</strong>.
                    </p>
                    <form method="POST" action="{{ route('stock-transfers.cancel', $stockTransfer) }}" data-submit-once class="space-y-4">
                        @csrf
                        <div>
                            <label for="show_cancel_reason" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">
                                Reason for Aborting Transport (min. 5 characters) <span class="text-[#B5504B]">*</span>
                            </label>
                            <textarea id="show_cancel_reason"
                                      name="cancel_reason"
                                      x-model="abortReason"
                                      rows="3"
                                      required
                                      minlength="5"
                                      maxlength="500"
                                      placeholder="Explain why this in-transit shipment is being aborted..."
                                      class="w-full px-3 py-2 border border-[#E5E9EF] rounded-lg text-[13px] focus:ring-[#B45309] focus:border-[#B45309]"></textarea>
                        </div>
                        <div class="flex justify-end gap-2.5 pt-2 border-t border-[#E5E9EF]">
                            <button type="button" @click="abortModalOpen = false" class="px-4 py-2 rounded-lg text-[13px] font-semibold border border-[#E5E9EF] bg-white text-[#1C2430] hover:bg-[#F4F6F9] cursor-pointer">
                                Cancel
                            </button>
                            <button type="submit"
                                    :disabled="abortReason.trim().length < 5"
                                    :class="abortReason.trim().length < 5 ? 'opacity-50 cursor-not-allowed' : 'hover:bg-[#92400E] cursor-pointer'"
                                    class="px-4 py-2 rounded-lg text-[13px] font-bold bg-[#B45309] text-white transition-colors">
                                Confirm Abort Transport
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        @if($stockTransfer->canBeVoidedBy(Auth::user()))
            <!-- Void Stock Transfer Confirmation Modal (Owner Only) -->
            <div x-show="voidModalOpen" x-cloak style="display: none;"
                 class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 print:hidden"
                 @keydown.escape.window="voidModalOpen = false">
                <div @click.away="voidModalOpen = false" class="bg-white rounded-2xl border border-[#E5E9EF] shadow-xl max-w-md w-full p-6">
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="text-[16px] font-bold text-[#B5504B] m-0">Void Stock Transfer</h3>
                        <button type="button" @click="voidModalOpen = false" class="text-[#5B6472] hover:text-[#1C2430] font-bold cursor-pointer">✕</button>
                    </div>
                    <p class="text-[13px] text-[#5B6472] mb-4 leading-relaxed">
                        You are about to void <strong class="text-[#1C2430]">{{ $stockTransfer->transfer_number }}</strong>.
                        @if($stockTransfer->isCompleted())
                            This will deduct the received quantities from <strong class="text-[#1C2430]">{{ $stockTransfer->toBranch?->name }}</strong> and restore them to <strong class="text-[#1C2430]">{{ $stockTransfer->fromBranch?->name }}</strong>.
                        @else
                            This will restore the dispatched quantities back to <strong class="text-[#1C2430]">{{ $stockTransfer->fromBranch?->name }}</strong>.
                        @endif
                    </p>
                    <form method="POST" action="{{ route('stock-transfers.void', $stockTransfer) }}" data-submit-once class="space-y-4">
                        @csrf
                        <div>
                            <label for="show_void_reason" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">
                                Void Reason (min. 5 characters) <span class="text-[#B5504B]">*</span>
                            </label>
                            <textarea id="show_void_reason"
                                      name="void_reason"
                                      x-model="voidReason"
                                      rows="3"
                                      required
                                      minlength="5"
                                      maxlength="500"
                                      placeholder="Enter the reason for voiding this stock transfer..."
                                      class="w-full px-3 py-2 border border-[#E5E9EF] rounded-lg text-[13px] focus:ring-[#B5504B] focus:border-[#B5504B]"></textarea>
                        </div>
                        <div class="flex justify-end gap-2.5 pt-2 border-t border-[#E5E9EF]">
                            <button type="button" @click="voidModalOpen = false" class="px-4 py-2 rounded-lg text-[13px] font-semibold border border-[#E5E9EF] bg-white text-[#1C2430] hover:bg-[#F4F6F9] cursor-pointer">
                                Cancel
                            </button>
                            <button type="submit"
                                    :disabled="voidReason.trim().length < 5"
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
</x-app-layout>
