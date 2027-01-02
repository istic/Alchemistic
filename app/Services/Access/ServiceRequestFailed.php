<?php

namespace App\Services\Access;

use RuntimeException;

/**
 * A service could not do what it was asked. The message is shown to admins.
 */
class ServiceRequestFailed extends RuntimeException {}
