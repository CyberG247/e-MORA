<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>E-Mora Polling Agents Group Chat Forum</title>
    <style>
        body {
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: #F6F9F7;
            color: #0B1510;
        }
        .disclaimer {
            background: #005A36;
            color: #FFFFFF;
            text-align: center;
            padding: 10px 16px;
            font-size: 12px;
            font-weight: 700;
            border-bottom: 3px solid #008751;
        }
        .topbar {
            background: #FFFFFF;
            border-bottom: 1px solid #d7e3dc;
            padding: 12px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }
        .container { max-width: 820px; margin: 18px auto; padding: 0 16px; }
        .btn-sos {
            background: #DC2626;
            color: #FFFFFF;
            padding: 7px 12px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 800;
            font-size: 12px;
        }
        .btn-outline {
            background: #FFFFFF;
            border: 1px solid #008751;
            color: #005A36;
            padding: 7px 12px;
            border-radius: 8px;
            font-weight: 700;
            cursor: pointer;
            font-size: 12px;
            text-decoration: none;
        }
    </style>
</head>
<body>
    <div class="disclaimer">
        E-Mora — Internal Party Observation System &bull; Non-Official Data (Not Affiliated with INEC)
    </div>

    <div class="topbar">
        <div>
            <strong style="color:#005A36;">{{ $user->name }}</strong>
            @if($profile)
                <span style="font-size:12px;color:#475569;">({{ $profile->observer_code }}) &bull; {{ $profile->lga?->name }} / {{ $profile->ward?->name }}</span>
            @else
                <span style="font-size:12px;color:#475569;">&bull; {{ $user->assignedLga?->name ?? 'State Control Room' }}</span>
            @endif
        </div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            @if($canPost)
                <a href="{{ route('emergency.portal') }}" class="btn-sos">Emergency SOS Portal</a>
            @endif
            @if(! $user->hasRole('field_observer'))
                <a href="/admin" class="btn-outline">Control Room (/admin)</a>
            @endif
            <form method="POST" action="{{ route('emergency.logout') }}" style="margin:0;">
                @csrf
                <button type="submit" class="btn-outline">Sign Out</button>
            </form>
        </div>
    </div>

    <div class="container">
        @include('components.embedded-agents-forum', [
            'canPost' => $canPost,
            'canModerate' => $canModerate,
            'height' => '520px',
        ])
    </div>
</body>
</html>
