<x-filament-panels::page>
    @include('components.embedded-agents-forum', [
        'canPost' => $this->canPost(),
        'canModerate' => $this->canModerate(),
        'height' => '520px',
    ])
</x-filament-panels::page>
