@props(['name', 'message' => null, 'bag' => 'default'])
@php($message ??= $errors->getBag($bag)->first($name))
@if (filled($message))
    <span class="error" role="alert" data-field-error id="{{ str_replace(['.', '_'], '-', $name) }}-error">{{ $message }}</span>
@endif
