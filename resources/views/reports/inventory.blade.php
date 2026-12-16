<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between w-full gap-4 print:hidden">
            <div>
                <h1 class="font-sans text-[19px] font-bold text-gray-900 m-0">Inventory Report</h1>
                <div class="text-[12.5px] text-[#5B6472] mt-[2px]">Stock turnover, period receipts, deductions, and sales volume</div>
            </div>
            <div class="flex items-center justify-end shrink-0">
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
        <a href="{{ route('reports.sales') }}" class="px-3.5 py-1.5 rounded-lg text-[12.5px] font-bold whitespace-nowrap text-[#5B6472] hover:text-[#1C2430]">Sales Report</a>
        <a href="{{ route('reports.inventory') }}" class="px-3.5 py-1.5 rounded-lg text-[12.5px] font-bold whitespace-nowrap bg-white text-[#0B3B70] shadow-xs">Inventory Report</a>
        <a href="{{ route('reports.utang') }}" class="px-3.5 py-1.5 rounded-lg text-[12.5px] font-bold whitespace-nowrap text-[#5B6472] hover:text-[#1C2430]">Utang (Credit) Report</a>
        <a href="{{ route('reports.discounts') }}" class="px-3.5 py-1.5 rounded-lg text-[12.5px] font-bold whitespace-nowrap text-[#5B6472] hover:text-[#1C2430]">Discounts Summary</a>
        <a href="{{ route('audit-logs.index') }}" class="px-3.5 py-1.5 rounded-lg text-[12.5px] font-bold whitespace-nowrap text-[#5B6472] hover:text-[#1C2430]">Audit Trail</a>
    </div>

    <div class="print:p-10 print:w-full print:max-w-none print:bg-white print:m-0 print:shadow-none">
        <!-- Print Document Header -->
        <div class="hidden print:block mb-6">
            <h1 class="font-sans text-2xl font-bold text-gray-900 m-0">Inventory Report</h1>
            <div class="text-xs text-gray-600 mt-1">
                Liberty POS &bull; Period: {{ \Carbon\Carbon::parse($fromDate)->format('M d, Y') }} to {{ \Carbon\Carbon::parse($toDate)->format('M d, Y') }} &bull; Printed: {{ now()->format('M d, Y h:i A') }}
            </div>
        </div>

        <!-- Filters -->
        <div class="bg-white border border-[#E5E9EF] rounded-[16px] p-6 mb-8 print:hidden">
            <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div>
                    <label class="block text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold mb-2">From Date</label>
                    <input type="date" name="from_date" value="{{ $fromDate }}" class="w-full border-[#E5E9EF] rounded-lg text-[13px]">
                </div>
                <div>
                    <label class="block text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold mb-2">To Date</label>
                    <input type="date" name="to_date" value="{{ $toDate }}" class="w-full border-[#E5E9EF] rounded-lg text-[13px]">
                </div>
                <div>
                    <label class="block text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold mb-2">Product Search</label>
                    <input type="text" name="product_search" value="{{ $productSearch }}" placeholder="Product name..." class="w-full border-[#E5E9EF] rounded-lg text-[13px]">
                </div>
                <div class="flex items-end">
                    <button type="submit" class="w-full border border-[#E5E9EF] bg-white text-[#0B3B70] px-4 py-2 rounded-lg text-sm font-semibold hover:bg-gray-50 h-[42px]">
                        Filter
                    </button>
                </div>
            </form>
        </div>

        <!-- KPIs -->
        <div class="grid grid-cols-1 md:grid-cols-4 print:grid-cols-4 gap-6 print:gap-3 mb-8 print:mb-4">
            <div class="bg-white border border-[#E5E9EF] rounded-[16px] p-6 print:p-2.5 print:rounded-lg print:border print:border-gray-800">
                <p class="text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold">Active Products</p>
                <p class="font-sans text-2xl font-bold text-gray-900 mt-2 print:mt-1 print:text-lg">{{ $products->count() }}</p>
            </div>
            <div class="bg-white border border-[#E5E9EF] rounded-[16px] p-6 print:p-2.5 print:rounded-lg print:border print:border-gray-800">
                <p class="text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold">Total Filled Stock</p>
                <p class="font-sans text-2xl font-bold text-gray-900 mt-2 print:mt-1 print:text-lg">{{ $products->sum('stock_quantity') }}</p>
            </div>
            <div class="bg-white border border-[#E5E9EF] rounded-[16px] p-6 print:p-2.5 print:rounded-lg print:border print:border-gray-800">
                <p class="text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold">Empty Shells</p>
                <p class="font-sans text-2xl font-bold text-gray-900 mt-2 print:mt-1 print:text-lg">{{ $products->sum('empty_quantity') }}</p>
            </div>
            <div class="bg-white border border-[#E5E9EF] rounded-[16px] p-6 print:p-2.5 print:rounded-lg print:border print:border-gray-800">
                <p class="text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold">Units Sold (Period)</p>
                <p class="font-sans text-2xl font-bold text-[#1E8E5A] mt-2 print:mt-1 print:text-lg">{{ $products->sum('period_sold') }}</p>
            </div>
        </div>

        <!-- Table -->
        <div class="bg-white border border-[#E5E9EF] rounded-[16px] overflow-hidden print:border-none print:overflow-visible">
            <div class="px-6 py-4 border-b border-[#E5E9EF] bg-[#F8FAFC]">
                <h2 class="font-sans text-[15px] font-bold text-[#1C2430] m-0">Inventory Stock &amp; Movement Summary</h2>
            </div>
            <div class="overflow-x-auto print:overflow-visible">
                <table class="w-full text-left print:text-[11px] print:border print:border-gray-800">
                    <thead class="bg-[#F8FAFC] border-b border-[#E5E9EF] print:border-b print:border-gray-800">
                        <tr class="print:border-b print:border-gray-400">
                            <th class="px-6 py-4 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold">Product</th>
                            <th class="px-6 py-4 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold text-right">Price</th>
                            <th class="px-6 py-4 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold text-right">Current Stock</th>
                            <th class="px-6 py-4 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold text-right">Empty Shells</th>
                            <th class="px-6 py-4 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold text-center">Stock In (Period)</th>
                            <th class="px-6 py-4 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold text-center">Stock Out (Period)</th>
                            <th class="px-6 py-4 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold text-center">Sold (Period)</th>
                            <th class="px-6 py-4 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E5E9EF]">
                        @forelse($products as $product)
                            <tr class="hover:bg-gray-50 transition-colors {{ $product->stock_quantity <= 10 ? 'bg-red-50' : '' }} print:border-b print:border-gray-400">
                                <td class="px-6 py-4 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[13px] font-semibold text-gray-900">{{ $product->name }}</td>
                                <td class="px-6 py-4 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[13px] text-gray-900 text-right">₱{{ number_format($product->price, 2) }}</td>
                                <td class="px-6 py-4 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[13px] font-bold {{ $product->stock_quantity <= 10 ? 'text-[#B5504B]' : 'text-gray-900' }} text-right">
                                    {{ $product->stock_quantity }}
                                </td>
                                <td class="px-6 py-4 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[13px] text-gray-900 text-right">{{ $product->empty_quantity ?? 0 }}</td>
                                <td class="px-6 py-4 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[13px] text-[#1E8E5A] text-center">+{{ $product->period_in }}</td>
                                <td class="px-6 py-4 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[13px] text-[#B5504B] text-center">-{{ $product->period_out }}</td>
                                <td class="px-6 py-4 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[13px] text-gray-900 text-center">{{ $product->period_sold }}</td>
                                <td class="px-6 py-4 print:px-2 print:py-1.5 print:border-b print:border-gray-400 text-[13px] text-center">
                                    @if($product->stock_quantity <= 10)
                                        <span class="text-xs font-semibold text-[#B5504B]">
                                            Low Stock
                                        </span>
                                    @else
                                        <span class="text-xs font-semibold text-[#1E8E5A]">
                                            In Stock
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr class="print:border-b print:border-gray-400">
                                <td colspan="8" class="px-6 py-8 print:px-2 print:py-3 print:border-b print:border-gray-400 text-center text-[13px] text-gray-500">No products found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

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
