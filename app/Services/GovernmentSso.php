<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Setting;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GovernmentSso
{
    public const ORIGIN = 'https://usw.msrt.ir';

    public const KEY = 'government_sso';

    public static function publicUrl(string $route, array $parameters = []): string
    {
        $origin = config('app.government_sso_public_url');

        return filled($origin)
            ? rtrim($origin, '/').route($route, $parameters, absolute: false)
            : route($route, $parameters);
    }

    public static function settings(string $tenantId): array
    {
        return Setting::get(self::KEY, [], $tenantId) + [
            'web_enabled' => false,
            'customer_enabled' => false,
            'client_id' => '',
            'client_secret' => '',
            'label' => 'ورود از طریق دولت من',
            'authorize_path' => '/oauth2/authorize',
            'token_path' => '/oauth2/token',
            'userinfo_path' => '/api/v1/User/userinfo',
            'logout_path' => '/oauth2/logout',
            'pkce' => false,
            'token_format' => 'form',
        ];
    }

    public static function tenant(?string $slug): ?Tenant
    {
        if (filled($slug)) {
            return Tenant::query()->where('slug', $slug)->first();
        }

        if (config('app.cloud.enabled')) {
            return null;
        }

        $tenants = Tenant::query()->limit(2)->get();

        return $tenants->count() === 1 ? $tenants->first() : null;
    }

    public static function loginEnabled(string $slug, string $guard): bool
    {
        $tenant = self::tenant($slug);

        return $tenant !== null && self::enabled($tenant, self::settings((string) $tenant->id), $guard);
    }

    public static function enabled(?Tenant $tenant, array $settings, string $guard): bool
    {
        return $tenant?->isActive() && ! $tenant->application_access_suspended && ! $tenant->archived_at
            && $settings[$guard.'_enabled'] && filled($settings['client_id']) && filled($settings['client_secret']);
    }

    public static function model(string $guard): string
    {
        return $guard === 'web' ? User::class : Customer::class;
    }

    public static function identityHash(string $tenantId, string $guard, mixed $nationalId): ?string
    {
        if (! is_string($nationalId)) {
            return null;
        }

        $digits = strtr(trim($nationalId), array_combine(
            mb_str_split('۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩'),
            str_split('01234567890123456789'),
        ));

        return preg_match('/\A[0-9]{10}\z/', $digits)
            ? hash_hmac('sha256', $tenantId.':'.$guard.':'.$digits, config('app.key'))
            : null;
    }

    public function nationalId(array $settings, string $code, string $callback, ?string $verifier): ?string
    {
        $client = Http::acceptJson()->connectTimeout(10)->timeout(25)->withoutRedirecting();
        $parameters = [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'client_id' => $settings['client_id'],
            'client_secret' => $settings['client_secret'],
            'redirect_uri' => $callback,
            'scope' => 'openid profile',
        ];
        if ($verifier !== null) {
            $parameters['code_verifier'] = $verifier;
        }

        $client = $settings['token_format'] === 'multipart' ? $client->asMultipart() : $client->asForm();
        $started = microtime(true);
        try {
            $token = $client->post(self::ORIGIN.$settings['token_path'], $parameters);
        } catch (ConnectionException $exception) {
            $this->connectionFailed('token', $started, $exception);
            throw $exception;
        }
        Log::info('Government SSO token exchange', ['http_status' => $token->status(), 'elapsed_ms' => (int) ((microtime(true) - $started) * 1000)]);
        $accessToken = $token->successful() ? $token->json('access_token') : null;
        if (! is_string($accessToken) || ! preg_match('/\A[A-Za-z0-9._~+\/=-]+\z/', $accessToken)) {
            return null;
        }

        $profileClient = Http::acceptJson()->withToken($accessToken)->connectTimeout(5)->timeout(10)->withoutRedirecting();
        $started = microtime(true);
        try {
            $profile = $profileClient->retry(2, 300, fn ($exception): bool => $exception instanceof ConnectionException, throw: false)
                ->get(self::ORIGIN.$settings['userinfo_path']);
        } catch (ConnectionException $exception) {
            $this->connectionFailed('profile', $started, $exception);
            throw $exception;
        }
        Log::info('Government SSO profile retrieval', ['http_status' => $profile->status(), 'elapsed_ms' => (int) ((microtime(true) - $started) * 1000)]);
        $nationalId = $profile->successful() && $profile->json('isSuccess') !== false
            ? ($profile->json('data.nationalId') ?? $profile->json('nationalId'))
            : null;

        return is_string($nationalId) ? $nationalId : null;
    }

    private function connectionFailed(string $stage, float $started, ConnectionException $exception): void
    {
        preg_match('/cURL error ([0-9]+)/', $exception->getMessage(), $matches);
        Log::warning('Government SSO connection failed', [
            'stage' => $stage,
            'curl_error' => isset($matches[1]) ? (int) $matches[1] : null,
            'elapsed_ms' => (int) ((microtime(true) - $started) * 1000),
        ]);
    }
}
