<header class="sticky top-0 z-50 border-b border-slate-800/80 bg-[#050812]/90 backdrop-blur">
    <div class="flex h-16 w-full items-center justify-between px-4 sm:px-6 lg:px-10">
        <a href="{{ route('index') }}" class="flex items-center gap-2 font-display text-base font-bold tracking-widest sm:text-lg text-white uppercase" style="letter-spacing:.08em;">
            <img src="{{ asset('images/king2.png') }}" alt="" class="h-8 w-8 object-contain" style="filter:drop-shadow(0 0 4px rgba(251,191,36,.5));">
            <span><span class="text-amber-300">KINGS</span>BRIDGE</span>
        </a>

        <nav class="hidden items-center gap-6 text-sm md:flex">
            <a href="{{ route('index') }}" class="{{ request()->routeIs('index') ? 'text-white' : 'text-slate-300 hover:text-white' }}">Home</a>
            <a href="{{ route('marketplace.index') }}" class="{{ request()->routeIs('marketplace.index') ? 'text-white' : 'text-slate-300 hover:text-white' }}">Marketplace</a>
            <a href="{{ route('spareparts') }}" class="{{ request()->routeIs('spareparts') || request()->routeIs('spare_parts_search') ? 'text-white' : 'text-slate-300 hover:text-white' }}">Vehicle Parts</a>
            <a href="{{ route('garages.index') }}" class="{{ request()->routeIs('garages.index') || request()->routeIs('garage.show') ? 'text-white' : 'text-slate-300 hover:text-white' }}">Garages</a>
            <a href="{{ route('carevent') }}" class="{{ request()->routeIs('carevent') ? 'text-white' : 'text-slate-300 hover:text-white' }}">Car Events</a>
            <a href="{{ route('about_us') }}" class="{{ request()->routeIs('about_us') ? 'text-white' : 'text-slate-300 hover:text-white' }}">About</a>
        </nav>

        <div class="flex items-center gap-2">
            <button type="button" data-theme-switch class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-slate-700 text-slate-200 hover:border-slate-500 hover:text-white" aria-label="Switch between light and dark" title="Switch between light and dark">
                <svg class="theme-icon-light h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4"></circle><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"></path></svg>
                <svg class="theme-icon-dark h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z"></path></svg>
            </button>
            @guest
                <a href="{{ route('register') }}" class="whitespace-nowrap rounded-lg border border-slate-700 px-2 py-2 text-xs font-semibold text-slate-200 hover:border-slate-500 hover:text-white sm:px-3">Sign Up</a>
                <a href="{{ route('login') }}" class="rounded-lg bg-amber-300 px-3 py-2 text-xs font-semibold text-slate-900 hover:bg-amber-200">Login</a>
            @else
                @php
                    $userAvatar = Auth::user()->avatar ? asset('storage/photos/' . Auth::user()->avatar) : asset('images/default-avatar.png');
                @endphp
                <details class="group relative">
                    <summary class="list-none flex cursor-pointer items-center gap-2 rounded-lg border border-slate-700 px-3 py-2 text-xs font-semibold text-slate-200 hover:border-slate-500 hover:text-white">
                        <img src="{{ $userAvatar }}" alt="Profile avatar" loading="lazy" class="h-6 w-6 rounded-full object-cover">
                        <span class="hidden sm:inline">{{ \Illuminate\Support\Str::limit(Auth::user()->name, 14) }}</span>
                    </summary>
                    <div class="absolute right-0 mt-2 w-56 overflow-hidden rounded-xl border border-slate-700 bg-slate-900 shadow-2xl">
                        <a href="{{ route('user.favourite_list') }}" class="block px-4 py-2 text-xs text-slate-200 hover:bg-slate-800">Favorites</a>
                        <a href="{{ route('user.saved_searches.index') }}" class="block px-4 py-2 text-xs text-slate-200 hover:bg-slate-800">Saved Searches</a>
                        <a href="{{ route('user.my_list') }}" class="block px-4 py-2 text-xs text-slate-200 hover:bg-slate-800">My List</a>
                        <a href="{{ route('user.myspareparts') }}" class="block px-4 py-2 text-xs text-slate-200 hover:bg-slate-800">Spare Parts</a>
                        <a href="{{ route('user.mygarages') }}" class="block px-4 py-2 text-xs text-slate-200 hover:bg-slate-800">Garages</a>
                        <a href="{{ route('user.userevent') }}" class="block px-4 py-2 text-xs text-slate-200 hover:bg-slate-800">My Events</a>
                        <a href="{{ route('user.invoice.index') }}" class="block px-4 py-2 text-xs text-slate-200 hover:bg-slate-800">Invoices</a>
                        <a href="{{ route('user.user_profile', Auth::user()->id) }}" class="block px-4 py-2 text-xs text-slate-200 hover:bg-slate-800">Profile</a>
                        <form action="{{ route('logout') }}" method="POST" class="border-t border-slate-700">
                            @csrf
                            <button type="submit" class="block w-full px-4 py-2 text-left text-xs text-rose-300 hover:bg-slate-800">Logout</button>
                        </form>
                    </div>
                </details>
                <a href="{{ route('user.new_listing') }}" class="rounded-lg bg-amber-300 px-3 py-2 text-xs font-semibold text-slate-900 hover:bg-amber-200" aria-label="Create Listing"><span class="sm:hidden">Sell</span><span class="hidden sm:inline">Create Listing</span></a>
            @endguest
        </div>
    </div>
</header>
