{{-- Fiche de Sécurité PDF (scuba) — FFESSM paper-form layout | ClubCEP.eu
     Printable dive safety sheet, paginated 6 palanquées per sheet, with the
     club logo/identity, emergency info block (hospital, hyperbaric chamber,
     VHF/phone from the dive site record) and required equipment.
     Watermarked when installation is unlicensed. --}}
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Fiche de Sécurité — {{ $event->title }} — {{ $event->event_date->format('d/m/Y') }}</title>
    <style>
        @page { margin: 12mm 10mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; margin: 0; color: #222; }
        h1 { font-size: 15px; margin: 0; letter-spacing: 1px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #666; padding: 2px 4px; }
        th { background: #d6d6d6; font-size: 8px; text-transform: uppercase; text-align: center; }

        /* Header layout */
        .header-table td { border: none; vertical-align: top; }
        .site-info { font-size: 8px; color: #444; }
        .apnea-badge { display: inline-block; margin-left: 8px; padding: 1px 6px; color: #fff; background: #dc3545; font-size: 11px; border-radius: 3px; vertical-align: middle; }
        .info-table { font-size: 9px; }
        .info-table td { border: 1px solid #999; padding: 2px 4px; }
        .info-table .label { font-weight: bold; color: #555; background: #f5f5f5; width: 10%; }

        /* Palanquée table */
        .pal-num { text-align: center; font-weight: bold; font-size: 13px; vertical-align: middle; }
        .pal-mode { text-align: center; font-size: 8px; vertical-align: middle; }
        .pal-type { text-align: center; font-size: 8px; vertical-align: middle; }
        .pal-depth { text-align: center; font-weight: bold; vertical-align: middle; }
        .leader { font-weight: bold; }
        .center { text-align: center; }
        .mode-supervised { color: #0d6efd; }
        .mode-autonomous { color: #198754; }
        .mode-training { color: #856404; }
        .mode-certification { color: #dc3545; }

        /* Dive parameters sub-row (hand-fill: actual depth, deco, safety stop) */
        .dive-params td { border-top: 1px dashed #999; }

        /* Emergency block */
        .emergency-block { margin-top: 8px; border: 2px solid #dc3545; padding: 6px; background: #fff8f8; }
        .emergency-block h2 { font-size: 11px; margin: 0 0 4px; color: #dc3545; }
        .emergency-block table td { border: none; padding: 1px 4px; font-size: 9px; }
        .emergency-block .label { font-weight: bold; width: 35%; color: #555; }

        /* Equipment block */
        .equip-block { margin-top: 6px; border: 1px solid #ffc107; padding: 5px; background: #fffdf0; }
        .equip-block h2 { font-size: 10px; margin: 0 0 3px; color: #856404; }

        /* Signatures */
        .sig-table { margin-top: 12px; }
        .sig-table td { border: none; height: 35px; vertical-align: bottom; border-bottom: 1px solid #333; width: 33%; font-size: 9px; }

        /* Unassigned warning */
        .unassigned { margin-top: 6px; padding: 4px 6px; background: #fff3cd; border: 1px solid #ffc107; font-size: 9px; }

        /* Footer */
        .footer { margin-top: 8px; font-size: 7px; color: #999; border-top: 1px solid #ccc; padding-top: 3px; }

        /* License watermark */
        .watermark { position: fixed; top: 40%; left: 10%; font-size: 50px; color: rgba(220,53,69,0.12); transform: rotate(-30deg); z-index: -1; white-space: nowrap; font-weight: bold; }

        .sheet { page-break-before: always; }
        .sheet:first-child { page-break-before: auto; }
    </style>
</head>
<body>
    {{-- License watermark (only shown on unlicensed installations) --}}
    @if($licenseWatermark ?? null)
        <div class="watermark">{{ $licenseWatermark }}</div>
    @endif

    @php
        $pages = $event->diveGroups->isEmpty() ? collect([collect()]) : $event->diveGroups->chunk(6);
        $totalSheets = $pages->count();
    @endphp

    @foreach($pages as $pageIndex => $groups)
        <div class="sheet">
            @include('events._fiche-securite-header', ['apnea' => false, 'sheetNumber' => $pageIndex + 1, 'totalSheets' => $totalSheets])

            {{-- ═══════════ PALANQUÉES (6 per sheet) ═══════════ --}}
            <table>
                <thead>
                    <tr>
                        <th style="width:4%">Pal</th>
                        <th style="width:7%">Mode</th>
                        <th style="width:6%">Type</th>
                        <th style="width:5%">Prof.</th>
                        <th style="width:4%">Rôle</th>
                        <th style="width:12%">Nom Prénom</th>
                        <th style="width:8%">Brevet</th>
                        <th style="width:7%">Féd.</th>
                        <th style="width:9%">N° Licence</th>
                        <th style="width:7%">Aptitude</th>
                        <th style="width:4%">Méd.</th>
                        <th style="width:6%">H. Imm.</th>
                        <th style="width:6%">H. Sort.</th>
                        <th style="width:6%">DTR</th>
                        <th style="width:9%">Obs.</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($groups as $group)
                        @php
                            $members = $group->members->sortByDesc('role');
                            $memberCount = $members->count();
                            $spanRows = $memberCount + 1; // +1 for dive params row
                            $diveType = in_array($group->dive_mode, ['training', 'certification']) || $group->purpose === 'certify' ? 'Enseignement' : 'Exploration';
                        @endphp
                        @foreach($members as $i => $m)
                            @php
                                $certs = $m->user->certificationLevels->where('category', '!=', 'specialty')->sortByDesc('rank')->values();
                                $cert = $m->user->bestCertification('scuba');
                                $licences = $m->user->licences;
                                $medStatus = app(\App\Services\MedicalComplianceService::class)->getStatus($m->user);
                            @endphp
                            <tr>
                                @if($i === 0)
                                    <td rowspan="{{ $spanRows }}" class="pal-num">{{ $loop->parent->iteration }}</td>
                                    <td rowspan="{{ $spanRows }}" class="pal-mode mode-{{ $group->dive_mode }}">{{ ucfirst($group->dive_mode) }}</td>
                                    <td rowspan="{{ $spanRows }}" class="pal-type">{{ $diveType }}</td>
                                    <td rowspan="{{ $memberCount }}" class="pal-depth">{{ $group->planned_depth ? $group->planned_depth . 'm' : '—' }}</td>
                                @endif
                                <td class="center">{{ $m->role === 'leader' ? 'GP' : '' }}</td>
                                <td class="{{ $m->role === 'leader' ? 'leader' : '' }}">{{ $m->user->detail?->last_name }} {{ $m->user->detail?->first_name }}</td>
                                <td class="center">{!! $certs->isEmpty() ? '—' : $certs->map(fn ($c) => e($c->code))->join('<br>') !!}</td>
                                <td class="center">{!! $certs->isEmpty() ? '—' : $certs->map(fn ($c) => e($c->federation?->acronym ?? '—'))->join('<br>') !!}</td>
                                <td class="center">{!! $licences->isEmpty() ? '—' : $licences->map(fn ($l) => e($l->licence_number).' ('.e($l->federation?->acronym ?? '—').')')->join('<br>') !!}</td>
                                <td class="center">{{ $cert?->code ?? '—' }}</td>
                                <td class="center">
                                    @if($medStatus['status'] === 'compliant') @icon('✓')                                     @elseif($medStatus['status'] === 'expiring') @icon('⚠')                                     @else @icon('✗')                                     @endif
                                    @if($medStatus['cert']?->date_established)
                                        <br><span style="font-size:7px">{{ $medStatus['cert']->date_established->format('d/m/Y') }}</span>
                                    @endif
                                </td>
                                <td></td>{{-- H. Immersion --}}
                                <td></td>{{-- H. Sortie --}}
                                <td></td>{{-- DTR (durée totale remontée) --}}
                                <td style="font-size:7px">{!! $medStatus['cert']?->hasRestrictions() ? collect($medStatus['cert']->restrictionBadges())->map(fn ($b) => e($b['icon']).' '.e($b['label']))->join('<br>') : '' !!}</td>{{-- Observations: special-care restrictions --}}
                            </tr>
                        @endforeach
                        {{-- Dive parameters sub-row: actual depth, deco stops, safety stop --}}
                        <tr class="dive-params">
                            <td colspan="12" style="font-size:8px; background:#f0f7ff;">
                                <strong>Prof. réelle:</strong> ____m &nbsp;
                                <strong>Durée réalisée:</strong> ____min &nbsp;
                                <strong>Paliers:</strong>
                                3m: ____min &nbsp; 6m: ____min &nbsp; 9m: ____min &nbsp;
                                <strong>Arrêt sécu. 3m/3min:</strong> @icon('☐') &nbsp;
                                <strong>GPS:</strong> ____/____
                            </td>
                        </tr>
                    @endforeach

                    {{-- One empty group for hand-filling, on the last sheet only --}}
                    @if($pageIndex === $totalSheets - 1 && $groups->count() < 6)
                        @for($r = 0; $r < 3; $r++)
                            <tr>
                                @if($r === 0)
                                    <td rowspan="3" class="pal-num" style="color:#ccc;">{{ $groups->count() + 1 }}</td>
                                    <td rowspan="3"></td>
                                    <td rowspan="3"></td>
                                    <td rowspan="2" class="pal-depth"></td>
                                @endif
                                @if($r < 2)
                                    <td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td>
                                @else
                                    <td colspan="12" style="font-size:8px; background:#f0f7ff;">
                                        <strong>Prof. réelle:</strong> ____m &nbsp;
                                        <strong>Durée réalisée:</strong> ____min &nbsp;
                                        <strong>Paliers:</strong>
                                        3m: ____min &nbsp; 6m: ____min &nbsp; 9m: ____min &nbsp;
                                        <strong>Arrêt sécu. 3m/3min:</strong> @icon('☐') &nbsp;
                                        <strong>GPS:</strong> ____/____
                                    </td>
                                @endif
                            </tr>
                        @endfor
                    @endif
                </tbody>
            </table>

            @if($pageIndex === $totalSheets - 1)
                {{-- ═══════════ UNASSIGNED PARTICIPANTS ═══════════ --}}
                @php
                    $assignedIds = $event->diveGroups->flatMap(fn($g) => $g->members->pluck('user_id'))->toArray();
                    $unassigned = $event->registrations->where('status', 'confirmed')->filter(fn($r) => !in_array($r->user_id, $assignedIds));
                @endphp
                @if($unassigned->count())
                    <div class="unassigned">
                        <strong>@icon('⚠️') Plongeurs non affectés ({{ $unassigned->count() }}):</strong>
                        {{ $unassigned->map(fn($r) => $r->user->detail?->first_name . ' ' . $r->user->detail?->last_name)->join(', ') }}
                    </div>
                @endif

                @include('events._fiche-securite-footer')
            @endif
        </div>
    @endforeach
</body>
</html>
