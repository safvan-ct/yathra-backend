<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One leaderboard row: rank, a public display name and the score.
 * Never includes the phone number or any other contact detail.
 * Expects an object with id, name, score and rank.
 */
class LeaderboardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'rank' => (int) $this->rank,
            'name' => self::displayName($this->name),
            'score' => (int) $this->score,
            'is_me' => $request->user() !== null && (int) $this->id === (int) $request->user()->id,
        ];
    }

    /** "Safvan Kumar" → "Safvan K."; empty → "Yathra user". */
    public static function displayName(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY);
        if (! $parts) {
            return 'Yathra user';
        }

        $first = mb_substr($parts[0], 0, 20);

        return isset($parts[1]) ? $first.' '.mb_strtoupper(mb_substr($parts[1], 0, 1)).'.' : $first;
    }

    /** Top rows plus the caller's own row (when not already in the top list). */
    public static function board($top, $me): array
    {
        return [
            'top' => self::collection($top),
            'me' => $me ? new self($me) : null,
        ];
    }
}
