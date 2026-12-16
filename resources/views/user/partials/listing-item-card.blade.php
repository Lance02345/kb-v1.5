{{-- A spare part, garage or event on the listings dashboard. Cars have their own, fuller card. --}}
<article class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-900">
    <div class="grid gap-0 lg:grid-cols-12">
        <a href="{{ $item['view'] }}" class="block lg:col-span-4">
            <img src="{{ asset($item['image'] ?: 'images/land1.jpg') }}" alt="{{ $item['title'] }}" loading="lazy" class="h-64 w-full object-cover">
        </a>
        <div class="space-y-4 p-5 lg:col-span-8">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h3 class="font-display text-xl font-semibold text-white">{{ $item['title'] }}</h3>
                    <p class="mt-1 text-xs text-slate-400">Listing #{{ $listing->id }} · {{ $item['location'] ?: 'No location' }} · {{ optional($listing->created_at)->format('d M Y') }}</p>
                </div>
                <span class="rounded-full border border-sky-300/40 bg-sky-300/10 px-3 py-1 text-xs font-semibold text-sky-200">{{ $item['type'] }}</span>
            </div>

            @if($item['price'] !== null)
                <div class="grid gap-2 text-sm text-slate-300 sm:grid-cols-2 xl:grid-cols-4">
                    <p class="rounded-lg border border-slate-800 bg-slate-950/40 px-3 py-2">{{ $item['type'] === 'Event' ? 'Ticket' : 'Price' }}: <span class="font-semibold text-white">{{ format_currency($item['price']) }}</span></p>
                </div>
            @endif

            @if(!empty($item['promoted_until']))
                <p class="text-sm font-semibold text-amber-200">Promoted until {{ $item['promoted_until']->format('d M Y') }}</p>
            @endif

            <div class="flex flex-wrap gap-2">
                <a href="{{ $item['view'] }}" class="rounded-lg bg-amber-300 px-3 py-2 text-xs font-semibold uppercase tracking-wide text-slate-900 hover:bg-amber-200">View</a>
                @if($item['edit'])
                    <a href="{{ $item['edit'] }}" class="rounded-lg border border-slate-700 px-3 py-2 text-xs font-semibold uppercase tracking-wide text-slate-200 hover:border-slate-500">Edit</a>
                @endif
                @if(!empty($item['promote']))
                    <a href="{{ $item['promote'] }}" class="rounded-lg border border-amber-300/40 bg-amber-300/10 px-3 py-2 text-xs font-semibold uppercase tracking-wide text-amber-200 hover:bg-amber-300/20">{{ empty($item['promoted_until']) ? 'Promote' : 'Extend' }}</a>
                @endif
                @if($item['delete'])
                    <form action="{{ $item['delete'] }}" method="post" onsubmit="return confirm('Are you sure you want to delete this listing?');">
                        @method('DELETE')
                        @csrf
                        <button type="submit" class="rounded-lg border border-rose-400/40 bg-rose-400/10 px-3 py-2 text-xs font-semibold uppercase tracking-wide text-rose-200 hover:bg-rose-400/20">Delete</button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</article>
