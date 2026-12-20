<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ProductInquiryMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public array $details) {}

    public function build(): self
    {
        return $this->subject('Product inquiry: '.$this->details['product_name'])
            ->replyTo($this->details['customer_email'], $this->details['customer_name'])
            ->text('emails.product-inquiry');
    }
}
