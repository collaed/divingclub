<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ __('Eligible voters') }} — {{ $group->title }}</title>
    <style>
        @page { margin: 15mm 12mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #222; }
        h1 { font-size: 14px; margin: 0 0 2px; }
        .meta { font-size: 9px; color: #555; margin-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #999; padding: 3px 6px; }
        th { background: #e9ecef; font-size: 9px; text-transform: uppercase; text-align: left; }
        td.center { text-align: center; }
        .footer { margin-top: 10px; font-size: 8px; color: #888; }
    </style>
</head>
<body>
    <h1>{{ __('Eligible-voter list') }} — {{ $group->title }}</h1>
    <p class="meta">
        {{ __('Cotisation season') }}: {{ $seasonYear }}
        &nbsp;·&nbsp; {{ __('Opens') }}: {{ $group->opens_at ? \App\Helpers\LocalDateFormatter::format($group->opens_at) : '—' }}
        &nbsp;·&nbsp; {{ __('Closes') }}: {{ $group->closes_at ? \App\Helpers\LocalDateFormatter::format($group->closes_at) : '—' }}
        &nbsp;·&nbsp; {{ __('Generated') }}: @localdate(now())
        &nbsp;·&nbsp; {{ __('Total') }}: {{ $tokens->count() }}
    </p>

    <table>
        <thead>
            <tr>
                <th style="width: 5%;">#</th>
                <th>{{ __('Last name') }}</th>
                <th>{{ __('First name') }}</th>
                <th>{{ __('Status') }}</th>
                <th style="width: 15%;" class="center">{{ __('Voted') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($tokens as $i => $token)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $token->user?->detail?->last_name }}</td>
                    <td>{{ $token->user?->detail?->first_name }}</td>
                    <td>{{ $token->user?->status?->name }}</td>
                    <td class="center">{{ $token->is_consumed ? __('Yes') : __('No') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p class="footer">
        {{ __('Eligibility: member in good standing (not a former member) with cotisation paid for season :year, or honorary member.', ['year' => $seasonYear]) }}
    </p>
</body>
</html>
