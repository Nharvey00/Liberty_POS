<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <h1 class="font-sans text-[19px] font-bold text-gray-900 m-0">Inventory Catalog</h1>
                <div class="text-[12.5px] text-[#5B6472] mt-[2px]">Manage LPG tanks, refills, and accessories</div>
            </div>
            @if(isset($activeBranch) && $activeBranch)
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[12px] font-bold bg-[#E7EEF7] text-[#0B3B70] border border-[#C6DDF7] self-start sm:self-auto">
                    Branch Stock: {{ $activeBranch->name }} ({{ $activeBranch->code }})
                </span>
            @elseif(!empty($isConsolidated))
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[12px] font-bold bg-[#EEF2FF] text-[#3730A3] border border-[#C7D2FE] self-start sm:self-auto">
                    All Branches (Consolidated Totals)
                </span>
            @endif
        </div>
    </x-slot>
    <div x-data="{ showDeleteModal: false, deleteAction: '' }">

    @if (session('success'))
        <div class="mb-4 bg-[#E5F5EC] border border-[#1E8E5A] text-[#1E8E5A] px-4 py-3 rounded-lg text-[13px] font-semibold">
            {{ session('success') }}
        </div>
    @endif

    <!-- Inventory Sub-Tabs & Action Toolbar -->
    <div x-data="liveSearch()" class="flex flex-col gap-4">
    <div class="flex flex-wrap items-center justify-between mb-1 gap-2 md:gap-4">
        @if(Auth::user()->isManagerOrOwner())
            <!-- Sub-Tabs -->
            <div class="flex flex-wrap gap-2 md:gap-4 items-center bg-[#E5E9EF]/60 p-1 rounded-xl">
                <a href="{{ route('products.index') }}" class="px-3.5 py-1.5 rounded-lg text-[12.5px] font-bold whitespace-nowrap {{ request('status') !== 'deleted' ? 'bg-white text-[#0B3B70] shadow-xs' : 'text-[#5B6472] hover:text-[#1C2430]' }} transition-colors">
                    Products Catalog
                </a>
                <a href="{{ route('stock-transfers.index') }}" class="px-3.5 py-1.5 rounded-lg text-[12.5px] font-bold whitespace-nowrap text-[#5B6472] hover:text-[#1C2430] transition-colors">
                    Stock Transfers
                </a>
                <a href="{{ route('stock-ins.index') }}" class="px-3.5 py-1.5 rounded-lg text-[12.5px] font-bold whitespace-nowrap text-[#5B6472] hover:text-[#1C2430] transition-colors">
                    Stock In History
                </a>
                <a href="{{ route('stock-outs.index') }}" class="px-3.5 py-1.5 rounded-lg text-[12.5px] font-bold whitespace-nowrap text-[#5B6472] hover:text-[#1C2430] transition-colors">
                    Stock Out History
                </a>
                <a href="{{ route('inventory-movements.index') }}" class="px-3.5 py-1.5 rounded-lg text-[12.5px] font-bold whitespace-nowrap text-[#5B6472] hover:text-[#1C2430] transition-colors">
                    Inventory Ledger
                </a>
                @if(auth()->user()?->isOwner())
                    <a href="{{ route('products.index', ['status' => 'deleted']) }}" class="px-3.5 py-1.5 rounded-lg text-[12.5px] font-bold whitespace-nowrap {{ request('status') === 'deleted' ? 'bg-white text-[#0B3B70] shadow-xs' : 'text-[#5B6472] hover:text-[#1C2430]' }} transition-colors">
                        Deleted Products
                    </a>
                @endif
            </div>
        @else
            <div></div>
        @endif

        <div class="flex items-center gap-2.5 flex-wrap">
            <form x-ref="form" method="GET" action="{{ route('products.index') }}" @submit.prevent="performSearch" class="relative flex items-center gap-2 min-w-[240px]">
                <div class="flex items-center gap-2 bg-white border border-[#E5E9EF] rounded-lg px-3 py-2 w-full">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#5B6472" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
                    <input type="text" name="search" x-model="query" @input.debounce.500ms="performSearch" placeholder="Search product name..." class="border-none outline-none font-inherit w-full bg-transparent p-0 focus:ring-0 text-[13px]" autocomplete="off">
                    <button type="button" x-show="query.length > 0" @click="query = ''; performSearch()" class="text-[#5B6472] hover:text-[#1C2430] text-[11px]" style="display: none;">✕</button>
                    @if(request('status'))
                        <input type="hidden" name="status" value="{{ request('status') }}">
                    @endif
                </div>
            </form>

            @if(Auth::user()->isManagerOrOwner())
                <a href="{{ route('stock-transfers.create') }}" class="rounded-lg px-[15px] py-[8px] text-[13px] font-semibold border border-[#E5E9EF] bg-white text-[#0B3B70] hover:bg-[#F4F6F9] whitespace-nowrap">⇄ Transfer</a>
                <a href="{{ route('stock-outs.create') }}" class="rounded-lg px-[15px] py-[8px] text-[13px] font-semibold border border-[#E5E9EF] bg-white text-[#0B3B70] hover:bg-[#F4F6F9]">↓ Stock Out</a>
                <a href="{{ route('stock-ins.create') }}" class="rounded-lg px-[15px] py-[8px] text-[13px] font-semibold border border-[#E5E9EF] bg-white text-[#0B3B70] hover:bg-[#F4F6F9]">↑ Stock In</a>
                <a href="{{ route('products.create') }}" class="rounded-lg px-[15px] py-[8px] text-[13px] font-semibold border border-[#0B3B70] bg-[#0B3B70] text-white hover:bg-[#082A52] whitespace-nowrap">+ Add Product</a>
            @endif
        </div>
    </div>

    <!-- Data Tables Container -->
    <div id="table-container" class="flex flex-col gap-6">
        <!-- Table 1: LPG Tank Inventory -->
        <div class="bg-white border border-[#E5E9EF] rounded-[16px] overflow-hidden">
            <div class="px-5 py-4 border-b border-[#E5E9EF] bg-[#F8FAFC] flex items-center justify-between gap-3">
                <div>
                    <h2 class="font-sans text-[15px] font-bold text-[#0B3B70] m-0">LPG Tank Inventory</h2>
                    <p class="text-[12px] text-[#5B6472] mt-0.5 m-0">Gas cylinders, refill pricing, filled stock, and empty shell counts</p>
                </div>
                <span class="px-2.5 py-1 rounded-full text-[11.5px] font-bold bg-[#E7EEF7] text-[#0B3B70]">
                    {{ $tankProducts->total() }} {{ Str::plural('Tank Type', $tankProducts->total()) }}
                </span>
            </div>
            <div class="overflow-x-auto -mx-4 md:mx-0 px-4 md:px-0">
                <table class="w-full border-collapse">
                    <thead>
                        <tr>
                            <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold py-3 px-4 border-b border-[#E5E9EF]">Product Name</th>
                            <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold py-3 px-4 border-b border-[#E5E9EF]">Refill Price</th>
                            <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold py-3 px-4 border-b border-[#E5E9EF]">Capacity (kg)</th>
                            <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold py-3 px-4 border-b border-[#E5E9EF]">Filled Stock</th>
                            <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold py-3 px-4 border-b border-[#E5E9EF]">Empty Shells</th>
                            <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold py-3 px-4 border-b border-[#E5E9EF]">Total Tanks</th>
                            <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold py-3 px-4 border-b border-[#E5E9EF]">Status</th>
                            <th class="border-b border-[#E5E9EF]"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($tankProducts as $product)
                            <tr class="hover:bg-[#F4F6F9] transition-colors">
                                <td class="py-3 px-4 text-sm border-b border-[#E5E9EF] font-semibold text-[#1C2430] max-w-[240px]">
                                    <div class="truncate" title="{{ $product->name }}">{{ $product->name }}</div>
                                </td>
                                <td class="py-3 px-4 text-[13px] border-b border-[#E5E9EF] whitespace-nowrap">₱{{ number_format($product->price, 2) }}</td>
                                <td class="py-3 px-4 text-[13px] border-b border-[#E5E9EF] whitespace-nowrap">{{ number_format((float) $product->standard_capacity_kg, 2) }} kg</td>
                                <td class="py-3 px-4 text-[13px] border-b border-[#E5E9EF] font-bold whitespace-nowrap">
                                    <div>{{ number_format($product->stock_quantity) }}</div>
                                    @if(!empty($isConsolidated) && $product->relationLoaded('branchInventories') && $product->branchInventories->isNotEmpty())
                                        <div class="text-[10.5px] font-normal text-[#5B6472] mt-0.5">
                                            {{ $product->branchInventories->map(fn ($inv) => ($inv->branch?->code ?? 'BR') . ': ' . $inv->stock_quantity)->implode(' · ') }}
                                        </div>
                                    @endif
                                </td>
                                <td class="py-3 px-4 text-[13px] border-b border-[#E5E9EF] whitespace-nowrap">{{ number_format($product->empty_quantity) }}</td>
                                <td class="py-3 px-4 text-[13px] border-b border-[#E5E9EF] font-bold text-[#0B3B70] whitespace-nowrap">{{ number_format($product->stock_quantity + $product->empty_quantity) }}</td>
                                <td class="py-3 px-4 text-[13px] border-b border-[#E5E9EF] whitespace-nowrap">
                                    @if($product->trashed())
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium whitespace-nowrap bg-[#F7E9E8] text-[#B5504B]">Deleted</span>
                                    @elseif($product->stock_quantity <= 10)
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium whitespace-nowrap bg-amber-100 text-[#B4700A]">Low Stock</span>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium whitespace-nowrap bg-[#E5F5EC] text-[#1E8E5A]">Healthy</span>
                                    @endif
                                </td>
                                <td class="py-3 px-4 border-b border-[#E5E9EF] text-right whitespace-nowrap">
                                    <div class="flex items-center justify-end gap-3">
                                        <a href="{{ route('products.show', $product) }}" class="text-[#0B3B70] font-bold text-[12px] hover:underline">View</a>
                                        @if(Auth::user()->isManagerOrOwner())
                                            @if(!$product->trashed())
                                                <a href="{{ route('products.edit', $product) }}" class="text-[#5D89B0] font-bold text-[12px] hover:underline">Edit</a>
                                                <button type="button" @click="deleteAction = '{{ route('products.destroy', $product) }}'; showDeleteModal = true" class="px-2.5 py-1 text-[11.5px] font-semibold text-[#B5504B] bg-[#F7E9E8] hover:bg-[#F0D5D3] rounded-md transition-colors cursor-pointer border border-[#B5504B]/20">
                                                    Delete
                                                </button>
                                            @elseif(auth()->user()?->isOwner())
                                                <form action="{{ route('products.restore', $product) }}" method="POST" class="m-0 p-0 inline">
                                                    @csrf
                                                    <button type="submit" class="px-2.5 py-1 text-[11.5px] font-semibold text-[#1E8E5A] bg-[#E5F5EC] hover:bg-[#D1EBD9] rounded-md transition-colors cursor-pointer border border-[#1E8E5A]/20">
                                                        Restore
                                                    </button>
                                                </form>
                                            @endif
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="py-8 text-center text-[13px] text-[#5B6472]">No LPG tank products found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4 px-4 py-3 bg-white border-t border-gray-200 sm:px-6 print:hidden overflow-x-auto">
                {{ $tankProducts->links() }}
            </div>
        </div>

        <!-- Table 2: Items & Accessories Inventory -->
        <div class="bg-white border border-[#E5E9EF] rounded-[16px] overflow-hidden">
            <div class="px-5 py-4 border-b border-[#E5E9EF] bg-[#F8FAFC] flex items-center justify-between gap-3">
                <div>
                    <h2 class="font-sans text-[15px] font-bold text-[#1C2430] m-0">Items &amp; Accessories Inventory</h2>
                    <p class="text-[12px] text-[#5B6472] mt-0.5 m-0">Standard retail items, regulators, hoses, burners, and parts</p>
                </div>
                <span class="px-2.5 py-1 rounded-full text-[11.5px] font-bold bg-[#F4F6F9] text-[#5B6472] border border-[#E5E9EF]">
                    {{ $accessoryProducts->total() }} {{ Str::plural('Item', $accessoryProducts->total()) }}
                </span>
            </div>
            <div class="overflow-x-auto -mx-4 md:mx-0 px-4 md:px-0">
                <table class="w-full border-collapse">
                    <thead>
                        <tr>
                            <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold py-3 px-4 border-b border-[#E5E9EF]">Product Name</th>
                            <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold py-3 px-4 border-b border-[#E5E9EF]">Selling Price</th>
                            <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold py-3 px-4 border-b border-[#E5E9EF]">Stock</th>
                            <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#5B6472] font-semibold py-3 px-4 border-b border-[#E5E9EF]">Status</th>
                            <th class="border-b border-[#E5E9EF]"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($accessoryProducts as $product)
                            <tr class="hover:bg-[#F4F6F9] transition-colors">
                                <td class="py-3 px-4 text-sm border-b border-[#E5E9EF] font-semibold text-[#1C2430] max-w-[260px]">
                                    <div class="truncate" title="{{ $product->name }}">{{ $product->name }}</div>
                                </td>
                                <td class="py-3 px-4 text-[13px] border-b border-[#E5E9EF] whitespace-nowrap">₱{{ number_format($product->price, 2) }}</td>
                                <td class="py-3 px-4 text-[13px] border-b border-[#E5E9EF] font-bold text-[#0B3B70] whitespace-nowrap">
                                    <div>{{ number_format($product->stock_quantity) }}</div>
                                    @if(!empty($isConsolidated) && $product->relationLoaded('branchInventories') && $product->branchInventories->isNotEmpty())
                                        <div class="text-[10.5px] font-normal text-[#5B6472] mt-0.5">
                                            {{ $product->branchInventories->map(fn ($inv) => ($inv->branch?->code ?? 'BR') . ': ' . $inv->stock_quantity)->implode(' · ') }}
                                        </div>
                                    @endif
                                </td>
                                <td class="py-3 px-4 text-[13px] border-b border-[#E5E9EF] whitespace-nowrap">
                                    @if($product->trashed())
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium whitespace-nowrap bg-[#F7E9E8] text-[#B5504B]">Deleted</span>
                                    @elseif($product->stock_quantity <= 10)
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium whitespace-nowrap bg-amber-100 text-[#B4700A]">Low Stock</span>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium whitespace-nowrap bg-[#E5F5EC] text-[#1E8E5A]">Healthy</span>
                                    @endif
                                </td>
                                <td class="py-3 px-4 border-b border-[#E5E9EF] text-right whitespace-nowrap">
                                    <div class="flex items-center justify-end gap-3">
                                        <a href="{{ route('products.show', $product) }}" class="text-[#0B3B70] font-bold text-[12px] hover:underline">View</a>
                                        @if(Auth::user()->isManagerOrOwner())
                                            @if(!$product->trashed())
                                                <a href="{{ route('products.edit', $product) }}" class="text-[#5D89B0] font-bold text-[12px] hover:underline">Edit</a>
                                                <button type="button" @click="deleteAction = '{{ route('products.destroy', $product) }}'; showDeleteModal = true" class="px-2.5 py-1 text-[11.5px] font-semibold text-[#B5504B] bg-[#F7E9E8] hover:bg-[#F0D5D3] rounded-md transition-colors cursor-pointer border border-[#B5504B]/20">
                                                    Delete
                                                </button>
                                            @elseif(auth()->user()?->isOwner())
                                                <form action="{{ route('products.restore', $product) }}" method="POST" class="m-0 p-0 inline">
                                                    @csrf
                                                    <button type="submit" class="px-2.5 py-1 text-[11.5px] font-semibold text-[#1E8E5A] bg-[#E5F5EC] hover:bg-[#D1EBD9] rounded-md transition-colors cursor-pointer border border-[#1E8E5A]/20">
                                                        Restore
                                                    </button>
                                                </form>
                                            @endif
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-8 text-center text-[13px] text-[#5B6472]">No items or accessories found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4 px-4 py-3 bg-white border-t border-gray-200 sm:px-6 print:hidden overflow-x-auto">
                {{ $accessoryProducts->links() }}
            </div>
        </div>
    </div> <!-- Close table container -->
    </div> <!-- Close liveSearch -->

    <!-- Delete Confirmation Modal -->
    <div x-show="showDeleteModal" x-cloak style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm p-4">
        <div @click.away="showDeleteModal = false" x-show="showDeleteModal" x-transition.opacity class="bg-white rounded-2xl shadow-xl w-full max-w-sm p-6 relative">
            <div class="flex items-center justify-center w-12 h-12 mx-auto bg-[#F7E9E8] rounded-full mb-4">
                <svg class="w-6 h-6 text-[#B5504B]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
            </div>
            <h3 class="text-[17px] font-bold text-center text-gray-900 mb-2">Are you sure?</h3>
            <p class="text-[13px] text-center text-[#5B6472] mb-6 leading-relaxed">This action cannot be undone. This record will be safely removed from active views.</p>
            <div class="flex gap-3 justify-center">
                <button type="button" @click="showDeleteModal = false" class="flex-1 px-4 py-2.5 bg-[#F4F6F9] hover:bg-[#E5E9EF] text-[#1C2430] rounded-lg font-bold text-[13px] transition-colors">Cancel</button>
                <form :action="deleteAction" method="POST" class="flex-1 flex m-0">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="w-full px-4 py-2.5 bg-[#B5504B] hover:bg-[#9c423e] text-white rounded-lg font-bold text-[13px] transition-colors">Confirm Delete</button>
                </form>
            </div>
        </div>
    </div>
</div>
</x-app-layout>