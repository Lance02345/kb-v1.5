@extends('layouts.modern-app')

@section('title', 'Is your car still for sale? - Kingsbridge Motors')

@section('content')
@include('modern._nav')

<main class="mx-auto w-full max-w-xl px-4 py-12">
    <section class="rounded-2xl border border-slate-800 bg-slate-900 p-6 text-center">
        <h1 class="font-display text-2xl font-bold text-white">{{ $vehicle->label() }}</h1>
        @if(session('done'))
            <p class="mt-3 text-sm text-emerald-200">{{ session('done') }}</p>
        @elseif($open)
            <p class="mt-3 text-sm text-slate-300">Is this car still for sale?</p>
            <form method="POST" action="{{ $action }}" class="mt-5 flex flex-wrap justify-center gap-3">
                @csrf
                <button name="answer" value="available" class="rounded-lg bg-amber-300 px-4 py-2 text-sm font-semibold text-slate-900 hover:bg-amber-200">Yes, still available</button>
                <button name="answer" value="sold" class="rounded-lg border border-slate-600 px-4 py-2 text-sm font-semibold text-white hover:border-slate-400">It's sold</button>
            </form>
        @else
            <p class="mt-3 text-sm text-slate-300">This listing can no longer be changed from this email.</p>
        @endif
        <a href="{{ route('user.my_list') }}" class="mt-6 inline-block text-sm text-amber-300 hover:text-amber-200">Go to my listings</a>
    </section>
</main>
@endsection
