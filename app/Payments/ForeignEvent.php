<?php

namespace App\Payments;

use RuntimeException;

/** A Stripe event about a charge the website did not create; it is recorded and ignored. */
final class ForeignEvent extends RuntimeException {}
