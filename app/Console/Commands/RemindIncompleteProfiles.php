<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\JourneyMailer;
use Illuminate\Console\Command;

class RemindIncompleteProfiles extends Command
{
    protected $signature = 'users:remind-phone';

    protected $description = 'Remind people who signed up two days ago to add a phone number';

    public function handle(): int
    {
        // A one-day window means each person is reminded once.
        $sent = User::query()
            ->where(fn ($q) => $q->whereNull('phone_number')->orWhere('phone_number', ''))
            ->whereDate('created_at', now()->subDays(2)->toDateString())
            ->get()
            ->filter(fn (User $user) => JourneyMailer::sendAddPhoneReminder($user))
            ->count();

        $this->info("Phone reminders sent: {$sent}.");

        return self::SUCCESS;
    }
}
