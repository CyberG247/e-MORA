<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>E-Mora Polling Agent Emergency SOS</title>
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
        .container { max-width: 780px; margin: 24px auto; padding: 0 16px; }
        .alert-success {
            background: #ECFDF5;
            border: 2px solid #008751;
            border-radius: 12px;
            padding: 16px;
            margin-bottom: 18px;
        }
        .safety-box {
            background: #FEF2F2;
            border: 1.5px solid #DC2626;
            color: #7F1D1D;
            border-radius: 12px;
            padding: 14px 16px;
            font-size: 13px;
            line-height: 1.5;
            margin-bottom: 18px;
        }
        .card {
            background: #FFFFFF;
            border: 1px solid #d7e3dc;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(11, 21, 16, 0.05);
        }
        .type-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 10px;
            margin: 12px 0 18px;
        }
        .type-option {
            position: relative;
        }
        .type-option input {
            position: absolute;
            opacity: 0;
        }
        .type-card {
            display: block;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            padding: 12px 14px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            background: #FFFFFF;
            transition: all 0.15s ease;
        }
        .type-option input:checked + .type-card {
            border-color: #DC2626;
            background: #FEF2F2;
            color: #991B1B;
            box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.15);
        }
        label.field-label {
            display: block;
            font-size: 13px;
            font-weight: 700;
            color: #005A36;
            margin-bottom: 6px;
        }
        textarea, select {
            width: 100%;
            box-sizing: border-box;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 10px 12px;
            font-size: 14px;
            margin-bottom: 14px;
            font-family: inherit;
        }
        .sos-btn {
            width: 100%;
            border: 0;
            border-radius: 10px;
            padding: 16px 20px;
            background: #DC2626;
            color: #FFFFFF;
            font-size: 16px;
            font-weight: 900;
            letter-spacing: 0.4px;
            cursor: pointer;
            box-shadow: 0 6px 18px rgba(220, 38, 38, 0.32);
        }
        .sos-btn:hover { background: #B91C1C; }
        .gps-row {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 16px;
            font-size: 13px;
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
        }
        .badge-active {
            background: #FEE2E2;
            color: #991B1B;
            padding: 3px 8px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 800;
        }
        .badge-ack {
            background: #D1FAE5;
            color: #065F46;
            padding: 3px 8px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 800;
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
                <span style="font-size:12px;color:#475569;">({{ $profile->observer_code }}) &bull; {{ $profile->lga?->name }} / {{ $profile->ward?->name }} {{ $profile->pollingUnit ? '• '.$profile->pollingUnit->name : '' }}</span>
            @else
                <span style="font-size:12px;color:#475569;">&bull; {{ $user->assignedLga?->name ?? 'Jigawa Sector' }}</span>
            @endif
        </div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <a href="#agents-forum-section" class="btn-outline" style="text-decoration:none;background:#008751;color:#FFFFFF;">Polling Agents Group Chat</a>
            <a href="{{ route('forum.index') }}" class="btn-outline" style="text-decoration:none;">Full-Screen Forum</a>
            <form method="POST" action="{{ route('emergency.logout') }}" style="margin:0;">
                @csrf
                <button type="submit" class="btn-outline">Sign Out</button>
            </form>
        </div>
    </div>

    <div class="container">
        @if(session('sos_sent'))
            @php($sent = session('sos_sent'))
            <div class="alert-success">
                <strong style="color:#005A36;font-size:16px;">EMERGENCY SOS SENT TO CONTROL ROOM!</strong>
                <p style="margin:6px 0 0;font-size:13px;">
                    Incident Reference: <strong>{{ $sent['reference_code'] }}</strong> &bull;
                    Type: <strong>{{ $sent['type_label'] }}</strong> &bull;
                    Time: <strong>{{ $sent['triggered_at'] }}</strong>.<br>
                    The Control Room priority alarm is now sounding for authorised officers (status: Unverified Internal Field SOS).
                </p>
            </div>
        @endif

        @if($errors->any())
            <div class="safety-box">
                <strong>Submission Error:</strong> {{ $errors->first() }}
            </div>
        @endif

        <div class="safety-box">
            <strong>Emergency Safety Notice:</strong> Relocate to safety immediately if threatened and alert Nigeria Police / emergency line <strong>112</strong>. Submitting this SOS triggers an immediate high-priority audible alarm in the E-Mora Control Room for internal party coordination and documentation. Never interfere with INEC officials.
        </div>

        <div class="card">
            <h2 style="margin:0 0 6px;color:#DC2626;font-size:20px;">Trigger Emergency SOS Alert</h2>
            <p style="margin:0 0 12px;font-size:13px;color:#475569;">
                Select the emergency occurring at your polling unit and tap Send to ring the Control Room alarm immediately.
            </p>

            <form method="POST" action="{{ route('emergency.report') }}">
                @csrf
                <label class="field-label">1. Emergency Incident Type *</label>
                <div class="type-grid">
                    @foreach($emergencyTypes as $slug => $label)
                        <label class="type-option">
                            <input type="radio" name="emergency_type" value="{{ $slug }}" {{ $loop->first ? 'checked' : '' }} required>
                            <span class="type-card">{{ $label }}</span>
                        </label>
                    @endforeach
                </div>

                @if(! $profile && $lgas->isNotEmpty())
                    <label class="field-label" for="lga_id">Local Government Area</label>
                    <select id="lga_id" name="lga_id">
                        @foreach($lgas as $lga)
                            <option value="{{ $lga->id }}">{{ $lga->name }}</option>
                        @endforeach
                    </select>
                @endif

                <label class="field-label" for="description">2. What is happening right now? (Optional quick summary)</label>
                <textarea id="description" name="description" rows="3" placeholder="e.g., Armed thugs attempting ballot box snatching near PU gate; observer safe at distance."></textarea>

                <div class="gps-row">
                    <input type="hidden" name="location_consent_granted" id="gps_consent" value="0">
                    <input type="hidden" name="latitude" id="gps_lat">
                    <input type="hidden" name="longitude" id="gps_lng">
                    <button type="button" id="capture-gps-btn" class="btn-outline">Attach My Current GPS (With Consent)</button>
                    <span id="gps-status" style="color:#475569;font-size:12px;">GPS off unless you tap above.</span>
                </div>

                <button type="submit" class="sos-btn">SEND EMERGENCY SOS TO CONTROL ROOM</button>
            </form>
        </div>

        <div class="card">
            <h3 style="margin:0 0 12px;font-size:16px;color:#005A36;">My Recent SOS Alerts</h3>
            @forelse($recentAlerts as $item)
                <div style="border-bottom:1px solid #e2e8f0;padding:10px 0;display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap;">
                    <div>
                        <strong style="font-size:13px;">{{ $item->incident?->reference_code }} &mdash; {{ $item->typeLabel() }}</strong>
                        <div style="font-size:12px;color:#475569;">
                            {{ $item->lga?->name }} {{ $item->ward ? '/ '.$item->ward->name : '' }} &bull; {{ $item->triggered_at?->format('Y-m-d H:i:s') }}
                        </div>
                    </div>
                    @if($item->status === 'active')
                        <span class="badge-active">ACTIVE — ALARM SOUNDING</span>
                    @else
                        <span class="badge-ack">ACKNOWLEDGED</span>
                    @endif
                </div>
            @empty
                <p style="margin:0;font-size:13px;color:#64748b;">No emergency SOS alerts triggered by your account.</p>
            @endforelse
        </div>

        <div id="agents-forum-section" style="margin-top:20px;">
            @include('components.embedded-agents-forum', [
                'canPost' => true,
                'canModerate' => ! $user->hasRole('field_observer') && $user->hasAnyRole(['super_admin', 'state_director', 'control_room_manager', 'legal_compliance_officer']),
                'height' => '420px',
            ])
        </div>
    </div>

    <script>
        document.getElementById('capture-gps-btn')?.addEventListener('click', function () {
            const status = document.getElementById('gps-status');
            if (!navigator.geolocation) {
                status.textContent = 'Geolocation not supported by browser.';
                return;
            }
            status.textContent = 'Reading GPS...';
            navigator.geolocation.getCurrentPosition(function (pos) {
                document.getElementById('gps_consent').value = '1';
                document.getElementById('gps_lat').value = pos.coords.latitude.toFixed(6);
                document.getElementById('gps_lng').value = pos.coords.longitude.toFixed(6);
                status.textContent = `GPS attached (${pos.coords.latitude.toFixed(4)}, ${pos.coords.longitude.toFixed(4)})`;
            }, function () {
                status.textContent = 'Location permission denied; SOS will still send using assigned PU.';
            }, { timeout: 6000 });
        });
    </script>
</body>
</html>
