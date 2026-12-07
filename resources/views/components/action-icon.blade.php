@props(['action' => 'view', 'label', 'href' => null, 'type' => 'button', 'disabled' => false])
@php $icons = ['create' => 'plus', 'edit' => 'edit', 'view' => 'eye', 'delete' => 'trash', 'save' => 'save', 'search' => 'search', 'reset' => 'reset']; @endphp
@if($href && ! $disabled)
    <a href="{{ $href }}" {{ $attributes->class(['action-icon', 'action-'.$action]) }} aria-label="{{ $label }}" title="{{ $label }}" data-tooltip="{{ $label }}"><x-sld-icon :name="$icons[$action] ?? $action" /></a>
@else
    <button type="{{ $type }}" {{ $attributes->class(['action-icon', 'action-'.$action]) }} aria-label="{{ $label }}" title="{{ $label }}" data-tooltip="{{ $label }}" @disabled($disabled)><x-sld-icon :name="$icons[$action] ?? $action" /></button>
@endif
