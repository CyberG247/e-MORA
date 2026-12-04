<?php

namespace App\Providers;

use App\Domains\Audit\CorrelationContext;
use App\Domains\Evidence\ClamAvMalwareScanner;
use App\Domains\Evidence\MalwareScannerInterface;
use App\Domains\Evidence\SignatureMalwareScanner;
use App\Models\AuditLog;
use App\Models\EvidenceFile;
use App\Models\Incident;
use App\Models\LocalGovernmentArea;
use App\Models\Observation;
use App\Models\ObserverProfile;
use App\Models\PollingUnit;
use App\Models\ResultDocumentSubmission;
use App\Models\State;
use App\Models\User;
use App\Models\Ward;
use App\Policies\AuditLogPolicy;
use App\Policies\EvidenceFilePolicy;
use App\Policies\GeographyPolicy;
use App\Policies\IncidentPolicy;
use App\Policies\ObservationPolicy;
use App\Policies\ObserverProfilePolicy;
use App\Policies\ResultDocumentSubmissionPolicy;
use App\Policies\UserPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CorrelationContext::class);

        $this->app->bind(MalwareScannerInterface::class, function () {
            return match (config('emora.evidence.malware_scanner')) {
                'clamav' => new ClamAvMalwareScanner(),
                default => new SignatureMalwareScanner(),
            };
        });
    }

    public function boot(): void
    {
        Gate::policy(Observation::class, ObservationPolicy::class);
        Gate::policy(Incident::class, IncidentPolicy::class);
        Gate::policy(EvidenceFile::class, EvidenceFilePolicy::class);
        Gate::policy(ObserverProfile::class, ObserverProfilePolicy::class);
        Gate::policy(ResultDocumentSubmission::class, ResultDocumentSubmissionPolicy::class);
        Gate::policy(State::class, GeographyPolicy::class);
        Gate::policy(LocalGovernmentArea::class, GeographyPolicy::class);
        Gate::policy(Ward::class, GeographyPolicy::class);
        Gate::policy(PollingUnit::class, GeographyPolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
        Gate::policy(User::class, UserPolicy::class);

        RateLimiter::for('auth', function (Request $request) {
            return Limit::perMinute(20)->by($request->ip());
        });

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });
    }
}
