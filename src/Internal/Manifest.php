<?php

declare(strict_types=1);

namespace Solo\Vite\Internal;

use JsonException;
use Solo\Vite\Exception\ViteException;
use stdClass;

/**
 * A build's manifest, and the files that load its entries. The manifest must be a JSON object,
 * and each chunk an entry needs is checked as it is read.
 *
 * @internal
 * @phpstan-type Chunk array{file: string, css: list<string>, imports: list<string>}
 * @phpstan-type Files array{stylesheets: list<string>, scripts: list<string>, preloads: list<string>}
 */
final readonly class Manifest
{
    private stdClass $chunks;

    public function __construct(private string $manifestPath, string $json)
    {
        try {
            $manifest = json_decode($json, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw $this->invalid($e->getMessage(), $e);
        }

        if (!$manifest instanceof stdClass) {
            throw $this->invalid('it is not an object');
        }

        $this->chunks = $manifest;
    }

    /**
     * The files that load the entries: their stylesheets, scripts and preloads, each in order
     *
     * @param array<string> $entries
     * @return Files
     */
    public function files(array $entries): array
    {
        $stylesheets = [];
        $scripts = [];
        $preloads = [];
        // The chunks listed so far: the entries, and the chunks they import
        $listed = [];

        foreach ($entries as $entry) {
            $chunk = $this->chunk($entry) ?? throw new ViteException(
                "Vite entry $entry is not in the manifest $this->manifestPath",
            );
            $listed[$entry] = true;
            array_push($stylesheets, ...$chunk['css']);
            foreach ($this->importedChunks($chunk, $listed) as $import) {
                array_push($stylesheets, ...$import['css']);
                $preloads[] = $import['file'];
            }

            $file = $chunk['file'];
            if (str_ends_with($file, '.css')) {
                $stylesheets[] = $file;
            } elseif (preg_match('/\.m?js$/', $file) === 1) {
                $scripts[] = $file;
            } else {
                throw new ViteException("Vite entry $entry is not a script or a stylesheet: the build makes it $file");
            }
        }

        // Two names in the manifest can stand for one file, as a CSS chunk and the JavaScript
        // chunk that lists it do
        $scripts = array_values(array_unique($scripts));

        return [
            'stylesheets' => array_values(array_unique($stylesheets)),
            'scripts' => $scripts,
            // An entry that another entry imports is loaded by its own script
            'preloads' => array_values(array_diff(array_unique($preloads), $scripts)),
        ];
    }

    /**
     * The chunks that $chunk imports, directly or not, each after the chunks it imports itself.
     * Those in $listed are left out, and those returned are added to it.
     *
     * @param Chunk $chunk
     * @param array<string, true> $listed
     * @return \Generator<int, Chunk>
     */
    private function importedChunks(array $chunk, array &$listed): \Generator
    {
        foreach ($chunk['imports'] as $name) {
            if (isset($listed[$name])) {
                continue;
            }

            $listed[$name] = true;
            $import = $this->chunk($name) ?? throw $this->invalid("chunk $name is missing");
            yield from $this->importedChunks($import, $listed);
            yield $import;
        }
    }

    /**
     * The chunk named $name, with the fields the tags need
     *
     * @return Chunk|null
     */
    private function chunk(string $name): ?array
    {
        if (!property_exists($this->chunks, $name)) {
            return null;
        }

        $chunk = $this->chunks->{$name};
        if (!$chunk instanceof stdClass) {
            throw $this->invalid("chunk $name is not an object");
        }

        $file = $chunk->file ?? null;
        if (!is_string($file) || $file === '') {
            throw $this->invalid("chunk $name has no file");
        }

        return [
            'file' => $file,
            'css' => $this->names($chunk, 'css', $name),
            'imports' => $this->names($chunk, 'imports', $name),
        ];
    }

    /**
     * The file or chunk names a chunk lists under $field, none when it has no such field
     *
     * @return list<string>
     */
    private function names(stdClass $chunk, string $field, string $name): array
    {
        if (!property_exists($chunk, $field)) {
            return [];
        }

        $values = $chunk->{$field};
        if (!is_array($values) || !array_is_list($values)) {
            throw $this->invalid("$field of chunk $name is not a list");
        }

        $names = [];
        foreach ($values as $value) {
            if (!is_string($value) || $value === '') {
                throw $this->invalid("$field of chunk $name is not a list of names");
            }
            $names[] = $value;
        }

        return $names;
    }

    private function invalid(string $reason, ?JsonException $previous = null): ViteException
    {
        return new ViteException("Vite manifest $this->manifestPath is not valid: $reason", previous: $previous);
    }
}
