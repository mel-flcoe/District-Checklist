{{--
  Stored completing user(s). Blank when no user was recorded.
  @var string $completedBy
--}}
@if (($completedBy ?? '') !== '')
    <div class="muted" style="font-size:0.85rem;margin-top:0.2rem;">Completed by {{ $completedBy }}</div>
@endif
