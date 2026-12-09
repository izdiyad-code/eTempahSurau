<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PrayerTimeTest extends TestCase
{
    public function test_prayer_times_page_lists_multiple_countries_and_defaults_to_malaysia(): void
    {
        $this->get(route('prayer-times'))
            ->assertOk()
            ->assertSee('prayer-clock')
            ->assertSee('requestId !== requestSequence')
            ->assertSee('Shah Alam, Malaysia')
            ->assertSee('Jakarta, Indonesia')
            ->assertSee('London, United Kingdom');
    }

    public function test_timings_endpoint_returns_daily_schedule_for_the_selected_city(): void
    {
        Cache::flush();
        Http::fake([
            'api.aladhan.com/*' => Http::response([
                'data' => [
                    'meta' => ['timezone' => 'Asia/Jakarta'],
                    'timings' => [
                        'Fajr' => '04:30 (WIB)', 'Sunrise' => '05:45 (WIB)', 'Dhuhr' => '11:50 (WIB)',
                        'Asr' => '15:10 (WIB)', 'Maghrib' => '17:45 (WIB)', 'Isha' => '18:55 (WIB)',
                    ],
                ],
            ]),
        ]);

        $this->getJson(route('prayer-times.timings', ['city' => 'jakarta', 'date' => '2026-12-09']))
            ->assertOk()
            ->assertJsonPath('city', 'Jakarta')
            ->assertJsonPath('timezone', 'Asia/Jakarta')
            ->assertJsonPath('timings.Fajr', '04:30')
            ->assertJsonPath('timings.Isha', '18:55');

        Http::assertSent(fn ($request) => str_contains($request->url(), 'timingsByCity/09-12-2026')
            && $request['city'] === 'Jakarta'
            && $request['country'] === 'Indonesia'
            && $request['method'] === 20);
    }

    public function test_timings_endpoint_rejects_unknown_cities_and_reports_provider_errors(): void
    {
        $this->getJson(route('prayer-times.timings', ['city' => 'unknown', 'date' => '2026-12-09']))
            ->assertUnprocessable();

        Cache::flush();
        Http::fake(['api.aladhan.com/*' => Http::response([], 503)]);
        $this->getJson(route('prayer-times.timings', ['city' => 'shah-alam', 'date' => '2026-12-09']))
            ->assertStatus(502)
            ->assertJsonStructure(['message']);
    }
}
