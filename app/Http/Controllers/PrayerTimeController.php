<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class PrayerTimeController extends Controller
{
    /** @var array<string, array{city: string, country: string, method: int, timezone: string}> */
    private const LOCATIONS = [
        'shah-alam' => ['city' => 'Shah Alam', 'country' => 'Malaysia', 'method' => 17, 'timezone' => 'Asia/Kuala_Lumpur'],
        'kuala-lumpur' => ['city' => 'Kuala Lumpur', 'country' => 'Malaysia', 'method' => 17, 'timezone' => 'Asia/Kuala_Lumpur'],
        'jakarta' => ['city' => 'Jakarta', 'country' => 'Indonesia', 'method' => 20, 'timezone' => 'Asia/Jakarta'],
        'singapore' => ['city' => 'Singapore', 'country' => 'Singapore', 'method' => 11, 'timezone' => 'Asia/Singapore'],
        'london' => ['city' => 'London', 'country' => 'United Kingdom', 'method' => 3, 'timezone' => 'Europe/London'],
        'new-york' => ['city' => 'New York', 'country' => 'United States', 'method' => 2, 'timezone' => 'America/New_York'],
        'dubai' => ['city' => 'Dubai', 'country' => 'United Arab Emirates', 'method' => 8, 'timezone' => 'Asia/Dubai'],
    ];

    public function index(Request $request)
    {
        $locations = collect(self::LOCATIONS)->map(fn ($location, $key) => [
            'id' => $key,
            'label' => $location['city'] . ', ' . $location['country'],
            'timezone' => $location['timezone'],
        ])->values();
        $selected = array_key_exists($request->query('city'), self::LOCATIONS)
            ? $request->query('city')
            : 'shah-alam';

        return view('prayer-times', compact('locations', 'selected'));
    }

    public function timings(Request $request)
    {
        $validated = $request->validate([
            'city' => ['required', 'string', 'in:' . implode(',', array_keys(self::LOCATIONS))],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        $location = self::LOCATIONS[$validated['city']];
        $cacheKey = 'prayer-times:' . $validated['city'] . ':' . $validated['date'];

        try {
            $payload = Cache::remember($cacheKey, now()->addMinutes(30), function () use ($location, $validated) {
                $date = date('d-m-Y', strtotime($validated['date']));
                $response = Http::acceptJson()->timeout(8)->get(
                    "https://api.aladhan.com/v1/timingsByCity/{$date}",
                    [
                        'city' => $location['city'],
                        'country' => $location['country'],
                        'method' => $location['method'],
                    ],
                );

                if (!$response->successful() || !is_array($response->json('data.timings'))) {
                    throw new \RuntimeException('Prayer time provider returned an invalid response.');
                }

                $raw = $response->json('data.timings');
                $timings = [];
                foreach (['Fajr', 'Sunrise', 'Dhuhr', 'Asr', 'Maghrib', 'Isha'] as $name) {
                    if (!isset($raw[$name])) {
                        throw new \RuntimeException('Prayer time provider omitted a required prayer time.');
                    }
                    $timings[$name] = substr((string) $raw[$name], 0, 5);
                }

                return [
                    'city' => $location['city'],
                    'country' => $location['country'],
                    'timezone' => $response->json('data.meta.timezone') ?: 'UTC',
                    'date' => $validated['date'],
                    'timings' => $timings,
                    'source' => 'AlAdhan',
                ];
            });
        } catch (\Throwable $exception) {
            report($exception);
            return response()->json([
                'message' => __('Prayer times are temporarily unavailable. Please try again.'),
            ], 502);
        }

        return response()->json($payload);
    }
}
