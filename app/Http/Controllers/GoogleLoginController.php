<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\GoogleWorkspaceClient;
use Google\Client;
use GuzzleHttp\Client as HttpClient;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class GoogleLoginController extends Controller
{
    public function redirect(Request $request): RedirectResponse
    {
        $client = $this->client();
        $domain = trim((string) config('services.google_workspace.domain'));
        abort_if($domain === '', 503, 'La connexion est temporairement indisponible. Contactez votre service informatique.');

        $state = Str::random(64);
        $nonce = Str::random(64);
        $request->session()->put('google_login', ['state' => $state, 'nonce' => $nonce, 'expires' => time() + 600]);
        $client->setState($state);
        $client->setPrompt('select_account');

        return redirect()->away($client->createAuthUrl(null, ['nonce' => $nonce, 'hd' => $domain]));
    }

    public function callback(Request $request, GoogleWorkspaceClient $workspace): RedirectResponse
    {
        $challenge = $request->session()->pull('google_login');
        $state = $request->query('state');
        $code = $request->query('code');

        if (! is_array($challenge) || $challenge['expires'] < time() || ! is_string($state)
            || ! hash_equals($challenge['state'], $state) || ! is_string($code) || $code === '') {
            return redirect()->route('dashboard')->withErrors(['google' => 'La connexion a été annulée ou a expiré. Veuillez réessayer.']);
        }

        try {
            $client = $this->client();
            $token = $client->fetchAccessTokenWithAuthCode($code);
            $identity = isset($token['id_token']) ? $client->verifyIdToken($token['id_token']) : false;
        } catch (Throwable) {
            $identity = false;
        }

        $domain = trim((string) config('services.google_workspace.domain'));

        if (! is_array($identity) || $domain === '' || ($identity['email_verified'] ?? false) !== true
            || strcasecmp((string) ($identity['hd'] ?? ''), $domain) !== 0
            || ! hash_equals($challenge['nonce'], (string) ($identity['nonce'] ?? ''))
            || ! is_string($identity['email'] ?? null) || ! is_string($identity['sub'] ?? null)
            || $identity['sub'] === '') {
            return redirect()->route('dashboard')->withErrors(['google' => 'Connectez-vous avec un compte Google professionnel vérifié et autorisé à accéder au portail.']);
        }

        $email = Str::lower($identity['email']);
        try {
            $workspace->validateTarget($email);
        } catch (InvalidArgumentException) {
            return redirect()->route('dashboard')->withErrors(['google' => 'Utilisez l’adresse principale de votre compte Google professionnel.']);
        }

        try {
            $user = DB::transaction(fn (): User => User::query()->firstOrCreate(['google_subject' => $identity['sub']], [
                'email' => $email,
                'email_verified_at' => now(),
                'name' => Str::limit((string) ($identity['name'] ?? $email), 255, ''),
                'first_name' => Str::limit((string) ($identity['given_name'] ?? ''), 100, '') ?: null,
                'last_name' => Str::limit((string) ($identity['family_name'] ?? ''), 100, '') ?: null,
                'password' => Str::random(64),
            ]));
        } catch (UniqueConstraintViolationException) {
            return redirect()->route('dashboard')->withErrors(['google' => 'Cette adresse est déjà associée à un autre compte sur le portail.']);
        }

        if (strcasecmp($user->email, $email) !== 0) {
            return redirect()->route('dashboard')->withErrors(['google' => 'L’adresse principale de votre compte Google a changé.']);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('dashboard');
    }

    private function client(): Client
    {
        $id = (string) config('services.google_workspace.oauth_client_id');
        $secret = (string) config('services.google_workspace.oauth_client_secret');
        abort_if($id === '' || $secret === '', 503, 'La connexion est temporairement indisponible. Contactez votre service informatique.');

        $client = new Client;
        $client->setClientId($id);
        $client->setClientSecret($secret);
        $client->setRedirectUri(rtrim((string) config('app.url'), '/').'/auth/google/callback');
        $client->setScopes(['openid', 'email', 'profile']);
        $client->setHttpClient(new HttpClient(['connect_timeout' => 5, 'timeout' => 15]));

        return $client;
    }
}
