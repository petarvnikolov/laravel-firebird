# Laravel Firebird

An adapter/wrapper laravel package to allow the use of a Firebird database inside a Laravel project. Based around the `php_interbase` extension, rather than `PDO_FIREBIRD`.

## Requirements

The machine running the extension **MUST** have `fbclient` and `gds32` libraries installed on it.
It **MUST** also have the `php_8.2.0-interbase-3.0.1-win-x64-ts` or `php_8.2.0-interbase-3.0.1-linux-x64` downloaded and present in the PHP extensions folder.

### `php.ini`
```ini
extension=php_8.2.0-interbase-3.0.1-win-x64-ts
; OR
; extension=php_8.2.0-interbase-3.0.1-linux-x64
```

You can check if it is correctly loaded by executing `php -m` and looking for `interbase` in the output.

## Installation

*WIP*

## TODO
- [ ] Define the [Installation](#installation) section
- [ ] Check if the `LIMIT` and `OFFSET` compiling is correct (compare against `harrygulliford/laravel-firebird`
- [ ] Make the user of the driver be able to select (per-connection or globally) what type of case-sensitivity should be used: always uppercase - modified by the `wrapValue()` method in `FirebirdQueryGrammar` or the case they specify in the query - as–is