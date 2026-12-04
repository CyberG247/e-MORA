<x-filament-panels::page>
    <div class="rounded-xl border border-emerald-200 bg-white p-6 shadow-sm dark:border-emerald-900 dark:bg-gray-900">
        <h3 class="text-base font-bold text-gray-900 dark:text-white">
            Generate Scoped Reports (PDF, Excel XLSX, CSV)
        </h3>
        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
            Every exported document embeds reporting period, generation timestamp, data scope, classification, and non-official disclaimers, and is logged to the tamper-evident audit ledger.
        </p>

        <form method="GET" action="{{ route('admin.reports.export') }}" class="mt-6 grid grid-cols-1 gap-4 md:grid-cols-3">
            <div>
                <label class="block text-xs font-semibold uppercase text-gray-600 dark:text-gray-300">Report Type</label>
                <select name="type" required class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-800">
                    <option value="incident_distribution">Incident Distribution &amp; Verification</option>
                    <option value="observer_deployment">Observer Deployment Roster</option>
                    <option value="geographic_coverage">Geographic Coverage Summary</option>
                    <option value="verification_evidence">Evidence Submissions &amp; Custody</option>
                    @if(auth()->user()?->can('audit.export'))
                        <option value="audit_activity">Tamper-Evident Audit Ledger</option>
                    @endif
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold uppercase text-gray-600 dark:text-gray-300">Export Format</label>
                <select name="format" required class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-800">
                    <option value="pdf">PDF Document (.pdf)</option>
                    <option value="xlsx">Excel Workbook (.xlsx)</option>
                    <option value="csv">CSV Spreadsheet (.csv)</option>
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold uppercase text-gray-600 dark:text-gray-300">LGA Scope Filter</label>
                <select name="lga_id" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-800">
                    <option value="">All Scoped LGAs</option>
                    @foreach($this->getLgas() as $lga)
                        <option value="{{ $lga->id }}">{{ $lga->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold uppercase text-gray-600 dark:text-gray-300">From Date</label>
                <input type="date" name="from" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-800" />
            </div>

            <div>
                <label class="block text-xs font-semibold uppercase text-gray-600 dark:text-gray-300">To Date</label>
                <input type="date" name="to" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-800" />
            </div>

            <div class="flex items-end">
                <button type="submit" class="w-full rounded-lg px-4 py-2 text-sm font-bold text-white shadow-sm" style="background-color:#008751;">
                    Generate &amp; Download Report
                </button>
            </div>
        </form>
    </div>
</x-filament-panels::page>
