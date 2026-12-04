<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>E-Mora Polling Agent Emergency SOS Login</title>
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
            border-bottom: 3px solid #DC2626;
        }
        .wrap {
            max-width: 440px;
            margin: 40px auto;
            padding: 0 16px;
        }
        .card {
            background: #FFFFFF;
            border: 1px solid #d7e3dc;
            border-top: 5px solid #DC2626;
            border-radius: 14px;
            padding: 26px;
            box-shadow: 0 8px 24px rgba(11, 21, 16, 0.08);
        }
        .badge {
            display: inline-block;
            background: #FEE2E2;
            color: #991B1B;
            font-size: 11px;
            font-weight: 800;
            padding: 4px 10px;
            border-radius: 999px;
            letter-spacing: 0.4px;
            margin-bottom: 10px;
        }
        h1 { margin: 0 0 6px; font-size: 22px; color: #0B1510; }
        p.sub { margin: 0 0 20px; font-size: 13px; color: #475569; line-height: 1.5; }
        label { display: block; font-size: 13px; font-weight: 700; margin-bottom: 6px; color: #005A36; }
        input[type="email"], input[type="password"] {
            width: 100%;
            box-sizing: border-box;
            padding: 11px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 15px;
            margin-bottom: 14px;
        }
        .btn {
            width: 100%;
            padding: 13px 16px;
            border: 0;
            border-radius: 8px;
            background: #008751;
            color: #FFFFFF;
            font-size: 15px;
            font-weight: 800;
            cursor: pointer;
        }
        .btn:hover { background: #005A36; }
        .err {
            background: #FEF2F2;
            border: 1px solid #FCA5A5;
            color: #991B1B;
            padding: 10px 12px;
            border-radius: 8px;
            font-size: 13px;
            margin-bottom: 14px;
        }
        .safety {
            margin-top: 16px;
            padding: 12px;
            background: #FFFBEB;
            border: 1px solid #FCD34D;
            border-radius: 8px;
            font-size: 12px;
            color: #78350F;
            line-height: 1.45;
        }
        .back-link {
            display: block;
            text-align: center;
            margin-top: 16px;
            font-size: 13px;
            color: #008751;
            font-weight: 600;
            text-decoration: none;
        }
    </style>
</head>
<body>
    <div class="disclaimer">
        E-Mora — Internal Party Observation System &bull; Non-Official Data (Not Affiliated with INEC)
    </div>
    <div class="wrap">
        <div class="card">
            <span class="badge">POLLING AGENT EMERGENCY SOS PORTAL</span>
            <h1>Direct Field SOS Sign-In</h1>
            <p class="sub">
                Authorised Jigawa polling agents &amp; observers can trigger priority Control Room emergency alerts for thugs, ballot box snatching, or election violence.
            </p>

            @if($errors->any())
                <div class="err">{{ $errors->first() }}</div>
            @endif

            <form method="POST" action="{{ route('emergency.login.submit') }}">
                @csrf
                <label for="email">Observer / Agent Email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email" placeholder="observer.dutse@emora.local">

                <label for="password">Password</label>
                <input id="password" name="password" type="password" required autocomplete="current-password">

                <button type="submit" class="btn">Sign In to Emergency SOS Portal</button>
            </form>

            <div class="safety">
                <strong>Life Safety First:</strong> If immediate danger exists, move to a safe location and contact Nigeria emergency services (112) or on-site security before sending this internal Control Room alert.
            </div>

            <a href="/" class="back-link">&larr; Back to E-Mora Overview</a>
        </div>
    </div>
</body>
</html>
