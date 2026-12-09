{{-- Fiche de Sécurité PDF (apnée) — FFESSM paper-form layout | ClubCEP.eu
     Printable freediving safety sheet, paginated 3 palanquées per sheet (up
     to 9 divers each, per the paper form), with the club logo/identity,
     emergency info block and required equipment.
     Watermarked when installation is unlicensed. --}}
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Fiche de Sécurité Apnée — {{ $event->title }} — {{ $event->event_date->format('d/m/Y') }}</title>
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
        .pal-depth { text-align: center; font-weight: bold; vertical-align: middle; }
        .leader { font-weight: bold; }
        .center { text-align: center; }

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
        $purposes = \App\Models\DiveGroup::purposes();
        $pages = $event->diveGroups->isEmpty() ? collect([collect()]) : $event->diveGroups->chunk(3);
        $totalSheets = $pages->count();
    @endphp

    @foreach($pages as $pageIndex => $groups)
        <div class="sheet">
            @include('events._fiche-securite-header', ['apnea' => true, 'sheetNumber' => $pageIndex + 1, 'totalSheets' => $totalSheets])

            {{-- ═══════════ PALANQUÉES (3 per sheet, up to 9 divers each) ═══════════ --}}
            <table>
                <thead>
                    <tr>
                        <th style="width:4%">Pal</th>
                        <th style="width:4%">Nb</th>
                        <th style="width:4%">Rôle</th>
                        <th style="width:16%">Nom Prénom</th>
                        <th style="width:8%">Niveau</th>
                        <th style="width:12%">Type d'apnée</th>
                        <th style="width:8%">Prof. Max</th>
                        <th style="width:5%">Méd.</th>
                        <th style="width:39%">Observations</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($groups as $group)
                        @php
                            $members = $group->members->sortByDesc('role');
                            $memberCount = max($members->count(), 1);
                            $typeLabel = $purposes[$group->purpose]['label'] ?? 'Exploration';
                        @endphp
                        @forelse($members as $i => $m)
                            @php
                                $certs = $m->user->certificationLevels->where('category', '!=', 'specialty')->sortByDesc('rank')->values();
                                $medStatus = app(\App\Services\MedicalComplianceService::class)->getStatus($m->user);
                            @endphp
                            <tr>
                                @if($i === 0)
                                    <td rowspan="{{ $memberCount }}" class="pal-num">{{ $loop->parent->iteration }}</td>
                                    <td rowspan="{{ $memberCount }}" class="center">{{ $members->count() }}</td>
                                @endif
                                <td class="center">{{ $m->role === 'leader' ? 'GP' : '' }}</td>
                                <td class="{{ $m->role === 'leader' ? 'leader' : '' }}">{{ $m->user->detail?->last_name }} {{ $m->user->detail?->first_name }}</td>
                                <td class="center">{!! $certs->isEmpty() ? '—' : $certs->map(fn ($c) => e($c->code))->join('<br>') !!}</td>
                                @if($i === 0)
                                    <td rowspan="{{ $memberCount }}" class="center">{{ $typeLabel }}</td>
                                    <td rowspan="{{ $memberCount }}" class="pal-depth">{{ $group->planned_depth ? $group->planned_depth . 'm' : '—' }}</td>
                                @endif
                                <td class="center">
                                    @if($medStatus['status'] === 'compliant') @icon('✓')                                     @elseif($medStatus['status'] === 'expiring') @icon('⚠')                                     @else @icon('✗')                                     @endif
                                    @if($medStatus['cert']?->date_established)
                                        <br><span style="font-size:7px">{{ $medStatus['cert']->date_established->format('d/m/Y') }}</span>
                                    @endif
                                </td>
                                @if($i === 0)
                                    <td rowspan="{{ $memberCount }}" style="font-size:7px">{!! $medStatus['cert']?->hasRestrictions() ? collect($medStatus['cert']->restrictionBadges())->map(fn ($b) => e($b['icon']).' '.e($b['label']))->join('<br>') : '' !!}</td>{{-- Observations: special-care restrictions --}}
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td class="pal-num">{{ $loop->parent->iteration }}</td>
                                <td class="center">0</td>
                                <td colspan="7"></td>
                            </tr>
                        @endforelse
                    @endforeach

                    {{-- One empty group for hand-filling, on the last sheet only --}}
                    @if($pageIndex === $totalSheets - 1 && $groups->count() < 3)
                        <tr>
                            <td class="pal-num" style="color:#ccc;">{{ $groups->count() + 1 }}</td>
                            <td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td>
                        </tr>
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
