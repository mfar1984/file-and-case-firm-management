<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** One email per user listing workflow steps that are due soon or overdue. */
class WorkflowDeadlineDigest extends Mailable
{
    use Queueable, SerializesModels;

    /** @param array<int, array{case_number:string, case_title:?string, step:string, due:string, overdue:bool, days:int, url:string}> $items */
    public function __construct(public string $userName, public array $items, public ?string $firmName = null)
    {
    }

    public function envelope(): Envelope
    {
        $overdue = collect($this->items)->where('overdue', true)->count();

        return new Envelope(
            subject: $overdue
                ? "Case deadlines: {$overdue} overdue, ".(count($this->items) - $overdue).' due soon'
                : 'Case deadlines: '.count($this->items).' due soon',
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.workflow-deadlines');
    }
}
