<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/** An email of Aether's own. It waits, encrypted, in the queue until the change it reports is saved. */
abstract class QueuedEmail extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** Nothing goes to an address nobody has proven to own: it may be mistyped. Only the verification link does. */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return ! $notifiable instanceof User || $notifiable->hasVerifiedEmail();
    }

    /**
     * Names that other people chose, one to a line. A raw HTML block with escaped text keeps such a name from
     * becoming a Markdown link, picture or heading inside a security email. A blank line would end that block and
     * turn the rest back into Markdown, so each name is put on one line.
     *
     * @param  array<string, string>  $names  label => name
     */
    protected function chosenNames(array $names): HtmlString
    {
        $lines = array_map(fn (string $label, string $name): string => $label.': '.e(Str::squish($name)), array_keys($names), $names);

        return new HtmlString('<p>'.implode('<br>', $lines).'</p>');
    }
}
