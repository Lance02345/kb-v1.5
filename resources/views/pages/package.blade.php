@extends('layouts.modern-app')

@section('title', 'Packages - Kingsbridge Motors')
@section('description', 'Compare listing packages and choose the best fit for your ad goals.')

@section('content')
@include('modern._nav')

<main class="w-full space-y-8 px-4 py-8 sm:px-6 lg:px-10">
    <section class="rounded-2xl border border-slate-800 bg-slate-900 p-6 sm:p-8">
        <h1 class="font-display text-3xl font-bold text-white">Sell faster with a package</h1>
        <p class="mt-2 text-sm text-slate-300">Posting is free. A package puts your car or part near the top with a "Promoted" badge. Higher-priced packages show first.</p>
    </section>

    @if($packages->isEmpty())
        <section class="rounded-2xl border border-slate-800 bg-slate-900 p-10 text-center text-sm text-slate-300">No paid packages are available right now. Posting is free.</section>
    @else
        <section class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach($packages as $package)
                <article class="rounded-2xl border border-slate-800 bg-slate-900 p-6">
                    <h2 class="font-display text-2xl font-semibold text-white">{{ $package->package_name }}</h2>
                    <p class="mt-3 text-2xl font-bold text-amber-300">{{ format_currency($package->package_amount) }}</p>
                    <p class="mt-1 text-sm text-slate-400">for {{ $package->package_duration }} days</p>
                    <p class="mt-4 text-sm text-slate-300">{{ $package->description }}</p>
                </article>
            @endforeach
        </section>
    @endif

    <a href="{{ Auth::check() ? route('user.my_list') : route('login') }}" class="inline-flex rounded-lg bg-amber-300 px-5 py-2.5 text-sm font-semibold text-slate-900 hover:bg-amber-200">Promote a listing</a>
</main>
@endsection
