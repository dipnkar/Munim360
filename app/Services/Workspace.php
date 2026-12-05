<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class Workspace
{
    public const MODES = ['cash' => 'Cash', 'upi' => 'UPI', 'card' => 'Card', 'credit' => 'Credit'];

    public static function money(int|float|null $paise): string
    {
        return ($paise < 0 ? '−' : '').'₹'.self::indian(abs((int) $paise));
    }

    public static function indian(int $paise): string
    {
        $rupees = (string) intdiv($paise, 100);
        $head = substr($rupees, 0, -3);
        $whole = ($head === '' ? '' : preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $head).',').substr($rupees, -3);

        return $whole.'.'.str_pad((string) ($paise % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function quantity(int|float|null $millis): string
    {
        return rtrim(rtrim(number_format($millis / 1000, 3, '.', ''), '0'), '.');
    }

    public static function minor(mixed $value, int $scale = 100): int
    {
        return (int) round((float) $value * $scale);
    }

    public static function proportion(int $value, int $part, int $whole): int
    {
        return $whole === 0 ? 0 : (int) round($value * ($part / $whole));
    }

    public static function settings(): object
    {
        return DB::table('settings')->find(1);
    }

    public static function log(int $user, string $action, string $description): void
    {
        DB::table('activity_logs')->insert([
            'user_id' => $user, 'action' => $action, 'description' => mb_substr($description, 0, 255),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public static function stockStatus(object $product): string
    {
        return match (true) {
            (int) $product->stock === 0 => 'Out of stock',
            $product->stock <= $product->minimum_stock => 'Low stock',
            default => 'In stock',
        };
    }
}
