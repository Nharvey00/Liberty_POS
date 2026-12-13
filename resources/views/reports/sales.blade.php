<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between w-full gap-4 print:hidden">
            <div>
                <h1 class="font-sans text-[19px] font-bold text-gray-900 m-0">Sales Report</h1>
                <div class="text-[12.5px] text-[#5B6472] mt-[2px]">Comprehensive sales revenue, 12% VAT breakdown, and discounts analysis</div>
            </div>
            <div class="flex items-center justify-end gap-2.5 shrink-0">
                <a href="{{ route('reports.sales.export', request()->query()) }}" class="inline-flex items-center gap-2 bg-[#1E8E5A] text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-[#166E46] shadow-xs cursor-pointer transition-colors no-underline">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span>Export to Excel</span>
                </a>
                <button type="button" onclick="window.print()" class="inline-flex items-center gap-2 bg-[#0B3B70] text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-[#0a2f5a] shadow-xs cursor-pointer transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    <span>Print Report</span>
                </button>
            </div>
        </div>
    </x-slot>

    <!-- Sub-Navigation Tabs -->
    <div class="flex items-center gap-1.5 bg-[#E5E9EF]/60 p-1 rounded-xl mb-6 flex-wrap self-start w-fit print:hidden">
        <a href="{{ route('reports.index') }}" class="px-3.5 py-1.5 rounded-lg text-[12.5px] font-bold whitespace-nowrap text-[#5B6472] hover:text-[#1C2430]">Overview Hub</a>
        <a href="{{ route('reports.sales') }}" class="px-3.5 py-1.5 rounded-lg text-[12.5px] font-bold whitespace-nowrap bg-white text-[#0B3B70] shadow-xs">Sales Report</a>
        <a href="{{ route('reports.inventory') }}" class="px-3.5 py-1.5 rounded-lg text-[12.5px] font-bold whitespace-nowrap text-[#5B6472] hover:text-[#1C2430]">Inventory Report</a>
        <a href="{{ route('reports.utang') }}" class="px-3.5 py-1.5 rounded-lg text-[12.5px] font-bold whitespace-nowrap text-[#5B6472] hover:text-[#1C2430]">Utang (Credit) Report</a>
        <a href="{{ route('reports.discounts') }}" class="px-3.5 py-1.5 rounded-lg text-[12.5px] font-bold whitespace-nowrap text-[#5B6472] hover:text-[#1C2430]">Discounts Summary</a>
        <a href="{{ route('audit-logs.index') }}" class="px-3.5 py-1.5 rounded-lg text-[12.5px] font-bold whitespace-nowrap text-[#5B6472] hover:text-[#1C2430]">Audit Trail</a>
    </div>

    <div class="print:p-10 print:w-full print:max-w-none print:bg-white print:m-0 print:shadow-none">
        <!-- Print Document Header -->
        <div class="hidden print:block mb-6">
            <h1 class="font-sans text-2xl font-bold text-gray-900 m-0">Sales Report</h1>
            <div class="text-xs text-gray-600 mt-1">
                Liberty POS &bull; Period: {{ \Carbon\Carbon::parse($fromDate)->format('M d, Y') }} to {{ \Carbon\Carbon::parse($toDate)->format('M d, Y') }} &bull; Printed: {{ now()->format('M d, Y h:i A') }}
            </div>
        </div>

        <!-- Filters -->
        <div x-data="liveSearch('customer_search')" class="bg-white border border-[#E5E9EF] rounded-[16px] p-6 mb-8 print:hidden">
            <form x-ref="form" method="GET" action="{{ route('reports.sales') }}" @submit.prevent="performSearch" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div>
                    <label class="block text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold mb-2">From Date</label>
                    <input type="date" name="from_date" value="{{ $fromDate }}" class="w-full border-[#E5E9EF] rounded-lg text-[13px]" @change="performSearch">
                </div>
                <div>
                    <label class="block text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold mb-2">To Date</label>
                    <input type="date" name="to_date" value="{{ $toDate }}" class="w-full border-[#E5E9EF] rounded-lg text-[13px]" @change="performSearch">
                </div>
                <div>
                    <label class="block text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold mb-2">Payment Method</label>
                    <select name="payment_method" class="w-full pl-3 pr-10 py-2 bg-white border border-[#E5E9EF] rounded-lg text-[13px] focus:ring-[#0B3B70] focus:border-[#0B3B70]" @change="performSearch">
                        <option value="all" {{ $paymentMethod == 'all' ? 'selected' : '' }}>All</option>
                        <option value="cash" {{ $paymentMethod == 'cash' ? 'selected' : '' }}>Cash</option>
                        <option value="credit" {{ $paymentMethod == 'credit' ? 'selected' : '' }}>Credit</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold mb-2">Cashier</label>
                    <select name="cashier_id" class="w-full pl-3 pr-10 py-2 bg-white border border-[#E5E9EF] rounded-lg text-[13px] focus:ring-[#0B3B70] focus:border-[#0B3B70]" @change="performSearch">
                        <option value="">All Cashiers</option>
                        @foreach($cashiers as $c)
                            <option value="{{ $c->id }}" {{ $cashierId == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="md:col-span-3">
                    <label class="block text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold mb-2">Customer Search</label>
                    <input type="text" name="customer_search" x-model="query" @input.debounce.500ms="performSearch" placeholder="Name or business..." class="w-full border-[#E5E9EF] rounded-lg text-[13px]">
                </div>
                <div class="flex items-end">
                    <button type="submit" class="w-full border border-[#E5E9EF] bg-white text-[#0B3B70] px-4 py-2 rounded-lg text-sm font-semibold hover:bg-gray-50 h-[42px]">
                        Filter
                    </button>
                </div>
            </form>
        </div>

        <div id="table-container">
        <!-- 5 KPI Summary Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 print:grid-cols-5 gap-4 print:gap-2 mb-6 print:mb-4">
            <div class="bg-white border border-[#E5E9EF] rounded-[16px] p-5 print:p-2.5 print:rounded-lg print:border print:border-gray-800">
                <p class="text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-normal">Gross Sales</p>
                <p class="font-sans text-[21px] font-bold text-[#1C2430] mt-1.5 print:text-base">₱{{ number_format($totalGrossSales, 2) }}</p>
                <p class="text-[11px] font-normal text-[#5B6472] mt-1">Before discounts</p>
            </div>
            <div class="bg-white border border-[#E5E9EF] rounded-[16px] p-5 print:p-2.5 print:rounded-lg print:border print:border-gray-800">
                <p class="text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-normal">Total Discounts</p>
                <p class="font-sans text-[21px] font-bold text-[#B5504B] mt-1.5 print:text-base">₱{{ number_format($totalDiscounts, 2) }}</p>
                <p class="text-[11px] font-normal text-[#5B6472] mt-1">Gasul discounts applied</p>
            </div>
            <div class="bg-white border border-[#E5E9EF] rounded-[16px] p-5 print:p-2.5 print:rounded-lg print:border print:border-gray-800">
                <p class="text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-normal">Net Sales (VATable)</p>
                <p class="font-sans text-[21px] font-bold text-[#1C2430] mt-1.5 print:text-base">₱{{ number_format($totalVatableSale, 2) }}</p>
                <p class="text-[11px] font-normal text-[#5B6472] mt-1">Excl. 12% BIR VAT</p>
            </div>
            <div class="bg-white border border-[#E5E9EF] rounded-[16px] p-5 print:p-2.5 print:rounded-lg print:border print:border-gray-800">
                <p class="text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-normal">12% BIR VAT (Tax)</p>
                <p class="font-sans text-[21px] font-bold text-[#0B3B70] mt-1.5 print:text-base">₱{{ number_format($totalVat, 2) }}</p>
                <span class="inline-block mt-1 px-2 py-0.5 rounded text-[10px] font-bold bg-[#E7EEF7] text-[#0B3B70]">12% Fixed — Non-Editable</span>
            </div>
            <div class="bg-white border border-[#E5E9EF] rounded-[16px] p-5 print:p-2.5 print:rounded-lg print:border print:border-gray-800">
                <p class="text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-normal">Total Payable (VAT-Inc.)</p>
                <p class="font-sans text-[21px] font-bold text-[#1E8E5A] mt-1.5 print:text-base">₱{{ number_format($totalSales, 2) }}</p>
                <p class="text-[11px] font-normal text-[#5B6472] mt-1">{{ $orderCount }} valid transactions</p>
            </div>
        </div>

        <!-- Read-Only BIR 12% VAT Breakdown & Sample Card -->
        <div class="bg-white border border-[#E5E9EF] rounded-[16px] p-6 mb-6 print:p-3 print:mb-4 print:rounded-lg print:border print:border-gray-800">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-3 mb-4 border-b border-[#E5E9EF]">
                <div class="flex items-center gap-2">
                    <svg class="w-4 h-4 text-[#0B3B70]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                    <h2 class="font-sans text-[15px] font-bold text-[#1C2430] m-0">BIR 12% VAT Breakdown (System Locked — Cannot Be Altered)</h2>
                </div>
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-[#E7EEF7] text-[#0B3B70]">Statutory {{ $birVatSample['rate_percent'] }}% VAT</span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5 print:grid-cols-2">
                <div class="p-4 rounded-xl bg-[#F8FAFC] border border-[#E5E9EF] space-y-1.5 text-[12.5px]">
                    <div class="font-bold text-[#1C2430] mb-1">12% BIR Tax Sample Computation</div>
                    <div class="flex justify-between">
                        <span class="font-normal text-[#5B6472]">Sample VAT-Inclusive Amount:</span>
                        <span class="font-bold text-[#1C2430]">₱{{ number_format($birVatSample['sample_total'], 2) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="font-normal text-[#5B6472]">Net Sales (VATable) = Total ÷ 1.12:</span>
                        <span class="font-bold text-[#1C2430]">₱{{ number_format($birVatSample['sample_net_sales'], 2) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="font-normal text-[#5B6472]">12% BIR VAT (Tax) = Total − Net Sales:</span>
                        <span class="font-bold text-[#0B3B70]">₱{{ number_format($birVatSample['sample_vat'], 2) }}</span>
                    </div>
                </div>

                <div class="p-4 rounded-xl bg-[#F8FAFC] border border-[#E5E9EF] space-y-1.5 text-[12.5px]">
                    <div class="font-bold text-[#1C2430] mb-1">Filtered Period Tax Summary ({{ \Carbon\Carbon::parse($fromDate)->format('M d, Y') }} – {{ \Carbon\Carbon::parse($toDate)->format('M d, Y') }})</div>
                    <div class="flex justify-between">
                        <span class="font-normal text-[#5B6472]">Gross Sales:</span>
                        <span class="font-bold text-[#1C2430]">₱{{ number_format($totalGrossSales, 2) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="font-normal text-[#5B6472]">Less: Discounts:</span>
                        <span class="font-bold text-[#B5504B]">−₱{{ number_format($totalDiscounts, 2) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="font-normal text-[#5B6472]">Total VAT-Inclusive Sales:</span>
                        <span class="font-bold text-[#1E8E5A]">₱{{ number_format($totalSales, 2) }}</span>
                    </div>
                    <div class="flex justify-between border-t border-dashed border-[#E5E9EF] pt-1">
                        <span class="font-normal text-[#5B6472]">Net Sales (VATable):</span>
                        <span class="font-bold text-[#1C2430]">₱{{ number_format($totalVatableSale, 2) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="font-normal text-[#5B6472]">12% BIR VAT (Tax):</span>
                        <span class="font-bold text-[#0B3B70]">₱{{ number_format($totalVat, 2) }}</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Table -->
        <div class="bg-white border border-[#E5E9EF] rounded-[16px] overflow-hidden print:border-none print:overflow-visible">
            <div class="px-6 py-4 border-b border-[#E5E9EF] bg-[#F8FAFC] flex items-center justify-between">
                <h2 class="font-sans text-[15px] font-bold text-[#1C2430] m-0">Sales Transactions Breakdown</h2>
                <span class="text-[12px] font-normal text-[#5B6472]">{{ $orderCount }} valid transaction(s)</span>
            </div>
            <div class="overflow-x-auto print:overflow-visible">
                <table class="w-full text-left print:text-[10.5px] print:border print:border-gray-800">
                    <thead class="bg-[#F8FAFC] border-b border-[#E5E9EF] print:border-b print:border-gray-800">
                        <tr class="print:border-b print:border-gray-400">
                            <th class="px-4 py-3.5 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold">Date</th>
                            <th class="px-4 py-3.5 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold">Invoice #</th>
                            <th class="px-4 py-3.5 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold">Customer</th>
                            <th class="px-4 py-3.5 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold">Cashier</th>
                            <th class="px-4 py-3.5 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold">Method</th>
                            <th class="px-4 py-3.5 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold text-right">Gross Sales</th>
                            <th class="px-4 py-3.5 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold text-right">Discount</th>
                            <th class="px-4 py-3.5 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold text-right">Net Sales (VATable)</th>
                            <th class="px-4 py-3.5 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold text-right">12% Tax (VAT)</th>
                            <th class="px-4 py-3.5 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold text-right">Total (VAT-Inc.)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E5E9EF]">
                        @forelse($orders as $order)
                            @php
                                $rowTotal = round((float) $order->total_amount, 2);
                                $rowDiscount = round((float) ($order->discount_amount ?? 0), 2);
                                $rowGross = round($rowTotal + $rowDiscount, 2);
                                $rowNetVatable = round($rowTotal / \App\Http\Controllers\ReportController::BIR_VAT_DIVISOR, 2);
                                $rowVat = round($rowTotal - $rowNetVatable, 2);
                            @endphp
                            <tr class="hover:bg-gray-50 transition-colors {{ $order->isVoided() ? 'bg-[#FFF8F8] opacity-75' : '' }} print:border-b print:border-gray-400">
                                <td class="px-4 py-3.5 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[13px] whitespace-nowrap">
                                    <div class="font-bold text-[#1C2430]">{{ ($order->transaction_date ?? $order->created_at)->format('M d, Y') }}</div>
                                    <div class="text-[11px] font-normal text-[#5B6472] print:hidden">Created: {{ $order->created_at->format('M d, Y h:i A') }}</div>
                                </td>
                                <td class="px-4 py-3.5 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[13px] text-[#1C2430] whitespace-nowrap">
                                    <span class="font-semibold">{{ $order->invoice_number }}</span>
                                    @if($order->isVoided())
                                        <span class="ml-1.5 text-[11px] font-bold text-[#B5504B]">(VOIDED)</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[13px] text-[#1C2430]">
                                    {{ $order->customer ? $order->customer->first_name . ' ' . $order->customer->last_name : 'Walk-in' }}
                                </td>
                                <td class="px-4 py-3.5 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[13px] font-normal text-[#5B6472]">{{ $order->user ? $order->user->name : '-' }}</td>
                                <td class="px-4 py-3.5 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[13px] whitespace-nowrap">
                                    <span class="text-[12.5px] font-semibold {{ strtolower($order->payment_method) === 'cash' ? 'text-[#1E8E5A]' : 'text-[#B4700A]' }}">
                                        {{ ucfirst($order->payment_method) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[13px] text-right whitespace-nowrap {{ $order->isVoided() ? 'line-through text-gray-400' : 'text-[#1C2430]' }}">₱{{ number_format($rowGross, 2) }}</td>
                                <td class="px-4 py-3.5 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[13px] text-right whitespace-nowrap {{ $order->isVoided() ? 'line-through text-gray-400' : 'text-[#B5504B]' }}">₱{{ number_format($rowDiscount, 2) }}</td>
                                <td class="px-4 py-3.5 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[13px] text-right whitespace-nowrap {{ $order->isVoided() ? 'line-through text-gray-400' : 'text-[#1C2430]' }}">₱{{ number_format($rowNetVatable, 2) }}</td>
                                <td class="px-4 py-3.5 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[13px] text-right whitespace-nowrap {{ $order->isVoided() ? 'line-through text-gray-400' : 'text-[#0B3B70]' }}">₱{{ number_format($rowVat, 2) }}</td>
                                <td class="px-4 py-3.5 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[13px] font-bold text-right whitespace-nowrap {{ $order->isVoided() ? 'line-through text-gray-400' : 'text-[#1C2430]' }}">₱{{ number_format($rowTotal, 2) }}</td>
                            </tr>
                        @empty
                            <tr class="print:border-b print:border-gray-400">
                                <td colspan="10" class="px-6 py-8 print:px-2 print:py-3 print:border-b print:border-gray-400 text-center text-[13px] font-normal text-[#5B6472]">No sales records found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr class="bg-[#F8FAFC] border-t-2 border-[#E5E9EF] print:border-t print:border-black">
                            <td colspan="5" class="px-4 py-3.5 print:px-2 print:py-1.5 text-[12.5px] font-bold text-[#1C2430] text-right uppercase tracking-wider">Valid Period Totals</td>
                            <td class="px-4 py-3.5 print:px-2 print:py-1.5 text-[13px] font-bold text-[#1C2430] text-right whitespace-nowrap">₱{{ number_format($totalGrossSales, 2) }}</td>
                            <td class="px-4 py-3.5 print:px-2 print:py-1.5 text-[13px] font-bold text-[#B5504B] text-right whitespace-nowrap">₱{{ number_format($totalDiscounts, 2) }}</td>
                            <td class="px-4 py-3.5 print:px-2 print:py-1.5 text-[13px] font-bold text-[#1C2430] text-right whitespace-nowrap">₱{{ number_format($totalVatableSale, 2) }}</td>
                            <td class="px-4 py-3.5 print:px-2 print:py-1.5 text-[13px] font-bold text-[#0B3B70] text-right whitespace-nowrap">₱{{ number_format($totalVat, 2) }}</td>
                            <td class="px-4 py-3.5 print:px-2 print:py-1.5 text-[13px] font-bold text-[#1E8E5A] text-right whitespace-nowrap">₱{{ number_format($totalSales, 2) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <div class="mt-4 px-4 py-3 bg-white border-t border-gray-200 sm:px-6 print:hidden overflow-x-auto">
                {{ $orders->links() }}
            </div>
        </div>
    </div>
    </div> <!-- Close table-container -->
    </div> <!-- Close liveSearch -->

    <style>
        @media print {
            nav, aside, header button, .print\:hidden, .no-print, button, form, input, select {
                display: none !important;
            }
            body {
                background: #ffffff !important;
                color: #000000 !important;
                font-size: 10pt !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            main {
                padding: 0 !important;
                margin: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
            }
            table {
                width: 100% !important;
                border-collapse: collapse !important;
            }
            tr {
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }
        }
    </style>
</x-app-layout>
