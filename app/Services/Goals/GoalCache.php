<?php

namespace App\Services\Goals;

use Illuminate\Support\Facades\Cache;

/**
 * Cache version per user for goal payloads.
 * Bumped on study-relevant writes (TimeEntry/DayLog/Task saved or deleted);
 * GoalWeekCardService and the goals dashboard include the version in their
 * keys, so a bump invalidates them at once. The 60s TTL stays as a fallback.
 */
final class GoalCache
{
    public static function version(int $userId): int
    {
        return (int) Cache::get(self::key($userId), 1);
    }

    public static function bump(int $userId): void
    {
        Cache::put(self::key($userId), self::version($userId) + 1, now()->addDay());
    }

    public static function key(int $userId): string
    {
        return "goalcachever:{$userId}";
    }
}
