<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ in_array(app()->getLocale(), config('constants.langs_rtl', [])) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('maintenance.title') }} - {{ config('app.name', 'Mavlex') }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;900&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; font-family: 'Cairo', sans-serif; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #1b1430 url("{{ asset('img/mavlex-background.jpg.jpeg') }}") center / cover no-repeat fixed;
            color: #fff;
        }
        body::before {
            content: "";
            position: fixed;
            inset: 0;
            background: linear-gradient(135deg, rgba(0, 0, 0, 0.55), rgba(0, 32, 91, 0.45));
        }
        .card {
            position: relative;
            width: min(520px, calc(100% - 32px));
            padding: 36px 32px;
            border-radius: 24px;
            background: rgba(28, 18, 48, 0.72);
            border: 1px solid rgba(255, 255, 255, 0.18);
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.35);
            text-align: center;
            backdrop-filter: blur(10px);
        }
        img { height: 48px; margin-bottom: 16px; }
        h1 { margin: 0 0 8px; font-size: 28px; }
        p { margin: 0; color: #f0e6ff; line-height: 1.7; }
        .clock {
            margin: 24px 0 8px;
            font-size: 42px;
            font-weight: 700;
            letter-spacing: 2px;
        }
    </style>
</head>
<body>
    <div class="card">
        <img src="{{ asset('img/logo-small.png') }}" alt="{{ config('app.name', 'Mavlex') }}">
        <h1>{{ __('maintenance.title') }}</h1>
        <p>{{ __('maintenance.message') }}</p>
        @if($showCountdown && $endsAt)
            <div class="clock" id="maintenance-countdown" data-ends="{{ $endsAt->timestamp }}">--:--:--</div>
            <p>{{ __('maintenance.back_at', ['time' => $endsAt->format('Y-m-d H:i')]) }}</p>
        @endif
    </div>
    @if($showCountdown && $endsAt)
        <script>
            (function () {
                var el = document.getElementById('maintenance-countdown');
                var ends = parseInt(el.getAttribute('data-ends'), 10) * 1000;
                function tick() {
                    var diff = Math.max(0, ends - Date.now());
                    var total = Math.floor(diff / 1000);
                    var hours = Math.floor(total / 3600);
                    var minutes = Math.floor((total % 3600) / 60);
                    var seconds = total % 60;
                    el.textContent = [hours, minutes, seconds].map(function (n) {
                        return String(n).padStart(2, '0');
                    }).join(':');
                    if (diff <= 0) {
                        window.location.reload();
                        return;
                    }
                    setTimeout(tick, 1000);
                }
                tick();
            })();
        </script>
    @endif
</body>
</html>
