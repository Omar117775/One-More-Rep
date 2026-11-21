@extends('layouts.dashboard')

@section('title', 'User Management & Access Control')

@section('content')
    <x-card title="All System Accounts">
        <x-slot:actions>
            <x-filter-bar :action="route('admin.users')" class="gap-sm">
                <input aria-label="Search name or email..." class="field" type="text" name="search" value="{{ $search }}" placeholder="Search name or email...">
                <select aria-label="Role" class="field" name="role">
                    <option value="">All Roles</option>
                    @foreach($roles as $r)
                        <option value="{{ $r->name }}" {{ $currentRole === $r->name ? 'selected' : '' }}>{{ ucfirst($r->name) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-gold btn-compact">Filter</button>
                <a href="{{ route('admin.users.create') }}" class="btn-outline btn-compact">Create Account</a>
            </x-filter-bar>
        
        </x-slot:actions>
        <x-table>
            <thead>
                <tr>
                    <th>User ID</th>
                    <th>Name</th>
                    <th>Email Address</th>
                    <th>Assigned Roles</th>
                    <th>Status</th>
                    <th>Joined</th>
                    <th>Access Control</th>
                </tr>
            </thead>
            <tbody>
                @forelse($users as $user)
                    <tr>
                        <td>#{{ $user->id }}</td>
                        <td><a class="text-primary" href="{{ route('admin.users.show', $user->id) }}"><strong>{{ $user->name }}</strong></a></td>
                        <td>{{ $user->email }}</td>
                        <td>
                            @foreach($user->roles as $role)
                                <span class="badge badge-gold">{{ $role->name }}</span>
                            @endforeach
                        </td>
                        <td>
                            <span class="badge {{ $user->is_active ? 'badge-active' : 'badge-danger' }}">
                                {{ $user->is_active ? 'Active' : 'Disabled' }}
                            </span>
                        </td>
                        <td>{{ $user->created_at ? $user->created_at->format('Y-m-d') : 'N/A' }}</td>
                        <td>
                            @if($user->id !== Auth::id())
                                <form class="inline" action="{{ route('admin.users.toggle', $user->id) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="btn-outline btn-xs {{ $user->is_active ? 'btn-outline-danger' : 'btn-outline-success' }}">
                                        {{ $user->is_active ? 'Disable Account' : 'Enable Account' }}
                                    </button>
                                </form>
                            @else
                                <span class="text-muted fs-label">(Current Session)</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-table-empty :cols="7">No users found.</x-table-empty>
                @endforelse
            </tbody>
        </x-table>
        <x-pager :paginator="$users" />
    </x-card>
@endsection
