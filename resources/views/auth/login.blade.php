<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion saisisseur</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('soe-favicon.svg') }}">
    @include('partials.auth-style')
</head>
<body>
<main class="card">
    <div class="brand"><span class="mark"><svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 17v-6m4 6V7m4 10v-4M5 21h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg></span><div><b>Examens</b><span>Statistiques et répartition</span></div></div>
    <h1>Connexion saisisseur</h1>
    <p>Accès à la saisie de répartition.</p>

    @if($errors->any())
        <div class="error">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('login.attempt') }}">
        @csrf
        <label for="email">Email</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>

        <label for="password">Mot de passe</label>
        <input id="password" type="password" name="password" required>

        <div class="row">
            <label style="margin:0; font-weight:500; display:flex; gap:8px; align-items:center;">
                <input type="checkbox" name="remember" value="1"> Se souvenir
            </label>
            <a href="{{ route('register') }}">Créer un compte</a>
        </div>

        <button type="submit">Se connecter</button>
    </form>
</main>
</body>
</html>
