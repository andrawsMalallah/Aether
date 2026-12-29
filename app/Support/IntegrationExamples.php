<?php

namespace App\Support;

use App\Enums\OAuthAppType;
use RuntimeException;

/** Reads the example code shown in the integration guides, so a guide cannot differ from the tested files. */
final class IntegrationExamples
{
    /** @return array<string, string> file name => source code */
    public static function for(OAuthAppType $type): array
    {
        [$folder, $filenames] = match ($type) {
            OAuthAppType::Web => ['laravel', ['oidc.php', 'AetherExampleCallbackRequest.php', 'RevokeAetherExampleToken.php', 'AetherExampleController.php', 'web.php', 'aether-example.blade.php']],
            OAuthAppType::Spa => ['browser', ['auth.js', 'App.vue', 'example.css']],
            OAuthAppType::Machine => ['machine', ['aether-machine.php', 'ReadAetherStats.php']],
            OAuthAppType::Mobile => ['mobile', []],
        };

        $examples = [];
        foreach ($filenames as $filename) {
            $source = file_get_contents(resource_path('examples/'.$folder.'/'.$filename));
            if ($source === false || $source === '') {
                throw new RuntimeException('The integration example '.$filename.' is missing.');
            }
            $examples[$filename] = $source;
        }

        return $examples;
    }
}
