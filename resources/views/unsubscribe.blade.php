<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Feedback updates</title>
</head>
<body>
<main>
    <h1>Updates about your feedback {{ $reference }}</h1>

    @if ($subscribed)
        <p>You are told when the status of this feedback changes. Stop these updates?</p>

        <form method="post" action="{{ $action }}">
            <button type="submit">Stop updates</button>
        </form>
    @else
        <p role="status">You will not get any more updates about this feedback.</p>
    @endif
</main>
</body>
</html>
