<x-mail::message>
# Update on your feedback

Thank you for your feedback ({{ $type_label }}, {{ $reference }}). Its status is now **{{ $status_label }}**.

<x-mail::panel>
{{ $excerpt }}
</x-mail::panel>

@if ($public_note !== null && $public_note !== '')
**A note from the team:** {{ $public_note }}
@endif

@if ($url !== null)
<x-mail::button :url="$url">
View your feedback
</x-mail::button>
@endif

@if ($unsubscribe_url !== null)
You get these updates because you asked to hear about this feedback. [Stop updates about {{ $reference }}]({{ $unsubscribe_url }})
@endif
</x-mail::message>
