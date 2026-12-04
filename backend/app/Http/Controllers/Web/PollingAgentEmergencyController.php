<?php

namespace App\Http\Controllers\Web;

use App\Domains\Audit\AuditService;
use App\Domains\Incidents\EmergencyAlertService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreEmergencyAlertRequest;
use App\Models\EmergencyAlert;
use App\Models\LocalGovernmentArea;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class PollingAgentEmergencyController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('emergency.portal');
        }

        return view('emergency.login');
    }

    public function login(Request $request, AuditService $audit): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials)) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Invalid email or password for E-Mora polling agent access.']);
        }

        $user = Auth::user();
        if (! $user || ! $user->isAccountActive() || $user->isLocked()) {
            Auth::logout();

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'This account is inactive, pending approval, expired, or temporarily locked.']);
        }

        $request->session()->regenerate();
        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
            'failed_login_attempts' => 0,
        ])->save();

        $audit->record('auth.emergency_portal_login', $user, $user);

        return redirect()->route('emergency.portal');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('emergency.login');
    }

    public function index(Request $request): View|RedirectResponse
    {
        if (! Auth::check()) {
            return redirect()->route('emergency.login');
        }

        $user = $request->user();
        abort_if(! $user->can('incidents.create') || $user->hasRole('auditor'), 403, 'Your role is not permitted to submit emergency field reports.');

        $user->load(['observerProfile.state', 'observerProfile.lga', 'observerProfile.ward', 'observerProfile.pollingUnit', 'assignedLga', 'assignedWard']);

        $lgas = LocalGovernmentArea::query()
            ->when($user->assigned_lga_id, fn ($q) => $q->where('id', $user->assigned_lga_id))
            ->orderBy('name')
            ->get(['id', 'name']);

        $recentAlerts = EmergencyAlert::query()
            ->with(['incident:id,reference_code', 'lga:id,name', 'ward:id,name', 'pollingUnit:id,code,name'])
            ->where('reporter_user_id', $user->id)
            ->latest('triggered_at')
            ->limit(10)
            ->get();

        return view('emergency.portal', [
            'user' => $user,
            'profile' => $user->observerProfile,
            'emergencyTypes' => EmergencyAlert::TYPES,
            'lgas' => $lgas,
            'recentAlerts' => $recentAlerts,
        ]);
    }

    public function store(StoreEmergencyAlertRequest $request, EmergencyAlertService $service): RedirectResponse
    {
        if (! Auth::check()) {
            return redirect()->route('emergency.login');
        }

        $user = $request->user();
        abort_if(! $user->can('incidents.create') || $user->hasRole('auditor'), 403, 'Your role is not permitted to submit emergency field reports.');

        $result = $service->trigger($user, $request->validated());

        return redirect()
            ->route('emergency.portal')
            ->with('sos_sent', [
                'reference_code' => $result['incident']->reference_code,
                'type_label' => $result['alert']->typeLabel(),
                'triggered_at' => $result['alert']->triggered_at?->format('H:i:s \W\A\T'),
                'deduplicated' => $result['deduplicated'],
            ]);
    }
}
