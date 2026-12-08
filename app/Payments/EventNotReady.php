<?php

namespace App\Payments;

use RuntimeException;

/** A webhook event that cannot be applied yet; it is not recorded, so Stripe's retry brings it back. */
final class EventNotReady extends RuntimeException {}
