<nav :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full md:translate-x-0'"
     class="print:hidden w-[260px] shrink-0 bg-gradient-to-b from-[#050A15] to-[#0D1D3A] text-white flex flex-col px-4 py-6 fixed inset-y-0 left-0 z-50 transition-transform duration-300 ease-in-out md:static md:translate-x-0 md:sticky md:top-0 h-screen select-none border-r border-[#0D1D3A]">
    
    <!-- Brand Header -->
    <div class="flex items-center gap-3.5 px-3 pb-4">
        <img src="{{ asset('logo.png') }}" alt="Liberty LPG Center" class="block h-10 w-auto object-contain">
        <div>
            <div class="font-sans font-bold text-[15px] leading-tight text-white">Liberty LPG Center</div>
            <div class="text-[11.5px] text-[#7E96B8] mt-[2px] font-medium tracking-wide">Sales &amp; Inventory</div>
        </div>
        <button @click="sidebarOpen = false" class="md:hidden text-[#7E96B8] hover:text-white p-1 ml-auto rounded-lg hover:bg-[#152441]" aria-label="Close Sidebar">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
    </div>

    <!-- Active Branch Context / Owner Branch Switcher -->
    @php
        $navActiveBranchId = \App\Services\BranchContextService::activeBranchId();
        $navBranches = \App\Services\BranchContextService::allActiveBranches();
        $navUserBranch = Auth::user()->branch ?? ($navActiveBranchId ? $navBranches->firstWhere('id', $navActiveBranchId) : null);
        $navPendingTransfers = 0;
        if (Auth::user()->isManagerOrOwner() && \Illuminate\Support\Facades\Schema::hasTable('stock_transfers')) {
            $navPendingTransfers = $navActiveBranchId !== null
                ? \App\Models\StockTransfer::where('to_branch_id', $navActiveBranchId)->where('status', 'in_transit')->count()
                : \App\Models\StockTransfer::where('status', 'in_transit')->count();
        }
    @endphp
    <div class="px-2 pb-5 mb-2 border-b border-[#15284B]">
        @if(Auth::user()->isOwner() && $navBranches->isNotEmpty())
            <form method="POST" action="{{ route('branch.switch') }}" class="m-0">
                @csrf
                <label for="sidebar_branch_switcher" class="block text-[10px] uppercase tracking-wider text-[#7E96B8] font-bold mb-1.5 px-1">
                    Active Store View
                </label>
                <select id="sidebar_branch_switcher"
                        name="branch_id"
                        onchange="this.form.submit()"
                        class="w-full bg-[#112240] border border-[#233D69] text-white text-[12.5px] font-semibold rounded-lg px-2.5 py-2 focus:ring-1 focus:ring-[#38BDF8] focus:border-[#38BDF8] cursor-pointer">
                    <option value="all" @selected($navActiveBranchId === null)>All Branches (Consolidated)</option>
                    @foreach($navBranches as $b)
                        <option value="{{ $b->id }}" @selected((int) $navActiveBranchId === (int) $b->id)>
                            {{ $b->name }} ({{ $b->code }})
                        </option>
                    @endforeach
                </select>
            </form>
        @else
            <div class="bg-[#112240] border border-[#1E3A66] rounded-lg px-3 py-2 flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <div class="text-[10px] uppercase tracking-wider text-[#7E96B8] font-bold">Assigned Branch</div>
                    <div class="text-[12.5px] font-bold text-white truncate mt-0.5">
                        {{ $navUserBranch?->name ?? 'Liberty Branch' }}
                    </div>
                </div>
                <span class="px-2 py-0.5 rounded text-[10.5px] font-extrabold bg-[#2E66AD] text-white shrink-0">
                    {{ $navUserBranch?->code ?? 'LIB' }}
                </span>
            </div>
        @endif
    </div>

    <!-- Navigation Scrollable Body -->
    <div class="flex-1 overflow-y-auto space-y-5 pr-1 custom-scrollbar">
        
        <!-- SECTION: Overview -->
        <div>
            <div class="text-[11px] uppercase tracking-widest text-[#546E9C] mx-3 mb-2 font-bold">Overview</div>
            <div class="space-y-1">
                <a href="{{ route('dashboard') }}" 
                   class="flex items-center gap-3.5 px-4 py-2.5 rounded-[12px] text-[14px] font-semibold transition-colors {{ request()->routeIs('dashboard') ? 'bg-[#2E66AD] text-white shadow-sm' : 'text-[#88A6D3] hover:bg-[#152441] hover:text-white' }}">
                    <svg class="w-5 h-5 {{ request()->routeIs('dashboard') ? 'text-white' : 'text-[#88A6D3]' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg>
                    <span>Dashboard</span>
                </a>
            </div>
        </div>

        <!-- SECTION: Operations / Checkout -->
        <div>
            <div class="text-[11px] uppercase tracking-widest text-[#546E9C] mx-3 mb-2 font-bold mt-2">Operations</div>
            <div class="space-y-1">
                <!-- POS Checkout (All roles: Cashier, Manager, Owner) -->
                <a href="{{ route('pos.create') }}" 
                   class="flex items-center gap-3.5 px-4 py-2.5 rounded-[12px] text-[14px] font-semibold transition-colors {{ request()->routeIs('pos.*') ? 'bg-[#2E66AD] text-white shadow-sm' : 'text-[#88A6D3] hover:bg-[#152441] hover:text-white' }}">
                    <svg class="w-5 h-5 {{ request()->routeIs('pos.*') ? 'text-white' : 'text-[#88A6D3]' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="20" r="1.5"/><circle cx="19" cy="20" r="1.5"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
                    <span>Point of Sale</span>
                </a>

                <!-- Tank Swapping (All roles: Cashier, Manager, Owner) -->
                <a href="{{ route('tank-swaps.index') }}" 
                   class="flex items-center gap-3.5 px-4 py-2.5 rounded-[12px] text-[14px] font-semibold transition-colors {{ request()->routeIs('tank-swaps.*') ? 'bg-[#2E66AD] text-white shadow-sm' : 'text-[#88A6D3] hover:bg-[#152441] hover:text-white' }}">
                    <svg class="w-5 h-5 {{ request()->routeIs('tank-swaps.*') ? 'text-white' : 'text-[#88A6D3]' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 3l4 4-4 4"/><path d="M20 7H4"/><path d="M8 21l-4-4 4-4"/><path d="M4 17h16"/></svg>
                    <span>Tank Swapping</span>
                </a>

                @if(Auth::user()->isCashier())
                    <a href="{{ route('cashier.sales') }}" 
                       class="flex items-center gap-3.5 px-4 py-2.5 rounded-[12px] text-[14px] font-semibold transition-colors {{ request()->routeIs('cashier.sales') ? 'bg-[#2E66AD] text-white shadow-sm' : 'text-[#88A6D3] hover:bg-[#152441] hover:text-white' }}">
                        <svg class="w-5 h-5 {{ request()->routeIs('cashier.sales') ? 'text-white' : 'text-[#88A6D3]' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
                        <span>My Sales History</span>
                    </a>
                @endif

                @if(Auth::user()->isManagerOrOwner())
                    <!-- Historical Orders (Restricted to Manager/Owner) -->
                    <a href="{{ route('orders.index') }}" 
                       class="flex items-center gap-3.5 px-4 py-2.5 rounded-[12px] text-[14px] font-semibold transition-colors {{ request()->routeIs('orders.*') ? 'bg-[#2E66AD] text-white shadow-sm' : 'text-[#88A6D3] hover:bg-[#152441] hover:text-white' }}">
                        <svg class="w-5 h-5 {{ request()->routeIs('orders.*') ? 'text-white' : 'text-[#88A6D3]' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
                        <span>Sales History</span>
                    </a>
                    
                    <!-- Customer Management (Restricted to Manager/Owner) -->
                    <a href="{{ route('customers.index') }}" 
                       class="flex items-center gap-3.5 px-4 py-2.5 rounded-[12px] text-[14px] font-semibold transition-colors {{ request()->routeIs('customers.*') ? 'bg-[#2E66AD] text-white shadow-sm' : 'text-[#88A6D3] hover:bg-[#152441] hover:text-white' }}">
                        <svg class="w-5 h-5 {{ request()->routeIs('customers.*') ? 'text-white' : 'text-[#88A6D3]' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                        <span>Customers</span>
                    </a>
                @endif
            </div>
        </div>

        <!-- SECTION: Inventory -->
        <div>
            <div class="text-[11px] uppercase tracking-widest text-[#546E9C] mx-3 mb-2 font-bold mt-2">Inventory</div>
            <div class="space-y-1">
                @if(!Auth::user()->isManagerOrOwner())
                    <!-- Cashier View-Only Catalog -->
                    <a href="{{ route('products.index') }}" 
                       class="flex items-center gap-3.5 px-4 py-2.5 rounded-[12px] text-[14px] font-semibold transition-colors {{ request()->routeIs('products.*') ? 'bg-[#2E66AD] text-white shadow-sm' : 'text-[#88A6D3] hover:bg-[#152441] hover:text-white' }}">
                        <svg class="w-5 h-5 {{ request()->routeIs('products.*') ? 'text-white' : 'text-[#88A6D3]' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>
                        <span>Products Catalog</span>
                    </a>
                @else
                    <!-- Manager/Owner Inventory Hub with Dropdown -->
                    <div x-data="{ invOpen: {{ request()->routeIs('products.*', 'stock-transfers.*', 'stock-ins.*', 'stock-outs.*', 'inventory-movements.*') ? 'true' : 'false' }} }">
                        <button @click="invOpen = !invOpen" 
                                type="button" 
                                class="w-full flex items-center justify-between px-4 py-2.5 rounded-[12px] text-[14px] font-semibold transition-colors {{ request()->routeIs('products.*', 'stock-transfers.*', 'stock-ins.*', 'stock-outs.*', 'inventory-movements.*') ? 'bg-[#2E66AD] text-white shadow-sm' : 'text-[#88A6D3] hover:bg-[#152441] hover:text-white' }}">
                            <div class="flex items-center gap-3.5">
                                <svg class="w-5 h-5 {{ request()->routeIs('products.*', 'stock-transfers.*', 'stock-ins.*', 'stock-outs.*', 'inventory-movements.*') ? 'text-white' : 'text-[#88A6D3]' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>
                                <span>Inventory Hub</span>
                                @if($navPendingTransfers > 0)
                                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-[#F59E0B] text-[#0F1D3A]">{{ $navPendingTransfers }}</span>
                                @endif
                            </div>
                            <svg class="w-4 h-4 transition-transform duration-200 text-[#88A6D3]" :class="invOpen ? 'rotate-180 text-white' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="invOpen" x-cloak
                             x-transition:enter="transition ease-out duration-150"
                             x-transition:enter-start="opacity-0 -translate-y-1"
                             x-transition:enter-end="opacity-100 translate-y-0"
                             class="pl-4 pr-1 mt-1 space-y-0.5 border-l-2 border-[#1E3B68] ml-6">
                            @php
                                $isDeletedProductsView = request()->routeIs('products.index') && request('status') === 'deleted';
                                $isActiveProductsView = request()->routeIs('products.*') && !$isDeletedProductsView;
                            @endphp
                            <a href="{{ route('products.index') }}" 
                               class="flex items-center gap-2.5 px-3 py-1.5 rounded-lg text-[13px] font-medium transition-colors {{ $isActiveProductsView ? 'bg-[#1D4E89] text-white font-bold' : 'text-[#88A6D3] hover:text-white hover:bg-[#152441]' }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ $isActiveProductsView ? 'bg-[#38BDF8]' : 'bg-[#546E9C]' }}"></span>
                                <span>Products</span>
                            </a>
                            <a href="{{ route('stock-transfers.index') }}" 
                               class="flex items-center justify-between gap-2 px-3 py-1.5 rounded-lg text-[13px] font-medium transition-colors {{ request()->routeIs('stock-transfers.*') ? 'bg-[#1D4E89] text-white font-bold' : 'text-[#88A6D3] hover:text-white hover:bg-[#152441]' }}">
                                <div class="flex items-center gap-2.5">
                                    <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('stock-transfers.*') ? 'bg-[#38BDF8]' : 'bg-[#546E9C]' }}"></span>
                                    <span>Stock Transfers</span>
                                </div>
                                @if($navPendingTransfers > 0)
                                    <span class="px-1.5 py-0.2 rounded-full text-[10px] font-bold bg-[#F59E0B] text-[#0F1D3A]">{{ $navPendingTransfers }}</span>
                                @endif
                            </a>
                            <a href="{{ route('stock-ins.index') }}" 
                               class="flex items-center gap-2.5 px-3 py-1.5 rounded-lg text-[13px] font-medium transition-colors {{ request()->routeIs('stock-ins.*') ? 'bg-[#1D4E89] text-white font-bold' : 'text-[#88A6D3] hover:text-white hover:bg-[#152441]' }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('stock-ins.*') ? 'bg-[#38BDF8]' : 'bg-[#546E9C]' }}"></span>
                                <span>Stock In History</span>
                            </a>
                            <a href="{{ route('stock-outs.index') }}" 
                               class="flex items-center gap-2.5 px-3 py-1.5 rounded-lg text-[13px] font-medium transition-colors {{ request()->routeIs('stock-outs.*') ? 'bg-[#1D4E89] text-white font-bold' : 'text-[#88A6D3] hover:text-white hover:bg-[#152441]' }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('stock-outs.*') ? 'bg-[#38BDF8]' : 'bg-[#546E9C]' }}"></span>
                                <span>Stock Out History</span>
                            </a>
                            <a href="{{ route('inventory-movements.index') }}" 
                               class="flex items-center gap-2.5 px-3 py-1.5 rounded-lg text-[13px] font-medium transition-colors {{ request()->routeIs('inventory-movements.*') ? 'bg-[#1D4E89] text-white font-bold' : 'text-[#88A6D3] hover:text-white hover:bg-[#152441]' }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('inventory-movements.*') ? 'bg-[#38BDF8]' : 'bg-[#546E9C]' }}"></span>
                                <span>Inventory Ledger</span>
                            </a>
                            @if(auth()->user()?->isOwner())
                                <a href="{{ route('products.index', ['status' => 'deleted']) }}" 
                                   class="flex items-center gap-2.5 px-3 py-1.5 rounded-lg text-[13px] font-medium transition-colors {{ $isDeletedProductsView ? 'bg-[#1D4E89] text-white font-bold' : 'text-[#88A6D3] hover:text-white hover:bg-[#152441]' }}">
                                    <span class="w-1.5 h-1.5 rounded-full {{ $isDeletedProductsView ? 'bg-[#38BDF8]' : 'bg-[#546E9C]' }}"></span>
                                    <span>Deleted Products</span>
                                </a>
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        </div>

        @if(Auth::user()->isManagerOrOwner())
            <!-- SECTION: Credit & Receivables -->
            <div>
                <div class="text-[11px] uppercase tracking-widest text-[#546E9C] mx-3 mb-2 font-bold mt-2">Credit &amp; Receivables</div>
                <div class="space-y-1">
                    <a href="{{ route('credit-accounts.index') }}" 
                       class="flex items-center gap-3.5 px-4 py-2.5 rounded-[12px] text-[14px] font-semibold transition-colors {{ request()->routeIs('credit-accounts.*') ? 'bg-[#2E66AD] text-white shadow-sm' : 'text-[#88A6D3] hover:bg-[#152441] hover:text-white' }}">
                        <svg class="w-5 h-5 {{ request()->routeIs('credit-accounts.*') ? 'text-white' : 'text-[#88A6D3]' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="16" rx="2" ry="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                        <span>Credit Accounts (Utang)</span>
                    </a>
                    
                    <a href="{{ route('statements.index') }}" 
                       class="flex items-center gap-3.5 px-4 py-2.5 rounded-[12px] text-[14px] font-semibold transition-colors {{ request()->routeIs('statements.*') ? 'bg-[#2E66AD] text-white shadow-sm' : 'text-[#88A6D3] hover:bg-[#152441] hover:text-white' }}">
                        <svg class="w-5 h-5 {{ request()->routeIs('statements.*') ? 'text-white' : 'text-[#88A6D3]' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
                        <span>Statements of Account</span>
                    </a>

                    <a href="{{ route('tank-loans.index') }}" 
                       class="flex items-center gap-3.5 px-4 py-2.5 rounded-[12px] text-[14px] font-semibold transition-colors {{ request()->routeIs('tank-loans.*') ? 'bg-[#2E66AD] text-white shadow-sm' : 'text-[#88A6D3] hover:bg-[#152441] hover:text-white' }}">
                        <svg class="w-5 h-5 {{ request()->routeIs('tank-loans.*') ? 'text-white' : 'text-[#88A6D3]' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 3h8v3H8z"/><rect x="6" y="6" width="12" height="15" rx="3"/><path d="M9 12h6"/><path d="M9 16h6"/></svg>
                        <span>Loaned Tanks</span>
                    </a>
                </div>
            </div>

            <!-- SECTION: Reports & Compliance -->
            <div>
                <div class="text-[11px] uppercase tracking-widest text-[#546E9C] mx-3 mb-2 font-bold mt-2">Reports &amp; Analytics</div>
                <div class="space-y-1">
                    <div x-data="{ repOpen: {{ request()->routeIs('reports.*') ? 'true' : 'false' }} }">
                        <button @click="repOpen = !repOpen" 
                                type="button" 
                                class="w-full flex items-center justify-between px-4 py-2.5 rounded-[12px] text-[14px] font-semibold transition-colors {{ request()->routeIs('reports.*') ? 'bg-[#2E66AD] text-white shadow-sm' : 'text-[#88A6D3] hover:bg-[#152441] hover:text-white' }}">
                            <div class="flex items-center gap-3.5">
                                <svg class="w-5 h-5 {{ request()->routeIs('reports.*') ? 'text-white' : 'text-[#88A6D3]' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/></svg>
                                <span>Reports Hub</span>
                            </div>
                            <svg class="w-4 h-4 transition-transform duration-200 text-[#88A6D3]" :class="repOpen ? 'rotate-180 text-white' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div x-show="repOpen" x-cloak
                             x-transition:enter="transition ease-out duration-150"
                             x-transition:enter-start="opacity-0 -translate-y-1"
                             x-transition:enter-end="opacity-100 translate-y-0"
                             class="pl-4 pr-1 mt-1 space-y-0.5 border-l-2 border-[#1E3B68] ml-6">
                            <a href="{{ route('reports.index') }}" 
                               class="flex items-center gap-2.5 px-3 py-1.5 rounded-lg text-[13px] font-medium transition-colors {{ request()->routeIs('reports.index') ? 'bg-[#1D4E89] text-white font-bold' : 'text-[#88A6D3] hover:text-white hover:bg-[#152441]' }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('reports.index') ? 'bg-[#38BDF8]' : 'bg-[#546E9C]' }}"></span>
                                <span>Overview Hub</span>
                            </a>
                            <a href="{{ route('reports.sales') }}" 
                               class="flex items-center gap-2.5 px-3 py-1.5 rounded-lg text-[13px] font-medium transition-colors {{ request()->routeIs('reports.sales') ? 'bg-[#1D4E89] text-white font-bold' : 'text-[#88A6D3] hover:text-white hover:bg-[#152441]' }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('reports.sales') ? 'bg-[#38BDF8]' : 'bg-[#546E9C]' }}"></span>
                                <span>Sales Report</span>
                            </a>
                            <a href="{{ route('reports.inventory') }}" 
                               class="flex items-center gap-2.5 px-3 py-1.5 rounded-lg text-[13px] font-medium transition-colors {{ request()->routeIs('reports.inventory') ? 'bg-[#1D4E89] text-white font-bold' : 'text-[#88A6D3] hover:text-white hover:bg-[#152441]' }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('reports.inventory') ? 'bg-[#38BDF8]' : 'bg-[#546E9C]' }}"></span>
                                <span>Inventory Report</span>
                            </a>
                            <a href="{{ route('reports.utang') }}" 
                               class="flex items-center gap-2.5 px-3 py-1.5 rounded-lg text-[13px] font-medium transition-colors {{ request()->routeIs('reports.utang') ? 'bg-[#1D4E89] text-white font-bold' : 'text-[#88A6D3] hover:text-white hover:bg-[#152441]' }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('reports.utang') ? 'bg-[#38BDF8]' : 'bg-[#546E9C]' }}"></span>
                                <span>Utang (Credit) Report</span>
                            </a>
                            <a href="{{ route('reports.discounts') }}" 
                               class="flex items-center gap-2.5 px-3 py-1.5 rounded-lg text-[13px] font-medium transition-colors {{ request()->routeIs('reports.discounts') ? 'bg-[#1D4E89] text-white font-bold' : 'text-[#88A6D3] hover:text-white hover:bg-[#152441]' }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ request()->routeIs('reports.discounts') ? 'bg-[#38BDF8]' : 'bg-[#546E9C]' }}"></span>
                                <span>Discounts Summary</span>
                            </a>
                        </div>
                    </div>

                    <a href="{{ route('audit-logs.index') }}" 
                       class="flex items-center gap-3.5 px-4 py-2.5 rounded-[12px] text-[14px] font-semibold transition-colors {{ request()->routeIs('audit-logs.*') ? 'bg-[#2E66AD] text-white shadow-sm' : 'text-[#88A6D3] hover:bg-[#152441] hover:text-white' }}">
                        <svg class="w-5 h-5 {{ request()->routeIs('audit-logs.*') ? 'text-white' : 'text-[#88A6D3]' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
                        <span>Audit Trail</span>
                    </a>
                </div>
            </div>
        @endif

        @if(Auth::user()->isOwner())
            <!-- SECTION: Administration (Owner Only) -->
            <div>
                <div class="text-[11px] uppercase tracking-widest text-[#546E9C] mx-3 mb-2 font-bold mt-2">Administration</div>
                <div class="space-y-1">
                    <a href="{{ route('users.index') }}" 
                       class="flex items-center gap-3.5 px-4 py-2.5 rounded-[12px] text-[14px] font-semibold transition-colors {{ request()->routeIs('users.*') ? 'bg-[#2E66AD] text-white shadow-sm' : 'text-[#88A6D3] hover:bg-[#152441] hover:text-white' }}">
                        <svg class="w-5 h-5 {{ request()->routeIs('users.*') ? 'text-white' : 'text-[#88A6D3]' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        <span>User Accounts</span>
                    </a>
                    <a href="{{ route('settings.discounts.edit') }}" 
                       class="flex items-center gap-3.5 px-4 py-2.5 rounded-[12px] text-[14px] font-semibold transition-colors {{ request()->routeIs('settings.discounts.*') ? 'bg-[#2E66AD] text-white shadow-sm' : 'text-[#88A6D3] hover:bg-[#152441] hover:text-white' }}">
                        <svg class="w-5 h-5 {{ request()->routeIs('settings.discounts.*') ? 'text-white' : 'text-[#88A6D3]' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>
                        <span>Promo &amp; Discounts</span>
                    </a>
                </div>
            </div>
        @endif

    </div>

    <!-- User Profile Footer Card -->
    <div class="mt-auto pt-5 border-t border-[#1C335A] flex gap-3 items-center px-1">
        <div class="w-[38px] h-[38px] rounded-full bg-[#245CA6] flex items-center justify-center font-bold text-white text-[14px] shrink-0 shadow-sm">
            {{ strtoupper(substr(Auth::user()->name ?? 'U', 0, 2)) }}
        </div>
        <div class="overflow-hidden flex-1">
            <div class="text-[13px] font-bold text-white truncate leading-tight">{{ Auth::user()->name ?? 'User' }}</div>
            <div class="text-[11px] text-[#7E96B8] truncate mt-[1px]">
                {{ Auth::user()->role->role_name ?? 'Staff' }} · {{ Auth::user()->isOwner() && !Auth::user()->branch_id ? 'All Branches' : (Auth::user()->branch->code ?? 'LIB') }}
            </div>
        </div>
        <form method="POST" action="{{ route('logout') }}" class="ml-auto">
            @csrf
            <button type="submit" 
                    class="text-[13px] text-[#88A6D3] hover:text-white transition-colors underline" 
                    title="Log Out">
                Log out
            </button>
        </form>
    </div>
</nav>
