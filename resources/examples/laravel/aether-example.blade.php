<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Aether sign-in example</title></head>
<body>
<main>
    <h1>Aether sign-in example</h1>
    @if ($errors->has('login'))
        <p role="alert">{{ $errors->first('login') }}</p>
    @endif
    @if ($identity)
        <p>Signed in as {{ $identity['subject'] }} at {{ $identity['issuer'] }}.</p>
        <form method="POST" action="/auth/aether/logout">
            @csrf
            <button type="submit">Sign out of this app</button>
        </form>
    @else
        <a href="/auth/aether">Sign in with Aether</a>
    @endif
</main>
</body>
</html>
