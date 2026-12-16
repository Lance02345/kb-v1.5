<?php

namespace App\Http\Controllers;

use App\Support\JourneyMailer;
use Illuminate\Http\Request;

class ContactController extends Controller
{
    public function store(Request $request)
    {
        $message = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:30',
            'message' => 'required|string|min:10|max:3000',
        ]);

        // "website" is hidden from people. Only bots fill it in, and they are told it worked.
        if (!$request->filled('website') && !JourneyMailer::sendContactMessage($message)) {
            return back()->withInput()->with('error', 'Your message was not sent. Please try again later or call us.');
        }

        return redirect()->route('contact_us')->with('success', 'Thanks, we got your message. We will reply by email.');
    }
}
