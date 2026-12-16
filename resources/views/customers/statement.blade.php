<x-app-layout>
    <x-slot name="header">
        <div class="print:hidden">
            <h1 class="font-sans text-[19px] font-bold text-gray-900 m-0">Customer Statement of Account</h1>
            <div class="text-[12.5px] font-normal text-[#5B6472] mt-[2px]">Period purchase summary and locked 12% BIR VAT breakdown for {{ $customer->business_name ?? $customer->name }}</div>
        </div>
    </x-slot>

    {{-- Action & Period Toolbar --}}
    <div class="flex flex-wrap items-center justify-between gap-3 mb-5 print:hidden max-w-4xl">
        <div class="flex items-center gap-2.5">
            <button type="button" onclick="window.print()" class="rounded-lg px-[15px] py-[8px] text-[13px] font-bold border border-[#0B3B70] bg-[#0B3B70] text-white hover:bg-[#082A52] cursor-pointer">
                🖨 Print Statement
            </button>
            <a href="{{ route('customers.show', $customer) }}" class="rounded-lg px-[15px] py-[8px] text-[13px] font-semibold border border-[#E5E9EF] bg-white text-[#0B3B70] hover:bg-[#F4F6F9]">
                ← Back to Customer Profile
            </a>
        </div>

        <form method="GET" action="{{ route('customers.soa', $customer) }}" class="flex flex-wrap items-center gap-2">
            <label for="soa_from" class="text-[12px] font-normal text-[#5B6472]">From</label>
            <input type="date" id="soa_from" name="from_date" value="{{ $fromDate }}" class="px-2.5 py-1.5 border border-[#E5E9EF] rounded-lg text-[12.5px] bg-white text-[#1C2430]">
            <label for="soa_to" class="text-[12px] font-normal text-[#5B6472]">To</label>
            <input type="date" id="soa_to" name="to_date" value="{{ $toDate }}" class="px-2.5 py-1.5 border border-[#E5E9EF] rounded-lg text-[12.5px] bg-white text-[#1C2430]">
            <button type="submit" class="px-3.5 py-1.5 rounded-lg text-[12.5px] font-bold bg-[#0B3B70] text-white hover:bg-[#082A52] cursor-pointer">Apply Period</button>
        </form>
    </div>

    {{-- Printable Customer SOA Document --}}
    <div class="bg-white border border-[#E5E9EF] rounded-[16px] p-8 max-w-4xl print:p-10 print:w-full print:max-w-none print:bg-white print:m-0 print:shadow-none print:border-none">
        {{-- Company Header --}}
        <div class="text-center mb-6 pb-4 border-b-2 border-[#0B3B70]">
            <h2 class="font-sans text-[22px] font-bold text-[#0B3B70] m-0">LIBERTY LPG</h2>
            <div class="text-[12px] font-normal text-[#5B6472] mt-1">LPG Distributor — Davao City</div>
            <div class="text-[11px] font-normal text-[#5B6472] mt-1 leading-tight">
                Owned by: Jose Maria Tionko<br>
                Lot C Blk, 11 Doña Socorro, Vicenta Village, Davao City, 8000 Davao del Sur<br>
                TIN Number:
            </div>
            <div class="text-[15px] font-bold text-[#1C2430] mt-3 uppercase tracking-wider">Statement of Account (Customer Purchase Summary)</div>
        </div>

        {{-- Billed To & Period Metadata --}}
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6 print:flex print:flex-row print:justify-between print:w-full">
            <div>
                <div class="text-[11px] uppercase tracking-[0.04em] text-[#5B6472] font-normal mb-1">Billed To</div>
                <div class="text-[15px] font-bold text-[#1C2430]">{{ $customer->name }}</div>
                @if($customer->business_name)
                    <div class="text-[12.5px] font-bold text-[#0B3B70] mt-0.5">{{ $customer->business_name }}</div>
                @endif
                <div class="text-[12px] font-normal text-[#5B6472] mt-0.5">Account Type: {{ $customer->customer_type }}</div>
                @if($customer->address)
                    <div class="text-[12px] font-normal text-[#5B6472] mt-0.5">{{ $customer->address }}</div>
                @endif
                @if($customer->phone)
                    <div class="text-[12px] font-normal text-[#5B6472] mt-0.5">{{ $customer->phone }}</div>
                @endif
                @if($customer->tin_number)
                    <div class="text-[12px] font-normal text-[#5B6472] mt-0.5">TIN: {{ $customer->tin_number }}</div>
                @endif
            </div>
            <div class="md:text-right">
                <div class="text-[11px] uppercase tracking-[0.04em] text-[#5B6472] font-normal mb-1">Statement Period</div>
                <div class="text-[13.5px] font-bold text-[#1C2430]">
                    {{ \Carbon\Carbon::parse($fromDate)->format('M d, Y') }} — {{ \Carbon\Carbon::parse($toDate)->format('M d, Y') }}
                </div>
                <div class="text-[11px] uppercase tracking-[0.04em] text-[#5B6472] font-normal mt-3 mb-1">Date Issued</div>
                <div class="text-[13px] font-bold text-[#1C2430]">{{ now()->format('M d, Y') }}</div>
                <div class="text-[11px] uppercase tracking-[0.04em] text-[#5B6472] font-normal mt-3 mb-1">Valid Transactions</div>
                <div class="text-[13px] font-bold text-[#1C2430]">{{ $orders->count() }} order(s)</div>
            </div>
        </div>

        {{-- Itemized Period Transactions Table --}}
        <div class="overflow-x-auto -mx-4 md:mx-0 px-4 md:px-0 mb-6">
            <h3 class="font-sans text-[14px] font-bold text-[#1C2430] mb-2">Itemized Purchases During Statement Period</h3>
            <table class="w-full border-collapse print:w-full print:border print:border-black">
                <thead>
                    <tr class="bg-[#F8FAFC] print:border-b print:border-gray-400">
                        <th class="text-left text-[11px] uppercase tracking-[0.02em] text-[#1C2430] font-bold py-2.5 px-3 border border-[#E5E9EF] whitespace-nowrap">Date Bought</th>
                        <th class="text-left text-[11px] uppercase tracking-[0.02em] text-[#1C2430] font-bold py-2.5 px-3 border border-[#E5E9EF] whitespace-nowrap">Invoice #</th>
                        <th class="text-left text-[11px] uppercase tracking-[0.02em] text-[#1C2430] font-bold py-2.5 px-3 border border-[#E5E9EF]">Items Purchased</th>
                        <th class="text-left text-[11px] uppercase tracking-[0.02em] text-[#1C2430] font-bold py-2.5 px-3 border border-[#E5E9EF] whitespace-nowrap">Method</th>
                        <th class="text-right text-[11px] uppercase tracking-[0.02em] text-[#1C2430] font-bold py-2.5 px-3 border border-[#E5E9EF] whitespace-nowrap">Gross Sales</th>
                        <th class="text-right text-[11px] uppercase tracking-[0.02em] text-[#1C2430] font-bold py-2.5 px-3 border border-[#E5E9EF] whitespace-nowrap">Discount</th>
                        <th class="text-right text-[11px] uppercase tracking-[0.02em] text-[#1C2430] font-bold py-2.5 px-3 border border-[#E5E9EF] whitespace-nowrap">Net (VATable)</th>
                        <th class="text-right text-[11px] uppercase tracking-[0.02em] text-[#1C2430] font-bold py-2.5 px-3 border border-[#E5E9EF] whitespace-nowrap">12% VAT</th>
                        <th class="text-right text-[11px] uppercase tracking-[0.02em] text-[#1C2430] font-bold py-2.5 px-3 border border-[#E5E9EF] whitespace-nowrap">Total Payable</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($orders as $order)
                        @php
                            $rowTotal = (float) $order->total_amount;
                            $rowDisc = (float) ($order->discount_amount ?? 0);
                            $rowGross = round($rowTotal + $rowDisc, 2);
                            $rowNet = round($rowTotal / \App\Http\Controllers\ReportController::BIR_VAT_DIVISOR, 2);
                            $rowVat = round($rowTotal - $rowNet, 2);
                        @endphp
                        <tr class="print:border-b print:border-gray-400">
                            <td class="py-2.5 px-3 text-[12px] border border-[#E5E9EF] whitespace-nowrap align-top">
                                <div class="font-bold text-[#1C2430]">{{ ($order->transaction_date ?? $order->created_at)->format('M d, Y') }}</div>
                                <div class="text-[10.5px] font-normal text-[#5B6472] print:hidden">Created: {{ $order->created_at->format('M d, Y h:i A') }}</div>
                            </td>
                            <td class="py-2.5 px-3 text-[12px] border border-[#E5E9EF] font-bold text-[#0B3B70] whitespace-nowrap align-top">
                                {{ $order->invoice_number ?? ('OR-' . str_pad($order->id, 6, '0', STR_PAD_LEFT)) }}
                            </td>
                            <td class="py-2.5 px-3 text-[12px] border border-[#E5E9EF] align-top">
                                @foreach($order->items as $item)
                                    <div>
                                        <span class="font-bold text-[#1C2430]">{{ $item->quantity }}x</span>
                                        <span class="font-normal text-[#1C2430]">{{ $item->product?->name ?? 'Deleted Product' }}</span>
                                    </div>
                                @endforeach
                            </td>
                            <td class="py-2.5 px-3 text-[12px] border border-[#E5E9EF] whitespace-nowrap align-top">
                                <span class="font-semibold {{ strcasecmp($order->payment_method, 'Credit') === 0 ? 'text-[#B4700A]' : 'text-[#1E8E5A]' }}">
                                    {{ ucfirst($order->payment_method) }}
                                </span>
                            </td>
                            <td class="py-2.5 px-3 text-[12px] border border-[#E5E9EF] text-right font-normal text-[#1C2430] whitespace-nowrap align-top">₱{{ number_format($rowGross, 2) }}</td>
                            <td class="py-2.5 px-3 text-[12px] border border-[#E5E9EF] text-right font-normal text-[#B5504B] whitespace-nowrap align-top">
                                {{ $rowDisc > 0 ? '-₱' . number_format($rowDisc, 2) : '₱0.00' }}
                            </td>
                            <td class="py-2.5 px-3 text-[12px] border border-[#E5E9EF] text-right font-normal text-[#1C2430] whitespace-nowrap align-top">₱{{ number_format($rowNet, 2) }}</td>
                            <td class="py-2.5 px-3 text-[12px] border border-[#E5E9EF] text-right font-normal text-[#5B6472] whitespace-nowrap align-top">₱{{ number_format($rowVat, 2) }}</td>
                            <td class="py-2.5 px-3 text-[12px] border border-[#E5E9EF] text-right font-bold text-[#1C2430] whitespace-nowrap align-top">₱{{ number_format($rowTotal, 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="py-6 text-center text-[12.5px] font-normal text-[#5B6472] border border-[#E5E9EF]">
                                No valid purchases recorded for this customer during this period.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr class="bg-[#F8FAFC] print:border-t print:border-black">
                        <td colspan="4" class="py-2.5 px-3 text-[12px] font-bold text-[#1C2430] border border-[#E5E9EF] text-right">Period Totals</td>
                        <td class="py-2.5 px-3 text-[12px] font-bold text-[#1C2430] border border-[#E5E9EF] text-right whitespace-nowrap">₱{{ number_format($grossSales, 2) }}</td>
                        <td class="py-2.5 px-3 text-[12px] font-bold text-[#B5504B] border border-[#E5E9EF] text-right whitespace-nowrap">-₱{{ number_format($totalDiscounts, 2) }}</td>
                        <td class="py-2.5 px-3 text-[12px] font-bold text-[#1C2430] border border-[#E5E9EF] text-right whitespace-nowrap">₱{{ number_format($netVatableSales, 2) }}</td>
                        <td class="py-2.5 px-3 text-[12px] font-bold text-[#1C2430] border border-[#E5E9EF] text-right whitespace-nowrap">₱{{ number_format($vatAmount, 2) }}</td>
                        <td class="py-2.5 px-3 text-[12px] font-bold text-[#0B3B70] border border-[#E5E9EF] text-right whitespace-nowrap">₱{{ number_format($totalPayable, 2) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>

        {{-- Summary & Locked 12% BIR Tax Box --}}
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 items-start">
            <div class="p-4 rounded-xl bg-[#F8FAFC] border border-[#E5E9EF] text-[12.5px] space-y-1.5">
                <div class="font-bold text-[#1C2430] mb-1">Period Payment &amp; Tax Breakdown (12% BIR VAT — Locked)</div>
                <div class="flex justify-between"><span class="font-normal text-[#5B6472]">Gross Sales (Before Discounts):</span><span class="font-bold text-[#1C2430]">₱{{ number_format($grossSales, 2) }}</span></div>
                <div class="flex justify-between"><span class="font-normal text-[#5B6472]">Less: Discounts Applied:</span><span class="font-bold text-[#B5504B]">-₱{{ number_format($totalDiscounts, 2) }}</span></div>
                <div class="flex justify-between border-t border-dashed border-[#E5E9EF] pt-1.5"><span class="font-normal text-[#5B6472]">Net Sales (VATable, Excl. 12% VAT):</span><span class="font-bold text-[#1C2430]">₱{{ number_format($netVatableSales, 2) }}</span></div>
                <div class="flex justify-between"><span class="font-normal text-[#5B6472]">12% BIR VAT (Fixed — Non-Editable):</span><span class="font-bold text-[#1C2430]">₱{{ number_format($vatAmount, 2) }}</span></div>
                <div class="flex justify-between border-t border-dashed border-[#E5E9EF] pt-1.5"><span class="font-normal text-[#5B6472]">Cash Paid Total:</span><span class="font-bold text-[#1E8E5A]">₱{{ number_format($cashPaidTotal, 2) }}</span></div>
                <div class="flex justify-between"><span class="font-normal text-[#5B6472]">Credit Charged Total:</span><span class="font-bold text-[#B4700A]">₱{{ number_format($creditChargedTotal, 2) }}</span></div>
            </div>

            <div class="border-2 border-[#0B3B70] rounded-xl p-5 text-right bg-white space-y-3">
                <div>
                    <div class="text-[11px] uppercase tracking-[0.04em] text-[#5B6472] font-normal">Total Period Purchases (VAT-Inc.)</div>
                    <div class="text-[24px] font-extrabold text-[#0B3B70]">₱{{ number_format($totalPayable, 2) }}</div>
                </div>
                @if($customer->creditAccount)
                    <div class="pt-3 border-t border-dashed border-[#E5E9EF]">
                        <div class="text-[11px] uppercase tracking-[0.04em] text-[#5B6472] font-normal">Current Credit (Utang) Balance</div>
                        <div class="text-[20px] font-extrabold {{ $creditRemainingBalance > 0 ? 'text-[#B5504B]' : 'text-[#1E8E5A]' }}">
                            ₱{{ number_format($creditRemainingBalance, 2) }}
                        </div>
                    </div>
                @endif
            </div>
        </div>

        <div class="mt-8 pt-4 border-t border-[#E5E9EF] text-center text-[11px] font-normal text-[#5B6472]">
            This is a system-generated Statement of Account. 12% BIR VAT is fixed by system policy.
        </div>
    </div>

    <style>
        @media print {
            nav, aside, header, header button, .print\:hidden, .no-print, button, form, input, select {
                display: none !important;
            }
            body { background: #ffffff !important; color: #000000 !important; font-size: 10.5pt !important; margin: 0 !important; padding: 0 !important; }
            main { padding: 0 !important; margin: 0 !important; width: 100% !important; max-width: 100% !important; }
            table { width: 100% !important; border-collapse: collapse !important; border: 1.5px solid #000000 !important; }
            th, td { border: 1px solid #000000 !important; color: #000000 !important; }
            tr { page-break-inside: avoid !important; break-inside: avoid !important; }
        }
    </style>
</x-app-layout>
