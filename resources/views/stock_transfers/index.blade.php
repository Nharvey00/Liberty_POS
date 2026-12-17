<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <h1 class="font-sans text-[19px] font-bold text-gray-900 m-0">Inter-Branch Stock Transfers</h1>
                <div class="text-[12.5px] text-[#5B6472] mt-[2px]">
                    Dispatch and receive LPG tanks &amp; items across Liberty, Bangkal, and Catalunan Grande
                </div>
            </div>
            @if(isset($activeBranch) && $activeBranch)
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[12px] font-bold bg-[#E7EEF7] text-[#0B3B70] border border-[#C6DDF7] self-start sm:self-auto">
                    Viewing: {{ $activeBranch->name }} ({{ $activeBranch->code }})
                </span>
            @else
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[12px] font-bold bg-[#EEF2FF] text-[#3730A3] border border-[#C7D2FE] self-start sm:self-auto">
                    Viewing: All Branches
                </span>
            @endif
        </div>
    </x-slot>

    @if (session('success'))
        <div class="mb-4 bg-[#E5F5EC] border border-[#1E8E5A] text-[#1E8E5A] px-4 py-3 rounded-lg text-[13px] font-semibold">
            {{ session('success') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-4 bg-[#F7E9E8] border border-[#B5504B] text-[#B5504B] px-4 py-3 rounded-lg text-[13px] font-semibold">
            <ul class="list-disc pl-4 space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- KPI Summary Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
        <div class="bg-white border border-[#E5E9EF] rounded-[16px] p-4">
            <div class="text-[11.5px] font-semibold text-[#5B6472]">Currently In Transit</div>
            <div class="font-sans text-[24px] font-bold text-[#B4700A] mt-1">{{ number_format($inTransitCount) }}</div>
            <div class="text-[11px] text-[#5B6472] mt-0.5">Active road deliveries</div>
        </div>
        <div class="bg-white border border-[#E5E9EF] rounded-[16px] p-4">
            <div class="text-[11.5px] font-semibold text-[#5B6472]">Awaiting Receipt</div>
            <div class="font-sans text-[24px] font-bold text-[#0B3B70] mt-1">{{ number_format($incomingToReceiveCount) }}</div>
            <div class="text-[11px] text-[#5B6472] mt-0.5">{{ isset($activeBranch) && $activeBranch ? 'Heading to ' . $activeBranch->name : 'Across all branches' }}</div>
        </div>
        <div class="bg-white border border-[#E5E9EF] rounded-[16px] p-4">
            <div class="text-[11.5px] font-semibold text-[#5B6472]">Completed Transfers</div>
            <div class="font-sans text-[24px] font-bold text-[#1E8E5A] mt-1">{{ number_format($completedCount) }}</div>
            <div class="text-[11px] text-[#5B6472] mt-0.5">Verified in full</div>
        </div>
        <div class="bg-white border border-[#E5E9EF] rounded-[16px] p-4">
            <div class="text-[11.5px] font-semibold text-[#5B6472]">Discrepancies Logged</div>
            <div class="font-sans text-[24px] font-bold text-[#C2410C] mt-1">{{ number_format($discrepancyCount) }}</div>
            <div class="text-[11px] text-[#5B6472] mt-0.5">Received with variance</div>
        </div>
    </div>

    <div x-data="stockTransferListActions()">
        <div x-data="liveSearch()" class="flex flex-col gap-4">
            <!-- Inventory Sub-Tabs & Toolbar -->
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <div class="flex items-center gap-1.5 bg-[#E5E9EF]/60 p-1 rounded-xl flex-wrap">
                    <a href="{{ route('products.index') }}" class="px-3.5 py-1.5 rounded-lg text-[12.5px] font-bold text-[#5B6472] hover:text-[#1C2430] transition-colors">
                        Products Catalog
                    </a>
                    <a href="{{ route('stock-transfers.index') }}" class="px-3.5 py-1.5 rounded-lg text-[12.5px] font-bold bg-white text-[#0B3B70] shadow-xs transition-colors">
                        Stock Transfers
                    </a>
                    <a href="{{ route('stock-ins.index') }}" class="px-3.5 py-1.5 rounded-lg text-[12.5px] font-bold text-[#5B6472] hover:text-[#1C2430] transition-colors">
                        Stock In History
                    </a>
                    <a href="{{ route('stock-outs.index') }}" class="px-3.5 py-1.5 rounded-lg text-[12.5px] font-bold text-[#5B6472] hover:text-[#1C2430] transition-colors">
                        Stock Out History
                    </a>
                </div>

                <div class="flex items-center gap-2.5 flex-wrap">
                    <form x-ref="form" method="GET" action="{{ route('stock-transfers.index') }}" @submit.prevent="performSearch" class="flex items-center gap-2 flex-wrap">
                        <div class="flex items-center gap-2 bg-white border border-[#E5E9EF] rounded-lg px-3 py-2 min-w-[230px]">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#5B6472" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
                            <input type="text" name="search" x-model="query" @input.debounce.500ms="performSearch" placeholder="Search transfer #, branch, driver..." class="border-none outline-none font-inherit w-full bg-transparent p-0 focus:ring-0 text-[13px]" autocomplete="off">
                            <button type="button" x-show="query.length > 0" @click="query = ''; performSearch()" class="text-[#5B6472] hover:text-[#1C2430] text-[11px]" style="display: none;">✕</button>
                        </div>
                        <select name="status" @change="performSearch()" class="bg-white border border-[#E5E9EF] rounded-lg pl-3 pr-8 py-2 text-[13px] font-semibold text-[#1C2430] focus:ring-[#0B3B70] focus:border-[#0B3B70]">
                            <option value="all" @selected($statusFilter === 'all')>All Statuses</option>
                            <option value="in_transit" @selected($statusFilter === 'in_transit')>In Transit</option>
                            <option value="completed" @selected($statusFilter === 'completed')>Completed</option>
                            <option value="discrepancy" @selected($statusFilter === 'discrepancy')>Discrepancy</option>
                            <option value="cancelled" @selected($statusFilter === 'cancelled')>Aborted</option>
                            <option value="voided" @selected($statusFilter === 'voided')>Voided</option>
                        </select>
                    </form>

                    <a href="{{ route('stock-transfers.create') }}" class="rounded-lg px-[15px] py-[8px] text-[13px] font-semibold border border-[#0B3B70] bg-[#0B3B70] text-white hover:bg-[#082A52] whitespace-nowrap">
                        + Dispatch Stock Transfer
                    </a>
                </div>
            </div>

            <!-- Transfers Table -->
            <div id="table-container">
                <div class="bg-white border border-[#E5E9EF] rounded-[16px] overflow-hidden">
                    <div class="overflow-x-auto -mx-4 md:mx-0 px-4 md:px-0">
                        <table class="w-full border-collapse">
                            <thead>
                                <tr class="bg-[#F8FAFC]">
                                    <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold py-3 px-4 border-b border-[#E5E9EF]">Transfer #</th>
                                    <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold py-3 px-4 border-b border-[#E5E9EF]">Branch Route</th>
                                    <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold py-3 px-4 border-b border-[#E5E9EF]">Items Dispatched</th>
                                    <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold py-3 px-4 border-b border-[#E5E9EF]">Driver / Vehicle</th>
                                    <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold py-3 px-4 border-b border-[#E5E9EF]">Dispatched</th>
                                    <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold py-3 px-4 border-b border-[#E5E9EF]">Status</th>
                                    <th class="whitespace-nowrap text-right text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold py-3 px-4 border-b border-[#E5E9EF]">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($transfers as $transfer)
                                    <tr class="hover:bg-[#F4F6F9] transition-colors {{ ($transfer->isVoided() || $transfer->isCancelled()) ? 'bg-[#FFFDFD]' : '' }}">
                                        <td class="py-3 px-4 text-[13px] border-b border-[#E5E9EF] font-mono font-bold text-[#0B3B70] whitespace-nowrap align-top">
                                            <a href="{{ route('stock-transfers.show', $transfer) }}" class="hover:underline">
                                                {{ $transfer->transfer_number }}
                                            </a>
                                        </td>
                                        <td class="py-3 px-4 text-[13px] border-b border-[#E5E9EF] whitespace-nowrap align-top">
                                            <span class="font-semibold text-[#1C2430]">{{ $transfer->fromBranch?->name }}</span>
                                            <span class="text-[#5B6472] mx-1">→</span>
                                            <span class="font-bold text-[#0B3B70]">{{ $transfer->toBranch?->name }}</span>
                                        </td>
                                        <td class="py-3 px-4 text-[12.5px] border-b border-[#E5E9EF] align-top">
                                            <div class="space-y-0.5">
                                                @foreach($transfer->items->take(2) as $tItem)
                                                    <div>
                                                        <span class="font-semibold text-[#1C2430]">{{ $tItem->product?->name }}:</span>
                                                        @if($tItem->filled_quantity_sent > 0)
                                                            <span class="text-[#1E8E5A] font-bold">{{ $tItem->filled_quantity_sent }} {{ $tItem->product?->isAccessory() ? 'pcs' : 'Filled' }}</span>
                                                        @endif
                                                        @if($tItem->empty_quantity_sent > 0)
                                                            <span class="text-[#5B6472] font-semibold">{{ $tItem->filled_quantity_sent > 0 ? '· ' : '' }}{{ $tItem->empty_quantity_sent }} Empty</span>
                                                        @endif
                                                    </div>
                                                @endforeach
                                                @if($transfer->items->count() > 2)
                                                    <div class="text-[11px] text-[#5B6472]">+{{ $transfer->items->count() - 2 }} more item(s)</div>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="py-3 px-4 text-[12.5px] border-b border-[#E5E9EF] text-[#5B6472] align-top">
                                            <div>{{ $transfer->driver_name ?: '—' }}</div>
                                            @if($transfer->vehicle_plate)
                                                <div class="text-[11px] font-mono text-[#1C2430] font-semibold">{{ $transfer->vehicle_plate }}</div>
                                            @endif
                                        </td>
                                        <td class="py-3 px-4 text-[12.5px] border-b border-[#E5E9EF] text-[#5B6472] whitespace-nowrap align-top">
                                            <div>{{ $transfer->dispatched_at?->format('M d, Y h:i A') ?? $transfer->created_at?->format('M d, Y h:i A') }}</div>
                                            <div class="text-[11px]">By {{ $transfer->initiator?->name ?? 'Staff' }}</div>
                                        </td>
                                        <td class="py-3 px-4 text-[13px] border-b border-[#E5E9EF] whitespace-nowrap align-top">
                                            <span class="text-[12.5px] font-semibold {{ $transfer->status_color_class }}">
                                                {{ $transfer->status_label }}
                                            </span>
                                            @if($transfer->isVoided())
                                                <div class="text-[11px] text-[#5B6472] mt-0.5">
                                                    By {{ $transfer->voider?->name ?? 'Admin Owner' }}
                                                    @if($transfer->voided_at)
                                                        · {{ $transfer->voided_at->format('M d, Y h:i A') }}
                                                    @endif
                                                </div>
                                                @if($transfer->void_reason)
                                                    <div class="text-[11px] text-[#5B6472] italic mt-0.5 max-w-[210px] truncate" title="{{ $transfer->void_reason }}">
                                                        "{{ $transfer->void_reason }}"
                                                    </div>
                                                @endif
                                            @elseif($transfer->isCancelled())
                                                <div class="text-[11px] text-[#5B6472] mt-0.5">
                                                    By {{ $transfer->canceller?->name ?? 'Manager' }}
                                                    @if($transfer->cancelled_at)
                                                        · {{ $transfer->cancelled_at->format('M d, Y h:i A') }}
                                                    @endif
                                                </div>
                                            @endif
                                        </td>
                                        <td class="py-3 px-4 border-b border-[#E5E9EF] text-right whitespace-nowrap align-top">
                                            <div class="inline-flex items-center justify-end gap-2 flex-wrap">
                                                <a href="{{ route('stock-transfers.show', $transfer) }}"
                                                   class="px-2.5 py-1 rounded-lg text-[12px] font-bold border border-[#E5E9EF] bg-white text-[#0B3B70] hover:bg-[#F4F6F9] transition-colors">
                                                    View
                                                </a>

                                                @if($transfer->canBeReceivedBy(Auth::user()))
                                                    <a href="{{ route('stock-transfers.show', $transfer) }}#verify-transfer-section"
                                                       class="px-2.5 py-1 rounded-lg text-[12px] font-bold bg-[#1E8E5A] text-white hover:bg-[#176e46] transition-colors">
                                                        Verify
                                                    </a>
                                                @endif

                                                @if($transfer->canBeCancelledBy(Auth::user()))
                                                    <button type="button"
                                                            @click="openAbortModal(@js($transfer->transfer_number), @js($transfer->fromBranch?->name ?? 'Source Branch'), @js(route('stock-transfers.cancel', $transfer)))"
                                                            class="px-2.5 py-1 rounded-lg text-[12px] font-bold bg-[#FFFBEB] text-[#B45309] border border-[#FDE68A] hover:bg-[#FEF3C7] transition-colors cursor-pointer">
                                                        Abort Transport
                                                    </button>
                                                @endif

                                                @if($transfer->canBeVoidedBy(Auth::user()))
                                                    <button type="button"
                                                            @click="openVoidModal(@js($transfer->transfer_number), @js($transfer->fromBranch?->name ?? 'Source Branch'), @js($transfer->toBranch?->name ?? 'Destination Branch'), @js($transfer->isCompleted()), @js(route('stock-transfers.void', $transfer)))"
                                                            class="px-2.5 py-1 rounded-lg text-[12px] font-bold bg-[#F7E9E8] text-[#B5504B] border border-[#B5504B]/20 hover:bg-[#B5504B] hover:text-white transition-colors cursor-pointer">
                                                        Void
                                                    </button>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="py-10 text-center text-[13px] text-[#5B6472]">
                                            No inter-branch stock transfers recorded yet. Click <strong>+ Dispatch Stock Transfer</strong> to send stock to another branch.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-4 px-4 py-3 bg-white border-t border-gray-200 sm:px-6 print:hidden overflow-x-auto">
                        {{ $transfers->links() }}
                    </div>
                </div>
            </div>
        </div>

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
                    Are you sure you want to abort transport <strong class="text-[#1C2430]" x-text="abortTargetRef"></strong>? All dispatched cylinders and items will be returned immediately to <strong class="text-[#1C2430]" x-text="abortFromBranch"></strong>.
                </p>
                <form method="POST" :action="abortActionUrl" data-submit-once class="space-y-4">
                    @csrf
                    <input type="hidden" name="redirect_to" value="index">
                    <div>
                        <label for="index_cancel_reason" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">
                            Reason for Aborting Transport (min. 5 characters) <span class="text-[#B5504B]">*</span>
                        </label>
                        <textarea id="index_cancel_reason"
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

        @if(Auth::user()?->isOwner())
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
                        You are about to void <strong class="text-[#1C2430]" x-text="voidTargetRef"></strong>.
                        <template x-if="voidWasCompleted">
                            <span>This will deduct the received quantities from <strong class="text-[#1C2430]" x-text="voidToBranch"></strong> and restore them to <strong class="text-[#1C2430]" x-text="voidFromBranch"></strong>.</span>
                        </template>
                        <template x-if="!voidWasCompleted">
                            <span>This will restore the dispatched quantities back to <strong class="text-[#1C2430]" x-text="voidFromBranch"></strong>.</span>
                        </template>
                    </p>
                    <form method="POST" :action="voidActionUrl" data-submit-once class="space-y-4">
                        @csrf
                        <input type="hidden" name="redirect_to" value="index">
                        <div>
                            <label for="index_void_reason" class="block text-[11.5px] font-semibold text-[#5B6472] mb-1.5">
                                Void Reason (min. 5 characters) <span class="text-[#B5504B]">*</span>
                            </label>
                            <textarea id="index_void_reason"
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

    <script>
        function stockTransferListActions() {
            return {
                abortModalOpen: false,
                abortTargetRef: '',
                abortFromBranch: '',
                abortActionUrl: '',
                abortReason: '',

                voidModalOpen: false,
                voidTargetRef: '',
                voidFromBranch: '',
                voidToBranch: '',
                voidWasCompleted: false,
                voidActionUrl: '',
                voidReason: '',

                openAbortModal(ref, fromBranch, url) {
                    this.abortTargetRef = ref;
                    this.abortFromBranch = fromBranch;
                    this.abortActionUrl = url;
                    this.abortReason = '';
                    this.abortModalOpen = true;
                },

                openVoidModal(ref, fromBranch, toBranch, wasCompleted, url) {
                    this.voidTargetRef = ref;
                    this.voidFromBranch = fromBranch;
                    this.voidToBranch = toBranch;
                    this.voidWasCompleted = Boolean(wasCompleted);
                    this.voidActionUrl = url;
                    this.voidReason = '';
                    this.voidModalOpen = true;
                }
            };
        }
    </script>
</x-app-layout>
