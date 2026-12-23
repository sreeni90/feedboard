@if ($kind === 'status')
"{!! $postTitle !!}" on {!! $boardTitle !!} is now: {!! $status !!}.
@if ($explanation)

{!! $explanation !!}
@endif
@elseif ($kind === 'comment')
{!! $commentAuthor !!} replied on "{!! $postTitle !!}" ({!! $boardTitle !!}):

{!! $commentBody !!}
@else
New request on {!! $boardTitle !!}: "{!! $postTitle !!}"

{!! $excerpt !!}
@endif

Open the request: {!! $postUrl !!}

--
You get this email because you follow {!! $followsWhat !!}.
Unsubscribe with one click: {!! $unsubscribeUrl !!}
