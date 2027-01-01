<?php

use Illuminate\Support\Facades\File;

/** @return array<string, string> Path below the folder => content. */
function frontendFiles(string $folder, string $extension): array
{
    $files = [];
    foreach (File::allFiles(resource_path($folder)) as $file) {
        if (str_ends_with($file->getFilename(), $extension)) {
            $files[str_replace('\\', '/', $file->getRelativePathname())] = $file->getContents();
        }
    }

    return $files;
}

it('keeps every page in Vue: the document is the only Blade view', function (): void {
    expect(array_keys(frontendFiles('views', '.blade.php')))->toBe(['app.blade.php']);
});

it('keeps no Vue component or helper that nothing imports', function (): void {
    $sources = [...frontendFiles('js', '.vue'), ...frontendFiles('js', '.js')];

    $unused = array_filter(array_keys($sources), fn (string $path): bool => preg_match('#^(components|layouts|composables|utils)/#', $path) === 1
        && ! str_contains(implode("\n", array_diff_key($sources, [$path => ''])), '/'.basename($path, '.js')));

    expect($sources)->not->toBeEmpty()->and(array_values($unused))->toBe([]);
});

it('renders raw HTML only for the QR code and adds no styles the security policy blocks', function (): void {
    $components = frontendFiles('js', '.vue');
    $containing = fn (string $pattern): array => array_keys(array_filter($components, fn (string $source): bool => preg_match($pattern, $source) === 1));

    expect($containing('/\bv-html=/'))->toBe(['components/TwoFactorSetup.vue'])
        ->and($containing('/<style\b|\sstyle="/'))->toBe([]);
});
