<?php

namespace App\Services\Deployment;

use App\Models\DeploymentProject;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class DeploymentHealthService
{
    public function verify(DeploymentProject $project): array
    {
        if ($project->health_check_type === 'NONE') {
            return ['successful' => true, 'message' => 'No health endpoint configured.'];
        }
        $started = hrtime(true);
        $deadline = microtime(true) + $project->observation_seconds;
        $checks = 0;
        $response = null;
        do {
            $response = Http::timeout(15)->retry(2, 500)->get((string) $project->health_url);
            $checks++;
            if ($response->status() !== $project->expected_http_status) {
                throw new RuntimeException("Health endpoint returned HTTP {$response->status()}, expected {$project->expected_http_status}.");
            }
            if ($project->expected_response_text && ! str_contains($response->body(), $project->expected_response_text)) {
                throw new RuntimeException('Health endpoint response did not contain the expected text.');
            }
            if (microtime(true) < $deadline) {
                usleep((int) min(5_000_000, max(100_000, ($deadline - microtime(true)) * 1_000_000)));
            }
        } while (microtime(true) < $deadline);

        return ['successful' => true, 'status' => $response->status(), 'checks' => $checks, 'observation_seconds' => $project->observation_seconds, 'duration_ms' => max(1, (int) round((hrtime(true) - $started) / 1_000_000)), 'message' => 'Health endpoint and observation window passed.'];
    }
}
