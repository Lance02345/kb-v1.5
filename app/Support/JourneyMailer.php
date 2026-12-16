<?php

namespace App\Support;

use App\Mail\JourneyNotification;
use App\Models\Carevent;
use App\Models\Invoice;
use App\Models\Listing;
use App\Models\SparePart;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

class JourneyMailer
{
    public static function sendPasswordResetRequested(User $user): void
    {
        static::sendToUser(
            $user,
            'Password reset requested',
            'Reset link sent',
            'We received a password reset request for your account. If this was not you, ignore this email and secure your account.',
            'Login',
            route('user.login')
        );
    }

    public static function sendWelcome(User $user): void
    {
        static::sendToUser(
            $user,
            'Welcome to Kingsbridge Motors',
            'Welcome aboard',
            'Your account is ready. You can now create listings, upload spare parts, and manage invoices.',
            'Go to Dashboard',
            route('user.my_list')
        );
    }

    public static function sendPasswordChanged(User $user): void
    {
        static::sendToUser(
            $user,
            'Your password was changed',
            'Password updated',
            'Your Kingsbridge password has been changed successfully. If this was not you, contact support immediately.',
            'Login',
            route('user.login')
        );
    }

    public static function sendVehicleListingSubmitted(Listing $listing, Vehicle $vehicle): void
    {
        $user = $listing->user;
        if (!$user) {
            return;
        }

        static::sendToUser(
            $user,
            'Vehicle listing submitted',
            'Listing received',
            'Your vehicle listing has been submitted and is now awaiting review.',
            'View Listing',
            route('user.show_vehiclesale', [$listing->id, $vehicle->id]),
            [
                'Listing ID' => (string) $listing->id,
                'Status' => (string) $listing->ads_status,
            ]
        );
    }

    public static function sendCarHireSubmitted(Listing $listing, Vehicle $vehicle): void
    {
        $user = $listing->user;
        if (!$user) {
            return;
        }

        static::sendToUser(
            $user,
            'Car hire listing submitted',
            'Car hire listing received',
            'Your car hire listing has been submitted and is pending review.',
            'View Car Hire Listing',
            route('user.show_carhire', [$listing->id, $vehicle->id]),
            [
                'Listing ID' => (string) $listing->id,
                'Status' => (string) $listing->ads_status,
            ]
        );
    }

    public static function sendSparePartSubmitted(SparePart $sparePart): void
    {
        if (!$sparePart->user) {
            return;
        }

        static::sendToUser(
            $sparePart->user,
            'Spare part submitted',
            'Spare part listing received',
            'Your spare part has been posted successfully.',
            'View Spare Part',
            route('sparepart', $sparePart->id),
            [
                'Spare Part ID' => (string) $sparePart->id,
                'Item' => (string) $sparePart->item_name,
            ]
        );
    }

    public static function sendCareventSubmitted(Carevent $carevent): void
    {
        if (!$carevent->user) {
            return;
        }

        static::sendToUser(
            $carevent->user,
            'Event submitted',
            'Event listing received',
            'Your event has been submitted successfully and is now live on the events page.',
            'View Events',
            route('event'),
            [
                'Event ID' => (string) $carevent->id,
                'Title' => (string) $carevent->event_title,
                'Date' => (string) $carevent->event_date,
                'Time' => (string) $carevent->event_time,
            ]
        );
    }

    public static function sendListingStatusUpdated(Listing $listing, ?string $oldStatus = null, ?string $reason = null): void
    {
        $user = $listing->user;
        if (!$user) {
            return;
        }

        $status = strtoupper((string) $listing->ads_status);
        $vehicle = $listing->vehicles()->first();
        $ctaUrl = route('user.my_list');

        if ($vehicle) {
            $ctaUrl = (int) $listing->category_id === 4
                ? route('user.show_carhire', [$listing->id, $vehicle->id])
                : route('user.show_vehiclesale', [$listing->id, $vehicle->id]);
        }

        $message = 'Your listing status is now ' . $status . '.';
        if (!empty($reason)) {
            $message .= ' Admin note: ' . $reason;
        }

        $details = [
            'Listing ID' => (string) $listing->id,
            'Previous Status' => $oldStatus ?: '-',
            'Current Status' => $status,
        ];
        if (!empty($reason)) {
            $details['Admin Note'] = $reason;
        }

        static::sendToUser(
            $user,
            'Listing status updated',
            'Listing status changed',
            $message,
            'View Listing',
            $ctaUrl,
            $details
        );
    }

    public static function sendListingEdited(Listing $listing, Vehicle $vehicle, string $listingType = 'vehicle'): void
    {
        $user = $listing->user;
        if (!$user) {
            return;
        }

        $isCarHire = mb_strtolower($listingType) === 'car hire';
        $ctaUrl = $isCarHire
            ? route('user.show_carhire', [$listing->id, $vehicle->id])
            : route('user.show_vehiclesale', [$listing->id, $vehicle->id]);

        static::sendToUser(
            $user,
            'Listing updated',
            'Your listing was updated',
            'Your listing details and/or photos were updated successfully.',
            'View Listing',
            $ctaUrl,
            [
                'Listing ID' => (string) $listing->id,
                'Type' => $isCarHire ? 'Car Hire' : 'Vehicle Sale',
                'Status' => (string) $listing->ads_status,
            ]
        );
    }

    public static function sendInvoiceGenerated(Invoice $invoice): void
    {
        $user = $invoice->user;
        if (!$user) {
            return;
        }

        static::sendToUser(
            $user,
            'Invoice generated',
            'Your invoice is ready',
            'An invoice has been generated for your listing. You can view and download it from your account.',
            'View Invoice',
            route('user.invoice.show', $invoice->id),
            [
                'Invoice ID' => (string) $invoice->id,
                'Status' => (string) $invoice->status,
                'Total' => 'Ksh ' . number_format((float) $invoice->total, 2),
            ]
        );
    }

    public static function sendInvoiceStatusUpdated(Invoice $invoice, ?string $oldStatus = null): void
    {
        $user = $invoice->user;
        if (!$user) {
            return;
        }

        $status = strtoupper((string) $invoice->status);
        static::sendToUser(
            $user,
            'Invoice status updated',
            'Invoice status changed',
            'Your invoice status is now ' . $status . '.',
            'View Invoice',
            route('user.invoice.show', $invoice->id),
            [
                'Invoice ID' => (string) $invoice->id,
                'Previous Status' => $oldStatus ?: '-',
                'Current Status' => $status,
            ]
        );
    }

    public static function sendInvoiceDueReminder(Invoice $invoice): void
    {
        $user = $invoice->user;
        if (!$user) {
            return;
        }

        static::sendToUser(
            $user,
            'Invoice due reminder',
            'Invoice due soon',
            'Your invoice is due soon. Please complete payment to avoid service interruption.',
            'View Invoice',
            route('user.invoice.show', $invoice->id),
            [
                'Invoice ID' => (string) $invoice->id,
                'Due Date' => (string) $invoice->due_date,
                'Status' => strtoupper((string) $invoice->status),
                'Total' => 'Ksh ' . number_format((float) $invoice->total, 2),
            ]
        );
    }

    public static function sendListingExpiringSoon(Listing $listing, int $daysLeft): void
    {
        $user = $listing->user;
        if (!$user) {
            return;
        }

        $vehicle = $listing->vehicles()->first();
        $ctaUrl = route('user.my_list');
        if ($vehicle) {
            $ctaUrl = (int) $listing->category_id === 4
                ? route('user.show_carhire', [$listing->id, $vehicle->id])
                : route('user.show_vehiclesale', [$listing->id, $vehicle->id]);
        }

        static::sendToUser(
            $user,
            'Listing expiry reminder',
            'Listing expiring soon',
            'Your listing will expire in ' . $daysLeft . ' day(s). Renew it to keep it visible.',
            'Manage Listings',
            route('user.my_list'),
            [
                'Listing ID' => (string) $listing->id,
                'Expires On' => (string) $listing->ads_duration,
                'Status' => (string) $listing->ads_status,
                'View URL' => $ctaUrl,
            ]
        );
    }

    public static function sendListingExpired(Listing $listing): void
    {
        $user = $listing->user;
        if (!$user) {
            return;
        }

        static::sendToUser(
            $user,
            'Your listing has expired',
            'Listing expired',
            'Your listing reached its end date and is no longer shown to buyers. If the vehicle is still for sale, open Expired Listings and choose Renew 30d to put it back.',
            'Renew Listing',
            route('user.expired_list'),
            [
                'Listing ID' => (string) $listing->id,
                'Ended On' => (string) $listing->ads_duration,
            ]
        );
    }

    /** @param \App\Models\Favourites[] $drops */
    public static function sendPriceDrops(User $user, array $drops): bool
    {
        $details = [];
        foreach ($drops as $favourite) {
            $details[$favourite->vehicle->label() . ' (#' . $favourite->vehicle->listing_id . ')'] =
                format_currency($favourite->last_seen_price) . ' → ' . format_currency($favourite->vehicle->price);
        }

        $count = count($drops);

        return static::sendUpdate(
            $user,
            $count === 1 ? 'Price drop on a car you saved' : "Price drops on {$count} cars you saved",
            'Good news: the price dropped',
            $count === 1 ? 'A car in your favourites just got cheaper.' : 'Some cars in your favourites just got cheaper.',
            'View Favourites',
            route('user.favourite_list'),
            $details
        );
    }

    public static function sendWeeklyReport(User $user, array $lines, int $total): bool
    {
        $message = 'Here is how your live cars are doing.';
        if ($total > count($lines)) {
            $message .= ' Showing your ' . count($lines) . ' most viewed of ' . $total . '.';
        }

        return static::sendUpdate($user, 'Your weekly car report', 'Your week on Kingsbridge', $message, 'Manage Listings', route('user.my_list'), $lines);
    }

    public static function sendAvailabilityCheck(Listing $listing): bool
    {
        $user = $listing->user;
        $vehicle = $listing->vehicles->first();
        if (!$user || !$vehicle) {
            return false;
        }

        return static::sendUpdate(
            $user,
            'Is your ' . $vehicle->label() . ' still for sale?',
            'Still for sale?',
            'Your ' . $vehicle->label() . ' has been listed for a while. Tell us if it is sold or still available. Saying it is available keeps it live for at least 30 more days, free.',
            'Answer Now',
            static::signedUrl('email.availability', ['listing' => $listing->id], 14),
            ['Listing ID' => (string) $listing->id, 'Price' => format_currency($vehicle->price)]
        );
    }

    public static function sendAddPhoneReminder(User $user): bool
    {
        return static::sendUpdate(
            $user,
            'Add your phone number',
            'One step left',
            'Your account has no phone number, so buyers cannot call or WhatsApp you about anything you list. Adding it takes a minute.',
            'Add Phone Number',
            route('user.user_profile', $user->id)
        );
    }

    public static function sendInvoiceOverdue(Invoice $invoice, int $daysLeft): void
    {
        if (!$invoice->user) {
            return;
        }

        static::sendToUser(
            $invoice->user,
            'Invoice overdue',
            'Your invoice is overdue',
            "Your invoice has not been paid. It will be cancelled in {$daysLeft} days. If you no longer want the package, you don't need to do anything.",
            'Pay Invoice',
            route('user.invoice.show', $invoice->id),
            [
                'Invoice ID' => (string) $invoice->id,
                'Due Date' => (string) $invoice->due_date,
                'Total' => 'Ksh ' . number_format((float) $invoice->total, 2),
            ]
        );
    }

    /** @return string[] */
    public static function adminEmails(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) config('automation.summary_email')))))
            ?: User::whereHas('roles', fn ($query) => $query->where('roles.id', 1))->pluck('email')->all();
    }

    /** Sends a contact form message to the admins. True when at least one email went out. */
    public static function sendContactMessage(array $message): bool
    {
        $sent = false;

        foreach (static::adminEmails() as $email) {
            $mail = new JourneyNotification(
                'Website message from ' . $message['name'],
                'New message from the contact page',
                $message['message'],
                null,
                null,
                ['Name' => $message['name'], 'Email' => $message['email'], 'Phone' => ($message['phone'] ?? null) ?: '-']
            );
            $sent = static::deliver($email, $mail->replyTo($message['email'], $message['name'])) || $sent;
        }

        return $sent;
    }

    public static function sendAdminSummary(string $email, array $details): bool
    {
        return static::deliver($email, new JourneyNotification(
            'Daily summary - ' . now()->timezone('Africa/Nairobi')->format('d M Y'),
            'Last 24 hours',
            'What happened on the site since yesterday.',
            'Review Listings',
            route('admin.listing.index'),
            $details
        ));
    }

    public static function failureKey(\DateTimeInterface $day): string
    {
        return 'email-failures:' . $day->format('Y-m-d');
    }

    /** Optional emails: skipped for people who opted out, and always with an unsubscribe link. */
    private static function sendUpdate(User $user, string $subject, string $heading, string $message, string $ctaText, string $ctaUrl, array $details = []): bool
    {
        if ($user->updates_opted_out_at || $user->isBlocked() || empty($user->email)) {
            return false;
        }

        return static::deliver($user->email, new JourneyNotification(
            $subject, $heading, $message, $ctaText, $ctaUrl, $details,
            static::signedUrl('email.unsubscribe', ['user' => $user->id])
        ));
    }

    /** Signed without the domain, so links work with and without "www". */
    private static function signedUrl(string $route, array $parameters, ?int $days = null): string
    {
        return url(URL::signedRoute($route, $parameters, $days ? now()->addDays($days) : null, false));
    }

    public static function sendProfileUpdated(User $user, array $changes): void
    {
        if (empty($changes)) {
            return;
        }

        static::sendToUser(
            $user,
            'Profile updated',
            'Your profile was changed',
            'Your account profile details were updated. If this was not you, contact support immediately.',
            'View Profile',
            route('user.user_profile', $user->id),
            $changes
        );
    }

    private static function sendToUser(
        User $user,
        string $subject,
        string $heading,
        string $message,
        ?string $ctaText = null,
        ?string $ctaUrl = null,
        array $details = []
    ): void {
        if ($user->isBlocked() || empty($user->email)) {
            return;
        }

        static::deliver($user->email, new JourneyNotification($subject, $heading, $message, $ctaText, $ctaUrl, $details));
    }

    private static function deliver(string $email, JourneyNotification $mail): bool
    {
        try {
            Mail::to($email)->send($mail);

            return true;
        } catch (\Throwable $e) {
            Log::warning('Journey email failed', [
                'email' => $email,
                'subject' => $mail->subjectLine,
                'message' => $e->getMessage(),
            ]);
            Cache::add(static::failureKey(now()), 0, now()->addDays(3));
            Cache::increment(static::failureKey(now()));

            return false;
        }
    }
}
