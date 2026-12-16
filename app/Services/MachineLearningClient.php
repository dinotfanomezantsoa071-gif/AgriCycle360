<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class MachineLearningClient
{
    public function get(string $path): array
    {
        try {
            $response = Http::connectTimeout(config('ml.connect_timeout'))
                ->timeout(config('ml.timeout'))
                ->withToken(config('ml.admin_token'))
                ->acceptJson()
                ->get($this->url($path));

            return $this->result($response);
        } catch (ConnectionException $exception) {
            report($exception);

            return ['error' => 'ML_SERVICE_UNAVAILABLE', 'message' => 'Le service Machine Learning est indisponible.'];
        }
    }

    public function post(string $path, array $payload = []): array
    {
        try {
            $response = Http::connectTimeout(config('ml.connect_timeout'))
                ->timeout(config('ml.timeout'))
                ->withToken(config('ml.admin_token'))
                ->acceptJson()
                ->post($this->url($path), $payload);

            return $this->result($response);
        } catch (ConnectionException $exception) {
            report($exception);

            return ['error' => 'ML_SERVICE_UNAVAILABLE', 'message' => 'Le service Machine Learning est indisponible.'];
        }
    }

    private function url(string $path): string
    {
        return config('ml.base_url').'/api/'.ltrim($path, '/');
    }

    private function result($response): array
    {
        $payload = $response->json();
        if (! is_array($payload)) {
            $payload = [];
        }

        if (! $response->successful()) {
            $payload['http_status'] = $response->status();
        }

        return $payload;
    }
}
