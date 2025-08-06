<?php

/*
|--------------------------------------------------------------------------
| Firebird Driver Default Options
|--------------------------------------------------------------------------
|
| This file defines the default values for the Firebird database driver's
| specific options. You can publish this file to change the global
| defaults for all your Firebird connections.
|
| You can still override any of these options on a per-connection
| basis in your main `config/database.php` file.
|
*/

return [

    /*
    |--------------------------------------------------------------------------
    | Default Connection Credentials
    |--------------------------------------------------------------------------
    |
    | You can set a default username, password, and charset for all your
    | Firebird connections here. This is useful if you have a common
    | development setup. These will be overridden by any values
    | provided in a specific connection in `config/database.php`.
    |
    */

    'default_username' => 'SYSDBA',
    'default_password' => null,
    'default_charset' => 'UTF8',
    'default_prefix' => '',

    /*
    |--------------------------------------------------------------------------
    | Other Firebird Specific Options
    |--------------------------------------------------------------------------
    */

    // The number of database buffers to allocate. Default is 0.
    'default_buffers' => 0,

    // The SQL dialect to use. Firebird 2+ defaults to dialect 3.
    'default_dialect' => 3,

    // The role to use for the connection.
    'default_role' => 'NONE',

    // --------------------------------------------------------------------
    // Optional INI Settings (for date/time formatting)
    // --------------------------------------------------------------------
    // These settings correspond to the `ibase.*format` INI settings
    // and can be used to override the default formats for your app.
    //
    // See: https://www.php.net/manual/en/ibase.configuration.php
    // --------------------------------------------------------------------

    'date_format' => '%Y-%m-%d',
    'time_format' => '%H:%M:%S',
    'timestamp_format' => '%Y-%m-%d %H:%M:%S',

];
