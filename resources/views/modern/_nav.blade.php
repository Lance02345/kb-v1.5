@php
    $menu = [
        ['Home', 'index', request()->routeIs('index')],
        ['Marketplace', 'marketplace.index', request()->routeIs('marketplace.index', 'vehicle')],
        ['Vehicle Parts', 'spareparts', request()->routeIs('spareparts', 'spare_parts_search', 'sparepart')],
        ['Garages', 'garages.index', request()->routeIs('garages.index', 'garage.show')],
        ['Car Events', 'carevent', request()->routeIs('carevent', 'events.show')],
        ['About', 'about_us', request()->routeIs('about_us')],
    ];
@endphp
<header class="sticky top-0 z-50 border-b border-slate-800/80 bg-[#050812]/90 backdrop-blur">
    <div class="flex h-16 w-full items-center justify-between px-4 sm:px-6 lg:px-10">
        <a href="{{ route('index') }}" class="flex items-center gap-2 font-display text-base font-bold tracking-widest sm:text-lg text-white uppercase" style="letter-spacing:.08em;">
            <img src="{{ asset('images/king2.png') }}" alt="" class="hidden h-8 w-8 object-contain min-[360px]:block" style="filter:drop-shadow(0 0 4px rgba(251,191,36,.5));">
            <span><span class="text-amber-300">KINGS</span>BRIDGE</span>
        </a>

        <nav class="hidden items-center gap-6 text-sm min-[1100px]:flex" aria-label="Main menu">
            @foreach($menu as [$label, $route, $active])
                <a href="{{ route($route) }}" class="{{ $active ? 'text-white' : 'text-slate-300 hover:text-white' }}">{{ $label }}</a>
            @endforeach
        </nav>

        <div class="flex items-center gap-2">
            <button type="button" data-theme-switch class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-slate-700 text-slate-200 hover:border-slate-500 hover:text-white" aria-label="Switch between light and dark" title="Switch between light and dark">
                <svg class="theme-icon-light h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4"></circle><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"></path></svg>
                <svg class="theme-icon-dark h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z"></path></svg>
            </button>
            @guest
                <a href="{{ route('register') }}" class="hidden whitespace-nowrap rounded-lg border border-slate-700 px-2 py-2 text-xs font-semibold text-slate-200 hover:border-slate-500 hover:text-white sm:block sm:px-3">Sign Up</a>
                <a href="{{ route('login') }}" class="rounded-lg bg-amber-300 px-3 py-2 text-xs font-semibold text-slate-900 hover:bg-amber-200">Login</a>
            @else
                @php
                    $userAvatar = Auth::user()->avatar ? asset('storage/photos/' . Auth::user()->avatar) : asset('images/default-avatar.png');
                @endphp
                <details class="group relative" data-menu>
                    <summary class="list-none flex cursor-pointer items-center gap-2 rounded-lg border border-slate-700 p-1 text-xs font-semibold text-slate-200 hover:border-slate-500 hover:text-white sm:px-3 sm:py-2">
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

            {{-- The panel hangs from the header, which is the nearest positioned parent. --}}
            <details class="min-[1100px]:hidden" data-menu>
                <summary class="flex h-8 w-8 shrink-0 cursor-pointer list-none items-center justify-center rounded-lg border border-slate-700 text-slate-200 hover:border-slate-500 [&::-webkit-details-marker]:hidden" aria-label="Menu">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"></path></svg>
                </summary>
                <nav class="absolute inset-x-0 top-full border-b border-slate-700 bg-slate-900 p-2 shadow-2xl" aria-label="Main menu">
                    @foreach($menu as [$label, $route, $active])
                        <a href="{{ route($route) }}" @if($active) aria-current="page" @endif class="block rounded-lg px-4 py-3 text-sm font-semibold {{ $active ? 'bg-amber-300/10 text-amber-200' : 'text-slate-200 hover:bg-slate-800' }}">{{ $label }}</a>
                    @endforeach
                    <a href="{{ route('contact_us') }}" class="block rounded-lg px-4 py-3 text-sm font-semibold text-slate-200 hover:bg-slate-800">Contact</a>
                    @guest
                        <a href="{{ route('register') }}" class="block rounded-lg px-4 py-3 text-sm font-semibold text-slate-200 hover:bg-slate-800">Sign Up</a>
                    @endguest
                </nav>
            </details>
        </div>
    </div>
</header>
<script>
    (function () {
        function closeMenus(except) {
            document.querySelectorAll('[data-menu][open]').forEach(function (menu) {
                if (menu !== except) menu.open = false;
            });
        }

        document.addEventListener('click', function (event) { closeMenus(event.target.closest('[data-menu]')); });
        document.addEventListener('keydown', function (event) { if (event.key === 'Escape') closeMenus(null); });
    })();
</script>
