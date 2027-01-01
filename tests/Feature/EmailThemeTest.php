<?php

use App\Models\User;
use App\Notifications\NewBrowserSignIn;

/** The WCAG contrast between two colours written as #rrggbb. */
function colourContrast(string $first, string $second): float
{
    $luminance = function (string $colour): float {
        $channels = array_map(function (string $pair): float {
            $value = hexdec($pair) / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($colour, '#'), 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    };
    [$darker, $lighter] = collect([$luminance($first), $luminance($second)])->sort()->values()->all();

    return ($lighter + 0.05) / ($darker + 0.05);
}

/** The inline style of the button in a real email, which is all that most mail apps read. */
function emailButtonStyle(): string
{
    $html = (string) (new NewBrowserSignIn('Chrome on Windows', '127.0.0.1', 'now'))
        ->toMail(User::factory()->make())
        ->render();

    preg_match('/<a [^>]*class="button button-primary"[^>]*style="([^"]*)"/', $html, $button);

    return $button[1] ?? '';
}

// In dark mode, phone mail apps darken the white card but can leave a dark button as it is.
it('keeps the email button visible on a light card and on a darkened one', function (): void {
    preg_match('/background-color: (#[0-9a-f]{6})/i', emailButtonStyle(), $background);

    expect($background)->toHaveCount(2)
        // The white label, and the button on the light card.
        ->and(colourContrast($background[1], '#ffffff'))->toBeGreaterThanOrEqual(4.5)
        // Gmail's dark card.
        ->and(colourContrast($background[1], '#1f1f1f'))->toBeGreaterThanOrEqual(3.0);
});

// The Gmail phone app repaints border colours in dark mode and leaves background images alone.
it('paints the whole email button as one shape that dark mode cannot split', function (): void {
    $style = emailButtonStyle();

    expect($style)->toContain('background-image: linear-gradient(#2563d9, #2563d9)')
        ->toContain('padding: 8px 18px')
        // Not "border-radius", and not the "mso-" border that only Outlook reads.
        ->not->toMatch('/(?<![\w-])border(?:-(?:top|right|bottom|left))?:/');
});
