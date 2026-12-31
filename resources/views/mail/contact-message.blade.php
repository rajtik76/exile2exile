From: {!! $senderEmail ?? 'no address left, a reply is not possible' !!}
@if ($link !== null)
Where: {!! $link !!}
@endif

{!! $body !!}
