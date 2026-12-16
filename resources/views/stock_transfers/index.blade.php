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
            <div class="font-sans text-[24px] font-bold text-[#B5504B] mt-1">{{ number_format($discrepancyCount) }}</div>
            <div class="text-[11px] text-[#5B6472] mt-0.5">Received with variance</div>
        </div>
    </div>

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
                        <option value="discrepancy" @selected($statusFilter === 'discrepancy')>With Discrepancy</option>
                        <option value="cancelled" @selected($statusFilter === 'cancelled')>Cancelled</option>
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
                            <tr>
                                <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold py-3 px-4 border-b border-[#E5E9EF]">Transfer #</th>
                                <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold py-3 px-4 border-b border-[#E5E9EF]">Branch Route</th>
                                <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold py-3 px-4 border-b border-[#E5E9EF]">Items Dispatched</th>
                                <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold py-3 px-4 border-b border-[#E5E9EF]">Driver / Vehicle</th>
                                <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold py-3 px-4 border-b border-[#E5E9EF]">Dispatched</th>
                                <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold py-3 px-4 border-b border-[#E5E9EF]">Status</th>
                                <th class="border-b border-[#E5E9EF]"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($transfers as $transfer)
                                <tr class="hover:bg-[#F4F6F9] transition-colors">
                                    <td class="py-3 px-4 text-[13px] border-b border-[#E5E9EF] font-mono font-bold text-[#0B3B70] whitespace-nowrap">
                                        <a href="{{ route('stock-transfers.show', $transfer) }}" class="hover:underline">
                                            {{ $transfer->transfer_number }}
                                        </a>
                                    </td>
                                    <td class="py-3 px-4 text-[13px] border-b border-[#E5E9EF] whitespace-nowrap">
                                        <span class="font-semibold text-[#1C2430]">{{ $transfer->fromBranch?->name }}</span>
                                        <span class="text-[#5B6472] mx-1">→</span>
                                        <span class="font-bold text-[#0B3B70]">{{ $transfer->toBranch?->name }}</span>
                                    </td>
                                    <td class="py-3 px-4 text-[12.5px] border-b border-[#E5E9EF]">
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
                                    <td class="py-3 px-4 text-[12.5px] border-b border-[#E5E9EF] text-[#5B6472]">
                                        <div>{{ $transfer->driver_name ?: '—' }}</div>
                                        @if($transfer->vehicle_plate)
                                            <div class="text-[11px] font-mono text-[#1C2430] font-semibold">{{ $transfer->vehicle_plate }}</div>
                                        @endif
                                    </td>
                                    <td class="py-3 px-4 text-[12.5px] border-b border-[#E5E9EF] text-[#5B6472] whitespace-nowrap">
                                        <div>{{ $transfer->dispatched_at?->format('M d, Y h:i A') ?? $transfer->created_at?->format('M d, Y h:i A') }}</div>
                                        <div class="text-[11px]">By {{ $transfer->initiator?->name ?? 'Staff' }}</div>
                                    </td>
                                    <td class="py-3 px-4 text-[13px] border-b border-[#E5E9EF] whitespace-nowrap">
                                        @if($transfer->status === 'in_transit')
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11.5px] font-bold bg-[#FEF3C7] text-[#B45309]">
                                                In Transit
                                            </span>
                                        @elseif($transfer->status === 'completed')
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11.5px] font-bold bg-[#E5F5EC] text-[#1E8E5A]">
                                                Completed
                                            </span>
                                        @elseif($transfer->status === 'discrepancy')
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11.5px] font-bold bg-[#F7E9E8] text-[#B5504B]">
                                                Discrepancy
                                            </span>
                                        @elseif($transfer->status === 'cancelled')
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11.5px] font-bold bg-[#F4F6F9] text-[#5B6472]">
                                                Cancelled
                                            </span>
                                        @else
                                            <span class="text-[12px] font-semibold text-[#5B6472]">{{ $transfer->status_label }}</span>
                                        @endif
                                    </td>
                                    <td class="py-3 px-4 border-b border-[#E5E9EF] text-right whitespace-nowrap">
                                        @if($transfer->canBeReceivedBy(Auth::user()))
                                            <a href="{{ route('stock-transfers.show', $transfer) }}" class="inline-flex items-center px-3 py-1.5 rounded-lg text-[12px] font-bold bg-[#1E8E5A] text-white hover:bg-[#176e46] transition-colors">
                                                Verify &amp; Receive
                                            </a>
                                        @else
                                            <a href="{{ route('stock-transfers.show', $transfer) }}" class="text-[#0B3B70] font-bold text-[12px] hover:underline">
                                                View Manifest
                                            </a>
                                        @endif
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
</x-app-layout>
