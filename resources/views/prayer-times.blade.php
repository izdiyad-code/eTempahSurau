@extends('layouts.app')
@section('title', __('Prayer Times'))

@push('head')
<style>
    .prayer-page { max-width: 920px; margin: 0 auto; }
    .prayer-hero { background: linear-gradient(135deg, #14532d, #15803d); color: #fff; border-radius: 22px; padding: 32px; box-shadow: 0 12px 32px rgba(20,83,45,.18); }
    .prayer-hero h1 { color: #fff; margin-bottom: 4px; }
    .prayer-hero .lead { color: #dcfce7; margin-bottom: 20px; }
    .prayer-location { max-width: 420px; }
    .prayer-location label { color: #fff; }
    .prayer-clock { background: #fff; color: #14532d; border-radius: 18px; padding: 20px 24px; text-align: center; margin-top: 24px; }
    .prayer-clock-label { color: #64748b; font-size: 14px; letter-spacing: .08em; text-transform: uppercase; }
    .prayer-clock-time { display: block; font-variant-numeric: tabular-nums; font-size: clamp(54px, 12vw, 88px); font-weight: 700; letter-spacing: -.05em; line-height: 1.1; }
    .next-prayer { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px 18px; align-items: center; background: #dcfce7; color: #14532d; border-radius: 12px; padding: 14px 18px; margin-top: 16px; }
    .next-prayer strong { font-size: 21px; }
    .prayer-table { margin-top: 22px; }
    .prayer-table td:last-child { text-align: right; font-variant-numeric: tabular-nums; font-weight: 700; color: #14532d; }
    .prayer-table tr.current-prayer td { background: #f0fdf4; }
    .prayer-note { color: #64748b; font-size: 13px; margin: 14px 2px 0; }
    .prayer-error { display: none; }
    @media(max-width:600px) { .prayer-hero { padding: 22px 16px; } .prayer-clock { padding: 18px 10px; } }
</style>
@endpush

@section('content')
<div class="prayer-page">
    <section class="prayer-hero" aria-labelledby="prayer-title">
        <h1 id="prayer-title">{{ __('Prayer Times') }}</h1>
        <p class="lead">{{ __('Check today\'s prayer schedule for your city.') }}</p>
        <div class="prayer-location">
            <label for="prayer-city">{{ __('City and country') }}</label>
            <select id="prayer-city" aria-label="{{ __('City and country') }}">
                @foreach ($locations as $location)
                    <option value="{{ $location['id'] }}" data-timezone="{{ $location['timezone'] }}" @selected($selected === $location['id'])>{{ $location['label'] }}</option>
                @endforeach
            </select>
        </div>
        <div class="prayer-clock" aria-live="off">
            <span class="prayer-clock-label">{{ __('Local time') }}</span>
            <time class="prayer-clock-time" id="prayer-clock">--:--:--</time>
            <span id="prayer-date" class="hint"></span>
        </div>
        <div class="next-prayer" id="next-prayer" aria-live="polite">
            <span>{{ __('Next prayer') }}: <strong id="next-prayer-name">-</strong></span>
            <span><strong id="next-prayer-time">--:--</strong> <span id="next-prayer-countdown"></span></span>
        </div>
    </section>

    <div class="card prayer-table">
        <h2>{{ __('Today\'s prayer schedule') }} <span id="prayer-city-label" class="hint"></span></h2>
        <div id="prayer-error" class="alert-box alert-error prayer-error" role="alert"></div>
        <div class="table-wrap">
            <table>
                <tbody id="prayer-timings">
                    @foreach (['Fajr', 'Sunrise', 'Dhuhr', 'Asr', 'Maghrib', 'Isha'] as $prayer)
                        <tr data-prayer="{{ $prayer }}"><th scope="row">{{ __($prayer) }}</th><td>--:--</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="prayer-note">{{ __('Times are provided by AlAdhan and may differ from your local mosque or official authority.') }}</p>
    </div>
</div>
<script>
(function () {
    const city = document.getElementById('prayer-city');
    const timingsEl = document.getElementById('prayer-timings');
    const errorEl = document.getElementById('prayer-error');
    const prayerOrder = ['Fajr', 'Dhuhr', 'Asr', 'Maghrib', 'Isha'];
    const prayerLabels = {
        Fajr: @json(__('Fajr')), Dhuhr: @json(__('Dhuhr')), Asr: @json(__('Asr')),
        Maghrib: @json(__('Maghrib')), Isha: @json(__('Isha'))
    };
    let schedule = null;
    let requestSequence = 0;

    function cityParts(timeZone) {
        const parts = new Intl.DateTimeFormat('en-GB', { timeZone, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' }).formatToParts(new Date());
        return Object.fromEntries(parts.map(part => [part.type, part.value]));
    }
    function dateString(parts) { return parts.year + '-' + parts.month + '-' + parts.day; }
    function updateClock() {
        if (!schedule) return;
        const now = new Date();
        document.getElementById('prayer-clock').textContent = new Intl.DateTimeFormat(undefined, { timeZone: schedule.timezone, hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true }).format(now);
        const parts = cityParts(schedule.timezone);
        document.getElementById('prayer-date').textContent = new Intl.DateTimeFormat(undefined, { timeZone: schedule.timezone, dateStyle: 'full' }).format(now);
        let currentMinute = Number(parts.hour) * 60 + Number(parts.minute);
        const next = prayerOrder.find(name => {
            const time = schedule.timings[name].split(':').map(Number);
            return time[0] * 60 + time[1] > currentMinute;
        }) || 'Fajr';
        const prayerTime = schedule.timings[next].split(':').map(Number);
        let remaining = prayerTime[0] * 60 + prayerTime[1] - currentMinute;
        if (remaining <= 0) remaining += 24 * 60;
        document.getElementById('next-prayer-name').textContent = prayerLabels[next];
        document.getElementById('next-prayer-time').textContent = schedule.timings[next];
        document.getElementById('next-prayer-countdown').textContent = '(' + Math.floor(remaining / 60) + 'h ' + (remaining % 60) + 'm)';
        timingsEl.querySelectorAll('tr').forEach(row => row.classList.toggle('current-prayer', row.dataset.prayer === next));
    }
    async function loadTimings() {
        const requestId = ++requestSequence;
        const selectedCity = city.value;
        const timeZone = city.selectedOptions[0].dataset.timezone;
        schedule = null;
        errorEl.style.display = 'none';
        document.getElementById('prayer-city-label').textContent = 'Loading...';
        timingsEl.querySelectorAll('td').forEach(cell => { cell.textContent = '--:--'; });
        const initialParts = cityParts(timeZone);
        try {
            const response = await fetch(@json(route('prayer-times.timings')) + '?city=' + encodeURIComponent(selectedCity) + '&date=' + dateString(initialParts), { headers: { 'Accept': 'application/json' } });
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || @json(__('Prayer times are temporarily unavailable. Please try again.')));
            if (requestId !== requestSequence) return;
            schedule = data;
            document.getElementById('prayer-city-label').textContent = '- ' + data.city + ', ' + data.country;
            timingsEl.querySelectorAll('tr').forEach(row => { row.cells[1].textContent = data.timings[row.dataset.prayer] || '--:--'; });
            updateClock();
        } catch (error) {
            if (requestId !== requestSequence) return;
            errorEl.textContent = error.message || @json(__('Prayer times are temporarily unavailable. Please try again.'));
            errorEl.style.display = 'block';
        }
    }
    city.addEventListener('change', loadTimings);
    loadTimings();
    setInterval(function () {
        if (schedule && dateString(cityParts(schedule.timezone)) !== schedule.date) loadTimings();
        updateClock();
    }, 1000);
})();
</script>
@endsection
