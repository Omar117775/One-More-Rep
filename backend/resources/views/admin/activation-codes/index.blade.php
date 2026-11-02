@extends('layouts.dashboard')

@section('title', 'Activation Codes')

@section('content')
    @php
        $fieldStyle = 'padding: 8px 14px; background: #0d0d0d; border: 1px solid rgba(255, 255, 255, 0.15); border-radius: 6px; color: var(--warm-white); font-size: 13px;';
        $badge = ['active' => 'badge-active', 'redeemed' => 'badge-gold', 'revoked' => 'badge-inactive', 'expired' => 'badge-inactive'];
    @endphp

    @include('admin.partials.one-time-code')

    @if ($errors->any())
        <div class="alert alert-error">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="table-card">
        <div class="table-header">
            <div class="table-title">Activation codes</div>
            <form action="{{ route('admin.activation-codes') }}" method="GET" style="display: flex; gap: 8px;">
                <select name="status" style="{{ $fieldStyle }}">
                    <option value="">All</option>
                    @foreach (['active', 'redeemed', 'revoked', 'expired'] as $s)
                        <option value="{{ $s }}" {{ ($filters['status'] ?? '') === $s ? 'selected' : '' }}>{{ ucfirst($s) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-outline">Filter</button>
            </form>
        </div>
        <p style="padding: 0 24px 12px; color: var(--neutral-gray); font-size: 13px;">
            Codes are issued when a trainee payment is approved and are shown once at that moment. Only the first characters (prefix) are kept here to identify a code.
        </p>
        <table>
            <thead>
                <tr><th>#</th><th>Prefix</th><th>Trainee</th><th>Plan</th><th>Expires (UTC)</th><th>Status</th><th>Action</th></tr>
            </thead>
            <tbody>
                @forelse ($codes as $code)
                    @php($status = $code->status())
                    <tr>
                        <td>{{ $code->id }}</td>
                        <td style="font-family: monospace;">OMR-{{ $code->prefix }}…</td>
                        <td>{{ $code->user?->name }}</td>
                        <td>{{ $code->plan?->name }}</td>
                        <td>{{ $code->expires_at->utc()->format('Y-m-d H:i') }}</td>
                        <td><span class="badge {{ $badge[$status] }}">{{ ucfirst($status) }}</span></td>
                        <td>
                            @if ($status !== 'redeemed' && $code->replaced_by_id === null)
                                <form action="{{ route('admin.activation-codes.reissue', $code->id) }}" method="POST" style="display: flex; gap: 6px; margin-bottom: 6px;">
                                    @csrf
                                    <input type="text" name="reason" required minlength="3" maxlength="1000" placeholder="Reason" style="{{ $fieldStyle }} padding: 4px 8px;">
                                    <button type="submit" class="btn-outline" style="padding: 4px 10px; font-size: 11.5px;">Reissue</button>
                                </form>
                            @endif
                            @if ($status === 'active')
                                <form action="{{ route('admin.activation-codes.revoke', $code->id) }}" method="POST" style="display: flex; gap: 6px;">
                                    @csrf
                                    <input type="text" name="reason" required minlength="3" maxlength="1000" placeholder="Reason" style="{{ $fieldStyle }} padding: 4px 8px;">
                                    <button type="submit" class="btn-outline" style="padding: 4px 10px; font-size: 11.5px;">Revoke</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" style="text-align: center; color: var(--neutral-gray); padding: 30px;">No activation codes yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        <div style="padding: 16px 24px;">
            {{ $codes->links() }}
        </div>
    </div>
@endsection
