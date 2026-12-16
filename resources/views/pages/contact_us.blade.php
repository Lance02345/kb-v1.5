@extends('layouts.modern-app')

@section('title', 'Contact Us - Kingsbridge Motors')
@section('description', 'Ask Kingsbridge Motors about buying, selling or promoting a car or spare part.')

@section('content')
@include('modern._nav')

@php($field = 'w-full rounded-lg border border-slate-700 bg-slate-950/70 px-3 py-2 text-sm text-white focus:border-amber-300 focus:outline-none')

<main class="grid w-full gap-6 px-4 py-10 sm:px-6 lg:grid-cols-3 lg:px-10">
    <section class="space-y-4 rounded-2xl border border-slate-800 bg-slate-900 p-6 sm:p-8">
        <h1 class="font-display text-3xl font-bold text-white">Contact us</h1>
        <p class="text-sm text-slate-300">Questions about a listing, a payment or your account? Send us a message and we will reply by email.</p>
        <div class="space-y-3 text-sm">
            <p class="text-slate-400">Phone<br><a href="tel:+254703126261" class="font-semibold text-white hover:text-amber-200">+254 703 126 261</a></p>
            <p class="text-slate-400">Location<br><span class="font-semibold text-white">Nandi Road, Karen, Nairobi</span></p>
        </div>
        <p class="text-sm text-slate-400">To ask about a car or part, open its page and contact the seller there.</p>
    </section>

    <section class="rounded-2xl border border-slate-800 bg-slate-900 p-6 sm:p-8 lg:col-span-2">
        <form action="{{ route('contact.send') }}" method="POST" class="space-y-4">
            @csrf
            <div class="hidden" aria-hidden="true">
                <label>Leave this empty <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="name" class="mb-1 block text-sm font-medium text-slate-200">Name</label>
                    <input id="name" type="text" name="name" value="{{ old('name', Auth::user()?->name) }}" maxlength="100" required autocomplete="name" class="{{ $field }}">
                    @error('name')<p class="mt-1 text-xs text-rose-300">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="email" class="mb-1 block text-sm font-medium text-slate-200">Email</label>
                    <input id="email" type="email" name="email" value="{{ old('email', Auth::user()?->email) }}" required autocomplete="email" class="{{ $field }}">
                    @error('email')<p class="mt-1 text-xs text-rose-300">{{ $message }}</p>@enderror
                </div>
            </div>
            <div>
                <label for="phone" class="mb-1 block text-sm font-medium text-slate-200">Phone (optional)</label>
                <input id="phone" type="tel" name="phone" value="{{ old('phone', Auth::user()?->phone_number) }}" maxlength="30" autocomplete="tel" class="{{ $field }}">
                @error('phone')<p class="mt-1 text-xs text-rose-300">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="message" class="mb-1 block text-sm font-medium text-slate-200">Message</label>
                <textarea id="message" name="message" rows="6" minlength="10" maxlength="3000" required class="{{ $field }}">{{ old('message') }}</textarea>
                @error('message')<p class="mt-1 text-xs text-rose-300">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="rounded-lg bg-amber-300 px-5 py-2.5 text-sm font-semibold text-slate-900 hover:bg-amber-200">Send message</button>
        </form>
    </section>
</main>
@endsection
