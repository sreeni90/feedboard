<?php

namespace App\Mail;

use App\Models\Subscription;
use App\Support\Subscriptions;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

/** The double opt-in email. Nothing else goes to the address until the link is used. */
class SubscriptionConfirmMail extends Mailable
{
    use Queueable;

    public function __construct(public Subscription $subscription) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Confirm your updates from '.Str::squish($this->subscription->board->title));
    }

    public function content(): Content
    {
        $post = $this->subscription->post;

        return new Content(
            text: 'mail.subscription-confirm-text',
            with: [
                'appName' => config('app.name'),
                'boardTitle' => $this->subscription->board->title,
                'postTitle' => $post?->title,
                'url' => route('subscriptions.confirm.show', $this->subscription->token()),
                'days' => Subscriptions::PENDING_DAYS,
            ],
        );
    }
}
