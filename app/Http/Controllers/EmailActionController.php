<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Pages reached from signed links in emails, so no login is needed. Opening a link only shows
 * a page: email scanners open links too, so changes always need a button press.
 */
class EmailActionController extends Controller
{
    public function availability(Request $request, Listing $listing)
    {
        return view('email-actions.availability', [
            'vehicle' => $listing->vehicles()->with('carmodel.carmake')->firstOrFail(),
            'action' => $request->getRequestUri(),
            'open' => $this->canAnswer($listing),
        ]);
    }

    public function answerAvailability(Request $request, Listing $listing)
    {
        $answer = $request->validate(['answer' => 'required|in:sold,available'])['answer'];
        $page = redirect()->to($request->getRequestUri());

        if (!$this->canAnswer($listing)) {
            return $page->with('done', 'This listing can no longer be changed from this email. Log in to manage it.');
        }

        if ($answer === 'sold') {
            $listing->update(['ads_status' => 'Sold']);

            return $page->with('done', 'Congratulations on the sale! The car is now marked as sold.');
        }

        $newEnd = now()->addDays(30)->startOfDay();
        $listing->update([
            'ads_status' => 'Approved',
            'ads_duration' => ($listing->endDate()?->gt($newEnd) ? $listing->endDate() : $newEnd)->format('Y-m-d'),
        ]);

        return $page->with('done', 'Thanks! Your car stays live until ' . $listing->endDate()->format('d M Y') . '.');
    }

    public function unsubscribe(Request $request, User $user)
    {
        return view('email-actions.unsubscribe', ['action' => $request->getRequestUri()]);
    }

    public function confirmUnsubscribe(Request $request, User $user)
    {
        $user->forceFill(['updates_opted_out_at' => now()])->save();

        return redirect()->to($request->getRequestUri())
            ->with('done', "You won't get these updates any more. We'll still email you about your account, listings and payments.");
    }

    private function canAnswer(Listing $listing): bool
    {
        return in_array($listing->ads_status, [...Listing::LIVE_STATUSES, 'Expired'], true) && empty($listing->review_reason)
            && !$listing->user?->isBlocked();
    }
}
