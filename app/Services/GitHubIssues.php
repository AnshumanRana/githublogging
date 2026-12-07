<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GitHubIssues
{
    /** @return array{number: int, url: string}|null */
    public function create(string $title, string $body): ?array
    {
        $owner = (string) config('github.owner');
        $repo = (string) config('github.repository');
        $appId = (string) config('github.app_id');
        $installationId = (string) config('github.installation_id');

        if (! preg_match('/\A[A-Za-z0-9-]+\z/', $owner)
            || ! preg_match('/\A[A-Za-z0-9_.-]+\z/', $repo)
            || in_array($repo, ['.', '..'], true)
            || ! ctype_digit($appId)
            || ! ctype_digit($installationId)) {
            Log::warning('GitHub App configuration is missing or invalid.');

            return null;
        }

        $pem = (string) config('github.private_key');
        if ($pem === '') {
            $keyPath = (string) config('github.private_key_path');
            $pem = is_file($keyPath) && is_readable($keyPath) ? @file_get_contents($keyPath) : false;
        }

        $key = $pem === false ? false : openssl_pkey_get_private($pem);
        $now = time();
        $claims = $this->base64Url('{"alg":"RS256","typ":"JWT"}').'.'
            .$this->base64Url(json_encode(['iat' => $now - 60, 'exp' => $now + 540, 'iss' => $appId], JSON_THROW_ON_ERROR));

        if ($key === false || openssl_pkey_get_details($key)['type'] !== OPENSSL_KEYTYPE_RSA
            || ! openssl_sign($claims, $signature, $key, OPENSSL_ALGO_SHA256)) {
            Log::warning('GitHub App private key could not sign a JWT.');

            return null;
        }

        $client = Http::baseUrl('https://api.github.com')
            ->accept('application/vnd.github+json')
            ->withHeaders(['X-GitHub-Api-Version' => '2026-03-10'])
            ->connectTimeout(5)
            ->timeout(15)
            ->withoutRedirecting();

        $step = 'installation token';
        try {
            $response = (clone $client)->withToken($claims.'.'.$this->base64Url($signature))
                ->post("/app/installations/{$installationId}/access_tokens", [
                    'repositories' => [$repo],
                    'permissions' => ['issues' => 'write'],
                ]);

            $token = $response->json('token');
            if (! $response->created() || ! is_string($token) || $token === '') {
                return $this->failed($step, $response);
            }

            $step = 'issue creation';
            $response = $client->withToken($token)->post("/repos/{$owner}/{$repo}/issues", [
                'title' => $title,
                'body' => $body,
            ]);
        } catch (ConnectionException) {
            Log::warning('GitHub API connection failed.', ['step' => $step]);

            return null;
        }

        $number = $response->json('number');
        $url = $response->json('html_url');

        if (! $response->created() || ! is_int($number) || $number < 1 || ! is_string($url)
            || strcasecmp($url, "https://github.com/{$owner}/{$repo}/issues/{$number}") !== 0) {
            return $this->failed($step, $response);
        }

        return ['number' => $number, 'url' => $url];
    }

    private function failed(string $step, Response $response): null
    {
        Log::warning('GitHub API request did not return the expected result.', [
            'step' => $step,
            'status' => $response->status(),
        ]);

        return null;
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
