<?php

namespace App\Services;

use Google\Client;
use GuzzleHttp\Client as HttpClient;
use InvalidArgumentException;
use RuntimeException;

class GoogleWorkspaceClient
{
    public function validateTarget(string $email): void
    {
        $domain = trim((string) config('services.google_workspace.domain'));

        if ($domain === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || strcasecmp(substr(strrchr($email, '@'), 1), $domain) !== 0) {
            throw new InvalidArgumentException('L’adresse doit correspondre à un compte Google professionnel autorisé.');
        }
    }

    public function forSubject(string $email, string $scope): Client
    {
        $path = (string) config('services.google_workspace.credentials_path');
        $resolvedPath = realpath($path);
        $projectPath = realpath(base_path());
        $publicPath = realpath(public_path());
        $privatePath = realpath(storage_path('app/private'));

        if ($path === '' || $resolvedPath === false || ! is_file($resolvedPath) || ! is_readable($resolvedPath)
            || (str_starts_with($resolvedPath, $projectPath.DIRECTORY_SEPARATOR)
                && ($privatePath === false || ! str_starts_with($resolvedPath, $privatePath.DIRECTORY_SEPARATOR)))
            || str_starts_with($resolvedPath, $publicPath.DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('Le fichier du compte de service doit être lisible et placé dans storage/app/private ou hors du dépôt.');
        }

        $contents = file_get_contents($resolvedPath);

        if ($contents === false) {
            throw new RuntimeException('Le fichier du compte de service est illisible.');
        }

        $account = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);

        if (($account['type'] ?? null) !== 'service_account') {
            throw new RuntimeException('La configuration Google Workspace doit désigner un compte de service.');
        }

        $client = new Client;
        $client->setHttpClient(new HttpClient(['connect_timeout' => 5, 'timeout' => 15]));
        $client->setAuthConfig($account);
        $client->setScopes([$scope]);
        $client->setSubject($email);

        return $client;
    }
}
