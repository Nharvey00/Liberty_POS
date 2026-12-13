<x-app-layout>
    <x-slot name="header">
        <h1 class="font-sans text-[19px] font-bold text-gray-900 m-0">Customer Registry</h1>
        <div class="text-[12.5px] text-[#5B6472] mt-[2px]">Manage clients and company accounts</div>
    </x-slot>
    <div x-data="{ showDeleteModal: false, deleteAction: '' }">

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

    <div x-data="liveSearch()" class="flex flex-col gap-4">
        <div class="flex flex-wrap items-center justify-between mb-1 gap-3">
            <!-- Customers Sub-Navigation Pill Bar -->
            <div class="flex items-center gap-1.5 bg-[#E5E9EF]/60 p-1 rounded-xl flex-wrap">
                <a href="{{ route('customers.index') }}" class="px-3.5 py-1.5 rounded-lg text-[12.5px] font-bold whitespace-nowrap {{ request('status') !== 'deleted' ? 'bg-white text-[#0B3B70] shadow-xs' : 'text-[#5B6472] hover:text-[#1C2430]' }} transition-colors">
                    Active Customers
                </a>
                @if(auth()->user()?->isOwner())
                    <a href="{{ route('customers.index', ['status' => 'deleted']) }}" class="px-3.5 py-1.5 rounded-lg text-[12.5px] font-bold whitespace-nowrap {{ request('status') === 'deleted' ? 'bg-white text-[#0B3B70] shadow-xs' : 'text-[#5B6472] hover:text-[#1C2430]' }} transition-colors">
                        Deleted Customers
                    </a>
                @endif
            </div>

            <div class="flex items-center gap-2.5 flex-wrap">
                <form x-ref="form" method="GET" action="{{ route('customers.index') }}" @submit.prevent="performSearch" class="relative min-w-[240px]">
                    <div class="flex items-center gap-2 bg-white border border-[#E5E9EF] rounded-lg px-3 py-2">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#5B6472" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
                        <input type="text" name="search" x-model="query" @input.debounce.500ms="performSearch" placeholder="Search customers..." class="border-none outline-none font-inherit w-full bg-transparent p-0 focus:ring-0 text-[13px]" autocomplete="off">
                        <button type="button" x-show="query.length > 0" @click="query = ''; performSearch()" class="text-[#5B6472] hover:text-[#1C2430] text-[11px]" style="display: none;">✕</button>
                        @if(request('status'))
                            <input type="hidden" name="status" value="{{ request('status') }}">
                        @endif
                    </div>
                </form>

                <a href="{{ route('customers.create') }}" class="rounded-lg px-[15px] py-[8px] text-[13px] font-semibold border border-[#0B3B70] bg-[#0B3B70] text-white hover:bg-[#082A52] whitespace-nowrap">+ Add Customer Record</a>
            </div>
        </div>

    <div id="table-container">
    <div class="bg-white border border-[#E5E9EF] rounded-[16px] overflow-hidden">
        <div class="px-5 py-3.5 border-b border-[#E5E9EF] bg-[#F8FAFC] flex items-center justify-between">
            <h2 class="font-sans text-[15px] font-bold text-[#1C2430] m-0">Customer Directory</h2>
            <span class="text-[12px] font-normal text-[#5B6472]">Showing {{ $customers->total() }} customer(s)</span>
        </div>
        <div class="overflow-x-auto -mx-4 md:mx-0 px-4 md:px-0">
            <table class="w-full border-collapse">
                <thead>
                    <tr class="bg-[#F8FAFC]">
                        <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold py-3 px-4 border-b border-[#E5E9EF]">Name</th>
                        <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold py-3 px-4 border-b border-[#E5E9EF]">Type</th>
                        <th class="whitespace-nowrap text-left text-[11.5px] uppercase tracking-[0.02em] text-[#1C2430] font-bold py-3 px-4 border-b border-[#E5E9EF]">Phone</th>
                        <th class="border-b border-[#E5E9EF]"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($customers as $customer)
                        <tr class="hover:bg-[#F4F6F9] transition-colors">
                            <td class="py-3 px-4 text-[13px] border-b border-[#E5E9EF] font-semibold text-[#1C2430]">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span>{{ $customer->name }}</span>
                                    @php $borrowedCount = $customer->borrowed_tanks_count; @endphp
                                    @if($borrowedCount > 0)
                                        <a href="{{ route('tank-loans.customer', $customer) }}" class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-800 border border-amber-300 hover:bg-amber-200 transition-colors">
                                            Borrowed: {{ $borrowedCount }} Tank(s)
                                        </a>
                                    @endif
                                </div>
                            </td>
                            <td class="py-3 px-4 text-[13px] border-b border-[#E5E9EF]">
                                @if(in_array($customer->customer_type, ['Coke (Residual)', 'Company']))
                                    <span class="text-[12.5px] font-semibold text-[#0B3B70]">Coke (Residual)</span>
                                @else
                                    <span class="text-[12.5px] text-[#5B6472] font-medium">{{ $customer->customer_type }}</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-[13px] border-b border-[#E5E9EF] text-[#5B6472]">{{ $customer->phone ?? '—' }}</td>
                            <td class="py-3 px-4 border-b border-[#E5E9EF] text-right whitespace-nowrap">
                                <div class="flex items-center justify-end gap-3">
                                    @if(!$customer->trashed())
                                        <a href="{{ route('customers.show', $customer) }}" class="text-[#0B3B70] font-bold text-[12px] hover:underline">View</a>
                                        <a href="{{ route('customers.edit', $customer) }}" class="text-[#5D89B0] font-bold text-[12px] hover:underline">Edit</a>
                                        <button type="button" @click="deleteAction = '{{ route('customers.destroy', $customer) }}'; showDeleteModal = true" class="px-2.5 py-1 text-[11.5px] font-semibold text-[#B5504B] bg-[#F7E9E8] hover:bg-[#F0D5D3] rounded-md transition-colors cursor-pointer border border-[#B5504B]/20">
                                            Delete
                                        </button>
                                    @elseif(auth()->user()?->isOwner())
                                        <form action="{{ route('customers.restore', $customer->id) }}" method="POST" class="m-0 p-0 inline">
                                            @csrf
                                            <button type="submit" class="px-2.5 py-1 text-[11.5px] font-semibold text-[#1E8E5A] bg-[#E5F5EC] hover:bg-[#D1EBD9] rounded-md transition-colors cursor-pointer border border-[#1E8E5A]/20">
                                                Restore
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-8 text-center text-[13px] text-[#5B6472]">No customers found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4 px-4 py-3 bg-white border-t border-gray-200 sm:px-6 print:hidden overflow-x-auto">
            {{ $customers->links() }}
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