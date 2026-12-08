<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Http;

/**
 * Client HTTP generik ke service Python FastAPI (tugas 6.1/6.3).
 *
 * Gagal aman (PRD §10 D7): URL kosong, timeout, atau respons non-2xx
 * mengembalikan null — tidak pernah melempar exception ke alur utama.
 */
class AiServiceClient
{
    public function post(string $path, array $payload): ?array
    {
        $baseUrl = trim((string) config('services.ai.url', ''));

        if ($baseUrl === '') {
            return null;
        }

        $connectTimeout = max(0.5, (float) config('services.ai.connect_timeout', 2.0));
        $timeout = max($connectTimeout, (float) config('services.ai.timeout', 4.0));
        $secret = trim((string) config('services.ai.secret', ''));

        try {
            $request = Http::connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->acceptJson();

            if ($secret !== '') {
                $request = $request->withHeaders(['X-AI-Secret' => $secret]);
            }

            $response = $request->post(rtrim($baseUrl, '/').$path, $payload);

            if (! $response->successful()) {
                return null;
            }

            $json = $response->json();

            return is_array($json) ? $json : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
