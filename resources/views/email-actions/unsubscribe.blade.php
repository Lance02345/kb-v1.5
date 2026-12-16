@extends('layouts.modern-app')

@section('title', 'Email updates - Kingsbridge Motors')

@section('content')
@include('modern._nav')

<main class="mx-auto w-full max-w-xl px-4 py-12">
    <section class="rounded-2xl border border-slate-800 bg-slate-900 p-6 text-center">
        <h1 class="font-display text-2xl font-bold text-white">Email updates</h1>
        @if(session('done'))
            <p class="mt-3 text-sm text-emerald-200">{{ session('done') }}</p>
        @else
            <p class="mt-3 text-sm text-slate-300">Stop weekly reports, price-drop alerts and listing check-ins?</p>
            <form method="POST" action="{{ $action }}" class="mt-5">
                @csrf
                <button class="rounded-lg bg-amber-300 px-4 py-2 text-sm font-semibold text-slate-900 hover:bg-amber-200">Unsubscribe</button>
            </form>
        @endif
    </section>
</main>
@endsection
