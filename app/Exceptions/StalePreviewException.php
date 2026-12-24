<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Something was saved after the owner saw the preview, so its figures may be wrong now.
 */
class StalePreviewException extends RuntimeException {}
