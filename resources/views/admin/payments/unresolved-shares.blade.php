<x-admin-layout :title="__('Unresolved Split Shares')">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <h4 class="mb-0">{{ __('Unresolved Split Shares') }}</h4>
        <a href="{{ route('admin.payments.reconciliation') }}" class="btn btn-sm btn-outline-primary">{{ __('Back to Reconciliation') }}</a>
    </div>

    <p class="text-muted">
        {{ __('Named shares from a split transaction for someone without a member profile yet (e.g. a child brought to the pool). Link each one here as soon as that person gets a profile — it is credited to them immediately, same as an ordinary payment.') }}
    </p>

    @if($shares->isEmpty())
        <p class="text-muted">{{ __('Nothing unresolved right now.') }}</p>
    @else
        <div class="card dc-card">
            <div class="card-body p-0">
                <table class="table table-sm mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>{{ __('Name') }}</th>
                            <th>{{ __('Amount') }}</th>
                            <th>{{ __('Transaction') }}</th>
                            <th>{{ __('Earmarked') }}</th>
                            <th>{{ __('Link to member') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($shares as $share)
                            <tr>
                                <td>{{ $share->name }}</td>
                                <td>€@money($share->amount)</td>
                                <td>
                                    <a href="{{ route('admin.payments.transactions.show', $share->bank_transaction_id) }}">
                                        {{ $share->bankTransaction?->communication ?? ('#'.$share->bank_transaction_id) }}
                                    </a>
                                </td>
                                <td>{{ $share->created_at?->format('d/m/Y') }}</td>
                                <td>
                                    <form method="POST" action="{{ route('admin.payments.unresolved-shares.link', $share) }}" class="d-flex gap-2">
                                        @csrf
                                        <div style="min-width:16rem">
                                            <x-member-select name="user_id" :members="$allMembers" class="form-control-sm" placeholder="{{ __('Type member name…') }}" required />
                                        </div>
                                        <button class="btn btn-sm btn-outline-success">{{ __('Link & Credit') }}</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</x-admin-layout>
