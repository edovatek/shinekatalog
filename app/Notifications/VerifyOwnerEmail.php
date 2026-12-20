<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VerifyOwnerEmail extends Notification
{
    use Queueable;

    public function __construct(public readonly string $token, public readonly ?string $storeName = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $frontend = rtrim((string) config('shinekatalog.frontend_url'), '/');
        $url = $frontend.'/?verify_email='.urlencode($this->token);
        $intro = $this->storeName
            ? "Confirm your email to claim {$this->storeName} and open its protected owner dashboard."
            : 'Confirm your email to activate your ShineKatalog owner account.';

        return (new MailMessage)
            ->subject('Confirm your ShineKatalog owner email')
            ->greeting('Welcome to ShineKatalog AI!')
            ->line($intro)
            ->action('Confirm email and continue', $url)
            ->line('This verification link expires in 60 minutes. Your pending store name is reserved for 24 hours.')
            ->line('If you did not create this account, you can safely ignore this email.');
    }
}
