@if ($errors->any())
    <x-alert type="error" {{ $attributes }}>
        @foreach ($errors->all() as $error)
            <div>{{ $error }}</div>
        @endforeach
    </x-alert>
@endif
