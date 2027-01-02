@props([
    'roles',
    'current' => '',
])

<flux:select size="sm" {{ $attributes }}>
    <flux:select.option value="">{{ __('No access') }}</flux:select.option>
    @foreach ($roles as $role => $roleLabel)
        <flux:select.option :value="$role">{{ $roleLabel }}</flux:select.option>
    @endforeach
    @if ($current !== '' && ! isset($roles[$current]))
        <flux:select.option :value="$current">{{ $current }}</flux:select.option>
    @endif
</flux:select>
