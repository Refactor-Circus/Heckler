<div align="center">
    <h1>Heckler</h1>
</div>

<p align="center">
    <a href="https://packagist.org/packages/refactor-circus/heckler"><img src="https://img.shields.io/packagist/v/refactor-circus/heckler.svg?style=flat-square" alt="Packagist"></a>
    <a href="https://packagist.org/packages/refactor-circus/heckler"><img src="https://img.shields.io/packagist/php-v/refactor-circus/heckler.svg?style=flat-square" alt="PHP from Packagist"></a>
    <a href="https://packagist.org/packages/refactor-circus/heckler"><img src="https://badge.laravel.cloud/badge/refactor-circus/heckler?style=flat" alt="Laravel versions"></a>
    <a href="https://github.com/refactor-circus/heckler/actions"><img alt="GitHub Workflow Status (main)" src="https://img.shields.io/github/actions/workflow/status/refactor-circus/heckler/tests.yml?branch=main&label=Tests&style=flat-square"></a>
    <a href="https://packagist.org/packages/refactor-circus/heckler"><img src="https://img.shields.io/packagist/dt/refactor-circus/heckler.svg?style=flat-square" alt="Total Downloads"></a>
</p>

Product feedback for Laravel: capture, agent triage, issue-tracker filing and two-way sync

## Installation

You can install the package via Composer:

```bash
composer require refactor-circus/heckler
```

You may publish all of the package's resources at once:

```bash
php artisan vendor:publish --tag="heckler"
```

Or, you may publish each resource individually:

### Publishing the Configuration File

```bash
php artisan vendor:publish --tag="heckler-config"
```

### Publishing and Running the Migrations

```bash
php artisan vendor:publish --tag="heckler-migrations"
php artisan migrate
```

### Publishing the Views

```bash
php artisan vendor:publish --tag="heckler-views"
```

## Usage

<!-- Add a basic usage example here. -->

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Contributing

Thank you for considering contributing to Heckler! Please review our [contributing guide](.github/CONTRIBUTING.md) to get started.

## Security Vulnerabilities

Please review [our security policy](.github/SECURITY.md) on how to report security vulnerabilities.

## Credits

- [Jay Fletcher](https://github.com/refactor-circus)
- [All Contributors](../../contributors)

## License

Heckler is open-sourced software licensed under the [MIT license](LICENSE.md).
