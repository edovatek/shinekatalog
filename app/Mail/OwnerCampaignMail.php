<?php
namespace App\Mail;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
class OwnerCampaignMail extends Mailable {
    use Queueable, SerializesModels;
    public function __construct(public string $mailSubject, public string $mailBody) {}
    public function build(){return $this->subject($this->mailSubject)->view('emails.owner-campaign')->with(['content'=>$this->mailBody]);}
}
