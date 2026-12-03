@extends('layouts.dashboard')

@section('title', __('User Management & Access Control'))

@section('content')
    <x-card :title="__('All System Accounts')">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.users')" class="gap-sm">
                <input aria-label="{{ __('Search name or email...') }}" class="field" type="text" name="search" value="{{ $search }}" placeholder="{{ __('Search name or email...') }}">
                <select aria-label="{{ __('Role') }}" class="field" name="role">
                    <option value="">{{ __('All Roles') }}</option>
                    @foreach($roles as $r)
                        <option value="{{ $r->name }}" {{ $currentRole === $r->name ? 'selected' : '' }}>{{ Label::of($r->name) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-gold btn-compact">{{ __('Filter') }}</button>
                <a href="{{ route('admin.users.create') }}" class="btn-outline btn-compact">{{ __('Create Account') }}</a>
            </x-filter-bar>
        
        </x-slot:actions>
        <x-table>
            <thead>
                <tr>
                    <th>{{ __('User ID') }}</th>
                    <th>{{ __('Name') }}</th>
                    <th>{{ __('Email Address') }}</th>
                    <th>{{ __('Assigned Roles') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Joined') }}</th>
                    <th>{{ __('Access Control') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($users as $user)
                    <tr>
                        <td>#{{ $user->id }}</td>
                        <td><a class="text-primary" href="{{ route('admin.users.show', $user->id) }}"><strong>{{ $user->name }}</strong></a></td>
                        <td><bdi>{{ $user->email }}</bdi></td>
                        <td>
                            @foreach($user->roles as $role)
                                <span class="badge badge-gold">{{ \App\Support\Localization\Label::of($role->name) }}</span>
                            @endforeach
                        </td>
                        <td>
                            <span class="badge {{ $user->is_active ? 'badge-active' : 'badge-danger' }}">
                                {{ $user->is_active ? __('Active') : __('Disabled') }}
                            </span>
                        </td>
                        <td>{{ $user->created_at ? $user->created_at->format('Y-m-d') : __('N/A') }}</td>
                        <td>
                            @if($user->account_deleted_at !== null)
                                <span class="text-muted fs-label">{{ __('Account deleted') }}</span>
                            @elseif($user->id !== Auth::id())
                                <form class="inline" action="{{ route('admin.users.toggle', $user->id) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="btn-outline btn-xs {{ $user->is_active ? 'btn-outline-danger' : 'btn-outline-success' }}">
                                        {{ $user->is_active ? __('Disable Account') : __('Enable Account') }}
                                    </button>
                                </form>
                            @else
                                <span class="text-muted fs-label">{{ __('(Current Session)') }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="7">{{ __('No users found.') }}</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$users" />
    </x-card>
@endsection
