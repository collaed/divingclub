<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ __('Payment authorization') }}</title>
    <style>
        @page { margin: 15mm 12mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #222; }
        h1 { font-size: 16px; margin: 0 0 4px; }
        h2 { font-size: 11px; margin: 14px 0 4px; }
        p.intro { font-size: 10px; margin: 0 0 8px; }
        .meta { font-size: 9px; color: #555; margin-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
        th, td { border: 1px solid #999; padding: 3px 6px; }
        th { background: #e9ecef; font-size: 9px; text-transform: uppercase; text-align: left; }
        td.amount, th.amount { text-align: right; width: 15%; }
        td.date, th.date { width: 14%; }
        tr.subtotal td { font-weight: bold; background: #f5f5f5; }
        tr.grand-total td { font-weight: bold; background: #dde7f0; font-size: 11px; }
        .excluded { margin-top: 10px; font-size: 9px; color: #a33; }
        .footer { margin-top: 12px; font-size: 8px; color: #888; }
        .thumb-page { page-break-before: always; }
        table.thumb-grid { table-layout: fixed; }
        td.thumb-cell { width: 50%; height: 95mm; text-align: center; vertical-align: top; border: 1px solid #ccc; padding: 2mm; }
        .thumb-cell .thumb-label { font-size: 9px; font-weight: bold; margin-bottom: 2mm; }
        /* Explicit width/height (not max-*): the source PNG's own pixel size
           (a full A4 page at 150dpi) reads as a much larger box to DomPDF's
           page-break calculation than its eventual rendered size, forcing a
           break before every row — a fixed box sidesteps that entirely. */
        .thumb-cell img { width: 64mm; height: 90mm; }
        .thumb-cell .thumb-caption { font-size: 7px; color: #888; margin-top: 2mm; }
    </style>
</head>
<body>
    <h1>{{ $originalReference ? __('Payment authorization — addendum') : __('Payment authorization') }}</h1>
    <p class="intro">{{ __("For the optional coverage members subscribed to via their FFESSM licence options, I authorize payment of the amounts below to the insurer Lafont.") }}</p>
    @if($originalReference)
        <p class="meta" style="color:#a33">
            {{ __('Supplements the payment authorization issued :date (:name) — does not replace it.', ['date' => $originalReference['date'], 'name' => $originalReference['name']]) }}
        </p>
    @endif
    <p class="meta">
        {{ __('Issued :date', ['date' => \App\Helpers\LocalDateFormatter::format(now())]) }}
        @if($generatedBy)
            &nbsp;·&nbsp; {{ __('By :name', ['name' => $generatedBy]) }}
        @endif
    </p>

    @foreach($documents as $document)
        <h2>{{ __('Bordereau :reference', ['reference' => $document['reference']]) }}@if($document['date']) — {{ __('received :date', ['date' => $document['date']]) }}@endif</h2>
        <table>
            <thead>
                <tr>
                    <th>{{ __('Name') }}</th>
                    <th>{{ __('Tier') }}</th>
                    <th class="date">{{ __('Coverage date') }}</th>
                    <th class="amount">{{ __('Amount') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($document['rows'] as $row)
                    <tr>
                        <td>{{ $row['name'] }}@if($row['flagged']) ⚠@endif</td>
                        <td>{{ $row['formule'] }}</td>
                        <td class="date">{{ $row['date'] }}</td>
                        <td class="amount">@money($row['amount']) €</td>
                    </tr>
                @endforeach
                <tr class="subtotal">
                    <td colspan="3">{{ __('Subtotal') }}</td>
                    <td class="amount">@money($document['subtotal']) €</td>
                </tr>
            </tbody>
        </table>
    @endforeach

    <table>
        <tbody>
            <tr class="grand-total">
                <td>{{ __('Total due') }}</td>
                <td class="amount">@money($grandTotal) €</td>
            </tr>
        </tbody>
    </table>

    @if($excluded !== [])
        <div class="excluded">
            <strong>{{ __('Not included — needs a manual look before payment:') }}</strong>
            <ul>
                @foreach($excluded as $item)
                    <li>{{ $item['filename'] }} — {{ $item['reason'] }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <p class="footer">
        {{ __('⚠ = member not reconciled, or no matching payment found — the amount is still owed to the insurer and is included in the total above.') }}
    </p>

    @php
        $thumbCells = collect($documents)->flatMap(function (array $d) {
            $total = count($d['thumbnails']);

            return collect($d['thumbnails'])->values()->map(fn (string $src, int $i) => [
                'reference' => $d['reference'], 'page' => $i + 1, 'total' => $total, 'src' => $src,
            ]);
        });
    @endphp
    @if($thumbCells->isNotEmpty())
        @foreach($thumbCells->chunk(4) as $chunk)
            <div class="thumb-page">
                @if($loop->first)
                    <h2>{{ __('Appendix — original bordereaux') }}</h2>
                @endif
                <table class="thumb-grid">
                    @foreach($chunk->chunk(2) as $row)
                        <tr>
                            @foreach($row as $cell)
                                <td class="thumb-cell">
                                    <div class="thumb-label">{{ $cell['reference'] }}@if($cell['total'] > 1) — {{ __('page :page/:total', ['page' => $cell['page'], 'total' => $cell['total']]) }}@endif</div>
                                    <img src="{{ $cell['src'] }}" alt="{{ $cell['reference'] }}" width="242" height="340">
                                    <div class="thumb-caption">{{ __('Copy for reference — original filed in the Library') }}</div>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </table>
            </div>
        @endforeach
    @endif
</body>
</html>
