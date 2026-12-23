<?php

namespace App\Mail;

use App\Enums\PostStatus;
use App\Models\Comment;
use App\Models\Post;
use App\Models\StatusEvent;
use App\Models\Subscription;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Str;

/**
 * A status change, a new reply or a new request, sent to one follower. Carries the
 * RFC 8058 one-click unsubscribe headers, so mail apps can show their own button.
 */
class SubscriptionUpdateMail extends Mailable
{
    use Queueable;

    public function __construct(
        public Subscription $subscription,
        public string $kind,
        public Post $post,
        public StatusEvent|Comment|null $detail,
    ) {}

    public function envelope(): Envelope
    {
        // Titles are user text: one line, so they can never add a header.
        $board = Str::squish($this->post->board->title);
        $title = Str::squish($this->post->title);

        return new Envelope(subject: match ($this->kind) {
            'status' => "[{$board}] {$title}: now ".PostStatus::from($this->detail->new_status)->label(),
            'comment' => "[{$board}] New reply on {$title}",
            default => "[{$board}] New request: {$title}",
        });
    }

    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->unsubscribeUrl().'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
            'Auto-Submitted' => 'auto-generated',
        ]);
    }

    public function content(): Content
    {
        $detail = $this->detail;

        return new Content(
            text: 'mail.subscription-update-text',
            with: [
                'kind' => $this->kind,
                'boardTitle' => $this->post->board->title,
                'postTitle' => $this->post->title,
                'postUrl' => route('posts.show', [$this->post->board->slug, $this->post->id]),
                'status' => $detail instanceof StatusEvent ? PostStatus::from($detail->new_status)->label() : null,
                'explanation' => $detail instanceof StatusEvent ? $detail->explanation : null,
                'commentAuthor' => $detail instanceof Comment ? $detail->authorName().($detail->by_team ? ' (team)' : '') : null,
                'commentBody' => $detail instanceof Comment ? Str::limit($detail->body, 1500) : null,
                'excerpt' => $this->kind === 'post' ? Str::limit($this->post->body, 500) : null,
                'followsWhat' => $this->subscription->post_id ? 'this request' : 'the '.$this->post->board->title.' board',
                'unsubscribeUrl' => $this->unsubscribeUrl(),
            ],
        );
    }

    private function unsubscribeUrl(): string
    {
        return route('unsubscribe.show', $this->subscription->token());
    }
}
