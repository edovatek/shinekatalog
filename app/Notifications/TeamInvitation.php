<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TeamInvitation extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $token,
        public readonly string $storeName,
        public readonly string $inviterName,
        public readonly string $roleLabel,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $frontend = rtrim((string) config('shinekatalog.frontend_url'), '/');

        return (new MailMessage)
            ->subject("You're invited to help manage {$this->storeName}")
            ->greeting('You have a store invitation')
            ->line("{$this->inviterName} invited you to join {$this->storeName} on ShineKatalog as {$this->roleLabel}.")
            ->action('Review invitation', $frontend.'/?team_invite='.urlencode($this->token))
            ->line('Sign in or create an account with this email address to accept. The link works once and expires in 7 days.')
            ->line('If you were not expecting this, you can ignore this email.');
    }
}
