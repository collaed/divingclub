{{-- Shared fiche de sécurité header — FFESSM paper-form layout | ClubCEP.eu
     Included once per sheet by both the scuba and apnea PDF templates.
     Expects $event (with diveSite/registrations loaded) plus $apnea (bool),
     $sheetNumber and $totalSheets from the caller. --}}
@php
    $site = $event->diveSite;
    $clubName = \App\Models\ThemeSetting::get('club_full_name', config('app.name'));

    $logoEmoji = \App\Models\ThemeSetting::get('logo_emoji', '🤿');
    $logoPath = null;
    if ($logoImageSetting = \App\Models\ThemeSetting::get('logo_image')) {
        $candidate = \Illuminate\Support\Facades\Storage::disk('public')->path($logoImageSetting);
        $logoPath = is_file($candidate) ? $candidate : null;
    }
    if (! $logoPath && is_file(public_path('images/club-logo.png'))) {
        $logoPath = public_path('images/club-logo.png');
    }

    $nbPlongeurs = $event->registrations->where('status', 'confirmed')->count();

    $hour = $event->event_time ? (int) substr($event->event_time, 0, 2) : null;
    $timeOfDay = match (true) {
        $hour === null => null,
        $hour < 12 => 'morning',
        $hour < 18 => 'afternoon',
        default => 'night',
    };

    $dp = $event->instructor;
    $dpCert = $dp?->certificationLevels->where('category', '!=', 'specialty')->sortByDesc('rank')->first();
@endphp
<table class="header-table" style="margin-bottom:8px;">
    <tr>
        <td style="width:13%;">
            @if($logoPath)
                <img src="{{ $logoPath }}" style="max-height:46px; max-width:100%;" alt="{{ $clubName }}">
            @else
                <div style="font-size:28px; line-height:1;">{{ $logoEmoji }}</div>
            @endif
        </td>
        <td style="width:42%;">
            <h1>FICHE DE SÉCURITÉ @if($apnea)<span class="apnea-badge">APNÉE</span>@endif</h1>
            <strong>{{ $clubName }}</strong><br>
            <span style="font-size:10px;">{{ $event->title }}</span><br>
            {{ $event->event_date->translatedFormat('l d F Y') }}
            @if($event->event_time) — {{ substr($event->event_time, 0, 5) }}@endif
        </td>
        <td style="width:45%; text-align:right;" class="site-info">
            @if($site)
                <strong>@icon('📍') {{ $site->name }}</strong><br>
                @if($site->region) {{ $site->region }}, @endif{{ $site->country }}<br>
                @if($site->water_type) Type: {{ ucfirst($site->water_type) }} @endif
                @if($site->max_depth) · Prof. max site: {{ $site->max_depth }}m @endif<br>
                @if($site->latitude && $site->longitude)
                    GPS: {{ number_format($site->latitude, 5) }}, {{ number_format($site->longitude, 5) }}<br>
                @endif
            @endif
            Généré le {{ now()->format('d/m/Y H:i') }}
        </td>
    </tr>
</table>

<table class="info-table" style="margin-bottom:8px;">
    <tr>
        <td class="label">Nb de plongeurs:</td>
        <td>{{ $nbPlongeurs }}</td>
        <td class="label">Matin:</td>
        <td class="center">{{ $timeOfDay === 'morning' ? '☑' : '☐' }}</td>
        <td class="label">Après-midi:</td>
        <td class="center">{{ $timeOfDay === 'afternoon' ? '☑' : '☐' }}</td>
        <td class="label">Nocturne:</td>
        <td class="center">{{ $timeOfDay === 'night' ? '☑' : '☐' }}</td>
    </tr>
    <tr>
        <td class="label">Nom/Prénom DP:</td>
        <td>{{ $dp ? $dp->name : '—' }}</td>
        <td class="label">Niveau du DP:</td>
        <td>{{ $dpCert?->code ?? '—' }}</td>
        <td class="label">Météo:</td>
        <td colspan="3">{{ $event->weather ?? '—' }}</td>
    </tr>
    <tr>
        <td class="label">Bateau:</td>
        <td colspan="3">{{ $event->boat_name ?? '—' }}{{ $event->boat_registration ? ' ('.$event->boat_registration.')' : '' }}</td>
        <td class="label">N° feuille:</td>
        <td colspan="3">{{ $sheetNumber }} / {{ $totalSheets }}</td>
    </tr>
</table>
