<?php

namespace App\Helpers;

use Carbon\Carbon;
use DateTimeInterface;

/**
 * Dates and times on the HAMS pages (TI2-33). They are saved in the application's zone (UTC) and shown in Manila time.
 * shortcut: every property is in the Philippines; give properties their own zone when one opens elsewhere.
 */
class HamsTime
{
    private const ZONE = 'Asia/Manila';

    /** PHP shortens this zone to "PST", which reads as Pacific time, so it is written out. */
    public const ZONE_NAME = 'Manila time';

    /** A saved moment as its Manila date, such as "Dec 23, 2026". */
    public static function date(DateTimeInterface|string|null $saved): string
    {
        return $saved ? self::local($saved)->format('M j, Y') : '—';
    }

    /** A saved moment as its Manila time of day, such as "2:30 PM". */
    public static function time(DateTimeInterface|string $saved): string
    {
        return self::local($saved)->format('g:i A');
    }

    public static function dateTime(DateTimeInterface|string|null $saved): string
    {
        return $saved ? self::date($saved).' '.self::time($saved) : '—';
    }

    /** A plain calendar date such as a purchase date: it has no time, so it is never moved to another zone. */
    public static function day(string $date): string
    {
        return Carbon::createFromFormat('!Y-m-d', substr($date, 0, 10))->format('M j, Y');
    }

    /** Today in Manila, as a date field and a validation rule take it. */
    public static function today(): string
    {
        return Carbon::now(self::ZONE)->toDateString();
    }

    /** When this Manila day begins, in the zone the records are saved in. */
    public static function startOfDay(string $date): Carbon
    {
        return Carbon::parse($date, self::ZONE)->startOfDay()->setTimezone(config('app.timezone'));
    }

    public static function endOfDay(string $date): Carbon
    {
        return Carbon::parse($date, self::ZONE)->endOfDay()->setTimezone(config('app.timezone'));
    }

    public static function local(DateTimeInterface|string $saved): Carbon
    {
        return Carbon::parse($saved)->setTimezone(self::ZONE);
    }
}
