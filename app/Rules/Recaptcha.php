<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

// reCAPTCHA v3 check, the same logic as threls-dashboard (THR-442) and ghawdix (THR-448), written on
// Laravel 8's Rule contract because ValidationRule does not exist before Laravel 10.
class Recaptcha implements Rule
{
    public const MESSAGE = "We couldn't confirm this was sent by a person. Please try again.";

    private const VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';

    private string $action;

    public function __construct(string $action)
    {
        $this->action = $action;
    }

    public static function rules(string $action): array
    {
        if (! config('services.recaptcha.enabled')) {
            return [];
        }

        return ['recaptcha_token' => ['required', 'string', new self($action)]];
    }

    public function passes($attribute, $value)
    {
        try {
            $response = Http::asForm()->timeout(5)->post(self::VERIFY_URL, [
                'secret' => config('services.recaptcha.secret'),
                'response' => $value,
            ]);
        } catch (ConnectionException $e) {
            Log::warning('reCAPTCHA verification unreachable', ['action' => $this->action, 'error' => $e->getMessage()]);

            return false;
        }

        if ($response->failed()) {
            Log::warning('reCAPTCHA verification failed', ['action' => $this->action, 'status' => $response->status()]);

            return false;
        }

        $result = $response->json() ?? [];

        $passed = ($result['success'] ?? false) === true
            && ($result['action'] ?? null) === $this->action
            && (float) ($result['score'] ?? 0) >= (float) config('services.recaptcha.min_score');

        if (! $passed) {
            Log::info('reCAPTCHA rejected a submission', [
                'action' => $this->action,
                'token_action' => $result['action'] ?? null,
                'score' => $result['score'] ?? null,
                'hostname' => $result['hostname'] ?? null,
                'errors' => $result['error-codes'] ?? [],
            ]);
        }

        return $passed;
    }

    public function message()
    {
        return self::MESSAGE;
    }
}
