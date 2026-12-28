<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Http;

/**
 * Starts GitHub Actions workflows of this repository.
 */
class GithubWorkflows
{
    /** False e.g. locally, where no workflow is ever asked for. */
    public function isConfigured(): bool
    {
        return config()->string('services.github.token', '') !== '';
    }

    /**
     * @param  string  $workflow  its file name under .github/workflows
     * @param  array<string, string>  $inputs
     */
    public function dispatch(string $workflow, array $inputs): void
    {
        $repository = config()->string('services.github.repository');

        Http::withToken(config()->string('services.github.token'))
            ->withHeaders([
                'Accept' => 'application/vnd.github+json',
                'X-GitHub-Api-Version' => '2022-11-28',
            ])
            ->connectTimeout(5)
            ->timeout(15)
            ->post("https://api.github.com/repos/{$repository}/actions/workflows/{$workflow}/dispatches", [
                'ref' => config()->string('services.github.ref'),
                'inputs' => $inputs,
            ])
            ->throw();
    }
}
