<?php
namespace App\Notifications;
use App\Models\Subscription;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
class SubscriptionExpiring extends Notification implements ShouldQueue {
    use Queueable;
    public function __construct(public Subscription $subscription,public int $days){}
    public function via(object $notifiable): array{return ['mail'];}
    public function toMail(object $notifiable): MailMessage {
        $store=$this->subscription->store;
        return (new MailMessage)->subject("{$store->name} Starter expires in {$this->days} day".($this->days===1?'':'s'))
            ->greeting("Hello {$notifiable->name},")
            ->line("Your ShineKatalog Starter plan for {$store->name} expires on {$this->subscription->renews_at->format('F j, Y g:i A')}.")
            ->line('After expiration, nine products and up to three images per product remain public. Additional products and images stay safely stored.')
            ->action('Review and renew your store',rtrim(config('shinekatalog.frontend_url'),'/').'/?store='.$store->slug)
            ->line('Renewing Starter restores your stored products and images immediately.');
    }
}
