{{-- Shared fiche de sécurité footer — emergency info, safety equipment,
     signatures | ClubCEP.eu. Included once per PDF (last sheet) by both the
     scuba and apnea templates. Expects $event (with diveSite loaded). --}}
@php
    $site = $event->diveSite;
    $clubName = \App\Models\ThemeSetting::get('club_full_name', config('app.name'));
    $dp = $event->instructor;
    $surfaceResponsible = $event->responsible;
@endphp
<div class="emergency-block">
    <h2>@icon('🚨') INFORMATIONS D'URGENCE</h2>
    <table>
        <tr>
            <td class="label">@icon('📞') Secours / SAMU:</td>
            <td>{{ $site?->emergency_phone ?? '112' }}</td>
            <td class="label">@icon('📻') VHF:</td>
            <td>{{ $site?->vhf_channel ?? 'N/A' }}</td>
        </tr>
        <tr>
            <td class="label">@icon('🏥') Hôpital le plus proche:</td>
            <td colspan="3">{{ $site?->nearest_hospital ?? '—' }}@if($site?->hospital_distance_km) (≈{{ $site->hospital_distance_km }}km)@endif</td>
        </tr>
        <tr>
            <td class="label">@icon('🫁') Caisson hyperbare:</td>
            <td colspan="3">
                {{ $site?->nearest_hyperbaric_chamber ?? '—' }}
                @if($site?->hyperbaric_phone) · @icon('☎') {{ $site->hyperbaric_phone }}@endif
                @if($site?->hyperbaric_distance_km) (≈{{ $site->hyperbaric_distance_km }}km)@endif
            </td>
        </tr>
    </table>
</div>

@if($site?->required_safety_equipment)
    <div class="equip-block">
        <h2>@icon('🧰') MATÉRIEL DE SÉCURITÉ OBLIGATOIRE</h2>
        {{ $site->required_safety_equipment }}
    </div>
@endif

<table class="sig-table">
    <tr>
        <td>Directeur de plongée: {{ $dp?->name }}</td>
        <td>Responsable sécurité surface: {{ $surfaceResponsible?->name }}</td>
        <td>Date & heure de début: {{ $event->event_date->format('d/m/Y') }}@if($event->event_time) — {{ substr($event->event_time, 0, 5) }}@endif</td>
    </tr>
</table>

<div class="footer">
    {{ $clubName }} — Fiche de sécurité générée automatiquement. Vérifiez les aptitudes et certificats médicaux avant immersion.
    @if($site?->safety_notes) · @icon('⚠') {{ $site->safety_notes }}@endif
</div>
