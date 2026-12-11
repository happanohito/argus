<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class IngestServerMetricsRequest extends FormRequest
{
    private string $tokenHash;

    public function authorize(): bool
    {
        abort_unless($this->isSecure(), 403);

        $token = $this->bearerToken();
        abort_unless(is_string($token) && preg_match('/\A[a-f0-9]{64}\z/', $token) === 1, 401);

        $this->tokenHash = hash('sha256', $token);
        $server = $this->route('server');
        abort_unless($server->monitoring_token_hash && hash_equals($server->monitoring_token_hash, $this->tokenHash), 401);

        return true;
    }

    public function tokenHash(): string
    {
        return $this->tokenHash;
    }

    public function rules(): array
    {
        $percentage = static function (string $attribute, mixed $value, Closure $fail): void {
            if ((! is_int($value) && ! is_float($value)) || ! ($value >= 0 && $value <= 100)) {
                $fail('The '.$attribute.' must be a number between 0 and 100.');
            }
        };

        return [
            'cpu_percent' => ['required', $percentage],
            'memory_percent' => ['required', $percentage],
        ];
    }
}
