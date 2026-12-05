<?php

namespace Tests\Fixtures\Architecture\Exceptions;

use LogicException;

/**
 * Breaks the "exception classes end in Exception" rule on purpose, so the architecture test can prove it catches it.
 */
class OrderIsLocked extends LogicException {}
