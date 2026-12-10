{{-- Laravel's notification email, with the website's own name in place of the app name. --}}
<x-mail::layout :title="$brandName">
<x-slot:header>
<x-mail::header :url="$brandUrl">
{{ $brandName }}
</x-mail::header>
</x-slot:header>

# {{ $greeting ?? 'Hello!' }}

@foreach ($introLines as $line)
{{ $line }}

@endforeach

@isset($actionText)
<x-mail::button :url="$actionUrl" color="primary">
{{ $actionText }}
</x-mail::button>
@endisset

@foreach ($outroLines as $line)
{{ $line }}

@endforeach

{{ $salutation }}

@isset($actionText)
<x-slot:subcopy>
<x-mail::subcopy>
If you're having trouble clicking the "{{ $actionText }}" button, copy and paste the URL below into your web browser: <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

<x-slot:footer>
<x-mail::footer>
© {{ date('Y') }} {{ $brandName }}. All rights reserved.
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
