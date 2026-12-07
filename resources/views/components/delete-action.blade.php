@props(['action', 'name', 'label' => 'Delete record', 'disabled' => false, 'reason' => null])
<div class="delete-action" x-data>
    <x-action-icon action="delete" :label="$reason ?? $label" :disabled="$disabled" @click="$refs.confirmation.showModal()" />
    @unless($disabled)
    <dialog x-ref="confirmation" class="delete-dialog" @click="if ($event.target === $el) $el.close()">
        <form method="POST" action="{{ $action }}">
            @csrf @method('DELETE')
            <div class="delete-dialog-top"><span class="delete-dialog-symbol"><x-sld-icon name="trash" /></span><button type="button" class="icon-button" @click="$refs.confirmation.close()" aria-label="Close deletion dialog"><x-sld-icon name="close" /></button></div>
            <span class="eyebrow">CONFIRM DELETION</span><h2>{{ $label }}?</h2>
            <p>Remove <strong>{{ $name }}</strong>? This action is recorded in the activity history.</p>
            <div class="delete-dialog-actions"><button class="button secondary" type="button" @click="$refs.confirmation.close()">Cancel</button><x-action-icon action="delete" :label="'Confirm '.$label" type="submit" /></div>
        </form>
    </dialog>
    @endunless
</div>
