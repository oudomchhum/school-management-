<?php

namespace App\Models;

/**
 * Payment — compatibility facade for the payments domain.
 *
 * The payment domain is intentionally split by ledger:
 * FeePayment (fee invoices), SchoolPayment (non-fee money) and
 * TeacherPayment (staff payroll). This class maps the generic
 * "Payment model" name onto the primary ledger, FeePayment.
 */
class Payment extends FeePayment
{
}
