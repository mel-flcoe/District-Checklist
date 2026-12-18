{{--
  Confirm-gated POST for complete / reopen.
  @var string $action
  @var string $buttonLabel
  @var string $confirmMessage
  @var string $buttonClass
--}}
<form
    method="post"
    action="{{ $action }}"
    onsubmit="return confirm(@js($confirmMessage))"
>
    @csrf
    <input type="hidden" name="confirmed" value="1">
    <button class="{{ $buttonClass ?? 'dc-btn' }}" type="submit">{{ $buttonLabel }}</button>
</form>
