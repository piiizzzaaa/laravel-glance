<?php

namespace Piiizzzaaa\Glance\Http;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\PageViews\PageViewDimensions;
use Throwable;

final class RecordPageViewSignals
{
    public const TTL = 900;

    public function __invoke(Request $request, PageViewDimensions $dimensions, CounterBuffer $buffer): Response
    {
        $token = $request->input('token');
        $values = $request->input('values');

        if (! config('glance.enabled', false) || ! is_string($token) || strlen($token) > 4096 || ! is_array($values)) {
            return response()->noContent();
        }

        try {
            $payload = Crypt::decryptString($token);

            if (! preg_match('~^glance-v1\|(\d{4}-\d{2}-\d{2})\|(\d+)\|([a-zA-Z0-9]{24})(?:\|([A-Za-z0-9+/=]+))?$~D', $payload, $parts)) {
                return response()->noContent();
            }

            [, $day, $issuedAt, $nonce] = $parts;
            $now = now()->timestamp;
            $values = $dimensions->custom($values, client: true);

            if ($values !== [] && (int) $issuedAt <= $now && (int) $issuedAt > $now - self::TTL) {
                $route = isset($parts[4]) ? base64_decode($parts[4], true) : null;
                $buffer->recordClientDimensions($day, $nonce, self::TTL, $values, is_string($route) && $route !== '' ? $route : null);
            }
        } catch (Throwable) {
            // Invalid or unavailable analytics signals never interrupt the host.
        }

        return response()->noContent();
    }
}
