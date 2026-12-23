<?php

namespace App\Mail;

use App\Models\BoardViewer;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

/** Tells someone they can now read a private board, and how to sign in to see it. */
class BoardAccessMail extends Mailable
{
    use Queueable;

    public function __construct(public BoardViewer $viewer) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'You can now see '.Str::squish($this->viewer->board->title));
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.board-access-text',
            with: [
                'boardTitle' => $this->viewer->board->title,
                'workspaceName' => $this->viewer->board->workspace->name,
                'email' => $this->viewer->email,
                'url' => route('board-access.show', (string) $this->viewer->token_encrypted),
            ],
        );
    }
}
