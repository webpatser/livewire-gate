# Contributing

Thanks for helping out. Bug reports and pull requests are welcome.

## Setup

```bash
git clone https://github.com/webpatser/livewire-gate.git
cd livewire-gate
composer install
```

## Tests and code style

```bash
vendor/bin/pest
vendor/bin/pint --test   # check; run vendor/bin/pint to fix
```

Add or update tests for every change. CI runs the suite on PHP 8.3 to 8.6 with Laravel 12 and 13 and Livewire 3.6 and 4.

## Provider changes

A change to a provider's API usage (endpoint, field names, response handling, widget script, CSP hosts) must link the provider's documentation for it in the pull request description.

## Adding a driver

A driver has two parts: a server side class implementing `Webpatser\LivewireGate\Contracts\Driver` (extending `Drivers\SiteverifyDriver` covers the siteverify POST, timeout and error handling) and a client side adapter registered in `resources/js/livewire-gate.js` under the same name. The README section "Custom drivers" shows both, including `Captcha::extend()`. A built-in driver also needs a config entry, a `cspHosts()` entry in the README table and tests.

## Pull requests

One change per pull request, a short description of what and why, and an entry under `Unreleased` in `CHANGELOG.md`.
