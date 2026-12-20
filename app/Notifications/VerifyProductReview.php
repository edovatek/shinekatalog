<?php

namespace App\Notifications;

use App\Models\ProductReview;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VerifyProductReview extends Notification
{
    use Queueable;

    public function __construct(public readonly ProductReview $review, public readonly string $token) {}
    public function via(object $notifiable): array { return ['mail']; }
    public function toMail(object $notifiable): MailMessage
    {
        $url=rtrim((string)config('shinekatalog.frontend_url'),'/').'/?verify_review='.urlencode($this->token);
        return (new MailMessage)
            ->subject('Confirm your review for '.$this->review->product->name)
            ->greeting('Confirm your ShineKatalog review')
            ->line('You submitted a '.$this->review->rating.'-star review for '.$this->review->product->name.'.')
            ->action('Confirm my review',$url)
            ->line('After confirmation, the review will follow this store’s moderation settings.')
            ->line('If you did not submit this review, ignore this email.');
    }
}
