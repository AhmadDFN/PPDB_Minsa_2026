<?php

declare(strict_types=1);

// Manual UAT environment bootstrap.
// Loaded via php -d auto_prepend_file before artisan/server scripts.
// On Windows, PowerShell $env:VAR = '' REMOVES the env var (.NET behavior),
// so Dotenv overrides FONNTE_TOKEN from .env. putenv('VAR=') sets it to an
// empty string instead, which Dotenv's immutable loader preserves.
putenv('FONNTE_TOKEN=');
