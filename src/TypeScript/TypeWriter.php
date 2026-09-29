<?php
declare(strict_types=1);

namespace MonkeysLegion\Resources\TypeScript;

/**
 * Writes TypeScript declaration files to disk.
 */
final class TypeWriter
{
    public function __construct(
        private readonly string $outputDir,
    ) {}

    /**
     * Write TypeScript content to a .d.ts file.
     *
     * @param string $filename The output filename (without extension)
     * @param string $content TypeScript file content
     * @return string The full path written to
     */
    public function write(string $filename, string $content): string
    {
        if (!is_dir($this->outputDir)) {
            @mkdir($this->outputDir, 0755, true);
        }

        $filepath = $this->outputDir . '/' . $filename . '.d.ts';
        file_put_contents($filepath, $content);

        return $filepath;
    }

    /**
     * Write multiple interfaces to a single file.
     *
     * @param string $filename
     * @param list<string> $classNames
     * @param TypeScriptTransformer $transformer
     * @return string The full path written to
     */
    public function writeMany(string $filename, array $classNames, TypeScriptTransformer $transformer): string
    {
        $content = $transformer->transformMany($classNames);
        return $this->write($filename, $content);
    }

    /**
     * Get the output directory.
     */
    public function getOutputDir(): string
    {
        return $this->outputDir;
    }
}
