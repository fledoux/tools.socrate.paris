<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Règles éditoriales du portail

Appliquez ces règles à tous les textes visibles dans le portail, y compris les pages accessibles après connexion, les formulaires, les messages d’erreur, les notifications, les confirmations et les libellés d’accessibilité.

- Vouvoyez systématiquement les utilisateurs. Adoptez un ton professionnel, institutionnel et naturel, avec des phrases courtes et un vocabulaire courant.
- Écartez les formulations familières ou commerciales. Réservez les termes techniques aux fonctionnalités qui l’exigent.
- Utilisez des boutons courts qui désignent une action, comme « Configurer ma signature » ou « Installer dans Gmail ». Reprenez le même libellé dans les consignes qui y renvoient.
- Dans les messages d’erreur, indiquez ce qui s’est produit et, lorsque c’est possible, ce que l’utilisateur peut faire.
- Respectez la typographie française, notamment les apostrophes, les guillemets et les espaces insécables.

## Composer et les API Google

Le projet utilise Laravel 13 et `google/apiclient: ^2.20`. Le diagnostic ci-dessous a été réalisé avec PHP 8.5.13 et Composer 2.11.3.

### Configuration à conserver

- Garder `Google\Task\Composer::cleanup` dans `scripts.pre-autoload-dump`. Son affichage pendant `composer update` est attendu.
- Garder `Directory` et `Gmail` dans `extra.google/apiclient-services`. Le script Google supprime les services absents de cette liste avant la génération de l’autoload.
- Garder `config.optimize-autoloader` à `true`, la dépendance `google/apiclient-services` et les scripts Laravel existants.
- Versionner `composer.json` et `composer.lock`. Laisser `vendor/` hors de Git et limiter les réinstallations des services Google aux cas où des fichiers doivent être restaurés.

Les classes utilisées sont `Google\Client`, `Google\Service\Gmail`, `Google\Service\Gmail\SendAs`, `Google\Service\Directory` et `Google\Service\Directory\User`. Voir `GoogleLoginController`, `GoogleWorkspaceClient`, `GmailSignature`, `GoogleWorkspaceDirectory` et `GmailSignatureTest`.

### Ajouter une API Google

Ajouter le nom exact du service dans `extra.google/apiclient-services`, puis réinstaller uniquement `google/apiclient-services` depuis la racine du projet pour restaurer les fichiers supprimés lors du nettoyage précédent.

```bash
composer reinstall google/apiclient-services
```

Vérifier que les classes du nouveau service sont accessibles via l’autoload et que les classes Gmail et Directory le restent. Synchroniser `composer.lock` si nécessaire et versionner les deux fichiers Composer. [Documentation officielle de Google](https://github.com/googleapis/google-api-php-client#cleaning-up-unused-services)

### Diagnostic et résultats

`composer update` restait longtemps à l’étape `Generating optimized autoload files`. Le diagnostic a écarté la résolution des dépendances, les téléchargements, les plugins Composer et les scripts Laravel comme causes principales. Le package `google/apiclient-services` représentait à lui seul 81 % des fichiers PHP dans `vendor/`.

| Indicateur | Avant | Après |
| --- | ---: | ---: |
| Services Google | 338 | 2 |
| Fichiers PHP du package Google | 37 908 | 236 |
| Taille du package Google | 210 Mo | 1,5 Mo |
| Fichiers PHP dans `vendor/` | 46 781 | 9 118 |

Le nettoyage a réduit la taille du package Google de 99,29 %. Lors de la validation, l’autoload optimisé a indexé 7 816 classes et les cinq classes Google utilisées étaient accessibles. Le fichier de verrouillage a été synchronisé sans changement de version et le dernier `composer update` s’est terminé sans erreur ni vulnérabilité signalée.

Sur le poste macOS, le parcours des 9 118 fichiers PHP a pris 0,261 s, la lecture des métadonnées 0,296 s et la lecture du contenu 52,265 s. Microsoft Defender Endpoint Security était actif. Son rôle dans la lenteur reste indéterminé. L’investigation s’est arrêtée après validation de la correction, sans modification ni exclusion antivirus.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
