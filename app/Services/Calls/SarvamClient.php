<?php

namespace App\Services\Calls;

use Carbon\Carbon;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Sarvam Voice Agents: place one outbound call, read back how it went.
 *
 * https://docs.sarvam.ai/voice-agents/api/instant-outbound/create
 * https://docs.sarvam.ai/voice-agents/api/analytics/overview
 */
class SarvamClient
{
    /** True once every value a call needs is present in .env. */
    public function configured(): bool
    {
        foreach (['api_key', 'org_id', 'workspace_id', 'app_id', 'app_version', 'connection_id', 'phone_number'] as $key) {
            if (! config("services.sarvam.{$key}")) {
                return false;
            }
        }

        return true;
    }

    /**
     * Places the call and returns its attempt id.
     *
     * Deliberately no retry: a request that timed out may still have rung the
     * seller, and ringing twice is worse than not ringing.
     *
     * @throws \Illuminate\Http\Client\RequestException
     * @throws \Illuminate\Http\Client\ConnectionException
     */
    public function placeCall(string $phone, array $variables, array $metadata): string
    {
        $body = [
            'app_config' => [
                'app_id'            => config('services.sarvam.app_id'),
                'app_version'       => (int) config('services.sarvam.app_version'),
                'connection_config' => [
                    'connection_id'      => config('services.sarvam.connection_id'),
                    'agent_phone_number' => config('services.sarvam.phone_number'),
                ],
                'agent_variables'   => $variables,
            ],
            'user_config' => ['user_phone_number' => $phone],
        ];

        // Without a public URL (local machines) the result is polled instead.
        if ($url = config('services.sarvam.webhook_url')) {
            $body['webhook_config'] = ['url' => $url, 'metadata' => $metadata];
        }

        return (string) $this->http()
            ->post(sprintf(
                '/outbounds/v1/orgs/%s/workspaces/%s/outbounds',
                rawurlencode(config('services.sarvam.org_id')),
                rawurlencode(config('services.sarvam.workspace_id'))
            ), $body)
            ->throw()
            ->json('attempt_id');
    }

    /** The provider's record of one attempt, or null while there is none yet. */
    public function attempt(string $attemptId, Carbon $placedAt): ?array
    {
        return $this->firstItem('attempts', 'attempt_id', $attemptId, $placedAt);
    }

    /** The conversation behind a connected attempt, with its transcript. */
    public function interaction(string $interactionId, Carbon $placedAt): ?array
    {
        return $this->firstItem('interactions', 'interaction_id', $interactionId, $placedAt, ['include_transcript' => 'true']);
    }

    private function firstItem(string $resource, string $field, string $value, Carbon $placedAt, array $extra = []): ?array
    {
        $items = $this->http()
            ->get(sprintf(
                '/analytics/v1/%s/%s/%s/%s',
                rawurlencode(config('services.sarvam.org_id')),
                rawurlencode(config('services.sarvam.workspace_id')),
                rawurlencode(config('services.sarvam.app_id')),
                $resource
            ), $extra + [
                'start_datetime'    => $placedAt->copy()->subMinutes(10)->toIso8601String(),
                'end_datetime'      => $placedAt->copy()->addDay()->toIso8601String(),
                'filter_conditions' => json_encode([['field' => $field, 'operator' => 'equals', 'value' => $value]]),
            ])
            ->throw()
            ->json('items');

        // Never trust the filter alone: the wrong row would price the wrong bid.
        return collect($items)->firstWhere($field, $value);
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.sarvam.base_url'), '/'))
            ->withHeaders(['X-API-Key' => (string) config('services.sarvam.api_key')])
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(20);
    }
}
