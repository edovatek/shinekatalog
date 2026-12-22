<?php

namespace App\Jobs;

use App\Mail\OwnerCampaignMail;
use App\Models\OwnerEmailCampaign;
use App\Models\OwnerEmailRecipient;
use App\Models\Store;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

class SendOwnerCampaignEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const PER_MINUTE = 3;

    public const SECONDS_APART = 20;

    /** Only real send errors count toward giving up. Waiting for a turn does not. */
    public int $maxExceptions = 3;

    public array $backoff = [60, 300, 900];

    public function __construct(public int $recipientId) {}

    /** Keep waiting through a stopped worker or a reached daily limit, but never send week-old mail. */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addDays(7);
    }

    public static function perDay(): int
    {
        return max(1, (int) config('shinekatalog.campaign_daily_limit', 500));
    }

    public static function placeholders(string $ownerName, Store $store): array
    {
        return [
            '{owner_name}' => $ownerName,
            '{store_name}' => $store->name,
            '{plan_name}' => ucfirst($store->plan),
            '{expiry_date}' => $store->subscription?->renews_at?->format('F j, Y') ?? 'not currently scheduled',
        ];
    }

    public function handle(): void
    {
        $recipient = OwnerEmailRecipient::with(['campaign', 'user', 'store.subscription'])->find($this->recipientId);
        if (! $recipient || $recipient->status !== 'queued') {
            return;
        }

        foreach (['owner-campaign-mail:day' => self::perDay(), 'owner-campaign-mail:minute' => self::PER_MINUTE] as $key => $limit) {
            if (RateLimiter::tooManyAttempts($key, $limit)) {
                // Go to the back of the line instead of asking again every few seconds.
                $ahead = OwnerEmailRecipient::where('status', 'queued')->where('id', '<', $recipient->id)->count();
                $this->release(max(RateLimiter::availableIn($key), $ahead * self::SECONDS_APART) + 1);

                return;
            }
        }
        RateLimiter::hit('owner-campaign-mail:day', 86400);
        RateLimiter::hit('owner-campaign-mail:minute', 60);

        $values = self::placeholders($recipient->user->name, $recipient->store);
        Mail::to($recipient->email)->send(new OwnerCampaignMail(strtr($recipient->campaign->subject, $values), strtr($recipient->campaign->body, $values)));
        $recipient->update(['status' => 'sent', 'sent_at' => now(), 'error' => null]);
        $this->finishCampaign($recipient->campaign);
    }

    public function failed(?Throwable $error): void
    {
        $recipient = OwnerEmailRecipient::with('campaign')->find($this->recipientId);
        if (! $recipient || $recipient->status === 'sent') {
            return;
        }
        $message = $error instanceof MaxAttemptsExceededException ? 'Not sent within 7 days, so it was cancelled.' : ($error?->getMessage() ?? 'Unknown error.');
        $recipient->update(['status' => 'failed', 'error' => mb_substr($message, 0, 2000)]);
        $this->finishCampaign($recipient->campaign);
    }

    private function finishCampaign(OwnerEmailCampaign $campaign): void
    {
        if ($campaign->recipients()->where('status', 'queued')->exists()) {
            return;
        }
        $campaign->update(['status' => $campaign->recipients()->where('status', 'failed')->exists() ? 'completed_failures' : 'completed']);
    }
}
