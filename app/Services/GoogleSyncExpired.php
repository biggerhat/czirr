<?php

namespace App\Services;

use RuntimeException;

/** Google forgot our sync token: start over with a full pull. */
class GoogleSyncExpired extends RuntimeException {}
