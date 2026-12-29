<?php

namespace App\Console\Commands;

use App\Support\OpenApi\OpenApiGenerator;
use Illuminate\Console\Command;

class GenerateOpenApiSpec extends Command
{
    protected $signature = 'api:openapi {--output=public/openapi.json : Output path relative to the project root or absolute}';

    protected $description = 'Generate the OpenAPI 3.1 specification for the /api/v1 REST API';

    public function handle(OpenApiGenerator $generator): int
    {
        $option = (string) $this->option('output');
        $path = (str_starts_with($option, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $option))
            ? $option
            : base_path($option);

        $directory = dirname($path);
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $spec = $generator->generate();
        file_put_contents(
            $path,
            json_encode($spec, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL,
        );

        $this->info(sprintf(
            'OpenAPI %s specification written to %s (%d paths, %d operations).',
            $spec['openapi'],
            $path,
            count($spec['paths']),
            collect($spec['paths'])->map(fn (array $operations) => count($operations))->sum(),
        ));

        return self::SUCCESS;
    }
}
