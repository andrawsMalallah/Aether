<?php

namespace App\Support;

use RuntimeException;

/** Reads the example code shown in the guide for Browser apps, so the guide cannot differ from the tested files. */
final class IntegrationExamples
{
    /** @return array<string, string> file name => source code */
    public static function browser(): array
    {
        $examples = [];
        foreach (['auth.js', 'App.vue', 'example.css'] as $filename) {
            $source = file_get_contents(resource_path('examples/browser/'.$filename));
            if ($source === false || $source === '') {
                throw new RuntimeException('The integration example '.$filename.' is missing.');
            }
            $examples[$filename] = $source;
        }

        return $examples;
    }
}
