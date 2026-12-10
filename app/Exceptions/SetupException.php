<?php
declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** A problem with the database setup. Its message is safe to show on the setup screen. */
class SetupException extends RuntimeException
{
}
